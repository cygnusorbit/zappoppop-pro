<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * KeyLion licence provider. Same policy as EDD: active or expired keeps Pro unlocked,
 * and an unreachable store never locks a site (the SDK keeps the last status).
 */
class ZapPopPop_Pro_KeyLion {

    public static function init() {
        require_once ZAPPOPPOP_PRO_PATH . 'includes/keylion-sdk.php';
        keylion_sdk_register(array(
            'store_url'  => esc_url_raw((string) ZAPPOPPOP_PRO_KEYLION_URL),
            'product_id' => (int) ZAPPOPPOP_PRO_KEYLION_PRODUCT_ID,
            'public_key' => (string) ZAPPOPPOP_PRO_KEYLION_PUBLIC_KEY,
            'file'       => ZAPPOPPOP_PRO_FILE,
            'version'    => ZAPPOPPOP_PRO_VERSION,
            'name'       => 'ZapPopPop Pro',
            'menu'       => '', // The form lives on ZapPopPop > License.
        ));
    }

    public static function client() {
        return function_exists('keylion_sdk') ? keylion_sdk(ZAPPOPPOP_PRO_BASENAME) : null;
    }

    /** Network-activated installs share the main site's licence. */
    public static function state() {
        $name = 'keylion_sdk_' . md5(ZAPPOPPOP_PRO_BASENAME);
        $s    = is_multisite() && array_key_exists(ZAPPOPPOP_PRO_BASENAME, (array) get_site_option('active_sitewide_plugins', array())) ? get_blog_option(get_main_site_id(), $name, array()) : get_option($name, array());
        return wp_parse_args(is_array($s) ? $s : array(), array('key' => '', 'status' => 'none'));
    }

    public static function is_unlocked() {
        $s = self::state();
        return $s['key'] !== '' && in_array($s['status'], array('active', 'expired'), true);
    }
}
