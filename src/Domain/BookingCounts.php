<?php

namespace CbFrozenDelivery\Domain;

/**
 * How many deliveries are already booked, per day and per time slot.
 */
final class BookingCounts
{
    /** @var array<string,int> */
    private array $days = [];
    /** @var array<string,int> */
    private array $slots = [];

    /** @param iterable<array{date:string,slot:string,count:int|string}> $rows */
    public function __construct(iterable $rows)
    {
        foreach ($rows as $row) {
            $count = (int) $row['count'];
            $this->days[$row['date']] = ($this->days[$row['date']] ?? 0) + $count;
            $key = $row['date'] . ' ' . $row['slot'];
            $this->slots[$key] = ($this->slots[$key] ?? 0) + $count;
        }
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function day(string $date): int
    {
        return $this->days[$date] ?? 0;
    }

    public function slot(string $date, string $slot): int
    {
        return $this->slots[$date . ' ' . $slot] ?? 0;
    }
}
