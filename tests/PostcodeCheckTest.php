<?php

use CbFrozenDelivery\Domain\PostcodeArea;
use CbFrozenDelivery\Domain\PostcodeCheck;
use PHPUnit\Framework\TestCase;

final class PostcodeCheckTest extends TestCase
{
    private static function check(string $input): ?PostcodeCheck
    {
        return PostcodeCheck::of($input, PostcodeArea::parse("1000-1109\n1180-1189"));
    }

    /** @dataProvider writtenPostcodes */
    public function test_a_full_dutch_postcode_is_normalised(string $input, string $expected): void
    {
        $this->assertSame($expected, self::check($input)?->postcode);
    }

    public static function writtenPostcodes(): array
    {
        return [
            'with space' => ['1011 AB', '1011 AB'],
            'lowercase without space' => ['1011ab', '1011 AB'],
            'extra spaces' => ['  1011   ab ', '1011 AB'],
        ];
    }

    /** @dataProvider invalidPostcodes */
    public function test_anything_but_a_full_dutch_postcode_is_rejected(string $input): void
    {
        $this->assertNull(self::check($input));
    }

    public static function invalidPostcodes(): array
    {
        return [
            'empty' => [''],
            'digits only' => ['1011'],
            'leading zero' => ['0123 AB'],
            'Belgian' => ['1000'],
            'letters SA, SD and SS are never issued' => ['1011 SS'],
            'too long' => ['1011 ABC'],
            'markup' => ['<b>1011 AB</b>'],
        ];
    }

    public function test_postcodes_inside_the_area_are_delivered_to(): void
    {
        $this->assertTrue(self::check('1011 AB')->inArea);
        $this->assertTrue(self::check('1185 xz')->inArea);
    }

    public function test_postcodes_outside_the_area_are_not(): void
    {
        $this->assertFalse(self::check('3511 AB')->inArea);
        $this->assertSame('3511 AB', self::check('3511ab')->postcode);
    }

    public function test_response_follows_the_openapi_contract(): void
    {
        $contract = (string) file_get_contents(__DIR__ . '/../openapi.yaml');
        preg_match('/PostcodeCheckResult:.*?required: \[([^\]]+)\].*?pattern: \'([^\']+)\'/s', $contract, $m);
        $response = self::check('3511ab')->toResponse('x');
        $this->assertSame(array_map('trim', explode(',', $m[1])), array_keys($response));
        $this->assertMatchesRegularExpression('/' . $m[2] . '/', $response['postcode']);
        $this->assertIsBool($response['in_area']);

        $this->assertSame(
            ['postcode' => '1011 AB', 'in_area' => true, 'area_name' => 'Amsterdam e região'],
            self::check('1011ab')->toResponse('Amsterdam e região')
        );
    }
}
