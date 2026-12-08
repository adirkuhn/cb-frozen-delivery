<?php

namespace CbFrozenDelivery\Email;

use CbFrozenDelivery\Domain\Settings;

/** Sent before the delivery day (default: the day before at 10:00). */
final class DeliveryReminderEmail extends DeliveryEmail
{
    public function __construct(Settings $settings)
    {
        $this->id = 'cb_frozen_delivery_reminder';
        $this->title = __('Lembrete da entrega de congelados', 'cb-frozen-delivery');
        $this->description = __('Lembrete enviado ao cliente antes do dia da entrega (dias e hora em WooCommerce → Entrega congelados → Configurações).', 'cb-frozen-delivery');
        parent::__construct($settings);
    }

    public function get_default_subject()
    {
        return __('Lembrete: sua entrega de congelados é {delivery_date}', 'cb-frozen-delivery');
    }

    public function get_default_heading()
    {
        return __('Sua entrega está chegando', 'cb-frozen-delivery');
    }

    protected function defaultIntro(): string
    {
        return __('Lembrete do seu pedido #{order_number}: vamos entregar os seus produtos em breve. Confira os detalhes abaixo.', 'cb-frozen-delivery');
    }
}
