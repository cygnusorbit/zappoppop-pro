<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pro: public popup delivery route for headless / cross-site embeds.
 * Same visibility rules as the front-end display (test mode, targeting, published only).
 */
class ZapPopPop_Pro_Rest_Embed {
    public static function hooks() {
        add_action('rest_api_init', array(new self(), 'register_routes'));
    }

    public function register_routes() {
        if (!class_exists('ZapPopPop_Pro_Gate') || !ZapPopPop_Pro_Gate::unlocked()) {
            return;
        }
        register_rest_route('zappoppop/v1', '/popup/(?P<uid>[a-zA-Z0-9_-]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_popup_payload'],
            'permission_callback' => '__return_true', /* intentionally public: only published popups that pass test-mode + targeting are returned */
            'args'                => [
                'uid' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]);
    }

    public function get_popup_payload(WP_REST_Request $request) {
        $uid = $request->get_param('uid');
        if (empty($uid)) {
            return new WP_Error('invalid_uid', __('Missing popup identifier.', 'zappoppop-pro'), ['status' => 400]);
        }

        /* ZAPPOPPOP_P32_REST_GATE: same visibility rules as the front-end display. */
        if ((bool) zappoppop_get_setting('test_mode', false) && !current_user_can('manage_options')) {
            return new WP_Error('not_found', __('Popup not found or inactive.', 'zappoppop-pro'), ['status' => 404]);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'zappoppop_items';
        /* phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is built from $wpdb->prefix and every value is prepared */ $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE uid = %s AND status = 'publish'", $uid), ARRAY_A);

        if (!$row) {
            return new WP_Error('not_found', __('Popup not found or inactive.', 'zappoppop-pro'), ['status' => 404]);
        }

        if (!class_exists('ZapPopPop_Front_Targeting')) {
            require_once ZAPPOPPOP_PATH . 'includes/front/class-front-targeting.php';
        }
        if (!(new ZapPopPop_Front_Targeting())->is_eligible((object) $row)) {
            return new WP_Error('not_found', __('Popup not found or inactive.', 'zappoppop-pro'), ['status' => 404]);
        }

        $config = json_decode($row['data'], true);
        if (!$config) {
            return new WP_Error('corrupted_data', __('Popup configuration data corrupted.', 'zappoppop-pro'), ['status' => 500]);
        }

        if (class_exists('ZapPopPop_Modules')) {
            $zappoppop_mg = ZapPopPop_Modules::prepare_render($config);
            if (!empty($zappoppop_mg['blocked'])) {
                return new WP_Error('module_missing', __('This popup needs a module that is not installed.', 'zappoppop-pro'), ['status' => 404]);
            }
            $config = $zappoppop_mg['config'];
        }
        if (class_exists('ZapPopPop_Module_Bridge')) { $config = ZapPopPop_Module_Bridge::redact($config); } /* ZAPPOPPOP_P27_REST_REDACT */

        ob_start();
        if (class_exists('ZapPopPop_Front_Renderer')) {
            (new ZapPopPop_Front_Renderer())->render_popup_markup($uid, $config, false);
        } elseif (class_exists('ZapPopPop_Front')) {
            (new ZapPopPop_Front())->render_popup_markup($uid, $config, false);
        }
        if (!class_exists('ZapPopPop_Sanitizer')) { require_once ZAPPOPPOP_PATH . 'includes/class-zappoppop-sanitizer.php'; }
        $html = ZapPopPop_Sanitizer::kses_render((string) ob_get_clean());

        $response = new WP_REST_Response([
            'success' => true,
            'uid'     => $uid,
            'title'   => $row['title'],
            'html'    => $html,
            'config'  => $config,
        ], 200);

        $response->header('Cache-Control', 'private, no-store');
        $response->header('Vary', 'Cookie');

        return $response;
    }
}
