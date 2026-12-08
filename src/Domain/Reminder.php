<?php

namespace CbFrozenDelivery\Domain;

use DateTimeImmutable;

/**
 * When the "your delivery is tomorrow" email goes out: N days before the
 * delivery date at a fixed time, in the shop's time zone.
 */
final class Reminder
{
    public function __construct(
        private readonly int $daysBefore,
        private readonly string $time,
    ) {
    }

    /** @return DateTimeImmutable|null null when the moment is invalid or already passed */
    public function sendAt(string $deliveryDate, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $deliveryDate, $now->getTimezone());
        if ($date === false || $date->format('Y-m-d') !== $deliveryDate) {
            return null;
        }
        [$hour, $minute] = array_map('intval', explode(':', $this->time));
        $at = $date->modify('-' . $this->daysBefore . ' days')->setTime($hour, $minute);

        return $at > $now ? $at : null;
    }
}
