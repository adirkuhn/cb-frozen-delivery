<?php

namespace CbFrozenDelivery\Domain;

/**
 * A visitor's answer to "do you deliver frozen products to my postcode?".
 *
 * Only a full Dutch postcode is accepted (1234 AB), because it is saved as the
 * customer's shipping postcode. Contract: openapi.yaml, PostcodeCheckResult.
 */
final class PostcodeCheck
{
    private function __construct(
        public readonly string $postcode,
        public readonly bool $inArea,
    ) {
    }

    /** null when the input is not a full Dutch postcode. */
    public static function of(string $input, PostcodeArea $area): ?self
    {
        $code = strtoupper(preg_replace('/\s+/', '', $input) ?? '');
        // Digits never start with 0; the letter pairs SA, SD and SS are not issued.
        if (!preg_match('/^[1-9]\d{3}[A-Z]{2}$/', $code) || in_array(substr($code, 4), ['SA', 'SD', 'SS'], true)) {
            return null;
        }
        $postcode = substr($code, 0, 4) . ' ' . substr($code, 4);

        return new self($postcode, $area->contains($postcode));
    }

    /** @return array{postcode:string,in_area:bool,area_name:string} */
    public function toResponse(string $areaName): array
    {
        return ['postcode' => $this->postcode, 'in_area' => $this->inArea, 'area_name' => $areaName];
    }
}
