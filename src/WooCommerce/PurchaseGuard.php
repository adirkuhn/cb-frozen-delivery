<?php

namespace CbFrozenDelivery\WooCommerce;

use WC_Product;

/**
 * While frozen delivery is off for the visitor (mode Off, or Test for a
 * customer), frozen products cannot be bought: WooCommerce then refuses them
 * everywhere (product form, ?add-to-cart= links, AJAX, Store API) and drops
 * any already in a cart.
 */
final class PurchaseGuard
{
    private ?bool $shopManager = null;

    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_filter('woocommerce_is_purchasable', [$this, 'filter'], 30, 2);
        add_filter('woocommerce_variation_is_purchasable', [$this, 'filter'], 30, 2);
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validateAddToCart'], 30, 4);
        add_filter('woocommerce_loop_add_to_cart_link', [$this, 'loopButton'], 30, 2);
    }

    /** A customer whose known postcode is outside the area cannot add frozen products: shop only. */
    public function validateAddToCart(mixed $passed, mixed $productId, mixed $quantity = 1, mixed $variationId = 0): mixed
    {
        if (!$passed || !$this->frozen->isActive() || $this->frozen->knownArea() !== false || !$this->frozen->isFrozenProduct((int) $productId)) {
            return $passed;
        }
        wc_add_notice(wp_kses_post($this->frozen->text($this->frozen->settings->unavailableNotice)), 'error');

        return false;
    }

    /** Product grids: a link to the product page instead of the add-to-cart button. */
    public function loopButton(mixed $html, mixed $product): mixed
    {
        if (!$product instanceof WC_Product || !$this->frozen->isStoreOnly($product->get_id())) {
            return $html;
        }
        return sprintf(
            '<a href="%s" class="button cbfd-store-only">%s</a>',
            esc_url($product->get_permalink()),
            esc_html__('Só na loja física', 'cb-frozen-delivery')
        );
    }

    public function filter(mixed $purchasable, mixed $product): mixed
    {
        if (!$purchasable || !$product instanceof WC_Product) {
            return $purchasable;
        }
        $this->shopManager ??= current_user_can('manage_woocommerce');

        return $this->frozen->settings->allowsPurchase($this->frozen->isFrozenProduct($product->get_id()), $this->shopManager);
    }
}
