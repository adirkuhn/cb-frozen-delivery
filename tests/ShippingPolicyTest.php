<?php

use CbFrozenDelivery\Domain\ShippingPolicy;
use PHPUnit\Framework\TestCase;

final class ShippingPolicyTest extends TestCase
{
    private const RATES = [
        'wbs:11:abc' => 'wbs',
        'flexible_shipping_single:117' => 'flexible_shipping_single',
        'local_pickup:1' => 'local_pickup',
        'pickup_location:0' => 'pickup_location',
    ];

    public function test_carts_without_frozen_products_keep_every_rate_and_get_no_frozen_delivery(): void
    {
        $decision = ShippingPolicy::decide(false, true, self::RATES);

        $this->assertSame(array_keys(self::RATES), $decision->keep);
        $this->assertFalse($decision->offerFrozen);
        $this->assertFalse($decision->outsideArea);
    }

    public function test_frozen_cart_inside_the_area_gets_frozen_delivery_and_pickup_only(): void
    {
        $decision = ShippingPolicy::decide(true, true, self::RATES);

        $this->assertSame(['local_pickup:1', 'pickup_location:0'], $decision->keep);
        $this->assertTrue($decision->offerFrozen);
        $this->assertFalse($decision->outsideArea);
    }

    public function test_frozen_cart_outside_the_area_gets_pickup_only_and_is_flagged(): void
    {
        $decision = ShippingPolicy::decide(true, false, self::RATES);

        $this->assertSame(['local_pickup:1', 'pickup_location:0'], $decision->keep);
        $this->assertFalse($decision->offerFrozen);
        $this->assertTrue($decision->outsideArea);
    }

    public function test_frozen_cart_may_only_use_frozen_delivery_or_pickup(): void
    {
        $this->assertTrue(ShippingPolicy::allows(true, ShippingPolicy::METHOD_ID));
        $this->assertTrue(ShippingPolicy::allows(true, 'local_pickup'));
        $this->assertFalse(ShippingPolicy::allows(true, 'wbs'));
        $this->assertTrue(ShippingPolicy::allows(false, 'wbs'));
        $this->assertFalse(ShippingPolicy::allows(false, ShippingPolicy::METHOD_ID));
    }
}
