<?php

use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

final class PurchaseRuleTest extends TestCase
{
    public function test_normal_products_are_never_blocked(): void
    {
        foreach (['off', 'admins', 'live'] as $mode) {
            $this->assertTrue(Settings::fromArray(['mode' => $mode])->allowsPurchase(false, false), $mode);
        }
    }

    public function test_frozen_products_follow_the_mode(): void
    {
        $this->assertFalse(Settings::fromArray(['mode' => 'off'])->allowsPurchase(true, true));
        $this->assertFalse(Settings::fromArray(['mode' => 'off'])->allowsPurchase(true, false));
        $this->assertTrue(Settings::fromArray(['mode' => 'admins'])->allowsPurchase(true, true));
        $this->assertFalse(Settings::fromArray(['mode' => 'admins'])->allowsPurchase(true, false));
        $this->assertTrue(Settings::fromArray(['mode' => 'live'])->allowsPurchase(true, false));
    }

    public function test_unavailable_notice_has_a_default_and_round_trips(): void
    {
        $settings = Settings::fromArray([]);
        $this->assertNotSame('', $settings->unavailableNotice);
        $this->assertSame('Só na loja', Settings::fromArray(Settings::fromArray(['unavailable_notice' => 'Só na loja'])->toArray())->unavailableNotice);
    }
}
