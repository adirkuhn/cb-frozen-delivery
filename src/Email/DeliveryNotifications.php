<?php

namespace CbFrozenDelivery\Email;

use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\WooCommerce\Checkout;
use DateTimeImmutable;
use WC_Order;

/**
 * When the delivery emails go out:
 * - "scheduled" once, when the order first becomes Processing (paid);
 * - the reminder through Action Scheduler at the configured moment, only if
 *   the order is still Processing/On hold and its date did not change;
 * - "scheduled" again on demand from the order's actions menu.
 */
final class DeliveryNotifications
{
    public const REMINDER_HOOK = 'cb_frozen_delivery_send_reminder';
    private const GROUP = 'cb-frozen-delivery';
    private const META_SCHEDULED_SENT = '_cb_frozen_delivery_scheduled_email_sent';
    private const META_REMINDER_SENT = '_cb_frozen_delivery_reminder_sent';
    private const RESEND_ACTION = 'cb_frozen_delivery_resend';

    public function __construct(private readonly Settings $settings)
    {
    }

    public function register(): void
    {
        add_filter('woocommerce_email_classes', [$this, 'emailClasses']);
        add_action('woocommerce_order_status_processing', [$this, 'onProcessing'], 20, 2);
        add_action(self::REMINDER_HOOK, [$this, 'sendReminder'], 10, 2);
        add_filter('woocommerce_order_actions', [$this, 'orderActions'], 10, 2);
        add_action('woocommerce_order_action_' . self::RESEND_ACTION, [$this, 'resend']);
    }

    public function emailClasses(array $emails): array
    {
        $emails['CbFrozenDelivery_Scheduled'] = new DeliveryScheduledEmail($this->settings);
        $emails['CbFrozenDelivery_Reminder'] = new DeliveryReminderEmail($this->settings);
        return $emails;
    }

    public function onProcessing(int $orderId, $order = null): void
    {
        $order = $order instanceof WC_Order ? $order : wc_get_order($orderId);
        if (!$order || !DeliveryEmail::hasDelivery($order)) {
            return;
        }
        if ($order->get_meta(self::META_SCHEDULED_SENT) === '') {
            $this->send('CbFrozenDelivery_Scheduled', $order, self::META_SCHEDULED_SENT);
        }
        $this->scheduleReminder($order);
    }

    public function sendReminder($orderId, $date = ''): void
    {
        $order = wc_get_order((int) $orderId);
        if (!$order || !in_array($order->get_status(), ['processing', 'on-hold'], true)) {
            return;
        }
        $booked = (string) $order->get_meta(Checkout::META_DATE);
        if ($booked === '' || ($date !== '' && $date !== $booked) || $order->get_meta(self::META_REMINDER_SENT) === $booked) {
            return;
        }
        $this->send('CbFrozenDelivery_Reminder', $order, self::META_REMINDER_SENT, $booked);
    }

    public function orderActions(array $actions, $order = null): array
    {
        if ($order instanceof WC_Order && DeliveryEmail::hasDelivery($order)) {
            $actions[self::RESEND_ACTION] = __('Reenviar e-mail da entrega de congelados', 'cb-frozen-delivery');
        }
        return $actions;
    }

    public function resend(WC_Order $order): void
    {
        $this->send('CbFrozenDelivery_Scheduled', $order, self::META_SCHEDULED_SENT);
    }

    private function scheduleReminder(WC_Order $order): void
    {
        if (!function_exists('as_schedule_single_action')) {
            return;
        }
        $date = (string) $order->get_meta(Checkout::META_DATE);
        $args = ['order_id' => $order->get_id(), 'date' => $date];
        $at = $this->settings->reminder()->sendAt($date, new DateTimeImmutable('now', wp_timezone()));
        if ($at === null || as_has_scheduled_action(self::REMINDER_HOOK, $args, self::GROUP)) {
            return;
        }
        as_schedule_single_action($at->getTimestamp(), self::REMINDER_HOOK, $args, self::GROUP);
    }

    private function send(string $emailKey, WC_Order $order, string $metaKey, string $metaValue = ''): void
    {
        $email = WC()->mailer()->get_emails()[$emailKey] ?? null;
        if (!$email instanceof DeliveryEmail || !$email->is_enabled()) {
            return;
        }
        if ($email->trigger($order)) {
            $order->update_meta_data($metaKey, $metaValue !== '' ? $metaValue : gmdate('c'));
            $order->add_order_note(sprintf(__('E-mail "%s" enviado ao cliente.', 'cb-frozen-delivery'), $email->get_title()));
            $order->save();
        }
    }
}
