<?php

namespace CbFrozenDelivery\Email;

use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\WooCommerce\Checkout;
use CbFrozenDelivery\WooCommerce\OrderDetails;
use WC_Email;
use WC_Order;

/**
 * Customer email about a frozen delivery: day and time, address, items,
 * shipping cost, the presence rule and how to change the delivery.
 * Subject, heading and texts are editable in WooCommerce → Settings → Emails.
 */
abstract class DeliveryEmail extends WC_Email
{
    public function __construct(private readonly Settings $delivery)
    {
        $this->customer_email = true;
        $this->template_base = dirname(__DIR__, 2) . '/templates/';
        $this->template_html = 'emails/frozen-delivery.php';
        $this->template_plain = 'emails/plain/frozen-delivery.php';
        $this->placeholders = [
            '{order_number}' => '',
            '{delivery_date}' => '',
            '{delivery_time}' => '',
        ];
        parent::__construct();
    }

    abstract protected function defaultIntro(): string;

    public function trigger(WC_Order $order): bool
    {
        $this->setup_locale();
        $this->object = $order;
        $this->recipient = $order->get_billing_email();
        $this->placeholders['{order_number}'] = $order->get_order_number();
        $this->placeholders['{delivery_date}'] = OrderDetails::day($order);
        $this->placeholders['{delivery_time}'] = OrderDetails::slot($order);

        $sent = $this->send_notification();
        $this->restore_locale();

        return $sent;
    }

    public function init_form_fields(): void
    {
        parent::init_form_fields();
        $placeholders = esc_html__('Variáveis:', 'cb-frozen-delivery') . ' <code>{order_number} {delivery_date} {delivery_time} {store_email} {site_title}</code>';
        $extra = [
            'intro' => [
                'title' => __('Introdução', 'cb-frozen-delivery'),
                'type' => 'textarea',
                'description' => $placeholders . ' ' . esc_html__('Vazio = texto padrão, traduzido no idioma do pedido.', 'cb-frozen-delivery'),
                'placeholder' => $this->defaultIntro(),
                'default' => '',
                'css' => 'width:400px;height:70px',
            ],
            'warning' => [
                'title' => __('Aviso de presença', 'cb-frozen-delivery'),
                'type' => 'textarea',
                'default' => '',
                'placeholder' => $this->defaultWarning(),
                'css' => 'width:400px;height:70px',
            ],
            'contact_text' => [
                'title' => __('Alterar ou cancelar', 'cb-frozen-delivery'),
                'type' => 'textarea',
                'description' => $placeholders,
                'default' => '',
                'placeholder' => $this->defaultContact(),
                'css' => 'width:400px;height:60px',
            ],
        ];
        // Our texts go right after the heading, before WooCommerce's "additional content".
        $position = array_search('additional_content', array_keys($this->form_fields), true);
        $this->form_fields = $position === false
            ? $this->form_fields + $extra
            : array_slice($this->form_fields, 0, $position, true) + $extra + array_slice($this->form_fields, $position, null, true);
    }

    public function get_content_html()
    {
        return wc_get_template_html($this->template_html, $this->templateArgs(false), '', $this->template_base);
    }

    public function get_content_plain()
    {
        return wc_get_template_html($this->template_plain, $this->templateArgs(true), '', $this->template_base);
    }

    /** @return array<string,mixed> */
    private function templateArgs(bool $plain): array
    {
        /** @var WC_Order $order */
        $order = $this->object;
        $shipping = 0.0;
        foreach ($order->get_shipping_methods() as $line) {
            $shipping += (float) $line->get_total() + (float) $line->get_total_tax();
        }

        return [
            'order' => $order,
            'email' => $this,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text' => $plain,
            'intro' => $this->text('intro', $this->defaultIntro()),
            'method_label' => OrderDetails::methodTitle($order, $this->delivery->methodLabel),
            'delivery_date' => OrderDetails::day($order),
            'delivery_time' => OrderDetails::slot($order),
            'address' => $order->get_formatted_shipping_address() ?: $order->get_formatted_billing_address(),
            'phone' => $order->get_shipping_phone() ?: $order->get_billing_phone(),
            'shipping' => wc_price($shipping, ['currency' => $order->get_currency()]),
            'warning' => $this->text('warning', $this->defaultWarning()),
            'contact' => $this->text('contact_text', $this->defaultContact()),
            'additional_content' => $this->get_additional_content(),
        ];
    }

    private function text(string $field, string $default): string
    {
        $value = trim((string) $this->get_option($field, $default));

        return $this->format_string(strtr($value === '' ? $default : $value, ['{store_email}' => $this->storeContact()]));
    }

    private function storeContact(): string
    {
        return $this->delivery->storeContact !== '' ? $this->delivery->storeContact : (string) get_option('woocommerce_email_from_address', get_option('admin_email'));
    }

    private function defaultWarning(): string
    {
        return OrderDetails::presenceWarning();
    }

    private function defaultContact(): string
    {
        return __('Precisa alterar ou cancelar a entrega? Responda este e-mail ou escreva para {store_email}.', 'cb-frozen-delivery');
    }

    public static function hasDelivery(WC_Order $order): bool
    {
        return (string) $order->get_meta(Checkout::META_DATE) !== '';
    }
}
