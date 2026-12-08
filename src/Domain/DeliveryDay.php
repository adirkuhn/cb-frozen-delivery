<?php

namespace CbFrozenDelivery\Domain;

/**
 * A bookable delivery date with what is left of its capacity.
 */
final class DeliveryDay
{
    /** @param SlotAvailability[] $slots */
    public function __construct(
        public readonly string $date,
        public readonly int $remaining,
        public readonly array $slots,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->openSlots() !== [];
    }

    /** @return SlotAvailability[] */
    public function openSlots(): array
    {
        if ($this->remaining <= 0) {
            return [];
        }

        return array_values(array_filter($this->slots, static fn(SlotAvailability $slot) => $slot->isOpen()));
    }
}
