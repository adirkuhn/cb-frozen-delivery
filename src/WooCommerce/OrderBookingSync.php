<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Infrastructure\BookingRepository;

/**
 * Frees a delivery place when its order is cancelled, failed, refunded,
 * trashed or deleted, and takes it again when the order comes back.
 */
final class OrderBookingSync
{
    private const FREEING_STATUSES = ['cancelled', 'failed', 'refunded', 'trash', 'checkout-draft'];

    public function __construct(private readonly BookingRepository $bookings)
    {
    }

    public function register(): void
    {
        add_action('woocommerce_order_status_changed', fn($orderId) => $this->sync((int) $orderId), 20);
        foreach (['woocommerce_trash_order', 'woocommerce_untrash_order', 'woocommerce_delete_order'] as $hook) {
            add_action($hook, fn($orderId) => $this->sync((int) $orderId), 20);
        }
        // Bulk actions on the classic orders list call these directly.
        foreach (['trashed_post', 'untrashed_post'] as $hook) {
            add_action($hook, function ($postId): void {
                if (get_post_type((int) $postId) === 'shop_order') {
                    $this->sync((int) $postId);
                }
            }, 20);
        }
        add_action('deleted_post', function ($postId, $post = null): void {
            if ($post instanceof \WP_Post && $post->post_type === 'shop_order') {
                $this->sync((int) $postId);
            }
        }, 20, 2);
    }

    public function sync(int $orderId): void
    {
        if ($orderId <= 0 || !$this->bookings->isInstalled()) {
            return;
        }
        $order = wc_get_order($orderId);
        $active = $order && !in_array($order->get_status(), self::FREEING_STATUSES, true);
        $this->bookings->setActive($orderId, $active);
    }
}
