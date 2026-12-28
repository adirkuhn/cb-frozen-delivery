<?php

use CbFrozenDelivery\Domain\BookingCounts;
use CbFrozenDelivery\Domain\Schedule;
use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

/** Saturdays from 2 January 2027; the shop's calendar closes days on top of the plugin's own list. */
final class SharedClosedDaysTest extends TestCase
{
    private const NOW = '2027-01-01 10:00';

    private function settings(): Settings
    {
        return Settings::fromArray(['weekdays' => [6], 'blocked_dates' => "2027-01-09", 'cutoff_days' => 1, 'cutoff_time' => '23:59', 'weeks_ahead' => 3]);
    }

    private function dates(Schedule $schedule): array
    {
        return array_map(static fn($day) => $day->date, $schedule->days(new DateTimeImmutable(self::NOW), BookingCounts::none()));
    }

    public function test_without_a_shared_calendar_only_the_own_list_blocks(): void
    {
        self::assertSame(['2027-01-02', '2027-01-16'], $this->dates($this->settings()->schedule()));
    }

    public function test_shared_closed_days_come_on_top(): void
    {
        self::assertSame(['2027-01-02'], $this->dates($this->settings()->schedule(['2027-01-09', '2027-01-16'])));
    }

    public function test_a_closed_day_cannot_be_booked(): void
    {
        $schedule = $this->settings()->schedule(['2027-01-02']);
        $slot = $schedule->slots()[0]->id;
        self::assertSame(Schedule::INVALID_DATE, $schedule->validate('2027-01-02', $slot, new DateTimeImmutable(self::NOW), BookingCounts::none()));
    }

    public function test_shared_days_are_not_saved_as_own_blocked_dates(): void
    {
        $settings = $this->settings();
        $settings->schedule(['2027-01-16']);
        self::assertSame(['2027-01-09'], $settings->toArray()['blocked_dates']);
    }
}
