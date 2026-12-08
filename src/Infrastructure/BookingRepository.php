<?php

namespace CbFrozenDelivery\Infrastructure;

use CbFrozenDelivery\Domain\BookingCounts;

/**
 * One row per order with a frozen delivery in {prefix}cb_frozen_delivery_bookings.
 *
 * Only active rows use capacity; cancelled, failed, refunded and trashed
 * orders are kept as inactive rows. A MySQL named lock serialises the
 * "count, then book" step of concurrent checkouts.
 */
final class BookingRepository
{
    public const DB_VERSION = '1';
    private const VERSION_OPTION = 'cb_frozen_delivery_db_version';
    private const LOCK = 'cb_frozen_delivery_booking';

    public function __construct(private readonly \wpdb $db)
    {
    }

    public function table(): string
    {
        return $this->db->prefix . 'cb_frozen_delivery_bookings';
    }

    public function install(): void
    {
        if (get_option(self::VERSION_OPTION) === self::DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table()} (
            order_id BIGINT UNSIGNED NOT NULL,
            delivery_date DATE NOT NULL,
            slot VARCHAR(11) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (order_id),
            KEY date_active (delivery_date, active)
        ) $charset;");
        update_option(self::VERSION_OPTION, self::DB_VERSION, true);
    }

    public function isInstalled(): bool
    {
        return get_option(self::VERSION_OPTION) === self::DB_VERSION;
    }

    public function counts(string $from, string $to, int $exceptOrderId = 0): BookingCounts
    {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT delivery_date AS date, slot, COUNT(*) AS count FROM {$this->table()}
             WHERE active = 1 AND delivery_date BETWEEN %s AND %s AND order_id <> %d
             GROUP BY delivery_date, slot",
            $from,
            $to,
            $exceptOrderId
        ), ARRAY_A);

        return new BookingCounts($rows ?: []);
    }

    public function book(int $orderId, string $date, string $slot): void
    {
        $this->db->query($this->db->prepare(
            "INSERT INTO {$this->table()} (order_id, delivery_date, slot, active, updated_at) VALUES (%d, %s, %s, 1, %s)
             ON DUPLICATE KEY UPDATE delivery_date = VALUES(delivery_date), slot = VALUES(slot), active = 1, updated_at = VALUES(updated_at)",
            $orderId,
            $date,
            $slot,
            current_time('mysql', true)
        ));
    }

    public function setActive(int $orderId, bool $active): void
    {
        $this->db->query($this->db->prepare(
            "UPDATE {$this->table()} SET active = %d, updated_at = %s WHERE order_id = %d AND active <> %d",
            $active ? 1 : 0,
            current_time('mysql', true),
            $orderId,
            $active ? 1 : 0
        ));
    }

    /** @return array<array{order_id:string,slot:string,active:string}> */
    public function forDate(string $date): array
    {
        return $this->db->get_results($this->db->prepare(
            "SELECT order_id, slot, active FROM {$this->table()} WHERE delivery_date = %s ORDER BY slot, order_id",
            $date
        ), ARRAY_A) ?: [];
    }

    /** @return array<string,int> upcoming date => active bookings */
    public function upcoming(string $from, int $limit = 12): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT delivery_date AS date, SUM(active) AS count FROM {$this->table()}
             WHERE delivery_date >= %s GROUP BY delivery_date ORDER BY delivery_date LIMIT %d",
            $from,
            $limit
        ), ARRAY_A) ?: [];

        return array_column(array_map(static fn($r) => [$r['date'], (int) $r['count']], $rows), 1, 0);
    }

    public function lock(): bool
    {
        return (string) $this->db->get_var($this->db->prepare('SELECT GET_LOCK(%s, 10)', self::LOCK)) === '1';
    }

    public function unlock(): void
    {
        $this->db->query($this->db->prepare('SELECT RELEASE_LOCK(%s)', self::LOCK));
    }
}
