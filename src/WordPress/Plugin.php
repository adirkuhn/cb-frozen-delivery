<?php

namespace CbFrozenDelivery\WordPress;

use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Email\DeliveryNotifications;
use CbFrozenDelivery\Infrastructure\BookingRepository;
use CbFrozenDelivery\Infrastructure\SettingsStore;
use CbFrozenDelivery\WooCommerce\AreaNotice;
use CbFrozenDelivery\WooCommerce\Checkout;
use CbFrozenDelivery\WooCommerce\FrozenDelivery;
use CbFrozenDelivery\WooCommerce\OrderBookingSync;
use CbFrozenDelivery\WooCommerce\OrderDetails;
use CbFrozenDelivery\WooCommerce\PostcodeCheckEndpoint;
use CbFrozenDelivery\WooCommerce\PostcodeCheckPopup;
use CbFrozenDelivery\WooCommerce\ProductNotice;
use CbFrozenDelivery\WooCommerce\PurchaseGuard;
use CbFrozenDelivery\WooCommerce\ShippingRates;

final class Plugin
{
    public static function boot(): void
    {
        if (!function_exists('WC')) {
            return;
        }
        global $wpdb;
        $settings = SettingsStore::load();
        $bookings = new BookingRepository($wpdb);

        // Other plugins ask if we deliver to an address: (?bool $served, string $country, string $postcode).
        add_filter('cb_frozen_delivery_serves', static fn($served, $country = '', $postcode = '') => $settings->serves((string) $country, (string) $postcode), 10, 3);

        // Orders keep their booking and details even after the feature is switched off.
        (new OrderBookingSync($bookings))->register();
        (new OrderDetails($settings))->register();
        (new DeliveryNotifications($settings))->register();

        if (is_admin()) {
            add_action('admin_init', [$bookings, 'install']);
            (new AdminMenu(new DeliveriesPage($settings, $bookings), new SettingsPage($settings)))->register();
        }

        // Frozen products stay unbuyable while frozen delivery is off for the visitor.
        $frozen = new FrozenDelivery($settings, $bookings);
        if (!is_admin() || wp_doing_ajax()) {
            (new PurchaseGuard($frozen))->register();
            (new ProductNotice($frozen))->register();
        }

        if ($settings->mode === Settings::MODE_OFF || !$bookings->isInstalled()) {
            return;
        }

        $notice = new AreaNotice($frozen);
        (new ShippingRates($frozen))->register();
        $notice->register();
        (new Checkout($frozen, $notice))->register();
        (new PostcodeCheckEndpoint($frozen))->register();
        (new PostcodeCheckPopup($frozen))->register();
    }
}
