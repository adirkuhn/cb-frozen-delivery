<?php

namespace CbFrozenDelivery\WooCommerce;

/**
 * On frozen product pages: where, when and for how much they are delivered.
 */
final class ProductNotice
{
    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_action('woocommerce_single_product_summary', [$this, 'render'], 25);
        add_action('woocommerce_before_single_product', [$this, 'hideAddToCart']);
        add_action('wp_enqueue_scripts', function (): void {
            if (is_product()) {
                $file = dirname(__DIR__, 2) . '/assets/frontend.css';
                wp_enqueue_style('cb-frozen-delivery', plugins_url('assets/frontend.css', dirname(__DIR__, 2) . '/cb-frozen-delivery.php'), [], (string) filemtime($file));
            }
        });
    }

    /** Store-only products keep their page, price and stock, without the add-to-cart form. */
    public function hideAddToCart(): void
    {
        global $product;
        if (is_object($product) && $this->frozen->isStoreOnly((int) $product->get_id())) {
            remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
        }
    }

    public function render(): void
    {
        global $product;
        if (!$product || !$this->frozen->isFrozenProduct((int) $product->get_id())) {
            return;
        }
        // Store-only (delivery off, or the customer's postcode is outside the area), else the delivery details.
        $settings = $this->frozen->settings;
        $text = $this->frozen->isStoreOnly((int) $product->get_id()) ? $settings->unavailableNotice : $settings->productNotice;
        if ($text === '') {
            return;
        }
        printf('<div class="cbfd-product-notice">%s</div>', wp_kses_post($this->frozen->text($text)));
    }
}
