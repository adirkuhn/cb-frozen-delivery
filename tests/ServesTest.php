<?php

use CbFrozenDelivery\Domain\Settings;
use PHPUnit\Framework\TestCase;

final class ServesTest extends TestCase
{
    public function test_serves_dutch_postcodes_in_the_area_only(): void
    {
        $settings = Settings::fromArray(['postcodes' => '10*']);
        self::assertTrue($settings->serves('nl', '1012 PA'));
        self::assertFalse($settings->serves('NL', '3011 AA'));
        self::assertFalse($settings->serves('BE', '1012'));
    }
}
