<?php

use CbFrozenDelivery\Domain\PostcodeArea;
use PHPUnit\Framework\TestCase;

final class PostcodeAreaTest extends TestCase
{
    public function test_bare_four_digits_match_every_postcode_starting_with_them(): void
    {
        $area = PostcodeArea::parse('1011');

        $this->assertTrue($area->contains('1011 AB'));
        $this->assertTrue($area->contains('1011ab'));
        $this->assertFalse($area->contains('1012 AB'));
    }

    public function test_wildcard_prefix_matches_like_woocommerce_zones(): void
    {
        $area = PostcodeArea::parse('10*');

        $this->assertTrue($area->contains('1000 AA'));
        $this->assertTrue($area->contains('1099 ZZ'));
        $this->assertFalse($area->contains('1100 AA'));
    }

    public function test_numeric_range_is_inclusive_on_the_four_digits(): void
    {
        $area = PostcodeArea::parse('1000-1109');

        $this->assertTrue($area->contains('1000AA'));
        $this->assertTrue($area->contains('1109 ZZ'));
        $this->assertFalse($area->contains('1110 AA'));
        $this->assertFalse($area->contains('0999 AA'));
    }

    public function test_full_postcode_matches_only_itself(): void
    {
        $area = PostcodeArea::parse('1023 BD');

        $this->assertTrue($area->contains('1023bd'));
        $this->assertFalse($area->contains('1023 BE'));
    }

    public function test_list_accepts_lines_commas_and_semicolons(): void
    {
        $area = PostcodeArea::parse("1011\n1020-1025, 1500*;2000 AB");

        foreach (['1011 AA', '1023 BD', '1500 XX', '2000AB'] as $postcode) {
            $this->assertTrue($area->contains($postcode), $postcode);
        }
        $this->assertFalse($area->contains('2000 AC'));
    }

    public function test_invalid_entries_are_reported_and_ignored(): void
    {
        $area = PostcodeArea::parse("1011\nAmsterdam\n1200-1100\n12x*");

        $this->assertSame(['Amsterdam', '1200-1100', '12x*'], $area->invalid());
        $this->assertTrue($area->contains('1011 AA'));
    }

    public function test_empty_or_garbage_postcode_never_matches(): void
    {
        $area = PostcodeArea::parse('1*');

        $this->assertFalse($area->contains(''));
        $this->assertFalse($area->contains('ABCD'));
        $this->assertFalse($area->contains('B-1000'));
    }

    public function test_empty_area_contains_nothing(): void
    {
        $this->assertFalse(PostcodeArea::parse('')->contains('1011 AB'));
        $this->assertTrue(PostcodeArea::parse('  ')->isEmpty());
    }
}
