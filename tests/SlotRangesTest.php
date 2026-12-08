<?php

use CbFrozenDelivery\Domain\BookingCounts;
use CbFrozenDelivery\Domain\Schedule;
use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Domain\TimeSlot;
use PHPUnit\Framework\TestCase;

final class SlotRangesTest extends TestCase
{
    private static function ids(array $slots): array
    {
        return array_map(static fn(TimeSlot $slot) => $slot->id, $slots);
    }

    public function test_a_range_is_parsed_from_hours_or_hours_and_minutes(): void
    {
        $this->assertSame('09:00-11:00', TimeSlot::parse('09-11')?->id);
        $this->assertSame('09:30-11:00', TimeSlot::parse(' 9:30 – 11 ')?->id);
        $this->assertSame('16:00-22:00', TimeSlot::parse(['start' => '16:00', 'end' => '22:00'])?->id);
        $this->assertNull(TimeSlot::parse('11-09'));
        $this->assertNull(TimeSlot::parse('10-10'));
        $this->assertNull(TimeSlot::parse('25-26'));
        $this->assertNull(TimeSlot::parse('manhã'));
    }

    public function test_settings_keep_the_configured_ranges_sorted(): void
    {
        $settings = Settings::fromArray(['slots' => "16-22\n09-11\n13-15"]);

        $this->assertSame(['09:00-11:00', '13:00-15:00', '16:00-22:00'], self::ids($settings->slots));
        $this->assertSame(['09:00-11:00', '13:00-15:00', '16:00-22:00'], self::ids($settings->schedule()->slots()));
        $this->assertSame(['09:00', '22:00'], [$settings->start, $settings->end]);
    }

    public function test_rows_from_the_admin_form_are_accepted_and_empty_rows_ignored(): void
    {
        $settings = Settings::fromArray(['slots' => [
            ['start' => '13:00', 'end' => '15:00'],
            ['start' => '', 'end' => ''],
            ['start' => '09:00', 'end' => '11:00'],
        ]]);

        $this->assertSame(['09:00-11:00', '13:00-15:00'], self::ids($settings->slots));
    }

    public function test_overlapping_and_invalid_ranges_are_dropped(): void
    {
        $settings = Settings::fromArray(['slots' => "09-12\n11-13\n12-14\nxx\n09-12"]);

        $this->assertSame(['09:00-12:00', '12:00-14:00'], self::ids($settings->slots));
    }

    public function test_old_settings_without_ranges_are_converted(): void
    {
        $this->assertSame(['09:00-22:00'], self::ids(Settings::fromArray(['start' => '09:00', 'end' => '22:00', 'slot_minutes' => 780])->slots));
        $this->assertSame(['09:00-12:00', '12:00-13:00'], self::ids(Settings::fromArray(['start' => '09:00', 'end' => '13:00', 'slot_minutes' => 180])->slots));
        $this->assertSame(['09:00-22:00'], self::ids(Settings::fromArray(['slots' => 'nothing valid'])->slots));
    }

    public function test_ranges_round_trip_as_plain_strings(): void
    {
        $settings = Settings::fromArray(['slots' => "09-11\n13-15"]);

        $this->assertSame(['09:00-11:00', '13:00-15:00'], $settings->toArray()['slots']);
        $this->assertEquals($settings, Settings::fromArray($settings->toArray()));
    }

    public function test_schedule_books_only_the_configured_ranges(): void
    {
        $schedule = Settings::fromArray(['slots' => "09-11\n13-15\n16-22", 'blocked_dates' => []])->schedule();
        $now = new DateTimeImmutable('2026-12-07 10:00', new DateTimeZone('Europe/Amsterdam'));

        $this->assertNull($schedule->validate('2026-12-12', '13:00-15:00', $now, BookingCounts::none()));
        $this->assertSame(Schedule::INVALID_SLOT, $schedule->validate('2026-12-12', '11:00-13:00', $now, BookingCounts::none()));
    }

    public function test_checkout_top_notice_has_a_default_and_can_be_switched_off(): void
    {
        $this->assertStringContainsString('{area}', Settings::fromArray([])->checkoutNotice);
        $this->assertSame('', Settings::fromArray(['checkout_notice' => '  '])->checkoutNotice);
        $this->assertSame('', Settings::fromArray(Settings::fromArray(['checkout_notice' => ''])->toArray())->checkoutNotice);
    }

    public function test_hours_text_lists_every_range(): void
    {
        $this->assertSame('09:00–11:00, 13:00–15:00', Settings::fromArray(['slots' => "09-11\n13-15"])->hoursText());
    }
}
