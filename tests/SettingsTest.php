<?php

use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function test_defaults_start_switched_off_with_the_planned_values(): void
    {
        $settings = Settings::fromArray([]);

        $this->assertSame(Settings::MODE_OFF, $settings->mode);
        $this->assertSame(20.0, $settings->price);
        $this->assertSame([6], $settings->weekdays);
        $this->assertSame('09:00', $settings->start);
        $this->assertSame('22:00', $settings->end);
        $this->assertSame(['refrigerados', 'massa-congelada'], $settings->categories);
        $this->assertNotSame('', $settings->presenceText);
    }

    public function test_mode_decides_who_gets_frozen_delivery(): void
    {
        $this->assertFalse(Settings::fromArray(['mode' => 'off'])->isActiveFor(true));
        $this->assertTrue(Settings::fromArray(['mode' => 'admins'])->isActiveFor(true));
        $this->assertFalse(Settings::fromArray(['mode' => 'admins'])->isActiveFor(false));
        $this->assertTrue(Settings::fromArray(['mode' => 'live'])->isActiveFor(false));
        $this->assertSame(Settings::MODE_OFF, Settings::fromArray(['mode' => 'everyone'])->mode);
    }

    public function test_untrusted_input_is_normalised(): void
    {
        $settings = Settings::fromArray([
            'price' => '19,50',
            'free_from' => '-5',
            'weekdays' => ['6', '9', '0', '6', 'x', '7'],
            'start' => '9:00',
            'end' => '25:00',
            'slot_minutes' => '5',
            'day_capacity' => '-1',
            'slot_capacity' => 'abc',
            'blocked_dates' => "2026-12-19\n2026-02-30\nhello\n2026-12-26\n2026-12-19",
            'cutoff_days' => '40',
            'cutoff_time' => '18:30',
            'weeks_ahead' => '0',
            'categories' => "refrigerados, Massa Congelada\n\n",
        ]);

        $this->assertSame(19.5, $settings->price);
        $this->assertSame(0.0, $settings->freeFrom);
        $this->assertSame([6, 7], $settings->weekdays);
        $this->assertSame('09:00', $settings->start);
        $this->assertSame('22:00', $settings->end);
        $this->assertSame(15, $settings->slotMinutes);
        $this->assertSame(0, $settings->dayCapacity);
        $this->assertSame(0, $settings->slotCapacity);
        $this->assertSame(['2026-12-19', '2026-12-26'], $settings->blockedDates);
        $this->assertSame(14, $settings->cutoffDays);
        $this->assertSame('18:30', $settings->cutoffTime);
        $this->assertSame(1, $settings->weeksAhead);
        $this->assertSame(['refrigerados', 'massa-congelada'], $settings->categories);
    }

    public function test_end_before_start_falls_back_to_the_default_range(): void
    {
        $settings = Settings::fromArray(['start' => '18:00', 'end' => '10:00']);

        $this->assertSame(['09:00', '22:00'], [$settings->start, $settings->end]);
    }

    public function test_round_trip_keeps_every_value(): void
    {
        $settings = Settings::fromArray(['mode' => 'live', 'price' => 12, 'postcodes' => "1011\n1020-1025", 'weekdays' => [5, 6]]);

        $this->assertEquals($settings, Settings::fromArray($settings->toArray()));
    }

    public function test_shipping_is_free_from_the_threshold_when_one_is_set(): void
    {
        $settings = Settings::fromArray(['price' => 20, 'free_from' => 150]);

        $this->assertSame(20.0, $settings->shippingCost(149.99));
        $this->assertSame(0.0, $settings->shippingCost(150.0));
        $this->assertSame(20.0, Settings::fromArray(['price' => 20, 'free_from' => 0])->shippingCost(1000.0));
    }

    public function test_schedule_and_area_follow_the_settings(): void
    {
        $settings = Settings::fromArray(['postcodes' => '1011', 'slot_minutes' => 780]);

        $this->assertTrue($settings->area()->contains('1011 AB'));
        $this->assertSame(['09:00-22:00'], array_map(static fn($s) => $s->id, $settings->schedule()->slots()));
    }
}
