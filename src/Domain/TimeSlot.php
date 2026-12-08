<?php

namespace CbFrozenDelivery\Domain;

/**
 * A delivery time window, e.g. 09:00-10:00. The id is stored on orders.
 */
final class TimeSlot
{
    public readonly string $id;

    public function __construct(
        public readonly string $start,
        public readonly string $end,
    ) {
        $this->id = $start . '-' . $end;
    }

    /**
     * "09-11", "9:30 – 11:00" or ['start' => '09:00', 'end' => '11:00'].
     * Returns null unless both times are valid and the end is after the start.
     */
    public static function parse(mixed $value): ?self
    {
        if (is_array($value)) {
            $value = ($value['start'] ?? '') . '-' . ($value['end'] ?? '');
        }
        $text = str_replace(['–', '—', ' '], ['-', '-', ''], (string) $value);
        if (!preg_match('/^(\d{1,2})(?::(\d{2}))?-(\d{1,2})(?::(\d{2}))?$/', $text, $m)) {
            return null;
        }
        $start = self::minutes((int) $m[1], (int) ($m[2] ?? 0));
        $end = self::minutes((int) $m[3], (int) ($m[4] ?? 0));
        if ($start === null || $end === null || $end <= $start) {
            return null;
        }

        return new self(self::clock($start), self::clock($end));
    }

    public function startMinutes(): int
    {
        return (int) substr($this->start, 0, 2) * 60 + (int) substr($this->start, 3, 2);
    }

    public function endMinutes(): int
    {
        return (int) substr($this->end, 0, 2) * 60 + (int) substr($this->end, 3, 2);
    }

    public function label(): string
    {
        return $this->start . ' – ' . $this->end;
    }

    private static function minutes(int $hour, int $minute): ?int
    {
        // 24:00 is allowed as an end of day.
        if ($minute > 59 || $hour > 24 || ($hour === 24 && $minute > 0)) {
            return null;
        }
        return $hour * 60 + $minute;
    }

    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
