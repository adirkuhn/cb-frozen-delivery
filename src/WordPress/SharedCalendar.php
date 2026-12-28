<?php

namespace CbFrozenDelivery\WordPress;

use DateTimeImmutable;

/**
 * Days the whole shop is closed, from the shared shop calendar (CB Order
 * Care). Without that plugin nobody answers the filter and the list is empty.
 */
final class SharedCalendar
{
    public const FILTER = 'cb_shop_calendar_closed_days';

    /** @return string[] Y-m-d */
    public static function closedDays(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = apply_filters(self::FILTER, [], $from, $to);
        return is_array($days) ? array_values(array_filter($days, 'is_string')) : [];
    }

    /** @return string[] closed days in the next $weeks weeks */
    public static function upcoming(int $weeks): array
    {
        $now = new DateTimeImmutable('now', wp_timezone());
        return self::closedDays($now, $now->modify('+' . ($weeks * 7) . ' days'));
    }

    public static function isInstalled(): bool
    {
        return has_filter(self::FILTER) !== false;
    }
}
