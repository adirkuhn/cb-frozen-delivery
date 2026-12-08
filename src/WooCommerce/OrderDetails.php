<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Domain\Settings;
use WC_Order;

/**
 * Shows the booked delivery day and time on the order screen, the
 * customer's order page and in emails, with the presence reminder.
 */
final class OrderDetails
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function register(): void
    {
        add_action('woocommerce_admin_order_data_after_shipping_address', [$this, 'admin']);
        add_action('woocommerce_order_details_after_order_table', [$this, 'customer']);
        add_action('woocommerce_email_after_order_table', [$this, 'email'], 10, 4);
    }

    public static function when(WC_Order $order): string
    {
        $day = self::day($order);
        return $day === '' ? '' : trim($day . ', ' . self::slot($order), ', ');
    }

    /** Localised delivery date, e.g. "sábado, 12 dezembro 2026". */
    public static function day(WC_Order $order): string
    {
        $date = (string) $order->get_meta(Checkout::META_DATE);
        return $date === '' ? '' : date_i18n('l, j F Y', strtotime($date . ' 12:00:00'));
    }

    public static function slot(WC_Order $order): string
    {
        return str_replace('-', ' – ', (string) $order->get_meta(Checkout::META_SLOT));
    }

    /** The shipping line's title, saved in the customer's language at checkout. */
    public static function methodTitle(WC_Order $order, string $fallback): string
    {
        foreach ($order->get_shipping_methods() as $line) {
            if ($line->get_method_id() === \CbFrozenDelivery\Domain\ShippingPolicy::METHOD_ID && $line->get_method_title() !== '') {
                return $line->get_method_title();
            }
        }
        return $fallback;
    }

    /** Translatable presence rule for emails, which may be sent in the order's language. */
    public static function presenceWarning(): string
    {
        return __('Importante: alguém precisa estar presente no endereço para receber a entrega. Se não houver ninguém, a entrega não será possível e o valor do frete não será reembolsado.', 'cb-frozen-delivery');
    }

    public function admin(WC_Order $order): void
    {
        $when = self::when($order);
        if ($when === '') {
            return;
        }
        printf(
            '<p class="cbfd-admin-when"><strong>❄️ %s:</strong><br>%s<br><small>%s %s</small></p>',
            esc_html($this->settings->methodLabel),
            esc_html($when),
            esc_html__('Presença confirmada em', 'cb-frozen-delivery'),
            esc_html(wc_format_datetime(wc_string_to_datetime((string) $order->get_meta(Checkout::META_PRESENCE))))
        );
    }

    public function customer(WC_Order $order): void
    {
        $when = self::when($order);
        if ($when === '') {
            return;
        }
        printf(
            '<section class="cbfd-order"><h2>❄️ %s</h2><p><strong>%s</strong></p><p>%s</p></section>',
            esc_html($this->settings->methodLabel),
            esc_html($when),
            wp_kses_post($this->settings->presenceText)
        );
    }

    public function email(WC_Order $order, bool $sentToAdmin = false, bool $plainText = false, $email = null): void
    {
        if ($email instanceof \CbFrozenDelivery\Email\DeliveryEmail) {
            return; // That email shows the delivery in full already.
        }
        $when = self::when($order);
        if ($when === '') {
            return;
        }
        if ($plainText) {
            echo "\n❄️ " . esc_html(self::methodTitle($order, $this->settings->methodLabel)) . ': ' . esc_html($when) . "\n";
            echo esc_html(self::presenceWarning()) . "\n\n";
            return;
        }
        printf(
            '<div style="margin:0 0 24px;padding:12px 16px;border:1px solid #bde0f5;border-radius:6px;background:#f0f9ff"><p style="margin:0 0 6px"><strong>❄️ %s:</strong> %s</p><p style="margin:0;font-size:13px">%s</p></div>',
            esc_html(self::methodTitle($order, $this->settings->methodLabel)),
            esc_html($when),
            esc_html(self::presenceWarning())
        );
    }
}
