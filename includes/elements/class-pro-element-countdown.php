<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Countdown Timer: palette button, inspector panel and visitor markup. The runtime lives in assets/js/front/gamify.js.
 */
class ZapPopPop_Pro_Element_Countdown {

    const TYPE = 'countdown';

    public static function label() {
        return __('Countdown Timer', 'zappoppop-pro');
    }

    public static function after() {
        return 'scratch';
    }

    public static function is_form() {
        return false;
    }

    public static function style() {
        return 'opacity bg typo padding border shadow css';
    }

    public static function panel_file() {
        return 'elem-29-countdown.php';
    }

    public static function render(array $el, array $ctx) {
        $anim_class = $ctx['anim_class'];
        $style_attr = $ctx['style_attr'];
        $sec    = ZapPopPop_Pro_Gamify::int($el, 'countdownSeconds', 900, 0, 31536000);
        $expire = ZapPopPop_Pro_Gamify::choice($el, 'expireAction', array('none', 'close', 'redirect', 'text'), 'none');
        $redir  = isset($el['redirectUrl']) ? esc_url((string) $el['redirectUrl']) : '';
        $format = ZapPopPop_Pro_Gamify::choice($el, 'countdownFormat', array('msf', 'ms', 'hms', 'dhms'), 'msf');
        $label  = ZapPopPop_Pro_Gamify::text($el, 'countdownLabel', '');
        $done   = ZapPopPop_Pro_Gamify::text($el, 'countdownExpiredText', __('Offer ended', 'zappoppop-pro'));
        $icon   = ZapPopPop_Pro_Gamify::flag($el, 'countdownIcon', true);
        $keep   = ZapPopPop_Pro_Gamify::flag($el, 'countdownPersist', false);
        $fs     = ZapPopPop_Pro_Gamify::int($el, 'fontSize', 22, 8, 120);
        $id     = isset($el['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $el['id']) : '';
        return '<div class="zappoppop-layer-item zappoppop-element zappoppop-countdown-timer ' . $anim_class . '" style="' . $style_attr . ';display:flex;align-items:center;justify-content:center;gap:6px;font-family:monospace;font-weight:800;font-size:' . $fs . 'px;">'
            . ($icon ? '<span aria-hidden="true">&#9201;</span> ' : '')
            . ($label !== '' ? '<span class="zappoppop-countdown-label">' . esc_html($label) . '</span> ' : '')
            . '<span class="zappoppop-countdown-num" role="timer" data-seconds="' . $sec . '" data-expire="' . esc_attr($expire) . '" data-redirect="' . esc_attr($redir) . '" data-format="' . esc_attr($format) . '" data-expired-text="' . esc_attr($done) . '" data-persist="' . ($keep ? '1' : '0') . '" data-key="' . esc_attr($id) . '">' . esc_html(self::fmt($sec, $format)) . '</span>'
            . '</div>';
    }

    public static function fmt($s, $format) {
        $s = max(0, (int) $s);
        $p = function ($n) { return str_pad((string) $n, 2, '0', STR_PAD_LEFT); };
        if ($format === 'msf') {
            return $p(floor($s / 60)) . ':' . $p($s % 60) . ':00';
        }
        if ($format === 'dhms') {
            return floor($s / 86400) . 'd ' . $p(floor(($s % 86400) / 3600)) . ':' . $p(floor(($s % 3600) / 60)) . ':' . $p($s % 60);
        }
        if ($format === 'hms') {
            return $p(floor($s / 3600)) . ':' . $p(floor(($s % 3600) / 60)) . ':' . $p($s % 60);
        }
        return $p(floor($s / 60)) . ':' . $p($s % 60);
    }
}
