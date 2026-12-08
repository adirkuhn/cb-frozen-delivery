<?php

namespace CbFrozenDelivery\Domain;

/**
 * Which shipping options a cart gets.
 *
 * A cart with a frozen product can only be delivered by our own driver (inside
 * the area) or picked up in the shop; every carrier rate is removed.
 */
final class ShippingPolicy
{
    public const METHOD_ID = 'cb_frozen_delivery';
    private const PICKUP_METHODS = ['local_pickup', 'pickup_location'];

    private function __construct(
        /** @var string[] rate ids to keep */
        public readonly array $keep,
        public readonly bool $offerFrozen,
        public readonly bool $outsideArea,
    ) {
    }

    /** @param array<string,string> $rates rate id => method id */
    public static function decide(bool $hasFrozen, bool $inArea, array $rates): self
    {
        if (!$hasFrozen) {
            return new self(array_keys($rates), false, false);
        }

        $pickup = array_keys(array_filter($rates, static fn(string $method) => in_array($method, self::PICKUP_METHODS, true)));

        return new self($pickup, $inArea, !$inArea);
    }

    public static function allows(bool $hasFrozen, string $methodId): bool
    {
        if (!$hasFrozen) {
            return $methodId !== self::METHOD_ID;
        }

        return $methodId === self::METHOD_ID || in_array($methodId, self::PICKUP_METHODS, true);
    }
}
