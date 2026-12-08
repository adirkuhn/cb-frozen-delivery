<?php

namespace CbFrozenDelivery\Domain;

use DateTimeImmutable;

/**
 * When frozen deliveries happen and how many fit in each day and slot.
 *
 * A day is offered when it is a delivery weekday, is not blocked, lies within
 * the booking horizon and its cutoff (N days before, at a time) has not passed.
 */
final class Schedule
{
    public const INVALID_DATE = 'invalid_date';
    public const INVALID_SLOT = 'invalid_slot';
    public const FULL = 'full';

    /** @var TimeSlot[] */
    private readonly array $slots;

    /**
     * @param int[] $weekdays ISO-8601 (1 = Monday … 7 = Sunday)
     * @param string[] $blockedDates Y-m-d
     */
    public function __construct(
        private readonly array $weekdays,
        string $start,
        string $end,
        int $slotMinutes,
        private readonly int $dayCapacity,
        private readonly int $slotCapacity,
        private readonly array $blockedDates,
        private readonly int $cutoffDays,
        private readonly string $cutoffTime,
        private readonly int $weeksAhead,
        ?array $slots = null,
    ) {
        $this->slots = $slots ?? self::rangeSlots($start, $end, $slotMinutes);
    }

    /** @return TimeSlot[] */
    public function slots(): array
    {
        return $this->slots;
    }

    /** @return DeliveryDay[] */
    public function days(DateTimeImmutable $now, BookingCounts $counts): array
    {
        $days = [];
        $date = $now->setTime(0, 0);
        $last = $date->modify('+' . ($this->weeksAhead * 7) . ' days');

        for (; $date <= $last; $date = $date->modify('+1 day')) {
            if ($this->isOffered($date, $now)) {
                $days[] = $this->day($date, $now, $counts);
            }
        }

        return $days;
    }

    /** @return string|null null when the choice can be booked, otherwise an error constant */
    public function validate(string $date, string $slotId, DateTimeImmutable $now, BookingCounts $counts): ?string
    {
        $day = null;
        foreach ($this->days($now, $counts) as $candidate) {
            if ($candidate->date === $date) {
                $day = $candidate;
                break;
            }
        }
        if ($day === null) {
            return self::INVALID_DATE;
        }

        foreach ($day->slots as $slot) {
            if ($slot->slot->id === $slotId) {
                if ($slot->started) {
                    return self::INVALID_SLOT;
                }
                return $day->remaining > 0 && $slot->remaining > 0 ? null : self::FULL;
            }
        }

        return self::INVALID_SLOT;
    }

    private function isOffered(DateTimeImmutable $date, DateTimeImmutable $now): bool
    {
        if (!in_array((int) $date->format('N'), $this->weekdays, true)) {
            return false;
        }
        if (in_array($date->format('Y-m-d'), $this->blockedDates, true)) {
            return false;
        }

        [$hour, $minute] = array_map('intval', explode(':', $this->cutoffTime));
        $cutoff = $date->modify('-' . $this->cutoffDays . ' days')->setTime($hour, $minute, 59);

        return $now <= $cutoff;
    }

    private function day(DateTimeImmutable $date, DateTimeImmutable $now, BookingCounts $counts): DeliveryDay
    {
        $key = $date->format('Y-m-d');
        $remaining = max(0, $this->dayCapacity - $counts->day($key));

        $slots = [];
        foreach ($this->slots as $slot) {
            [$hour, $minute] = array_map('intval', explode(':', $slot->start));
            $slotRemaining = $this->slotCapacity > 0
                ? min($remaining, max(0, $this->slotCapacity - $counts->slot($key, $slot->id)))
                : $remaining;
            $slots[] = new SlotAvailability($slot, $slotRemaining, $date->setTime($hour, $minute) <= $now);
        }

        return new DeliveryDay($key, $remaining, $slots);
    }

    /**
     * Equal slots of $minutes between two times, the last one cut at $end.
     *
     * @return TimeSlot[]
     */
    public static function rangeSlots(string $start, string $end, int $minutes): array
    {
        $minutes = max(1, $minutes);
        $from = self::minutes($start);
        $to = self::minutes($end);
        $slots = [];

        for ($at = $from; $at < $to; $at += $minutes) {
            $slots[] = new TimeSlot(self::clock($at), self::clock(min($at + $minutes, $to)));
        }

        return $slots;
    }

    private static function minutes(string $clock): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $clock));
        return $hour * 60 + $minute;
    }

    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
