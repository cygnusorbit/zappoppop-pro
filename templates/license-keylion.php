<?php
if (!defined('ABSPATH')) {
    exit;
}

$zpp_client = ZapPopPop_Pro_KeyLion::client();
$zpp_return = ZapPopPop_Pro_EDD::page_url(is_network_admin());
?>
<div class="wrap zpp-lic-keylion">
    <h1><?php echo esc_html($bar_title); ?></h1>
    <?php if (!empty($_GET['kl_msg'])) : // phpcs:ignore WordPress.Security.NonceVerification ?>
        <div class="notice notice-<?php echo !empty($_GET['kl_ok']) ? 'success' : 'error'; // phpcs:ignore WordPress.Security.NonceVerification ?>"><p><?php echo esc_html(sanitize_text_field(rawurldecode(wp_unslash($_GET['kl_msg'])))); // phpcs:ignore ?></p></div>
    <?php endif; ?>
    <div class="card">
        <?php if ($zpp_client) { $zpp_client->form($zpp_return); } ?>
    </div>
</div>
