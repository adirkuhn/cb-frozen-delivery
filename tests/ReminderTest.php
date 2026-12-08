<?php

use CbFrozenDelivery\Domain\Reminder;
use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

final class ReminderTest extends TestCase
{
    private DateTimeZone $tz;

    protected function setUp(): void
    {
        $this->tz = new DateTimeZone('Europe/Amsterdam');
    }

    public function test_reminder_is_sent_the_configured_days_before_at_the_configured_time(): void
    {
        $reminder = new Reminder(1, '10:00');

        $at = $reminder->sendAt('2026-12-12', new DateTimeImmutable('2026-12-07 15:00', $this->tz));

        $this->assertSame('2026-12-11 10:00', $at?->format('Y-m-d H:i'));
        $this->assertSame('Europe/Amsterdam', $at?->getTimezone()->getName());
    }

    public function test_no_reminder_when_its_moment_has_already_passed(): void
    {
        $reminder = new Reminder(1, '10:00');

        $this->assertNull($reminder->sendAt('2026-12-12', new DateTimeImmutable('2026-12-11 10:00', $this->tz)));
        $this->assertNull($reminder->sendAt('2026-12-12', new DateTimeImmutable('2026-12-11 18:00', $this->tz)));
    }

    public function test_no_reminder_for_an_invalid_date(): void
    {
        $this->assertNull((new Reminder(1, '10:00'))->sendAt('soon', new DateTimeImmutable('2026-12-07', $this->tz)));
    }

    public function test_settings_default_to_friday_morning_for_saturday_and_are_normalised(): void
    {
        $defaults = Settings::fromArray([]);
        $this->assertSame([1, '10:00'], [$defaults->reminderDaysBefore, $defaults->reminderTime]);

        $custom = Settings::fromArray(['reminder_days_before' => '9', 'reminder_time' => 'x', 'store_contact' => '']);
        $this->assertSame([7, '10:00'], [$custom->reminderDaysBefore, $custom->reminderTime]);
        $this->assertSame('', $custom->storeContact);
        $this->assertSame('2026-12-05 10:00', $custom->reminder()->sendAt('2026-12-12', new DateTimeImmutable('2026-12-01', $this->tz))?->format('Y-m-d H:i'));
    }

    public function test_single_slot_over_the_whole_day_is_the_default(): void
    {
        $this->assertSame(['09:00-22:00'], array_map(static fn($s) => $s->id, Settings::fromArray([])->schedule()->slots()));
    }
}
