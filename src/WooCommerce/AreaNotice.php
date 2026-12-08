<?php

namespace CbFrozenDelivery\WooCommerce;

/**
 * Tells customers with frozen products why they cannot get them delivered,
 * with a one-click "remove frozen products" link.
 */
final class AreaNotice
{
    private const ACTION = 'cb-frozen-remove';

    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_action('woocommerce_cart_totals_after_shipping', [$this, 'row']);
        add_action('template_redirect', [$this, 'handleRemove']);
    }

    /** A table row for the cart totals and the checkout order review. */
    public function row(): void
    {
        if (!$this->frozen->isActive() || !$this->frozen->cartHasFrozen()) {
            return;
        }

        if ($this->frozen->customerInArea()) {
            return;
        }

        if (trim($this->frozen->postcode()) === '') {
            $message = esc_html__('❄️ Informe o seu código postal para ver se entregamos congelados no seu endereço.', 'cb-frozen-delivery');
            echo '<tr class="cbfd-row"><td colspan="2"><div class="cbfd-alert is-info">' . $message . '</div></td></tr>';
            return;
        }

        $url = wp_nonce_url(add_query_arg(self::ACTION, '1', is_checkout() ? wc_get_checkout_url() : wc_get_cart_url()), self::ACTION);
        printf(
            '<tr class="cbfd-row"><td colspan="2"><div class="cbfd-alert is-error" role="alert"><p>%s</p><a class="button cbfd-remove" href="%s">%s</a></div></td></tr>',
            wp_kses_post($this->frozen->text($this->frozen->settings->outsideNotice)),
            esc_url($url),
            esc_html__('Remover produtos congelados', 'cb-frozen-delivery')
        );
    }

    public function handleRemove(): void
    {
        if (!isset($_GET[self::ACTION]) || !WC()->cart) {
            return;
        }
        $back = remove_query_arg([self::ACTION, '_wpnonce']);
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash((string) ($_GET['_wpnonce'] ?? ''))), self::ACTION)) {
            wp_safe_redirect($back);
            exit;
        }

        $removed = 0;
        foreach ($this->frozen->frozenCartKeys() as $key) {
            $removed += WC()->cart->remove_cart_item($key) ? 1 : 0;
        }
        if ($removed > 0) {
            wc_add_notice(__('Os produtos congelados foram removidos do carrinho.', 'cb-frozen-delivery'));
        }
        wp_safe_redirect($back);
        exit;
    }
}
