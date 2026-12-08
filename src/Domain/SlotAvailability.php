<?php

namespace CbFrozenDelivery\Domain;

final class SlotAvailability
{
    public function __construct(
        public readonly TimeSlot $slot,
        public readonly int $remaining,
        public readonly bool $started,
    ) {
    }

    public function isOpen(): bool
    {
        return !$this->started && $this->remaining > 0;
    }
}
