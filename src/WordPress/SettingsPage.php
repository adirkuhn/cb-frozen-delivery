<?php

namespace CbFrozenDelivery\WordPress;

use CbFrozenDelivery\Domain\BookingCounts;
use CbFrozenDelivery\Domain\Settings;
use CbFrozenDelivery\Infrastructure\SettingsStore;
use DateTimeImmutable;

/**
 * WooCommerce → Frozen delivery → Settings.
 */
final class SettingsPage
{
    private const NONCE = 'cb_frozen_delivery_settings';
    private const TEXT_FIELDS = ['method_label', 'area_name', 'product_notice', 'outside_notice', 'checkout_intro', 'presence_text', 'checkout_notice', 'unavailable_notice'];

    public function __construct(private Settings $settings)
    {
    }

    public function handleSave(): void
    {
        if (!isset($_POST['cbfd_save']) || !current_user_can('manage_woocommerce')) {
            return;
        }
        check_admin_referer(self::NONCE);

        $input = wp_unslash((array) ($_POST['cbfd'] ?? []));
        foreach (self::TEXT_FIELDS as $field) {
            $input[$field] = wp_kses_post((string) ($input[$field] ?? ''));
        }
        foreach (['postcodes', 'blocked_dates'] as $field) {
            $input[$field] = sanitize_textarea_field((string) ($input[$field] ?? ''));
        }
        $input['weekdays'] = array_map('intval', (array) ($input['weekdays'] ?? []));
        $input['categories'] = array_map('sanitize_title', (array) ($input['categories'] ?? []));
        $input['slots'] = array_values(array_map(
            static fn($row) => ['start' => sanitize_text_field((string) ($row['start'] ?? '')), 'end' => sanitize_text_field((string) ($row['end'] ?? ''))],
            array_filter((array) ($input['slots'] ?? []), 'is_array')
        ));
        foreach (['mode', 'price', 'free_from', 'day_capacity', 'slot_capacity', 'cutoff_days', 'cutoff_time', 'weeks_ahead', 'reminder_days_before', 'reminder_time', 'store_contact', 'store_address'] as $field) {
            $input[$field] = sanitize_text_field((string) ($input[$field] ?? ''));
        }

        $this->settings = Settings::fromArray($input);
        SettingsStore::save($this->settings);

        wp_safe_redirect(add_query_arg(['page' => AdminMenu::SLUG, 'tab' => 'settings', 'saved' => 1], admin_url('admin.php')));
        exit;
    }

    public function render(): void
    {
        $s = $this->settings;
        $invalid = $s->area()->invalid();

        if (isset($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Configurações salvas.', 'cb-frozen-delivery') . '</p></div>';
        }
        if ($s->mode !== Settings::MODE_OFF && $s->area()->isEmpty()) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Nenhum código postal configurado: a entrega de congelados não será oferecida a ninguém.', 'cb-frozen-delivery') . '</p></div>';
        }

        echo '<form method="post" class="cbfd-form">';
        wp_nonce_field(self::NONCE);

        $this->card(__('Status', 'cb-frozen-delivery'), function () use ($s): void {
            $modes = [
                Settings::MODE_OFF => [__('Desligado', 'cb-frozen-delivery'), __('Congelados continuam bloqueados como hoje.', 'cb-frozen-delivery')],
                Settings::MODE_ADMINS => [__('Teste (só administradores)', 'cb-frozen-delivery'), __('Somente gestores da loja veem a entrega de congelados.', 'cb-frozen-delivery')],
                Settings::MODE_LIVE => [__('Ativo para clientes', 'cb-frozen-delivery'), __('Todos os clientes podem comprar congelados.', 'cb-frozen-delivery')],
            ];
            echo '<div class="cbfd-segment">';
            foreach ($modes as $value => [$label, $help]) {
                printf(
                    '<label class="cbfd-mode cbfd-mode-%1$s"><input type="radio" name="cbfd[mode]" value="%1$s"%2$s><strong>%3$s</strong><small>%4$s</small></label>',
                    esc_attr($value),
                    checked($s->mode, $value, false),
                    esc_html($label),
                    esc_html($help)
                );
            }
            echo '</div>';
        });

        $this->card(__('Preço', 'cb-frozen-delivery'), function () use ($s): void {
            $this->number('price', __('Valor do frete (com IVA)', 'cb-frozen-delivery'), $s->price, '0.01', '€');
            $this->number('free_from', __('Frete grátis a partir de (0 = nunca)', 'cb-frozen-delivery'), $s->freeFrom, '0.01', '€');
        });

        $this->card(__('Área de entrega', 'cb-frozen-delivery'), function () use ($s, $invalid): void {
            $this->textInput('area_name', __('Nome da área (aparece nos textos como {area})', 'cb-frozen-delivery'), $s->areaName);
            printf(
                '<label class="cbfd-field cbfd-wide"><span>%s</span><textarea name="cbfd[postcodes]" rows="6" class="code" placeholder="1011&#10;1020-1109&#10;1500*&#10;1023 BD">%s</textarea><small>%s</small></label>',
                esc_html__('Códigos postais atendidos', 'cb-frozen-delivery'),
                esc_textarea($s->postcodes),
                esc_html__('Um por linha (ou separados por vírgula). 1011 = todos que começam com 1011 · 1000-1109 = faixa · 15* = prefixo · 1023 BD = endereço exato.', 'cb-frozen-delivery')
            );
            if ($invalid !== []) {
                echo '<p class="cbfd-error">' . esc_html__('Não reconhecidos (ignorados):', 'cb-frozen-delivery') . ' <code>' . implode('</code> <code>', array_map('esc_html', $invalid)) . '</code></p>';
            }
            $this->categories($s->categories);
        });

        $this->card(__('Dias e horários', 'cb-frozen-delivery'), function () use ($s): void {
            echo '<div class="cbfd-field cbfd-wide"><span>' . esc_html__('Dias de entrega', 'cb-frozen-delivery') . '</span><div class="cbfd-weekdays">';
            for ($day = 1; $day <= 7; $day++) {
                printf(
                    '<label><input type="checkbox" name="cbfd[weekdays][]" value="%d"%s><span>%s</span></label>',
                    $day,
                    checked(in_array($day, $s->weekdays, true), true, false),
                    esc_html(wp_date('D', (new DateTimeImmutable('2024-01-0' . $day, wp_timezone()))->getTimestamp()))
                );
            }
            echo '</div></div>';
            $this->ranges($s->slots);
        });

        $this->card(__('Capacidade e prazos', 'cb-frozen-delivery'), function () use ($s): void {
            $this->number('day_capacity', __('Máximo de entregas por dia', 'cb-frozen-delivery'), $s->dayCapacity, '1');
            $this->number('slot_capacity', __('Máximo por horário (0 = sem limite)', 'cb-frozen-delivery'), $s->slotCapacity, '1');
            $this->number('cutoff_days', __('Pedidos até quantos dias antes', 'cb-frozen-delivery'), $s->cutoffDays, '1', __('dias', 'cb-frozen-delivery'));
            $this->timeInput('cutoff_time', __('…até que horas', 'cb-frozen-delivery'), $s->cutoffTime);
            $this->number('weeks_ahead', __('Agendar com até (semanas)', 'cb-frozen-delivery'), $s->weeksAhead, '1', __('semanas', 'cb-frozen-delivery'));
        });

        $this->card(__('E-mails ao cliente', 'cb-frozen-delivery'), function () use ($s): void {
            $this->number('reminder_days_before', __('Lembrete: quantos dias antes da entrega', 'cb-frozen-delivery'), $s->reminderDaysBefore, '1', __('dias', 'cb-frozen-delivery'));
            $this->timeInput('reminder_time', __('…a que horas', 'cb-frozen-delivery'), $s->reminderTime);
            $this->textInput('store_contact', __('Contato para alterar/cancelar ({store_email}; vazio = e-mail da loja)', 'cb-frozen-delivery'), $s->storeContact);
            printf(
                '<p class="cbfd-hint cbfd-wide">%s <a href="%s">%s</a> · <a href="%s">%s</a></p>',
                esc_html__('Assunto, título e textos dos e-mails:', 'cb-frozen-delivery'),
                esc_url(admin_url('admin.php?page=wc-settings&tab=email&section=cbfrozendelivery_scheduled')),
                esc_html__('Entrega agendada', 'cb-frozen-delivery'),
                esc_url(admin_url('admin.php?page=wc-settings&tab=email&section=cbfrozendelivery_reminder')),
                esc_html__('Lembrete', 'cb-frozen-delivery')
            );
        });

        $this->card(__('Dias sem entrega (feriados)', 'cb-frozen-delivery'), function () use ($s): void {
            echo '<div class="cbfd-wide cbfd-blocked" data-cbfd-blocked>';
            printf('<textarea name="cbfd[blocked_dates]" hidden>%s</textarea>', esc_textarea(implode("\n", $s->blockedDates)));
            echo '<div class="cbfd-chips"></div>';
            printf(
                '<div class="cbfd-add"><input type="date" min="%s"><button type="button" class="button">%s</button></div>',
                esc_attr(wp_date('Y-m-d')),
                esc_html__('Adicionar data', 'cb-frozen-delivery')
            );
            $this->sharedClosedDays();
            echo '</div>';
        });

        $this->card(__('Textos para o cliente', 'cb-frozen-delivery'), function () use ($s): void {
            echo '<p class="cbfd-hint cbfd-wide">' . esc_html__('Variáveis: {area} {days} {hours} {price} {store_address}. Deixe o aviso do produto ou a introdução vazios para não mostrar.', 'cb-frozen-delivery') . '</p>';
            $this->textInput('method_label', __('Nome do método de entrega', 'cb-frozen-delivery'), $s->methodLabel);
            $this->textarea('product_notice', __('Aviso na página do produto congelado', 'cb-frozen-delivery'), $s->productNotice);
            $this->textInput('store_address', __('Endereço da loja física ({store_address})', 'cb-frozen-delivery'), $s->storeAddress);
            $this->textarea('unavailable_notice', __('Aviso “só na loja física” (entrega desligada ou código postal do cliente fora da área)', 'cb-frozen-delivery'), $s->unavailableNotice);
            $this->textarea('checkout_notice', __('Aviso no topo do checkout (quando há congelados no carrinho)', 'cb-frozen-delivery'), $s->checkoutNotice);
            $this->textarea('checkout_intro', __('Introdução no checkout', 'cb-frozen-delivery'), $s->checkoutIntro);
            $this->textarea('presence_text', __('Confirmação de presença (obrigatória no checkout)', 'cb-frozen-delivery'), $s->presenceText);
            $this->textarea('outside_notice', __('Aviso fora da área de entrega', 'cb-frozen-delivery'), $s->outsideNotice);
        });

        $this->preview();

        echo '<p class="submit cbfd-submit"><button type="submit" name="cbfd_save" value="1" class="button button-primary button-hero">' . esc_html__('Salvar configurações', 'cb-frozen-delivery') . '</button></p>';
        echo '</form>';
    }

    private function preview(): void
    {
        $days = $this->settings->schedule(SharedCalendar::upcoming($this->settings->weeksAhead))->days(new DateTimeImmutable('now', wp_timezone()), BookingCounts::none());
        $this->card(__('Próximas datas que o cliente verá', 'cb-frozen-delivery'), function () use ($days): void {
            if ($days === []) {
                echo '<p class="cbfd-wide">' . esc_html__('Nenhuma data disponível com estas configurações.', 'cb-frozen-delivery') . '</p>';
                return;
            }
            echo '<p class="cbfd-wide">' . esc_html(implode(' · ', array_map(static fn($d) => wp_date('D j M', strtotime($d->date . ' 12:00:00')), $days))) . '</p>';
        });
    }

    /** @param \CbFrozenDelivery\Domain\TimeSlot[] $slots */
    private function ranges(array $slots): void
    {
        $row = static fn(string $index, string $start, string $end): string => sprintf(
            '<div class="cbfd-range"><input type="time" name="cbfd[slots][%1$s][start]" value="%2$s" step="900" aria-label="%4$s"><span>–</span><input type="time" name="cbfd[slots][%1$s][end]" value="%3$s" step="900" aria-label="%5$s"><button type="button" class="button-link cbfd-range-remove" aria-label="%6$s">×</button></div>',
            esc_attr($index),
            esc_attr($start),
            esc_attr($end),
            esc_attr__('Início', 'cb-frozen-delivery'),
            esc_attr__('Fim', 'cb-frozen-delivery'),
            esc_attr__('Remover horário', 'cb-frozen-delivery')
        );

        echo '<div class="cbfd-field cbfd-wide" data-cbfd-ranges><span>' . esc_html__('Faixas de horário que o cliente pode escolher', 'cb-frozen-delivery') . '</span><div class="cbfd-range-list">';
        foreach (array_values($slots) as $index => $slot) {
            echo $row((string) $index, $slot->start, $slot->end); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $row.
        }
        echo '</div><template>' . $row('__i__', '', '') . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $row.
        printf(
            '<p><button type="button" class="button cbfd-range-add">+ %s</button></p><small>%s</small></div>',
            esc_html__('Adicionar horário', 'cb-frozen-delivery'),
            esc_html__('Ex.: 09:00–11:00, 13:00–15:00, 16:00–22:00. Faixas que se sobrepõem são ignoradas; sem nenhuma faixa vale 09:00–22:00.', 'cb-frozen-delivery')
        );
    }

    /** @param string[] $selected */
    private function categories(array $selected): void
    {
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name']);
        echo '<div class="cbfd-field cbfd-wide"><span>' . esc_html__('Categorias de produtos congelados (inclui subcategorias)', 'cb-frozen-delivery') . '</span><div class="cbfd-cats">';
        $sorted = is_array($terms) ? $terms : [];
        usort($sorted, static fn($a, $b) => (int) in_array($b->slug, $selected, true) <=> (int) in_array($a->slug, $selected, true));
        foreach ($sorted as $term) {
            printf(
                '<label><input type="checkbox" name="cbfd[categories][]" value="%s"%s> %s <small>(%d)</small></label>',
                esc_attr($term->slug),
                checked(in_array($term->slug, $selected, true), true, false),
                esc_html($term->name),
                (int) $term->count
            );
        }
        echo '</div></div>';
    }

    private function card(string $title, callable $body): void
    {
        echo '<section class="cbfd-card"><h2>' . esc_html($title) . '</h2><div class="cbfd-grid">';
        $body();
        echo '</div></section>';
    }

    private function number(string $name, string $label, float|int $value, string $step, string $unit = ''): void
    {
        printf(
            '<label class="cbfd-field"><span>%s</span><div class="cbfd-input"><input type="number" name="cbfd[%s]" value="%s" min="0" step="%s">%s</div></label>',
            esc_html($label),
            esc_attr($name),
            esc_attr((string) $value),
            esc_attr($step),
            $unit !== '' ? '<em>' . esc_html($unit) . '</em>' : ''
        );
    }

    private function timeInput(string $name, string $label, string $value): void
    {
        printf('<label class="cbfd-field"><span>%s</span><input type="time" name="cbfd[%s]" value="%s" step="900"></label>', esc_html($label), esc_attr($name), esc_attr($value));
    }

    private function textInput(string $name, string $label, string $value): void
    {
        printf('<label class="cbfd-field cbfd-wide"><span>%s</span><input type="text" name="cbfd[%s]" value="%s" class="regular-text"></label>', esc_html($label), esc_attr($name), esc_attr($value));
    }

    private function textarea(string $name, string $label, string $value): void
    {
        printf('<label class="cbfd-field cbfd-wide"><span>%s</span><textarea name="cbfd[%s]" rows="3">%s</textarea></label>', esc_html($label), esc_attr($name), esc_textarea($value));
    }

    private function sharedClosedDays(): void
    {
        if (!SharedCalendar::isInstalled()) {
            return;
        }
        $days = array_map(static fn(string $day) => wp_date('d/m/Y', strtotime($day . ' 12:00:00')), SharedCalendar::upcoming(52));
        printf(
            '<p class="cbfd-hint">%s %s <a href="%s">%s</a></p>',
            esc_html__('A loja fecha também em (calendário da loja):', 'cb-frozen-delivery'),
            esc_html($days === [] ? '–' : implode(', ', $days)),
            esc_url(admin_url('admin.php?page=cb-order-care')),
            esc_html__('Editar calendário', 'cb-frozen-delivery')
        );
    }
}
