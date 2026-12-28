<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Domain\BookingCounts;
use CbFrozenDelivery\Domain\DeliveryDay;
use CbFrozenDelivery\Domain\Schedule;
use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Domain\ShippingPolicy;
use CbFrozenDelivery\Infrastructure\BookingRepository;
use CbFrozenDelivery\WordPress\SharedCalendar;
use DateTimeImmutable;

/**
 * Request-level view of frozen delivery: is it on for this visitor, which
 * products are frozen, is the cart's address inside the area, what can be booked.
 */
final class FrozenDelivery
{
    private ?bool $active = null;
    /** @var int[]|null */
    private ?array $termIds = null;
    /** @var array<int,bool> product id => frozen */
    private array $frozenById = [];
    private ?bool $shopManager = null;
    private bool $areaKnown = false;
    private ?bool $area = null;

    public function __construct(
        public readonly Settings $settings,
        public readonly BookingRepository $bookings,
    ) {
    }

    /** What can be booked, without the days the shop is closed. */
    public function schedule(): Schedule
    {
        return $this->settings->schedule(SharedCalendar::upcoming($this->settings->weeksAhead));
    }

    public function isActive(): bool
    {
        return $this->active ??= $this->settings->isActiveFor(current_user_can('manage_woocommerce'));
    }

    public function isFrozenProduct(int $productId): bool
    {
        if (isset($this->frozenById[$productId])) {
            return $this->frozenById[$productId];
        }
        // A variation is judged by its parent product's categories.
        $parentId = (int) wp_get_post_parent_id($productId);
        $id = $parentId > 0 && get_post_type($productId) === 'product_variation' ? $parentId : $productId;

        return $this->frozenById[$productId] = $this->frozenTermIds() !== [] && has_term($this->frozenTermIds(), 'product_cat', $id);
    }

    public function cartHasFrozen(): bool
    {
        if (!WC()->cart) {
            return false;
        }
        foreach (WC()->cart->get_cart() as $item) {
            if ($this->isFrozenProduct((int) $item['product_id'])) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] cart item keys of frozen products */
    public function frozenCartKeys(): array
    {
        $keys = [];
        foreach (WC()->cart ? WC()->cart->get_cart() : [] as $key => $item) {
            if ($this->isFrozenProduct((int) $item['product_id'])) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    public function postcode(): string
    {
        return WC()->customer ? (string) WC()->customer->get_shipping_postcode() : '';
    }

    public function inArea(string $country, string $postcode): bool
    {
        return strtoupper($country) === 'NL' && $this->settings->area()->contains($postcode);
    }

    public function customerInArea(): bool
    {
        return WC()->customer !== null
            && $this->inArea((string) WC()->customer->get_shipping_country(), $this->postcode());
    }

    /** The visitor's saved or entered postcode, '' when not known. */
    public function knownPostcode(): string
    {
        $customer = WC()->customer;
        if (!$customer) {
            return '';
        }
        return trim((string) ($customer->get_shipping_postcode() ?: $customer->get_billing_postcode()));
    }

    /** true/false for a known postcode inside/outside the area, null when unknown. */
    public function knownArea(): ?bool
    {
        if (!$this->areaKnown) {
            $this->areaKnown = true;
            $postcode = $this->knownPostcode();
            $customer = WC()->customer;
            $country = $customer ? (string) ($customer->get_shipping_country() ?: $customer->get_billing_country()) : '';
            $this->area = $postcode === '' ? null : $this->inArea($country, $postcode);
        }
        return $this->area;
    }

    public function isStoreOnly(int $productId): bool
    {
        $this->shopManager ??= current_user_can('manage_woocommerce');

        return $this->settings->isStoreOnly($this->isFrozenProduct($productId), $this->shopManager, $this->knownArea());
    }

    public function isFrozenMethodChosen(): bool
    {
        $chosen = WC()->session ? (array) WC()->session->get('chosen_shipping_methods', []) : [];
        foreach ($chosen as $rateId) {
            if (str_starts_with((string) $rateId, ShippingPolicy::METHOD_ID)) {
                return true;
            }
        }
        return false;
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', wp_timezone());
    }

    /** @return DeliveryDay[] */
    public function days(int $exceptOrderId = 0): array
    {
        return $this->schedule()->days($this->now(), $this->counts($exceptOrderId));
    }

    public function counts(int $exceptOrderId = 0): BookingCounts
    {
        $now = $this->now();
        $last = $now->modify('+' . ($this->settings->weeksAhead * 7 + 1) . ' days');

        return $this->bookings->counts($now->format('Y-m-d'), $last->format('Y-m-d'), $exceptOrderId);
    }

    /** Placeholder values for the configurable texts. */
    public function placeholders(): array
    {
        $names = [];
        foreach ($this->settings->weekdays as $day) {
            // 2024-01-01 was a Monday; ISO day N is that date + N-1.
            $names[] = wp_date('l', (new DateTimeImmutable('2024-01-0' . $day, wp_timezone()))->getTimestamp());
        }
        $last = array_pop($names);
        $days = $names === [] ? (string) $last : implode(', ', $names) . ' ' . __('e', 'cb-frozen-delivery') . ' ' . $last;

        return [
            'area' => $this->settings->areaName,
            'days' => $days,
            'hours' => $this->settings->hoursText(),
            'price' => html_entity_decode(wp_strip_all_tags(wc_price($this->settings->price)), ENT_QUOTES, 'UTF-8'),
            'store_address' => $this->settings->storeAddress,
        ];
    }

    public function text(string $template): string
    {
        return Settings::fill($template, $this->placeholders());
    }

    /** @return int[] */
    private function frozenTermIds(): array
    {
        if ($this->termIds !== null) {
            return $this->termIds;
        }
        $ids = [];
        foreach ($this->settings->categories as $slug) {
            $term = get_term_by('slug', $slug, 'product_cat');
            if ($term) {
                $ids[] = (int) $term->term_id;
                foreach ((array) get_term_children($term->term_id, 'product_cat') as $child) {
                    $ids[] = (int) $child;
                }
            }
        }
        return $this->termIds = array_values(array_unique($ids));
    }
}
