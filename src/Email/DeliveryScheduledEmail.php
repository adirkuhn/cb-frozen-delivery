<?php

namespace CbFrozenDelivery\Email;

use CbFrozenDelivery\Domain\Settings;

/** Sent once when a frozen-delivery order is paid (status Processing). */
final class DeliveryScheduledEmail extends DeliveryEmail
{
    public function __construct(Settings $settings)
    {
        $this->id = 'cb_frozen_delivery_scheduled';
        $this->title = __('Entrega de congelados agendada', 'cb-frozen-delivery');
        $this->description = __('Enviado ao cliente quando um pedido com entrega de congelados passa para Processando: dia, horário, endereço, itens e regras da entrega.', 'cb-frozen-delivery');
        parent::__construct($settings);
    }

    public function get_default_subject()
    {
        return __('Sua entrega de congelados está agendada: {delivery_date}', 'cb-frozen-delivery');
    }

    public function get_default_heading()
    {
        return __('Entrega agendada', 'cb-frozen-delivery');
    }

    protected function defaultIntro(): string
    {
        return __('Obrigado pelo seu pedido #{order_number}! O pagamento foi confirmado e a entrega dos seus produtos está agendada.', 'cb-frozen-delivery');
    }
}
