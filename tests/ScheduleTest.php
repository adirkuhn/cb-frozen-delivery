<?php

use CbFrozenDelivery\Domain\BookingCounts;
use CbFrozenDelivery\Domain\DeliveryDay;
use CbFrozenDelivery\Domain\Schedule;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase
{
    private function schedule(array $overrides = []): Schedule
    {
        $args = array_merge([
            'weekdays' => [6],
            'start' => '09:00',
            'end' => '22:00',
            'slotMinutes' => 60,
            'dayCapacity' => 10,
            'slotCapacity' => 0,
            'blockedDates' => ['2026-12-19'],
            'cutoffDays' => 2,
            'cutoffTime' => '23:59',
            'weeksAhead' => 4,
        ], $overrides);

        return new Schedule(...$args);
    }

    private function moment(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('Europe/Amsterdam'));
    }

    /** @param DeliveryDay[] $days */
    private function dates(array $days): array
    {
        return array_map(static fn(DeliveryDay $day) => $day->date, $days);
    }

    public function test_slots_split_the_time_range_and_the_last_one_ends_at_closing(): void
    {
        $slots = $this->schedule(['start' => '09:00', 'end' => '22:00', 'slotMinutes' => 180])->slots();

        $this->assertSame(
            ['09:00-12:00', '12:00-15:00', '15:00-18:00', '18:00-21:00', '21:00-22:00'],
            array_map(static fn($slot) => $slot->id, $slots)
        );
    }

    public function test_one_slot_can_cover_the_whole_range(): void
    {
        $slots = $this->schedule(['slotMinutes' => 13 * 60])->slots();

        $this->assertSame(['09:00-22:00'], array_map(static fn($slot) => $slot->id, $slots));
    }

    public function test_days_are_delivery_weekdays_within_the_horizon_without_blocked_dates(): void
    {
        $days = $this->schedule()->days($this->moment('2026-12-07 10:00'), BookingCounts::none());

        $this->assertSame(['2026-12-12', '2026-12-26', '2027-01-02'], $this->dates($days));
    }

    public function test_a_day_closes_at_the_cutoff_before_it(): void
    {
        $schedule = $this->schedule();

        $this->assertSame('2026-12-12', $this->dates($schedule->days($this->moment('2026-12-10 23:59'), BookingCounts::none()))[0]);
        $this->assertSame('2026-12-26', $this->dates($schedule->days($this->moment('2026-12-11 00:00'), BookingCounts::none()))[0]);
    }

    public function test_same_day_delivery_offers_only_slots_that_have_not_started(): void
    {
        $schedule = $this->schedule(['weekdays' => [1, 2, 3, 4, 5, 6, 7], 'cutoffDays' => 0, 'cutoffTime' => '23:59', 'blockedDates' => []]);

        $today = $schedule->days($this->moment('2026-12-07 20:30'), BookingCounts::none())[0];

        $this->assertSame('2026-12-07', $today->date);
        $this->assertSame(['21:00-22:00'], array_map(static fn($s) => $s->slot->id, $today->openSlots()));
    }

    public function test_full_days_are_listed_but_not_open(): void
    {
        $counts = new BookingCounts([['date' => '2026-12-12', 'slot' => '10:00-11:00', 'count' => 10]]);

        $day = $this->schedule()->days($this->moment('2026-12-07 10:00'), $counts)[0];

        $this->assertSame(0, $day->remaining);
        $this->assertFalse($day->isOpen());
        $this->assertSame([], $day->openSlots());
    }

    public function test_slot_capacity_limits_each_slot_and_day_capacity_limits_the_total(): void
    {
        $counts = new BookingCounts([
            ['date' => '2026-12-12', 'slot' => '09:00-10:00', 'count' => 2],
            ['date' => '2026-12-12', 'slot' => '10:00-11:00', 'count' => 1],
        ]);

        $day = $this->schedule(['slotCapacity' => 2, 'dayCapacity' => 4])->days($this->moment('2026-12-07 10:00'), $counts)[0];

        $this->assertSame(1, $day->remaining);
        $this->assertSame(0, $day->slots[0]->remaining);
        $this->assertSame(1, $day->slots[1]->remaining);
        $this->assertNotContains('09:00-10:00', array_map(static fn($s) => $s->slot->id, $day->openSlots()));
    }

    public function test_choice_is_valid_only_for_an_open_slot_of_an_open_day(): void
    {
        $schedule = $this->schedule();
        $now = $this->moment('2026-12-07 10:00');
        $none = BookingCounts::none();

        $this->assertNull($schedule->validate('2026-12-12', '09:00-10:00', $now, $none));
        $this->assertSame(Schedule::INVALID_DATE, $schedule->validate('2026-12-19', '09:00-10:00', $now, $none));
        $this->assertSame(Schedule::INVALID_DATE, $schedule->validate('2026-12-13', '09:00-10:00', $now, $none));
        $this->assertSame(Schedule::INVALID_DATE, $schedule->validate('not-a-date', '09:00-10:00', $now, $none));
        $this->assertSame(Schedule::INVALID_SLOT, $schedule->validate('2026-12-12', '08:00-09:00', $now, $none));

        $full = new BookingCounts([['date' => '2026-12-12', 'slot' => '09:00-10:00', 'count' => 10]]);
        $this->assertSame(Schedule::FULL, $schedule->validate('2026-12-12', '11:00-12:00', $now, $full));
    }

    public function test_counts_are_summed_per_day_and_per_slot(): void
    {
        $counts = new BookingCounts([
            ['date' => '2026-12-12', 'slot' => '09:00-10:00', 'count' => 2],
            ['date' => '2026-12-12', 'slot' => '10:00-11:00', 'count' => '3'],
        ]);

        $this->assertSame(5, $counts->day('2026-12-12'));
        $this->assertSame(3, $counts->slot('2026-12-12', '10:00-11:00'));
        $this->assertSame(0, $counts->day('2026-12-26'));
    }
}
