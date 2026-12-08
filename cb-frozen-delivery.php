<?php
/**
 * Plugin Name: CB Frozen Delivery
 * Description: Local delivery of frozen products to selected postcodes, with bookable days and time slots, capacity per day and blocked dates. Settings: WooCommerce → Entrega congelados.
 * Version: 0.2.0
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * Text Domain: cb-frozen-delivery
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/autoload.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        // Only the classic checkout is supported.
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, false);
    }
});

add_action('plugins_loaded', static fn() => \CbFrozenDelivery\WordPress\Plugin::boot(), 20);
