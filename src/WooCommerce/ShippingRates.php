<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Domain\ShippingPolicy;
use WC_Shipping_Rate;
use WC_Tax;

/**
 * Replaces the shipping options of carts with frozen products: our own
 * frozen delivery inside the area, shop pickup everywhere, nothing else.
 */
final class ShippingRates
{
    private const PACKAGE_KEY = 'cb_frozen_delivery';

    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_filter('woocommerce_cart_shipping_packages', [$this, 'markPackages']);
        // Late, so rates added by other plugins or the theme are filtered too.
        add_filter('woocommerce_package_rates', [$this, 'filterRates'], 1000, 2);
    }

    /**
     * Puts our state in the package so WooCommerce's rate cache (keyed on the
     * package) is rebuilt when the settings or the visitor's access change.
     */
    public function markPackages(array $packages): array
    {
        if (!$this->frozen->isActive()) {
            return $packages;
        }
        $marker = md5((string) wp_json_encode($this->frozen->settings->toArray()));
        foreach ($packages as $index => $package) {
            $packages[$index][self::PACKAGE_KEY] = $marker;
        }
        return $packages;
    }

    /** @param WC_Shipping_Rate[] $rates */
    public function filterRates(array $rates, array $package): array
    {
        if (!$this->frozen->isActive() || !isset($package[self::PACKAGE_KEY])) {
            return $rates;
        }

        $hasFrozen = false;
        foreach ($package['contents'] ?? [] as $item) {
            if ($this->frozen->isFrozenProduct((int) $item['product_id'])) {
                $hasFrozen = true;
                break;
            }
        }

        $destination = $package['destination'] ?? [];
        $methods = array_map(static fn(WC_Shipping_Rate $rate) => $rate->get_method_id(), $rates);
        $decision = ShippingPolicy::decide(
            $hasFrozen,
            $this->frozen->inArea((string) ($destination['country'] ?? ''), (string) ($destination['postcode'] ?? '')),
            $methods
        );

        $filtered = array_intersect_key($rates, array_flip($decision->keep));
        if ($decision->offerFrozen) {
            $filtered = [ShippingPolicy::METHOD_ID => $this->rate($package)] + $filtered;
        }
        return $filtered;
    }

    private function rate(array $package): WC_Shipping_Rate
    {
        $subtotal = 0.0;
        foreach ($package['contents'] ?? [] as $item) {
            $subtotal += (float) ($item['line_total'] ?? 0) + (float) ($item['line_tax'] ?? 0);
        }
        $gross = $this->frozen->settings->shippingCost($subtotal);

        // The configured price is what the customer pays, VAT included.
        $taxes = $gross > 0 && wc_tax_enabled()
            ? WC_Tax::calc_tax($gross, WC_Tax::get_shipping_tax_rates(), true)
            : [];

        return new WC_Shipping_Rate(
            ShippingPolicy::METHOD_ID,
            $this->frozen->settings->methodLabel,
            $gross - array_sum($taxes),
            $taxes,
            ShippingPolicy::METHOD_ID
        );
    }
}
