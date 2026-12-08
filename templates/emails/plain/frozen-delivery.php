<?php
/**
 * Frozen delivery email (plain text). Same variables as the HTML template.
 */

defined('ABSPATH') || exit;

echo '= ' . esc_html(wp_strip_all_tags($email_heading)) . " =\n\n";
echo esc_html(wp_strip_all_tags($intro)) . "\n\n";

echo '❄️ ' . esc_html($method_label) . "\n";
echo esc_html($delivery_date) . "\n";
echo esc_html__('Horário:', 'cb-frozen-delivery') . ' ' . esc_html($delivery_time) . "\n\n";
echo esc_html__('Endereço de entrega', 'cb-frozen-delivery') . ":\n" . esc_html(wp_strip_all_tags(str_replace(['<br/>', '<br>', '<br />'], "\n", $address))) . "\n";
if ($phone !== '') {
	echo esc_html__('Telefone:', 'cb-frozen-delivery') . ' ' . esc_html($phone) . "\n";
}
echo esc_html__('Frete:', 'cb-frozen-delivery') . ' ' . esc_html(html_entity_decode(wp_strip_all_tags($shipping), ENT_QUOTES, 'UTF-8')) . "\n\n";
echo '⚠️ ' . esc_html(wp_strip_all_tags($warning)) . "\n\n";
echo "----------------------------------------\n\n";

do_action('woocommerce_email_order_details', $order, false, true, $email);

echo "\n" . esc_html(wp_strip_all_tags($contact)) . "\n\n";
if ($additional_content) {
	echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}
echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')));
