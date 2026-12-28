<?php

namespace CbFrozenDelivery\Domain;

/**
 * Every shop-configurable value of frozen delivery, normalised from untrusted input.
 *
 * Texts may contain the placeholders {area}, {days}, {hours} and {price}.
 */
final class Settings
{
    public const MODE_OFF = 'off';
    public const MODE_ADMINS = 'admins';
    public const MODE_LIVE = 'live';

    private const DEFAULT_START = '09:00';
    private const DEFAULT_END = '22:00';

    /**
     * @param string[] $categories product_cat slugs
     * @param int[] $weekdays ISO-8601
     * @param string[] $blockedDates Y-m-d
     * @param TimeSlot[] $slots
     */
    private function __construct(
        public readonly string $mode,
        public readonly float $price,
        public readonly float $freeFrom,
        public readonly array $categories,
        public readonly string $postcodes,
        public readonly array $weekdays,
        public readonly string $start,
        public readonly string $end,
        public readonly int $slotMinutes,
        public readonly int $dayCapacity,
        public readonly int $slotCapacity,
        public readonly array $blockedDates,
        public readonly int $cutoffDays,
        public readonly string $cutoffTime,
        public readonly int $weeksAhead,
        public readonly string $methodLabel,
        public readonly string $areaName,
        public readonly string $productNotice,
        public readonly string $outsideNotice,
        public readonly string $checkoutIntro,
        public readonly string $presenceText,
        public readonly int $reminderDaysBefore,
        public readonly string $reminderTime,
        public readonly string $storeContact,
        public readonly array $slots,
        public readonly string $checkoutNotice,
        public readonly string $unavailableNotice,
        public readonly string $storeAddress,
    ) {
    }

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'mode' => self::MODE_OFF,
            'price' => 20.0,
            'free_from' => 0.0,
            'categories' => ['refrigerados', 'massa-congelada'],
            'postcodes' => '',
            'weekdays' => [6],
            'start' => self::DEFAULT_START,
            'end' => self::DEFAULT_END,
            'slot_minutes' => 13 * 60,
            'day_capacity' => 10,
            'slot_capacity' => 0,
            'blocked_dates' => [],
            'cutoff_days' => 2,
            'cutoff_time' => '23:59',
            'weeks_ahead' => 4,
            'method_label' => 'Entrega de congelados',
            'area_name' => 'Amsterdam e região',
            'product_notice' => '❄️ Produto congelado: entregamos apenas em {area}. Dia de entrega: {days}, das {hours}. Frete: {price}.',
            'outside_notice' => '❄️ A entrega de produtos congelados é feita apenas em {area}. O seu código postal está fora da nossa área de entrega. Remova os produtos congelados do carrinho para finalizar a compra.',
            'checkout_intro' => 'Escolha o dia e o horário da entrega dos congelados.',
            'presence_text' => 'Entendo que alguém precisa estar presente no endereço para receber a entrega. Se não houver ninguém, a entrega não será possível e o valor do frete não será reembolsado.',
            'reminder_days_before' => 1,
            'reminder_time' => '10:00',
            'store_contact' => '',
            'unavailable_notice' => '❄️ No momento este produto congelado está disponível somente em nossa loja física: {store_address}.',
            'store_address' => '',
            'checkout_notice' => '❄️ Seu carrinho tem produtos congelados. Entregamos congelados apenas em {area}, {days}, nos horários {hours}. Frete: {price}. Alguém precisa estar presente para receber; se não houver ninguém, a entrega não será possível e o frete não será reembolsado.',
        ];
    }

    /** @param array<string,mixed> $input */
    public static function fromArray(array $input): self
    {
        $value = array_merge(self::defaults(), $input);
        $defaults = self::defaults();

        $start = self::clock($value['start']) ?? self::DEFAULT_START;
        $end = self::clock($value['end']) ?? self::DEFAULT_END;
        if ($end <= $start) {
            [$start, $end] = [self::DEFAULT_START, self::DEFAULT_END];
        }
        $slotMinutes = self::clamp($value['slot_minutes'], 15, 24 * 60);

        // Settings saved before ranges existed only have start, end and a slot length.
        $slots = array_key_exists('slots', $input) ? self::ranges($input['slots']) : [];
        if ($slots === []) {
            $slots = Schedule::rangeSlots($start, $end, $slotMinutes);
        }
        $start = $slots[0]->start;
        $end = $slots[count($slots) - 1]->end;

        return new self(
            mode: in_array($value['mode'], [self::MODE_OFF, self::MODE_ADMINS, self::MODE_LIVE], true) ? $value['mode'] : self::MODE_OFF,
            price: max(0.0, self::number($value['price'])),
            freeFrom: max(0.0, self::number($value['free_from'])),
            categories: self::slugs($value['categories']),
            postcodes: trim((string) $value['postcodes']),
            weekdays: self::weekdays($value['weekdays']),
            start: $start,
            end: $end,
            slotMinutes: $slotMinutes,
            dayCapacity: self::clamp($value['day_capacity'], 0, 999),
            slotCapacity: self::clamp($value['slot_capacity'], 0, 999),
            blockedDates: self::dates($value['blocked_dates']),
            cutoffDays: self::clamp($value['cutoff_days'], 0, 14),
            cutoffTime: self::clock($value['cutoff_time']) ?? $defaults['cutoff_time'],
            weeksAhead: self::clamp($value['weeks_ahead'], 1, 12),
            methodLabel: self::text($value['method_label'], $defaults['method_label']),
            areaName: self::text($value['area_name'], $defaults['area_name']),
            productNotice: self::text($value['product_notice'], ''),
            outsideNotice: self::text($value['outside_notice'], $defaults['outside_notice']),
            checkoutIntro: self::text($value['checkout_intro'], ''),
            presenceText: self::text($value['presence_text'], $defaults['presence_text']),
            reminderDaysBefore: self::clamp($value['reminder_days_before'], 0, 7),
            reminderTime: self::clock($value['reminder_time']) ?? $defaults['reminder_time'],
            storeContact: trim((string) $value['store_contact']),
            slots: $slots,
            checkoutNotice: self::text($value['checkout_notice'], ''),
            unavailableNotice: self::text($value['unavailable_notice'], ''),
            storeAddress: trim((string) $value['store_address']),
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'price' => $this->price,
            'free_from' => $this->freeFrom,
            'categories' => $this->categories,
            'postcodes' => $this->postcodes,
            'weekdays' => $this->weekdays,
            'start' => $this->start,
            'end' => $this->end,
            'slot_minutes' => $this->slotMinutes,
            'day_capacity' => $this->dayCapacity,
            'slot_capacity' => $this->slotCapacity,
            'blocked_dates' => $this->blockedDates,
            'cutoff_days' => $this->cutoffDays,
            'cutoff_time' => $this->cutoffTime,
            'weeks_ahead' => $this->weeksAhead,
            'method_label' => $this->methodLabel,
            'area_name' => $this->areaName,
            'product_notice' => $this->productNotice,
            'outside_notice' => $this->outsideNotice,
            'checkout_intro' => $this->checkoutIntro,
            'presence_text' => $this->presenceText,
            'reminder_days_before' => $this->reminderDaysBefore,
            'reminder_time' => $this->reminderTime,
            'store_contact' => $this->storeContact,
            'checkout_notice' => $this->checkoutNotice,
            'unavailable_notice' => $this->unavailableNotice,
            'store_address' => $this->storeAddress,
            'slots' => array_map(static fn(TimeSlot $slot) => $slot->id, $this->slots),
        ];
    }

    public function isActiveFor(bool $isShopManager): bool
    {
        return $this->mode === self::MODE_LIVE || ($this->mode === self::MODE_ADMINS && $isShopManager);
    }

    /** Frozen products can only be bought while frozen delivery is on for this visitor. */
    public function allowsPurchase(bool $isFrozen, bool $isShopManager): bool
    {
        return !$isFrozen || $this->isActiveFor($isShopManager);
    }

    /**
     * A frozen product is sold only in the shop while delivery is off for the
     * visitor, or when the visitor's known postcode is outside the area.
     *
     * @param bool|null $inArea null when the visitor's postcode is not known yet
     */
    public function isStoreOnly(bool $isFrozen, bool $isShopManager, ?bool $inArea): bool
    {
        if (!$isFrozen) {
            return false;
        }

        return !$this->isActiveFor($isShopManager) || $inArea === false;
    }

    /** Shipping price including VAT for a cart subtotal including VAT. */
    public function shippingCost(float $subtotal): float
    {
        return $this->freeFrom > 0 && $subtotal >= $this->freeFrom ? 0.0 : $this->price;
    }

    public function serves(string $country, string $postcode): bool
    {
        return strtoupper($country) === 'NL' && $this->area()->contains($postcode);
    }

    public function area(): PostcodeArea
    {
        return PostcodeArea::parse($this->postcodes);
    }

    /** @param string[] $closedDays Y-m-d, days the whole shop is closed, on top of the plugin's own blocked dates */
    public function schedule(array $closedDays = []): Schedule
    {
        return new Schedule(
            weekdays: $this->weekdays,
            start: $this->start,
            end: $this->end,
            slotMinutes: $this->slotMinutes,
            dayCapacity: $this->dayCapacity,
            slotCapacity: $this->slotCapacity,
            blockedDates: array_merge($this->blockedDates, $closedDays),
            cutoffDays: $this->cutoffDays,
            cutoffTime: $this->cutoffTime,
            weeksAhead: $this->weeksAhead,
            slots: $this->slots,
        );
    }

    /** "09:00–11:00, 13:00–15:00" for the {hours} placeholder. */
    public function hoursText(): string
    {
        return implode(', ', array_map(static fn(TimeSlot $slot) => $slot->start . '–' . $slot->end, $this->slots));
    }

    public function reminder(): Reminder
    {
        return new Reminder($this->reminderDaysBefore, $this->reminderTime);
    }

    /** @param array<string,string> $values placeholder name => text */
    public static function fill(string $text, array $values): string
    {
        $pairs = [];
        foreach ($values as $name => $replacement) {
            $pairs['{' . $name . '}'] = $replacement;
        }
        return strtr($text, $pairs);
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : (float) str_replace(',', '.', (string) $value);
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $min;
    }

    private static function clock(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m)) {
            return null;
        }
        $hour = (int) $m[1];
        $minute = (int) $m[2];
        return $hour < 24 && $minute < 60 ? sprintf('%02d:%02d', $hour, $minute) : null;
    }

    /** @return int[] */
    private static function weekdays(mixed $value): array
    {
        $days = [];
        foreach ((array) $value as $day) {
            if (is_numeric($day) && (int) $day >= 1 && (int) $day <= 7) {
                $days[] = (int) $day;
            }
        }
        $days = array_values(array_unique($days));
        sort($days);
        return $days;
    }

    /** @return string[] */
    private static function dates(mixed $value): array
    {
        $list = is_array($value) ? $value : (preg_split('/[\s,;]+/', (string) $value) ?: []);
        $dates = [];
        foreach ($list as $item) {
            $item = trim((string) $item);
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $item, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $dates[] = $item;
            }
        }
        $dates = array_values(array_unique($dates));
        sort($dates);
        return $dates;
    }

    /**
     * Valid ranges, sorted; a range overlapping an earlier one is dropped.
     *
     * @return TimeSlot[]
     */
    private static function ranges(mixed $value): array
    {
        $list = is_array($value) ? $value : (preg_split('/[\r\n,;]+/', (string) $value) ?: []);
        $slots = [];
        foreach ($list as $item) {
            $slot = TimeSlot::parse($item);
            if ($slot !== null) {
                $slots[] = $slot;
            }
        }
        usort($slots, static fn(TimeSlot $a, TimeSlot $b) => [$a->startMinutes(), $a->endMinutes()] <=> [$b->startMinutes(), $b->endMinutes()]);

        $kept = [];
        $lastEnd = -1;
        foreach ($slots as $slot) {
            if ($slot->startMinutes() >= $lastEnd && count($kept) < 24) {
                $kept[] = $slot;
                $lastEnd = $slot->endMinutes();
            }
        }
        return $kept;
    }

    /** @return string[] */
    private static function slugs(mixed $value): array
    {
        $list = is_array($value) ? $value : (preg_split('/[\r\n,;]+/', (string) $value) ?: []);
        $slugs = [];
        foreach ($list as $item) {
            $slug = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim((string) $item))), '-');
            if ($slug !== '') {
                $slugs[] = $slug;
            }
        }
        return array_values(array_unique($slugs));
    }

    private static function text(mixed $value, string $fallback): string
    {
        $text = trim((string) $value);
        return $text === '' ? $fallback : $text;
    }
}
