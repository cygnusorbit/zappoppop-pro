<?php
if (!defined('ABSPATH')) {
    exit;
}

$bar_title   = __('License', 'zappoppop-pro');
$bar_icon    = 'dashicons-admin-network';
$bar_actions = '';
include ZAPPOPPOP_PRO_PATH . (ZapPopPop_Pro_License::is_keylion() ? 'templates/license-keylion.php' : 'templates/license-edd.php');
