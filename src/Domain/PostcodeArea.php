<?php

namespace CbFrozenDelivery\Domain;

/**
 * The Dutch postcodes frozen products are delivered to.
 *
 * Entries, separated by new lines, commas or semicolons:
 *   1011        every postcode starting with 1011
 *   10*         prefix wildcard, as in WooCommerce shipping zones
 *   1000-1109   inclusive range of the four digits
 *   1023 BD     one full postcode
 */
final class PostcodeArea
{
    /**
     * @param string[] $prefixes
     * @param array<array{int,int}> $ranges
     * @param string[] $invalid
     */
    private function __construct(
        private readonly array $prefixes,
        private readonly array $ranges,
        private readonly array $invalid,
    ) {
    }

    public static function parse(string $list): self
    {
        $prefixes = [];
        $ranges = [];
        $invalid = [];

        foreach (preg_split('/[\r\n,;]+/', $list) ?: [] as $raw) {
            $entry = trim($raw);
            if ($entry === '') {
                continue;
            }
            $token = self::normalise($entry);

            if (preg_match('/^(\d{4})-(\d{4})$/', $token, $m) && (int) $m[1] <= (int) $m[2]) {
                $ranges[] = [(int) $m[1], (int) $m[2]];
            } elseif (preg_match('/^(\d{1,4})\*?$/', $token, $m) || preg_match('/^(\d{4}[A-Z]{2})$/', $token, $m)) {
                $prefixes[] = $m[1];
            } else {
                $invalid[] = $entry;
            }
        }

        return new self(array_values(array_unique($prefixes)), $ranges, $invalid);
    }

    public function contains(string $postcode): bool
    {
        $code = self::normalise($postcode);
        if (!preg_match('/^\d{4}([A-Z]{2})?$/', $code)) {
            return false;
        }

        foreach ($this->prefixes as $prefix) {
            if (str_starts_with($code, $prefix)) {
                return true;
            }
        }

        $digits = (int) substr($code, 0, 4);
        foreach ($this->ranges as [$from, $to]) {
            if ($digits >= $from && $digits <= $to) {
                return true;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return $this->prefixes === [] && $this->ranges === [];
    }

    /** @return string[] entries that were not understood */
    public function invalid(): array
    {
        return $this->invalid;
    }

    private static function normalise(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value) ?? '');
    }
}
