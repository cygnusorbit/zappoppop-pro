<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Licence status for the rest of the plugin. Providers: Easy Digital Downloads (default) or KeyLion.
 * Policy: an active or an expired licence keeps every feature working; expiry only stops updates and support.
 * Until the licence is activated, Pro stays locked.
 */
class ZapPopPop_Pro_License {

    /** KeyLion replaces EDD only when the store URL, product ID and public key are all set. */
    public static function is_keylion() {
        return defined('ZAPPOPPOP_PRO_KEYLION_URL') && ZAPPOPPOP_PRO_KEYLION_URL
            && defined('ZAPPOPPOP_PRO_KEYLION_PRODUCT_ID') && (int) ZAPPOPPOP_PRO_KEYLION_PRODUCT_ID > 0
            && defined('ZAPPOPPOP_PRO_KEYLION_PUBLIC_KEY') && ZAPPOPPOP_PRO_KEYLION_PUBLIC_KEY;
    }

    public static function is_configured() {
        if (self::is_keylion()) {
            return true;
        }
        return ZapPopPop_Pro_EDD::is_configured();
    }

    public static function is_unlocked() {
        if (self::is_keylion()) {
            return ZapPopPop_Pro_KeyLion::is_unlocked();
        }
        return ZapPopPop_Pro_EDD::is_unlocked();
    }

    /** Callback for the core filter zappoppop_pro_licensed. */
    public static function filter_licensed($licensed) {
        return self::is_unlocked();
    }

    /** Where "Activate licence" buttons lead. */
    public static function activate_url() {
        return ZapPopPop_Pro_EDD::page_url(is_network_admin());
    }
}
