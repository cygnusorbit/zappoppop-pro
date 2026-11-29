<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The four Pro builder elements: Progress Bar, Image Select, Tile Select and Star Rating.
 *
 * Visitor markup and the saved popup data keep working whenever this plugin is active, so a lapsed licence never
 * breaks a live popup. The builder (palette, inspector panels, layer-settings rows) needs an active licence.
 * To make an element free later, add its type to the `zappoppop_pro_free_elements` filter.
 */
class ZapPopPop_Pro_Elements {

    protected static $booted = false;

    public static function classes() {
        return array(
            'progress'    => 'ZapPopPop_Pro_Element_Progress',
            'imageselect' => 'ZapPopPop_Pro_Element_Imageselect',
            'tile'        => 'ZapPopPop_Pro_Element_Tile',
            'rating'      => 'ZapPopPop_Pro_Element_Rating',
            'wheel'       => 'ZapPopPop_Pro_Element_Wheel', /* ZPP_PRO_GAMIFY_CLASSES */
            'scratch'     => 'ZapPopPop_Pro_Element_Scratch',
            'countdown'   => 'ZapPopPop_Pro_Element_Countdown',
        );
    }

    public static function boot() {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        require_once ZAPPOPPOP_PRO_PATH . 'includes/elements/class-pro-gamify.php';
        foreach (array_keys(self::classes()) as $slug) {
            require_once ZAPPOPPOP_PRO_PATH . 'includes/elements/class-pro-element-' . $slug . '.php';
        }
        add_filter('zappoppop_render_element', array(__CLASS__, 'render'), 10, 4);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'front_assets'), 20);
        add_action('zappoppop_admin_builder_assets', array(__CLASS__, 'builder_assets'));
        add_action('zappoppop_builder_ribbon_tools', array(__CLASS__, 'ribbon'));
        add_action('zappoppop_builder_element_panels', array(__CLASS__, 'panels'));
        add_filter('zappoppop_layer_elements', array(__CLASS__, 'layer_elements'));
        add_filter('zappoppop_layer_form_types', array(__CLASS__, 'form_types'));
        add_filter('zappoppop_layer_style_layout', array(__CLASS__, 'style_layout'));
        add_filter('zappoppop_layer_catalogue', array(__CLASS__, 'catalogue'));
        add_action('zappoppop_register_element_sanitizers', array(__CLASS__, 'register_sanitizers'));
        add_filter('zappoppop_layer_factory_defaults', array(__CLASS__, 'factory_defaults')); /* ZPP_PRO_GAMIFY_DEFAULTS */
    }

    /** Server-side whitelist for the Spin Wheel, Scratch Card and Countdown settings (runs on every popup save). */
    public static function register_sanitizers() {
        foreach (array('wheel', 'scratch', 'countdown') as $type) {
            ZapPopPop_Ajax_Element_Registry::register($type, array(__CLASS__, 'sanitize_gamify'));
        }
    }

    public static function sanitize_gamify(array $el, array $clean) {
        $text = array('btnText', 'winMsg', 'prizeText', 'scratchHint', 'countdownLabel', 'countdownExpiredText');
        foreach ($text as $k) {
            if (isset($el[$k]) && !is_array($el[$k])) { $clean[$k] = sanitize_text_field((string) $el[$k]); }
        }
        if (isset($el['slices']) && !is_array($el['slices'])) { $clean['slices'] = sanitize_textarea_field((string) $el['slices']); }
        if (isset($el['wheelColors']) && !is_array($el['wheelColors'])) { $clean['wheelColors'] = implode(', ', ZapPopPop_Pro_Gamify::colors((string) $el['wheelColors'])); }
        foreach (array('wheelTextColor', 'wheelPointerColor', 'wheelBtnBg', 'wheelBtnColor', 'foilColor', 'scratchPrizeColor') as $k) {
            if (isset($el[$k]) && !is_array($el[$k])) { $clean[$k] = ZapPopPop_Pro_Gamify::hex((string) $el[$k], ''); if ($clean[$k] === '') { unset($clean[$k]); } }
        }
        $ints = array('wheelDuration' => array(2, 10), 'revealPct' => array(10, 90), 'scratchBrush' => array(6, 60), 'countdownSeconds' => array(0, 31536000));
        foreach ($ints as $k => $r) {
            if (isset($el[$k]) && is_numeric($el[$k])) { $clean[$k] = max($r[0], min($r[1], (int) round((float) $el[$k]))); }
        }
        foreach (array('wheelOnce', 'scratchAutoReveal', 'countdownIcon', 'countdownPersist') as $k) {
            if (isset($el[$k]) && !is_array($el[$k])) { $clean[$k] = !empty($el[$k]) && $el[$k] !== 'false' && $el[$k] !== '0'; }
        }
        if (isset($el['expireAction'])) { $clean['expireAction'] = in_array((string) $el['expireAction'], array('none', 'close', 'redirect', 'text'), true) ? (string) $el['expireAction'] : 'none'; }
        if (isset($el['countdownFormat'])) { $clean['countdownFormat'] = in_array((string) $el['countdownFormat'], array('msf', 'ms', 'hms', 'dhms'), true) ? (string) $el['countdownFormat'] : 'msf'; }
        if (isset($el['redirectUrl']) && !is_array($el['redirectUrl'])) { $clean['redirectUrl'] = esc_url_raw((string) $el['redirectUrl']); }
        return $clean;
    }

    /** True when the builder may offer the element: licence active, or the type was released as free. */
    public static function available($type) {
        if (ZapPopPop_Pro_Gate::unlocked()) {
            return true;
        }
        return in_array($type, (array) apply_filters('zappoppop_pro_free_elements', array()), true);
    }

    public static function decomposed() {
        if (!class_exists('ZapPopPop_Front_Decomposed_26')) {
            $file = ZAPPOPPOP_PATH . 'includes/front/elements/class-front-decomposed-26.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
        return class_exists('ZapPopPop_Front_Decomposed_26');
    }

    /* ---------------------------------------------------------------- visitor side */

    /** Core calls this filter for element types it has no case for; the result is already escaped HTML. */
    public static function render($html, $type, $el, $ctx) {
        if (is_string($html) && $html !== '') {
            return $html;
        }
        $classes = self::classes();
        $key = (string) $type;
        if (!isset($classes[$key])) {
            $key = strtolower(trim($key));
            if (!in_array($key, array('imageselect', 'tile'), true)) {
                return $html;
            }
        }
        $cls = $classes[$key];
        return $cls::render((array) $el, (array) $ctx);
    }

    public static function front_assets() {
        wp_enqueue_script('zappoppop-pro-front-elements', ZAPPOPPOP_PRO_URL . 'assets/js/front/elements.js', array('jquery', 'zappoppop-front-form-js'), ZAPPOPPOP_PRO_VERSION, true);
        wp_enqueue_script('zappoppop-pro-gamify', ZAPPOPPOP_PRO_URL . 'assets/js/front/gamify.js', array('jquery'), ZAPPOPPOP_PRO_VERSION, true);
    }

    /* ---------------------------------------------------------------- builder side */

    /** Builder-side behaviour of the Pro elements; registers in the core extension store. */
    public static function builder_assets() {
        wp_enqueue_script(
            'zappoppop-pro-builder-elements',
            ZAPPOPPOP_PRO_URL . 'assets/js/builder/elements.js',
            array('jquery', 'zappoppop-builder-element-ext-js', 'zappoppop-builder-canvas-js', 'zappoppop-builder-inspector-js', 'zappoppop-builder-elements-registry'),
            ZAPPOPPOP_PRO_VERSION,
            true
        );
    }

    public static function ribbon() {
        include ZAPPOPPOP_PRO_PATH . 'templates/builder/ribbon-tools.php';
    }

    public static function panels() {
        foreach (self::classes() as $type => $cls) {
            $file = ZAPPOPPOP_PRO_PATH . 'templates/builder/elements/' . $cls::panel_file();
            if (self::available($type) && file_exists($file)) {
                include $file;
            }
        }
    }

    public static function layer_elements($list) {
        return self::insert($list, function ($type, $cls) {
            return $cls::label();
        });
    }

    public static function form_types($list) {
        $list = (array) $list;
        foreach (self::classes() as $type => $cls) {
            if ($cls::is_form() && self::available($type) && !in_array($type, $list, true)) {
                $list[] = $type;
            }
        }
        return $list;
    }

    public static function style_layout($map) {
        $map = (array) $map;
        foreach (self::classes() as $type => $cls) {
            if (self::available($type)) {
                $map[$type] = $cls::style();
            }
        }
        return $map;
    }

    /** Adds the "Rating Data" row to the Data tab of the layer settings. */
    public static function catalogue($cat) {
        $cat = (array) $cat;
        if (self::available('rating')) {
            $row = array(
                'key'      => 'rating_data',
                'label'    => __('Rating Data', 'zappoppop-pro'),
                'sel'      => '#insp-rating-data',
                'native'   => array('rating'),
                'd'        => 'block',
                'rows'     => array(),
                'per_type' => false,
            );
            $cat['data'] = array_merge(array($row), isset($cat['data']) ? (array) $cat['data'] : array());
        }
        return $cat;
    }

    /** ZPP_PRO_GAMIFY_DEFAULTS: built-in props for a freshly-dropped Spin Wheel / Scratch Card / Countdown so each works at once. */
    public static function factory_defaults($out) {
        $out = (array) $out;
        if (self::available('wheel')) {
            $out['wheel'] = array('basic' => array('slices' => '10% OFF, FREE SHIPPING, 25% OFF, TRY AGAIN, 5% OFF, JACKPOT', 'btnText' => 'SPIN', 'winMsg' => 'Congratulations! You won {prize}!', 'width' => 280, 'height' => 280));
        }
        if (self::available('scratch')) {
            $out['scratch'] = array('basic' => array('prizeText' => 'YOU WON 25% OFF! CODE: WIN25', 'foilColor' => '#b4a26a', 'revealPct' => 45, 'width' => 320, 'height' => 130), 'style' => array('bgColor' => '#fff7e6', 'borderRadius' => 12));
        }
        if (self::available('countdown')) {
            $out['countdown'] = array('basic' => array('countdownSeconds' => 900, 'expireAction' => 'none', 'countdownFormat' => 'msf', 'width' => 240, 'height' => 60), 'style' => array('bgColor' => '#111827', 'color' => '#ffffff', 'borderRadius' => 10, 'fontSize' => 26));
        }
        return $out;
    }

    /** Inserts each available element after its anchor element, appending any whose anchor is missing. */
    protected static function insert($list, $value) {
        $list = (array) $list;
        $add  = array();
        foreach (self::classes() as $type => $cls) {
            if (self::available($type) && !isset($list[$type])) {
                $add[$cls::after()][$type] = call_user_func($value, $type, $cls);
            }
        }
        $out = array();
        foreach ($list as $k => $v) {
            $out[$k] = $v;
            if (isset($add[$k])) {
                $out = array_merge($out, $add[$k]);
                unset($add[$k]);
            }
        }
        foreach ($add as $group) {
            $out = array_merge($out, $group);
        }
        return $out;
    }
}
