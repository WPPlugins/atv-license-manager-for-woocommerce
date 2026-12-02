<?php
defined('ABSPATH') || exit;

$license_code = $order->get_meta('_lkm_license_code');
$downloads = $order->get_downloadable_items();

do_action('woocommerce_email_header', $email_heading, $email);
?>

<p><?php echo wp_kses_post(wpautop(wptexturize('Please find the download links and activation key below;'))); ?></p>

<?php if (!empty($downloads)) : ?>
<table cellspacing="0" cellpadding="6" width="100%" border="1" style="border-collapse:collapse;margin-bottom:20px;">
<thead>
<tr>
<th scope="col" style="text-align:left;border:1px solid #ddd;padding:12px;background:#f5f5f5;">Product</th>
<th scope="col" style="text-align:left;border:1px solid #ddd;padding:12px;background:#f5f5f5;">Expires</th>
<th scope="col" style="text-align:left;border:1px solid #ddd;padding:12px;background:#f5f5f5;">Download</th>
</tr>
</thead>
<tbody>
<?php foreach ($downloads as $download) : ?>
<tr>
<td style="text-align:left;border:1px solid #ddd;padding:12px;"><?php echo wp_kses_post($download['product_name']); ?></td>
<td style="text-align:left;border:1px solid #ddd;padding:12px;"><?php echo esc_html($download['access_expires'] ? $download['access_expires']->date('Y-m-d') : ''); ?></td>
<td style="text-align:left;border:1px solid #ddd;padding:12px;"><a href="<?php echo esc_url($download['download_url']); ?>" style="background:#0073aa;color:#fff;padding:8px 15px;text-decoration:none;border-radius:3px;display:inline-block;"><?php echo wp_kses_post($download['download_name']); ?></a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>

<?php if ($license_code) : ?>
<div style="background:#f5f5f5;padding:20px;margin:20px 0;border-radius:5px;text-align:center;">
<h2 style="margin:0 0 10px;">Your License Key</h2>
<p style="font-size:22px;font-weight:bold;margin:0;letter-spacing:2px;"><?php echo esc_html($license_code); ?></p>
</div>
<?php endif; ?>

<h2>Order summary</h2>
<p style="color:#666;">Order #<?php echo esc_html($order->get_order_number()); ?> (<?php echo esc_html(wc_format_datetime($order->get_date_created())); ?>)</p>

<table cellspacing="0" cellpadding="6" width="100%" border="1" style="border-collapse:collapse;margin-bottom:20px;">
<thead>
<tr>
<th scope="col" style="text-align:left;border:1px solid #ddd;padding:12px;">Product</th>
<th scope="col" style="text-align:center;border:1px solid #ddd;padding:12px;">Quantity</th>
<th scope="col" style="text-align:right;border:1px solid #ddd;padding:12px;">Price</th>
</tr>
</thead>
<tbody>
<?php foreach ($order->get_items() as $item) : ?>
<tr>
<td style="text-align:left;border:1px solid #ddd;padding:12px;"><?php echo wp_kses_post($item->get_name()); ?></td>
<td style="text-align:center;border:1px solid #ddd;padding:12px;"><?php echo esc_html($item->get_quantity()); ?></td>
<td style="text-align:right;border:1px solid #ddd;padding:12px;"><?php echo wp_kses_post(wc_price($item->get_total())); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<table cellspacing="0" cellpadding="6" width="300px" style="margin-left:auto;margin-bottom:20px;">
<?php if ($order->get_subtotal() > 0) : ?>
<tr>
<td style="padding:6px 10px;">Subtotal:</td>
<td style="text-align:right;padding:6px 10px;"><?php echo wp_kses_post(wc_price($order->get_subtotal())); ?></td>
</tr>
<?php endif; ?>
<?php if ($order->get_shipping_total() > 0) : ?>
<tr>
<td style="padding:6px 10px;">Shipping:</td>
<td style="text-align:right;padding:6px 10px;"><?php echo wp_kses_post(wc_price($order->get_shipping_total())); ?></td>
</tr>
<?php endif; ?>
<?php if ($order->get_total_tax() > 0) : ?>
<tr>
<td style="padding:6px 10px;">Tax:</td>
<td style="text-align:right;padding:6px 10px;"><?php echo wp_kses_post(wc_price($order->get_total_tax())); ?></td>
</tr>
<?php endif; ?>
<tr>
<td style="padding:6px 10px;font-weight:bold;border-top:2px solid #333;">Total:</td>
<td style="text-align:right;padding:6px 10px;font-weight:bold;border-top:2px solid #333;"><?php echo wp_kses_post(wc_price($order->get_total())); ?></td>
</tr>
<?php if ($order->get_payment_method_title()) : ?>
<tr>
<td style="padding:6px 10px;">Payment method:</td>
<td style="text-align:right;padding:6px 10px;"><?php echo wp_kses_post(wptexturize($order->get_payment_method_title())); ?></td>
</tr>
<?php endif; ?>
</table>

<?php
do_action('woocommerce_email_footer', $email);
