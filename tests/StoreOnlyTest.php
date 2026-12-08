<?php

use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

final class StoreOnlyTest extends TestCase
{
    public function test_normal_products_are_never_store_only(): void
    {
        $this->assertFalse(Settings::fromArray(['mode' => 'live'])->isStoreOnly(false, false, false));
        $this->assertFalse(Settings::fromArray(['mode' => 'off'])->isStoreOnly(false, false, null));
    }

    public function test_frozen_products_are_store_only_while_delivery_is_off_for_the_visitor(): void
    {
        $this->assertTrue(Settings::fromArray(['mode' => 'off'])->isStoreOnly(true, true, true));
        $this->assertTrue(Settings::fromArray(['mode' => 'admins'])->isStoreOnly(true, false, true));
        $this->assertFalse(Settings::fromArray(['mode' => 'admins'])->isStoreOnly(true, true, null));
    }

    public function test_a_known_postcode_outside_the_area_makes_frozen_products_store_only(): void
    {
        $live = Settings::fromArray(['mode' => 'live']);

        $this->assertTrue($live->isStoreOnly(true, false, false));
        $this->assertFalse($live->isStoreOnly(true, false, true));
        $this->assertFalse($live->isStoreOnly(true, false, null), 'unknown postcode: customer may still be inside');
    }

    public function test_store_address_is_configurable_and_shown_in_the_store_only_notice(): void
    {
        $defaults = Settings::fromArray([]);
        $this->assertSame('', $defaults->storeAddress);
        $this->assertStringContainsString('{store_address}', $defaults->unavailableNotice);

        $custom = Settings::fromArray(['store_address' => ' Rua 1, Amsterdam ', 'unavailable_notice' => 'Só na loja: {store_address}']);
        $this->assertEquals($custom, Settings::fromArray($custom->toArray()));
        $this->assertSame('Só na loja: Rua 1, Amsterdam', Settings::fill($custom->unavailableNotice, ['store_address' => $custom->storeAddress]));
    }
}
