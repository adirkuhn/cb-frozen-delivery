<?php

namespace CbFrozenDelivery\WordPress;

use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Infrastructure\BookingRepository;

/**
 * WooCommerce → Frozen delivery → Deliveries: the driver's list for one day,
 * ordered by time slot, printable.
 */
final class DeliveriesPage
{
    public function __construct(
        private readonly Settings $settings,
        private readonly BookingRepository $bookings,
    ) {
    }

    public function render(): void
    {
        $today = wp_date('Y-m-d');
        $upcoming = $this->bookings->upcoming($today);
        $requested = sanitize_text_field(wp_unslash((string) ($_GET['date'] ?? '')));
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested) ? $requested : (array_key_first($upcoming) ?? $today);

        echo '<div class="cbfd-days-nav">';
        foreach ($upcoming as $day => $count) {
            printf(
                '<a class="cbfd-daylink%s" href="%s"><strong>%s</strong><span>%d / %d</span></a>',
                $day === $date ? ' is-current' : '',
                esc_url(add_query_arg(['page' => AdminMenu::SLUG, 'tab' => 'deliveries', 'date' => $day], admin_url('admin.php'))),
                esc_html(wp_date('D j M', strtotime($day . ' 12:00:00'))),
                $count,
                $this->settings->dayCapacity
            );
        }
        printf(
            '<form method="get" class="cbfd-datepick"><input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="deliveries"><input type="date" name="date" value="%s"><button class="button">%s</button></form>',
            esc_attr(AdminMenu::SLUG),
            esc_attr($date),
            esc_html__('Ver', 'cb-frozen-delivery')
        );
        echo '</div>';

        $rows = $this->bookings->forDate($date);
        $active = array_filter($rows, static fn($row) => $row['active'] === '1');

        printf(
            '<div class="cbfd-list-head"><h2>%s <span class="cbfd-count">%d / %d</span></h2><button type="button" class="button" onclick="window.print()"><span class="dashicons dashicons-printer"></span> %s</button></div>',
            esc_html(wp_date('l, j F Y', strtotime($date . ' 12:00:00'))),
            count($active),
            $this->settings->dayCapacity,
            esc_html__('Imprimir', 'cb-frozen-delivery')
        );

        $day = new \DateTimeImmutable($date, wp_timezone());
        if ($active !== [] && SharedCalendar::closedDays($day, $day) !== []) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('A loja está fechada neste dia, mas há entregas marcadas.', 'cb-frozen-delivery') . '</p></div>';
        }

        if ($rows === []) {
            echo '<p class="cbfd-empty-list">' . esc_html__('Nenhuma entrega neste dia.', 'cb-frozen-delivery') . '</p>';
            return;
        }

        echo '<table class="widefat striped cbfd-table"><thead><tr>';
        foreach ([__('Horário', 'cb-frozen-delivery'), __('Pedido', 'cb-frozen-delivery'), __('Cliente', 'cb-frozen-delivery'), __('Endereço', 'cb-frozen-delivery'), __('Telefone', 'cb-frozen-delivery'), __('Itens', 'cb-frozen-delivery'), __('Observação', 'cb-frozen-delivery')] as $heading) {
            echo '<th>' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $order = wc_get_order((int) $row['order_id']);
            if (!$order) {
                continue;
            }
            $address = implode(', ', array_filter([
                trim($order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2()),
                trim($order->get_shipping_postcode() . ' ' . $order->get_shipping_city()),
            ])) ?: implode(', ', array_filter([
                trim($order->get_billing_address_1() . ' ' . $order->get_billing_address_2()),
                trim($order->get_billing_postcode() . ' ' . $order->get_billing_city()),
            ]));
            $items = array_map(static fn($item) => $item->get_quantity() . '× ' . $item->get_name(), array_values($order->get_items()));

            printf(
                '<tr class="%s"><td><strong>%s</strong></td><td><a href="%s">#%s</a><br><mark class="order-status status-%s"><span>%s</span></mark></td><td>%s</td><td>%s</td><td><a href="tel:%s">%s</a></td><td class="cbfd-items">%s</td><td>%s</td></tr>',
                $row['active'] === '1' ? '' : 'cbfd-inactive',
                esc_html(str_replace('-', ' – ', $row['slot'])),
                esc_url($order->get_edit_order_url()),
                esc_html($order->get_order_number()),
                esc_attr($order->get_status()),
                esc_html(wc_get_order_status_name($order->get_status())),
                esc_html($order->get_formatted_shipping_full_name() ?: $order->get_formatted_billing_full_name()),
                esc_html($address),
                esc_attr(preg_replace('/[^0-9+]/', '', $order->get_billing_phone())),
                esc_html($order->get_billing_phone()),
                implode('<br>', array_map('esc_html', $items)),
                esc_html($order->get_customer_note())
            );
        }
        echo '</tbody></table>';
    }
}
