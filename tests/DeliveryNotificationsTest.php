<?php

use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Email\DeliveryNotifications;
use CbFrozenDelivery\WooCommerce\Checkout;
use PHPUnit\Framework\TestCase;

if (!class_exists('WC_Order', false)) {
    class WC_Order
    {
        public function __construct(private array $meta = [])
        {
        }

        public function get_meta(string $key)
        {
            return $this->meta[$key] ?? '';
        }
    }
}

/**
 * Regression: the processing hook runs on the payment return request,
 * before WooCommerce has loaded WC_Email. Reaching the email classes
 * there was a fatal error that stopped WooCommerce's order emails.
 */
final class DeliveryNotificationsTest extends TestCase
{
    public function test_an_order_knows_whether_it_has_a_frozen_delivery(): void
    {
        $this->assertTrue(Checkout::hasDelivery(new WC_Order([Checkout::META_DATE => '2026-12-12'])));
        $this->assertFalse(Checkout::hasDelivery(new WC_Order()));
    }

    public function test_processing_an_order_without_delivery_does_not_need_wc_email(): void
    {
        (new DeliveryNotifications(Settings::fromArray([])))->onProcessing(1, new WC_Order());

        $this->assertFalse(class_exists('WC_Email', false));
    }
}
