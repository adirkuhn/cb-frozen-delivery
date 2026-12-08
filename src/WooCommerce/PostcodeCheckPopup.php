<?php

namespace CbFrozenDelivery\WooCommerce;

/**
 * "Do you deliver frozen products to my postcode?" dialog. Any link to
 * #verificar-cep opens it (e.g. a Slide Box banner); it calls PostcodeCheckEndpoint.
 */
final class PostcodeCheckPopup
{
    public const ANCHOR = 'verificar-cep';

    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('wp_footer', [$this, 'render']);
    }

    private function shows(): bool
    {
        return !is_admin() && !is_checkout() && $this->frozen->isActive();
    }

    public function assets(): void
    {
        if (!$this->shows()) {
            return;
        }
        $file = dirname(__DIR__, 2) . '/cb-frozen-delivery.php';
        $dir = dirname(__DIR__, 2) . '/assets/';
        wp_enqueue_style('cbfd-postcode-check', plugins_url('assets/postcode-check.css', $file), [], (string) filemtime($dir . 'postcode-check.css'));
        wp_enqueue_script('cbfd-postcode-check', plugins_url('assets/postcode-check.js', $file), [], (string) filemtime($dir . 'postcode-check.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }

    public function render(): void
    {
        if (!$this->shows()) {
            return;
        }
        $settings = $this->frozen->settings;
        $category = $settings->categories !== [] ? get_term_link($settings->categories[0], 'product_cat') : '';
        $data = [
            'endpoint' => rest_url(PostcodeCheckEndpoint::NAMESPACE . PostcodeCheckEndpoint::ROUTE),
            'nonce' => wp_create_nonce('wp_rest'),
            'anchor' => self::ANCHOR,
            'yes' => __('Boa notícia! Entregamos congelados no CEP %1$s (%2$s). Seu CEP foi salvo para a entrega.', 'cb-frozen-delivery'),
            'no' => __('Ainda não entregamos congelados no CEP %s. Os outros produtos chegam em 2–4 dias úteis via PostNL.', 'cb-frozen-delivery'),
            'invalid' => __('Digite um CEP holandês completo, por exemplo 1011 AB.', 'cb-frozen-delivery'),
            'error' => __('Não foi possível verificar seu CEP agora. Tente novamente.', 'cb-frozen-delivery'),
            'yesLink' => is_string($category) ? $category : '',
            'yesLinkText' => __('Ver produtos congelados', 'cb-frozen-delivery'),
            'noLink' => wc_get_page_permalink('shop'),
            'noLinkText' => __('Ir para a loja', 'cb-frozen-delivery'),
        ];
        ?>
<dialog id="cbfd-check" class="cbfd-check" aria-labelledby="cbfd-check-title" data-config="<?php echo esc_attr((string) wp_json_encode($data)); ?>">
    <button type="button" class="cbfd-check__close" data-close aria-label="<?php esc_attr_e('Fechar', 'cb-frozen-delivery'); ?>">&times;</button>
    <h2 id="cbfd-check-title" class="cbfd-check__title"><?php esc_html_e('Entregamos congelados na sua região?', 'cb-frozen-delivery'); ?></h2>
    <p class="cbfd-check__intro"><?php echo esc_html(sprintf(
        /* translators: %s: delivery area, e.g. Amsterdam e região */
        __('Entregamos congelados em %s. Digite seu CEP para verificar.', 'cb-frozen-delivery'),
        $this->frozen->text($settings->areaName)
    )); ?></p>
    <form class="cbfd-check__form" novalidate>
        <label for="cbfd-check-postcode"><?php esc_html_e('CEP (postcode)', 'cb-frozen-delivery'); ?></label>
        <div class="cbfd-check__row">
            <input id="cbfd-check-postcode" name="postcode" type="text" autocomplete="postal-code" autocapitalize="characters" spellcheck="false" maxlength="8" placeholder="1011 AB" required>
            <button type="submit" class="cbfd-check__submit"><?php esc_html_e('Verificar', 'cb-frozen-delivery'); ?></button>
        </div>
        <div class="cbfd-check__result" role="status" aria-live="polite"></div>
    </form>
</dialog>
        <?php
    }
}
