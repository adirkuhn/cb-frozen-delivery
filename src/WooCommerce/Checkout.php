<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Domain\DeliveryDay;
use CbFrozenDelivery\Domain\Schedule;
use CbFrozenDelivery\Domain\ShippingPolicy;
use Exception;
use WC_Order;
use WP_Error;

/**
 * Classic checkout: day/slot picker and presence confirmation, server-side
 * validation, and booking the slot together with the order.
 */
final class Checkout
{
    public const META_DATE = '_cb_frozen_delivery_date';
    public const META_SLOT = '_cb_frozen_delivery_slot';
    public const META_PRESENCE = '_cb_frozen_delivery_presence_confirmed';
    private const SESSION = 'cb_frozen_delivery_choice';

    /**
     * Whether the order booked a frozen delivery. Kept here, not in the email
     * classes, so order hooks can ask before WooCommerce loads WC_Email.
     */
    public static function hasDelivery(WC_Order $order): bool
    {
        return (string) $order->get_meta(self::META_DATE) !== '';
    }

    /** @var array{date:string,slot:string}|null booking waiting for the saved order id */
    private ?array $pending = null;
    private bool $locked = false;

    public function __construct(
        private readonly FrozenDelivery $frozen,
        private readonly AreaNotice $notice,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_review_order_after_shipping', [$this, 'render']);
        // Before WooCommerce prints its notices (e.g. the minimum order amount).
        add_action('woocommerce_before_checkout_form_cart_notices', [$this, 'topNotice'], 5);
        add_action('woocommerce_checkout_update_order_review', [$this, 'remember']);
        add_action('woocommerce_after_checkout_validation', [$this, 'validate'], 10, 2);
        add_action('woocommerce_checkout_create_order', [$this, 'reserve'], 10, 2);
        add_action('woocommerce_checkout_order_created', [$this, 'book']);
        add_action('shutdown', [$this, 'release']);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
    }

    public function assets(): void
    {
        if (!$this->frozen->isActive() || !(is_checkout() || is_cart())) {
            return;
        }
        $base = plugins_url('assets/', dirname(__DIR__, 2) . '/cb-frozen-delivery.php');
        $version = (string) filemtime(dirname(__DIR__, 2) . '/assets/frontend.css');
        wp_enqueue_style('cb-frozen-delivery', $base . 'frontend.css', [], $version);
        if (is_checkout()) {
            wp_enqueue_script('cb-frozen-delivery', $base . 'checkout.js', [], $version, ['in_footer' => true, 'strategy' => 'defer']);
        }
    }

    public function topNotice(): void
    {
        $text = $this->frozen->settings->checkoutNotice;
        if ($text === '' || !$this->frozen->isActive() || !$this->frozen->cartHasFrozen()) {
            return;
        }
        echo '<div class="cbfd-alert is-info cbfd-checkout-notice" role="status">' . wp_kses_post($this->frozen->text($text)) . '</div>';
    }

    /** Stores the customer's picks whenever the order review is refreshed. */
    public function remember(string $postData): void
    {
        parse_str($postData, $fields);
        WC()->session?->set(self::SESSION, [
            'date' => sanitize_text_field((string) ($fields['cb_frozen_date'] ?? '')),
            'slot' => sanitize_text_field((string) ($fields['cb_frozen_slot'] ?? '')),
            'presence' => !empty($fields['cb_frozen_presence']),
        ]);
    }

    public function render(): void
    {
        if (!$this->frozen->isActive() || !$this->frozen->cartHasFrozen()) {
            return;
        }
        if (!$this->frozen->isFrozenMethodChosen()) {
            $this->notice->row();
            return;
        }

        $days = $this->frozen->days();
        $choice = (array) (WC()->session?->get(self::SESSION) ?? []);
        $selectedDate = (string) ($choice['date'] ?? '');
        $open = array_values(array_filter($days, static fn(DeliveryDay $d) => $d->isOpen()));
        if (!in_array($selectedDate, array_map(static fn($d) => $d->date, $open), true)) {
            $selectedDate = $open[0]->date ?? '';
        }
        $selectedSlot = (string) ($choice['slot'] ?? '');
        $settings = $this->frozen->settings;

        echo '<tr class="cbfd-row"><td colspan="2"><div class="cbfd" data-cbfd>';
        echo '<p class="cbfd-title">❄️ ' . esc_html($settings->methodLabel) . '</p>';
        if ($settings->checkoutIntro !== '') {
            echo '<p class="cbfd-intro">' . wp_kses_post($this->frozen->text($settings->checkoutIntro)) . '</p>';
        }

        if ($open === []) {
            echo '<p class="cbfd-empty">' . esc_html__('No momento não há datas de entrega disponíveis. Remova os produtos congelados ou tente novamente mais tarde.', 'cb-frozen-delivery') . '</p></div></td></tr>';
            return;
        }

        echo '<fieldset class="cbfd-days"><legend>' . esc_html__('Dia da entrega', 'cb-frozen-delivery') . '</legend><div class="cbfd-scroll">';
        foreach ($days as $day) {
            $time = strtotime($day->date . ' 12:00:00');
            $isOpen = $day->isOpen();
            $left = $isOpen
                ? ($day->remaining <= 3 ? sprintf(_n('%d vaga', '%d vagas', $day->remaining, 'cb-frozen-delivery'), $day->remaining) : '')
                : __('Esgotado', 'cb-frozen-delivery');
            printf(
                '<label class="cbfd-day%s"><input type="radio" name="cb_frozen_date" value="%s"%s%s><span class="cbfd-dow">%s</span><span class="cbfd-dom">%s</span><span class="cbfd-mon">%s</span><span class="cbfd-left">%s</span></label>',
                $isOpen ? '' : ' is-full',
                esc_attr($day->date),
                checked($day->date, $selectedDate, false),
                disabled(!$isOpen, true, false),
                esc_html(date_i18n('D', $time)),
                esc_html(date_i18n('j', $time)),
                esc_html(date_i18n('M', $time)),
                esc_html($left)
            );
        }
        echo '</div></fieldset>';

        echo '<fieldset class="cbfd-times"><legend>' . esc_html__('Horário', 'cb-frozen-delivery') . '</legend>';
        foreach ($open as $day) {
            $visible = $day->date === $selectedDate;
            $openSlots = $day->openSlots();
            $daySlot = count($openSlots) === 1 ? $openSlots[0]->slot->id : $selectedSlot;
            printf('<div class="cbfd-slots" data-date="%s"%s>', esc_attr($day->date), $visible ? '' : ' hidden');
            foreach ($day->slots as $slot) {
                $enabled = $visible && $slot->isOpen();
                printf(
                    '<label class="cbfd-slot%s"><input type="radio" name="cb_frozen_slot" value="%s" data-open="%d"%s%s><span>%s</span></label>',
                    $slot->isOpen() ? '' : ' is-full',
                    esc_attr($slot->slot->id),
                    $slot->isOpen() ? 1 : 0,
                    checked($visible && $slot->slot->id === $daySlot, true, false),
                    disabled(!$enabled, true, false),
                    esc_html($slot->slot->label())
                );
            }
            echo '</div>';
        }
        echo '</fieldset>';

        printf(
            '<label class="cbfd-presence"><input type="checkbox" name="cb_frozen_presence" value="1"%s><span>%s <abbr class="required" title="%s">*</abbr></span></label>',
            checked(!empty($choice['presence']), true, false),
            wp_kses_post($this->frozen->text($settings->presenceText)),
            esc_attr__('obrigatório', 'cb-frozen-delivery')
        );
        echo '</div></td></tr>';
    }

    public function validate(array $data, WP_Error $errors): void
    {
        if (!$this->frozen->isActive()) {
            return;
        }
        $hasFrozen = $this->frozen->cartHasFrozen();
        $usesFrozen = false;

        foreach ((array) ($data['shipping_method'] ?? []) as $rateId) {
            $method = explode(':', (string) $rateId)[0];
            if (!ShippingPolicy::allows($hasFrozen, $method)) {
                $errors->add('cb_frozen_method', $hasFrozen
                    ? wp_kses_post($this->frozen->text($this->frozen->settings->outsideNotice))
                    : __('Este método de entrega é só para produtos congelados.', 'cb-frozen-delivery'));
                return;
            }
            $usesFrozen = $usesFrozen || $method === ShippingPolicy::METHOD_ID;
        }

        if (!$usesFrozen) {
            return;
        }

        $error = $this->frozen->settings->schedule()->validate(
            $this->posted('cb_frozen_date'),
            $this->posted('cb_frozen_slot'),
            $this->frozen->now(),
            $this->frozen->counts($this->resumedOrderId())
        );
        if ($error !== null) {
            $errors->add('cb_frozen_slot', $this->message($error));
        }
        if (empty($_POST['cb_frozen_presence'])) {
            $errors->add('cb_frozen_presence', __('Confirme que haverá alguém no endereço para receber a entrega dos congelados.', 'cb-frozen-delivery'));
        }
    }

    /**
     * Re-checks capacity under a lock right before the order is saved, so two
     * customers cannot take the last place at the same time.
     *
     * @throws Exception shown to the customer as a checkout error
     */
    public function reserve(WC_Order $order, array $data): void
    {
        if (!self::usesFrozenDelivery($order)) {
            if ($order->get_id() && $order->get_meta(self::META_DATE) !== '') {
                // A resumed order that no longer has frozen delivery.
                $this->frozen->bookings->setActive($order->get_id(), false);
                $order->delete_meta_data(self::META_DATE);
                $order->delete_meta_data(self::META_SLOT);
                $order->delete_meta_data(self::META_PRESENCE);
            }
            return;
        }

        if (!$this->frozen->bookings->lock()) {
            throw new Exception(esc_html__('Muitos pedidos ao mesmo tempo. Tente novamente em alguns segundos.', 'cb-frozen-delivery'));
        }
        $this->locked = true;

        $date = $this->posted('cb_frozen_date');
        $slot = $this->posted('cb_frozen_slot');
        $error = $this->frozen->settings->schedule()->validate($date, $slot, $this->frozen->now(), $this->frozen->counts($order->get_id()));
        if ($error !== null) {
            $this->release();
            throw new Exception(esc_html($this->message($error)));
        }

        $order->update_meta_data(self::META_DATE, $date);
        $order->update_meta_data(self::META_SLOT, $slot);
        $order->update_meta_data(self::META_PRESENCE, gmdate('c'));
        $this->pending = ['date' => $date, 'slot' => $slot];
    }

    public function book(WC_Order $order): void
    {
        if ($this->pending !== null) {
            $this->frozen->bookings->book($order->get_id(), $this->pending['date'], $this->pending['slot']);
            $this->pending = null;
        }
        $this->release();
    }

    public function release(): void
    {
        if ($this->locked) {
            $this->frozen->bookings->unlock();
            $this->locked = false;
        }
    }

    public static function usesFrozenDelivery(WC_Order $order): bool
    {
        foreach ($order->get_shipping_methods() as $line) {
            if ($line->get_method_id() === ShippingPolicy::METHOD_ID) {
                return true;
            }
        }
        return false;
    }

    private function message(string $error): string
    {
        return match ($error) {
            Schedule::FULL => __('Este dia ou horário de entrega acabou de esgotar. Escolha outro, por favor.', 'cb-frozen-delivery'),
            Schedule::INVALID_SLOT => __('Escolha um horário para a entrega dos congelados.', 'cb-frozen-delivery'),
            default => __('Escolha um dia para a entrega dos congelados.', 'cb-frozen-delivery'),
        };
    }

    private function posted(string $field): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verified the checkout nonce.
        return sanitize_text_field(wp_unslash((string) ($_POST[$field] ?? '')));
    }

    private function resumedOrderId(): int
    {
        return (int) (WC()->session?->get('order_awaiting_payment') ?? 0);
    }
}
