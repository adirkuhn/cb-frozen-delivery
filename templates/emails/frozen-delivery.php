<?php
/**
 * Frozen delivery email (HTML).
 *
 * @var WC_Order $order
 * @var WC_Email $email
 * @var string $email_heading
 * @var string $intro
 * @var string $method_label
 * @var string $delivery_date
 * @var string $delivery_time
 * @var string $address
 * @var string $phone
 * @var string $shipping
 * @var string $warning
 * @var string $contact
 * @var string $additional_content
 */

defined('ABSPATH') || exit;

do_action('woocommerce_email_header', $email_heading, $email);
?>
<p><?php echo wp_kses_post(wpautop(wptexturize($intro))); ?></p>

<table cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:0 0 20px;border:1px solid #bde0f5;border-radius:8px;background:#f0f9ff">
	<tr><td style="padding:16px 18px">
		<p style="margin:0 0 10px;font-size:16px"><strong>❄️ <?php echo esc_html($method_label); ?></strong></p>
		<p style="margin:0 0 6px;font-size:18px"><strong><?php echo esc_html($delivery_date); ?></strong></p>
		<p style="margin:0 0 14px"><?php echo esc_html__('Horário:', 'cb-frozen-delivery'); ?> <strong><?php echo esc_html($delivery_time); ?></strong></p>
		<p style="margin:0 0 4px"><strong><?php echo esc_html__('Endereço de entrega', 'cb-frozen-delivery'); ?></strong></p>
		<p style="margin:0 0 10px"><?php echo wp_kses_post($address); ?></p>
		<?php if ($phone !== '') : ?>
			<p style="margin:0 0 10px"><?php echo esc_html__('Telefone:', 'cb-frozen-delivery'); ?> <?php echo esc_html($phone); ?></p>
		<?php endif; ?>
		<p style="margin:0"><?php echo esc_html__('Frete:', 'cb-frozen-delivery'); ?> <?php echo wp_kses_post($shipping); ?></p>
	</td></tr>
</table>

<table cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:0 0 24px;border:1px solid #f3d28b;border-radius:8px;background:#fffbeb">
	<tr><td style="padding:14px 18px;color:#713f12">⚠️ <?php echo wp_kses_post($warning); ?></td></tr>
</table>

<?php
do_action('woocommerce_email_order_details', $order, false, false, $email);
?>
<p><?php echo wp_kses_post(make_clickable($contact)); ?></p>
<?php
if ($additional_content) {
	echo wp_kses_post(wpautop(wptexturize($additional_content)));
}

do_action('woocommerce_email_footer', $email);
