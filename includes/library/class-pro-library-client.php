<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * ZPP_PRO_LIB_CLIENT: store template library client (Pro).
 *
 * Reads the public catalog.json from the zappoppop.com store, shows the templates in Popups Library as cards
 * (through the core filter zappoppop_library_cards) and downloads one zip per template on demand. A download
 * asks the store for a short-lived signed link (the licence key is sent only to that route), checks size and
 * sha256 against the catalog, then imports the zip with ZapPopPop_Template_Bundle. The imported copy is the
 * user's own saved template. Nothing is fetched outside the Popups Library page and nothing is written outside
 * the normal template import.
 */
class ZapPopPop_Pro_Library_Client {

    const NONCE    = 'zappoppop_pro_lib';
    const CACHE    = 'zappoppop_pro_lib_catalog';   /* transient: clean catalog, 12 h */
    const LAST     = 'zappoppop_pro_lib_last';      /* option: last good catalog, used when the store cannot be reached */
    const FAIL     = 'zappoppop_pro_lib_fail';      /* transient: store unreachable, do not ask again for 5 min */
    const COOLDOWN = 'zappoppop_pro_lib_cool';      /* transient: Refresh button, 30 s */
    const GOT      = 'zappoppop_pro_lib_got';       /* option: slug => array(version, id, time) of downloaded templates */
    const TTL      = 43200;
    const MAX_ZIP  = 62914560;
    const MAX_CAT  = 500;

    public static function boot() {
        add_filter('zappoppop_library_cards', array(__CLASS__, 'cards'));
        add_filter('zappoppop_library_locked_ids', array(__CLASS__, 'locked_ids')); /* store downloads: no Download / Edit */
        add_filter('zappoppop_template_requires', array(__CLASS__, 'template_requires'), 10, 2); /* ZPP_REQUIRES */
        add_action('zappoppop_library_card_actions', array(__CLASS__, 'actions'));
        add_action('zappoppop_library_pager_actions', array(__CLASS__, 'toolbar')); /* beside "Showing x-y of N" */
        if (is_admin()) {
            add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'), 31);
            add_action('wp_ajax_zappoppop_pro_lib_refresh', array(__CLASS__, 'ajax_refresh'));
            add_action('wp_ajax_zappoppop_pro_lib_download', array(__CLASS__, 'ajax_download'));
        }
    }

    /* ------------------------------------------------------------------ addresses */

    protected static function is_local() {
        return function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local';
    }

    /** True for an https address (http only on a local site). */
    protected static function secure($url) {
        $scheme = wp_parse_url((string) $url, PHP_URL_SCHEME);
        return $scheme === 'https' || (self::is_local() && $scheme === 'http');
    }

    public static function base_url() {
        $store = ZapPopPop_Pro_EDD::store_url();
        $base  = $store === '' ? '' : trailingslashit($store) . 'wp-content/uploads/zpp-library/';
        $base  = apply_filters('zappoppop_pro_library_base_url', $base);
        $base  = is_string($base) ? esc_url_raw($base) : '';
        return ($base !== '' && self::secure($base)) ? trailingslashit($base) : '';
    }

    public static function api_url() {
        $store = ZapPopPop_Pro_EDD::store_url();
        $url   = $store === '' ? '' : trailingslashit($store) . 'wp-json/zappoppop-library/v1/package';
        $url   = apply_filters('zappoppop_pro_library_api_url', $url);
        $url   = is_string($url) ? esc_url_raw($url) : '';
        return ($url !== '' && self::secure($url)) ? $url : '';
    }

    protected static function remote($method, $url, array $args = array()) {
        $args = wp_parse_args($args, array(
            'timeout'            => 12,
            'redirection'        => 0,
            'reject_unsafe_urls' => !self::is_local(),
            'user-agent'         => 'ZapPopPop-Pro/' . (defined('ZAPPOPPOP_PRO_VERSION') ? ZAPPOPPOP_PRO_VERSION : '1'),
        ));
        return $method === 'POST' ? wp_remote_post($url, $args) : wp_remote_get($url, $args);
    }

    /* ------------------------------------------------------------------ catalog */

    /** Validates the store catalog and returns only clean entries, or null when the document is not usable. */
    public static function clean($doc) {
        if (!is_array($doc) || !isset($doc['schema']) || (int) $doc['schema'] !== 1 || !isset($doc['templates']) || !is_array($doc['templates'])) {
            return null;
        }
        $out  = array();
        $seen = array();
        foreach (array_slice($doc['templates'], 0, self::MAX_CAT) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $slug = isset($t['slug']) && is_string($t['slug']) ? $t['slug'] : '';
            $ver  = isset($t['version']) && is_string($t['version']) ? $t['version'] : '';
            $sha  = isset($t['sha256']) && is_string($t['sha256']) ? $t['sha256'] : '';
            $thumb = isset($t['thumb']) && is_string($t['thumb']) ? $t['thumb'] : '';
            $pkg  = isset($t['package']) && is_string($t['package']) ? $t['package'] : '';
            $bytes = isset($t['bytes']) ? (int) $t['bytes'] : 0;
            $title = isset($t['title']) && is_string($t['title']) ? sanitize_text_field($t['title']) : '';
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 80 || isset($seen[$slug])) {
                continue;
            }
            if (!preg_match('/^[0-9A-Za-z.\-]{1,20}$/', $ver) || !preg_match('/^[a-f0-9]{64}$/', $sha)) {
                continue;
            }
            if ($pkg !== $slug . '-' . $ver . '.zip' || $bytes < 1 || $bytes > self::MAX_ZIP || $title === '') {
                continue;
            }
            if (!preg_match('#^thumbs/[a-z0-9-]+\.(?:webp|png|jpe?g)$#', $thumb)) {
                continue;
            }
            $added = 0;
            if (isset($t['added'])) {
                $added = is_numeric($t['added']) ? (int) $t['added'] : (int) strtotime((string) $t['added']);
                $added = max(0, $added);
            }
            $seen[$slug] = true;
            $out[] = array(
                'slug'        => $slug,
                'version'     => $ver,
                'sha256'      => $sha,
                'bytes'       => $bytes,
                'thumb'       => $thumb,
                'title'       => function_exists('mb_substr') ? mb_substr($title, 0, 120) : substr($title, 0, 120),
                'description' => isset($t['description']) && is_string($t['description']) ? substr(sanitize_textarea_field($t['description']), 0, 400) : '',
                'category'    => isset($t['category']) && is_string($t['category']) ? sanitize_key($t['category']) : '',
                'width'       => isset($t['width']) ? max(100, min(4000, (int) $t['width'])) : 640,
                'height'      => isset($t['height']) ? max(100, min(4000, (int) $t['height'])) : 400,
                'total'       => isset($t['total']) ? max(0, min(60, (int) $t['total'])) : 0,
                'added'       => $added,
                'requires'    => (isset($t['requires']) && $t['requires'] === 'core') ? 'core' : 'pro', /* ZPP_REQUIRES */
            );
        }
        return array(
            'catalog_version' => isset($doc['catalog_version']) ? (int) $doc['catalog_version'] : 0,
            'templates'       => $out,
            'fetched'         => time(),
        );
    }

    /** The catalog: cached 12 h, then the store, then the last good copy. Null when there is none. */
    public static function catalog() {
        $c = get_transient(self::CACHE);
        if (is_array($c)) {
            return $c;
        }
        if (get_transient(self::FAIL)) {
            return self::last();
        }
        $cat = self::fetch();
        return $cat !== null ? $cat : self::last();
    }

    /** Asks the store for catalog.json. A clean catalog (cached) or null when the store gave nothing usable. */
    protected static function fetch() {
        $base = self::base_url();
        if ($base === '') {
            return null;
        }
        $res  = self::remote('GET', $base . 'catalog.json', array('limit_response_size' => 2097152));
        $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
        $doc  = $code === 200 ? json_decode((string) wp_remote_retrieve_body($res), true) : null;
        $cat  = self::clean($doc);
        if ($cat === null) {
            set_transient(self::FAIL, 1, 300);
            return null;
        }
        delete_transient(self::FAIL);
        set_transient(self::CACHE, $cat, self::TTL);
        update_option(self::LAST, $cat, false);
        return $cat;
    }

    protected static function last() {
        $c = get_option(self::LAST, null);
        return is_array($c) && isset($c['templates']) && is_array($c['templates']) ? $c : null;
    }

    protected static function entry($slug) {
        $cat = self::catalog();
        if ($cat) {
            foreach ($cat['templates'] as $t) {
                if ($t['slug'] === $slug) {
                    return $t;
                }
            }
        }
        return null;
    }

    /** slug => true for store templates that are downloaded and still saved in My Templates. */
    protected static function downloaded() {
        $got = get_option(self::GOT, array());
        if (!is_array($got) || !$got) {
            return array();
        }
        $opt  = class_exists('ZapPopPop_Ajax_Templates') ? ZapPopPop_Ajax_Templates::OPT : 'zappoppop_user_templates';
        $mine = get_option($opt, array());
        $mine = is_array($mine) ? $mine : array();
        $live = array();
        foreach ($got as $slug => $g) {
            if (is_array($g) && !empty($g['id']) && isset($mine[$g['id']])) {
                $live[$slug] = true;
            }
        }
        return $live;
    }

    /* ------------------------------------------------------------------ Library page */

    public static function cards($cards) {
        $cards = is_array($cards) ? $cards : array();
        $cat   = self::catalog();
        if (!$cat || empty($cat['templates'])) {
            return $cards;
        }
        $base = self::base_url();
        $have = self::downloaded();
        $lock = !ZapPopPop_Pro_License::is_unlocked();
        foreach ($cat['templates'] as $t) {
            if (isset($have[$t['slug']])) {
                continue;
            }
            $cards[] = array(
                'id'             => 'zpp-store-' . $t['slug'],
                'title'          => $t['title'],
                'description'    => $t['description'],
                'category'       => $t['category'] !== '' ? $t['category'] : 'custom',
                'image'          => $base . $t['thumb'],
                'width'          => $t['width'],
                'height'         => $t['height'],
                'elements_total' => $t['total'],
                'added'          => $t['added'],
                'tier'           => 'pro',
                'badge'          => class_exists('ZapPopPop_Library_Presets') ? ZapPopPop_Library_Presets::badge((isset($t['requires']) && $t['requires'] === 'core') ? 'core' : 'pro') : null, /* ZPP_REQUIRES: PRO = needs Pro to run, CORE = runs on the free plugin */
                'remote_data'    => array('slug' => $t['slug'], 'version' => $t['version'], 'locked' => $lock ? 1 : 0),
            );
        }
        return $cards;
    }

    /** ZPP_REQUIRES: popup settings that only Pro provides (Pro's own modules and add-on modules). */
    protected static function pro_setting_keys() {
        $keys = array('logic_math', 'payments', 'video', 'quiz', 'frequency', 'custom_code', 'webhooks', 'woocommerce', 'downloads', 'sms', 'mailchimp', 'getresponse');
        if (class_exists('ZapPopPop_Pro_Modules')) {
            $keys = array_merge($keys, array_keys(ZapPopPop_Pro_Modules::registry()));
        }
        return array_values(array_unique($keys));
    }

    /** A settings value counts as used when it holds something other than defaults (an enable flag wins when present). */
    protected static function setting_used($v) {
        if (is_object($v)) {
            $v = (array) $v;
        }
        if (is_array($v)) {
            foreach (array('enable', 'enabled', 'on') as $f) {
                if (array_key_exists($f, $v)) {
                    return !empty($v[$f]) && $v[$f] !== '0' && $v[$f] !== 'false';
                }
            }
            foreach ($v as $x) {
                if (self::setting_used($x)) {
                    return true;
                }
            }
            return false;
        }
        return !empty($v) && $v !== '0' && $v !== 'false';
    }

    /** Filter zappoppop_template_requires: "pro" when the popup uses a Pro element or a Pro popup-settings module. */
    public static function template_requires($r, $data) {
        if ($r === 'pro' || !is_object($data)) {
            return $r;
        }
        $types = class_exists('ZapPopPop_Pro_Elements') ? array_keys(ZapPopPop_Pro_Elements::classes()) : array();
        $canv  = isset($data->canvases) ? $data->canvases : (isset($data->screens) ? $data->screens : null);
        if ($types && (is_object($canv) || is_array($canv))) {
            foreach ((array) $canv as $list) {
                foreach ((array) $list as $el) {
                    $t = is_object($el) ? (isset($el->type) ? $el->type : '') : (is_array($el) && isset($el['type']) ? $el['type'] : '');
                    if (is_string($t) && in_array($t, $types, true)) {
                        return 'pro';
                    }
                }
            }
        }
        $set = (isset($data->settings) && is_object($data->settings)) ? (array) $data->settings : array();
        foreach (self::pro_setting_keys() as $k) {
            if (array_key_exists($k, $set) && self::setting_used($set[$k])) {
                return 'pro';
            }
        }
        return $r;
    }

    /** My Templates ids that came from the store (their Download and Edit buttons are hidden). */
    public static function locked_ids($ids) {
        $ids = is_array($ids) ? $ids : array();
        $got = get_option(self::GOT, array());
        if (is_array($got)) {
            foreach ($got as $g) {
                if (is_array($g) && !empty($g['id']) && is_string($g['id'])) {
                    $ids[] = $g['id'];
                }
            }
        }
        return $ids;
    }

    /** Buttons on a store card. Other companions' cards are left alone. */
    public static function actions($tpl) {
        if (!is_array($tpl) || empty($tpl['remote_data']['slug']) || !is_string($tpl['remote_data']['slug']) || strpos((string) $tpl['id'], 'zpp-store-') !== 0) {
            return;
        }
        $slug = sanitize_key($tpl['remote_data']['slug']);
        ?>
        <?php if (!empty($tpl['remote_data']['locked'])) : ?>
            <a class="button button-small button-primary" href="<?php echo esc_url(ZapPopPop_Pro_License::activate_url()); ?>"><?php esc_html_e('Activate licence', 'zappoppop-pro'); ?></a>
        <?php else : ?>
            <button type="button" class="button button-small button-primary zpp-lib-store-dl" data-slug="<?php echo esc_attr($slug); ?>" data-title="<?php echo esc_attr($tpl['title']); ?>"><?php esc_html_e('Download', 'zappoppop-pro'); ?></button>
        <?php endif;
    }

    public static function toolbar() {
        $cat = self::catalog();
        if ($cat && !empty($cat['fetched'])) {
            /* translators: 1: number of store templates, 2: how long ago the list was updated, such as "5 minutes" */
            $label = sprintf(__('Store: %1$d templates, updated %2$s ago.', 'zappoppop-pro'), count($cat['templates']), human_time_diff((int) $cat['fetched'], time()));
        } else {
            $label = __('Store templates are not available right now.', 'zappoppop-pro');
        }
        ?>
        <span class="zpp-lib-store-bar">
            <button type="button" id="zpp-lib-store-refresh" class="button button-small"><?php esc_html_e('Refresh', 'zappoppop-pro'); ?></button>
            <span id="zpp-lib-store-status" class="zpp-lib-store-status"><?php echo esc_html($label); ?></span>
        </span>
        <?php
    }

    public static function assets() {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page slug only
        if ($page !== 'zappoppop-library' || !current_user_can('manage_options')) {
            return;
        }
        wp_enqueue_style('zappoppop-pro-library-client', ZAPPOPPOP_PRO_URL . 'assets/css/library/library-client.css', array(), ZAPPOPPOP_PRO_VERSION);
        wp_enqueue_script('zappoppop-pro-library-client', ZAPPOPPOP_PRO_URL . 'assets/js/library/library-client.js', array('jquery'), ZAPPOPPOP_PRO_VERSION, true);
        wp_localize_script('zappoppop-pro-library-client', 'zappoppopProLib', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'i18n'     => array(
                'downloading' => __('Downloading…', 'zappoppop-pro'),
                'refreshing'  => __('Refreshing…', 'zappoppop-pro'),
                'download'    => __('Download', 'zappoppop-pro'),
                'refresh'     => __('Refresh', 'zappoppop-pro'),
                'failed'      => __('The request failed. Please try again.', 'zappoppop-pro'),
                'close'       => __('Close', 'zappoppop-pro'),
            ),
        ));
    }

    /* ------------------------------------------------------------------ AJAX */

    protected static function guard() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to do this.', 'zappoppop-pro')), 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security check failed. Please refresh the page.', 'zappoppop-pro')), 403);
        }
    }

    public static function ajax_refresh() {
        self::guard();
        if (get_transient(self::COOLDOWN)) {
            wp_send_json_error(array('message' => __('Please wait a few seconds before refreshing again.', 'zappoppop-pro')), 429);
        }
        set_transient(self::COOLDOWN, 1, 30);
        delete_transient(self::CACHE);
        delete_transient(self::FAIL);
        $before = self::last();
        $cat    = self::fetch();
        if ($cat === null) {
            wp_send_json_error(array('message' => $before ? __('The store could not be reached. Showing the last known list.', 'zappoppop-pro') : __('The store could not be reached.', 'zappoppop-pro')));
        }
        wp_send_json_success(array('count' => count($cat['templates'])));
    }

    public static function ajax_download() {
        self::guard();
        if (!ZapPopPop_Pro_License::is_unlocked()) {
            wp_send_json_error(array('message' => __('Activate your ZapPopPop Pro licence to download store templates.', 'zappoppop-pro')), 403);
        }
        $slug  = isset($_POST['slug']) ? sanitize_key(wp_unslash($_POST['slug'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in guard()
        $entry = $slug !== '' ? self::entry($slug) : null;
        if (!$entry) {
            wp_send_json_error(array('message' => __('This template is not in the store list. Press Refresh and try again.', 'zappoppop-pro')), 404);
        }
        $api = self::api_url();
        $lic = ZapPopPop_Pro_EDD::data();
        $key = isset($lic['key']) ? (string) $lic['key'] : '';
        if ($api === '' || $key === '') {
            wp_send_json_error(array('message' => __('The store address or licence key is missing.', 'zappoppop-pro')));
        }

        /* 1. a short-lived signed link from the store (licence checked there) */
        $res  = self::remote('POST', $api, array('timeout' => 20, 'body' => array('license' => $key, 'slug' => $entry['slug'], 'version' => $entry['version'])));
        $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
        $pkg  = json_decode(is_wp_error($res) ? '' : (string) wp_remote_retrieve_body($res), true);
        if ($code !== 200 || !is_array($pkg)) {
            $msg = is_array($pkg) && isset($pkg['message']) && is_string($pkg['message']) ? sanitize_text_field($pkg['message']) : __('The store did not accept the download request.', 'zappoppop-pro');
            wp_send_json_error(array('message' => $msg));
        }
        $url = isset($pkg['url']) && is_string($pkg['url']) ? esc_url_raw($pkg['url']) : '';
        $ok  = $url !== '' && self::secure($url)
            && isset($pkg['slug'], $pkg['version'], $pkg['sha256'])
            && $pkg['slug'] === $entry['slug'] && $pkg['version'] === $entry['version']
            && is_string($pkg['sha256']) && hash_equals($entry['sha256'], strtolower($pkg['sha256']))
            && wp_parse_url($url, PHP_URL_HOST) === wp_parse_url($api, PHP_URL_HOST);
        if (!$ok) {
            wp_send_json_error(array('message' => __('The store answered with an unexpected download link.', 'zappoppop-pro')));
        }

        /* 2. download, size and sha256 against the catalog */
        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $tmp = wp_tempnam($entry['slug'] . '.zip');
        if (!$tmp) {
            wp_send_json_error(array('message' => __('Could not create a temporary file.', 'zappoppop-pro')));
        }
        $dl   = self::remote('GET', $url, array('timeout' => 120, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => self::MAX_ZIP));
        $dcode = is_wp_error($dl) ? 0 : (int) wp_remote_retrieve_response_code($dl);
        $size = is_file($tmp) ? (int) filesize($tmp) : 0;
        if ($dcode !== 200 || $size !== (int) $entry['bytes'] || !hash_equals($entry['sha256'], (string) hash_file('sha256', $tmp))) {
            wp_delete_file($tmp);
            wp_send_json_error(array('message' => __('The download was incomplete or did not match the store list. Nothing was added.', 'zappoppop-pro')));
        }

        /* 3. import: becomes the user's own saved template */
        if (!class_exists('ZapPopPop_Template_Bundle') && defined('ZAPPOPPOP_PATH')) {
            require_once ZAPPOPPOP_PATH . 'includes/class-zappoppop-template-bundle.php';
        }
        if (!class_exists('ZapPopPop_Template_Bundle')) {
            wp_delete_file($tmp);
            wp_send_json_error(array('message' => __('The template importer is not available.', 'zappoppop-pro')));
        }
        $done = ZapPopPop_Template_Bundle::import($tmp, $entry['slug'] . '.zip');
        wp_delete_file($tmp);
        if (is_wp_error($done)) {
            wp_send_json_error(array('message' => sanitize_text_field($done->get_error_message())));
        }
        $got = get_option(self::GOT, array());
        $got = is_array($got) ? $got : array();
        $got[$entry['slug']] = array('version' => $entry['version'], 'id' => (string) $done['id'], 'time' => time());
        update_option(self::GOT, $got, false);
        wp_send_json_success(array('title' => $entry['title']));
    }
}
