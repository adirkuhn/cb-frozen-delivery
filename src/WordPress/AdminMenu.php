<?php

namespace CbFrozenDelivery\WordPress;

/**
 * WooCommerce → Entrega congelados, with two tabs: deliveries and settings.
 */
final class AdminMenu
{
    public const SLUG = 'cb-frozen-delivery';

    public function __construct(
        private readonly DeliveriesPage $deliveries,
        private readonly SettingsPage $settings,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            $hook = add_submenu_page(
                'woocommerce',
                __('Entrega de congelados', 'cb-frozen-delivery'),
                __('Entrega congelados', 'cb-frozen-delivery'),
                'manage_woocommerce',
                self::SLUG,
                [$this, 'render']
            );
            add_action('load-' . $hook, [$this->settings, 'handleSave']);
            add_action('admin_print_styles-' . $hook, [$this, 'assets']);
        }, 60);
    }

    public function assets(): void
    {
        $file = dirname(__DIR__, 2) . '/cb-frozen-delivery.php';
        $version = (string) filemtime(dirname(__DIR__, 2) . '/assets/admin.css');
        wp_enqueue_style('cb-frozen-delivery-admin', plugins_url('assets/admin.css', $file), [], $version);
        wp_enqueue_script('cb-frozen-delivery-admin', plugins_url('assets/admin.js', $file), [], $version, ['in_footer' => true]);
    }

    public function render(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $tab = ($_GET['tab'] ?? '') === 'settings' ? 'settings' : 'deliveries';
        $tabs = ['deliveries' => __('Entregas', 'cb-frozen-delivery'), 'settings' => __('Configurações', 'cb-frozen-delivery')];

        echo '<div class="wrap cbfd-wrap"><h1 class="cbfd-heading">❄️ ' . esc_html__('Entrega de congelados', 'cb-frozen-delivery') . '</h1><nav class="nav-tab-wrapper">';
        foreach ($tabs as $key => $label) {
            printf(
                '<a class="nav-tab%s" href="%s">%s</a>',
                $key === $tab ? ' nav-tab-active' : '',
                esc_url(add_query_arg(['page' => self::SLUG, 'tab' => $key], admin_url('admin.php'))),
                esc_html($label)
            );
        }
        echo '</nav><hr class="wp-header-end">';
        $tab === 'settings' ? $this->settings->render() : $this->deliveries->render();
        echo '</div>';
    }
}
