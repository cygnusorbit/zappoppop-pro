<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add-ons under KeyLion. The ZapPopPop Pro tier "covers" each add-on product, so one key and one
 * activation unlock, install and update them. An unreachable store or an expired key keeps the last list.
 */
class ZapPopPop_Pro_KeyLion_Pass extends ZapPopPop_Pro_Pass {

    const LIST_OPTION = 'zappoppop_pro_keylion_addons';
    const SCHEME      = 'zpp-keylion://';

    public static function hooks() {
        add_action('admin_init', array(__CLASS__, 'maybe_refresh'), 20);
        add_action('activated_plugin', array(__CLASS__, 'refresh'), 10, 0);
        add_action('load-update-core.php', array(__CLASS__, 'on_force_check'));
        add_filter('zappoppop_addon_catalog', array('ZapPopPop_Pro_Pass', 'catalog'));
        add_filter('pre_set_site_transient_update_plugins', array(__CLASS__, 'updates'), 20);
        add_filter('plugins_api', array(__CLASS__, 'details'), 20, 3);
        add_filter('upgrader_pre_download', array(__CLASS__, 'download'), 10, 3);
        add_action('admin_notices', array('ZapPopPop_Pro_Pass', 'admin_notice'));
    }

    protected static function stored() {
        $s = get_site_option(self::LIST_OPTION, array());
        return wp_parse_args(is_array($s) ? $s : array(), array('key' => '', 'checked' => 0, 'items' => array()));
    }

    protected static function key_hash() {
        $s = ZapPopPop_Pro_KeyLion::state();
        return $s['key'] === '' ? '' : md5($s['key'] . '|' . $s['status']);
    }

    /** Twice a day, at once after a new key, and at most once a minute on the License screen. */
    public static function maybe_refresh() {
        $c = self::stored();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the screen name only
        $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
        $wait = $page === 'zappoppop-license' ? MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS;
        if ($c['key'] !== self::key_hash() || time() - (int) $c['checked'] >= $wait) {
            self::refresh();
        }
    }

    public static function on_force_check() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core's own Check again link
        if (isset($_GET['force-check']) && current_user_can('update_plugins')) {
            self::refresh();
        }
    }

    public static function refresh() {
        $client = ZapPopPop_Pro_KeyLion::client();
        $c      = self::stored();
        if (!$client) {
            return;
        }
        if (self::key_hash() === '') {
            delete_site_option(self::LIST_OPTION);
            return;
        }
        $data         = $client->request('check');
        $c['checked'] = time();
        $c['key']     = self::key_hash();
        if (!is_wp_error($data) && !empty($data['success']) && isset($data['addons'])) {
            $items = array();
            foreach ((array) $data['addons'] as $a) {
                $dir = isset($a['slug']) ? sanitize_key(dirname((string) $a['slug'])) : '';
                if ($dir !== '' && $dir !== '.') {
                    $items[$dir] = array('id' => (int) $a['product_id'], 'version' => sanitize_text_field($a['version']));
                }
            }
            $c['items'] = $items;
        }
        update_site_option(self::LIST_OPTION, $c);
        delete_site_transient('update_plugins');
    }

    protected static function item($slug) {
        $c = self::stored();
        return isset($c['items'][$slug]) ? $c['items'][$slug] : null;
    }

    public static function covered($slug) {
        return ZapPopPop_Pro_KeyLion::is_unlocked() && self::item($slug) !== null;
    }

    public static function package($p) {
        $slug = dirname($p['basename']);
        $item = self::item($slug);
        if (!$item || !ZapPopPop_Pro_KeyLion::is_unlocked()) {
            return null;
        }
        return (object) array(
            'id'          => $p['basename'],
            'plugin'      => $p['basename'],
            'slug'        => $slug,
            'name'        => $p['name'],
            'new_version' => $item['version'],
            'url'         => ZAPPOPPOP_PRO_KEYLION_URL,
            'package'     => self::SCHEME . $slug,
        );
    }

    public static function updates($transient) {
        if (!is_object($transient)) {
            return $transient;
        }
        foreach (self::products() as $p) {
            $ver  = self::installed_version($p);
            $info = $ver === '' ? null : self::package($p);
            if (!$info) {
                continue;
            }
            $bucket = version_compare($ver, $info->new_version, '<') ? 'response' : 'no_update';
            if (!isset($transient->$bucket) || !is_array($transient->$bucket)) {
                $transient->$bucket = array();
            }
            $transient->{$bucket}[$p['basename']] = $info;
        }
        return $transient;
    }

    public static function details($result, $action, $args) {
        if ($action !== 'plugin_information' || !is_object($args) || empty($args->slug)) {
            return $result;
        }
        foreach (self::products() as $p) {
            if (dirname($p['basename']) !== $args->slug) {
                continue;
            }
            $info = self::package($p);
            if (!$info) {
                return $result;
            }
            $info->version       = $info->new_version;
            $info->download_link = $info->package;
            $info->sections      = array('description' => esc_html($p['name']));
            return $info;
        }
        return $result;
    }

    /** Asks for a fresh signed link at install time, then checks the file against the signed SHA-256. */
    public static function download($reply, $package, $upgrader) {
        if (!is_string($package) || strpos($package, self::SCHEME) !== 0) {
            return $reply;
        }
        $slug   = sanitize_key(substr($package, strlen(self::SCHEME)));
        $item   = self::item($slug);
        $client = ZapPopPop_Pro_KeyLion::client();
        $fail   = __('Your licence could not get this add-on. Check ZapPopPop > License and try again.', 'zappoppop-pro');
        if (!$item || !$client) {
            return new WP_Error('zpp_keylion_addon', $fail);
        }
        $data = $client->request('version', array('product_id' => $item['id'], 'version' => '0'));
        if (is_wp_error($data) || empty($data['download_url']) || empty($data['checksum']) || empty($data['slug']) || dirname($data['slug']) !== $slug) {
            return new WP_Error('zpp_keylion_addon', $fail);
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = download_url($data['download_url'], 300);
        if (!is_wp_error($file) && !hash_equals((string) $data['checksum'], hash_file('sha256', $file))) {
            wp_delete_file($file);
            return new WP_Error('zpp_keylion_addon', $fail);
        }
        return $file;
    }
}
