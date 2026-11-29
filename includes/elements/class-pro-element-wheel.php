<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Spin Wheel: palette button, inspector panel and visitor markup. The runtime lives in assets/js/front/gamify.js.
 */
class ZapPopPop_Pro_Element_Wheel {

    const TYPE = 'wheel';
    const DEFAULT_SLICES = '10% OFF, FREE SHIPPING, 25% OFF, TRY AGAIN, 5% OFF, JACKPOT';

    public static function label() {
        return __('Spin Wheel', 'zappoppop-pro');
    }

    public static function after() {
        return 'progress';
    }

    public static function is_form() {
        return false;
    }

    public static function style() {
        return 'opacity bg padding border shadow css';
    }

    public static function panel_file() {
        return 'elem-27-wheel.php';
    }

    public static function render(array $el, array $ctx) {
        $anim_class = $ctx['anim_class'];
        $style_attr = $ctx['style_attr'];
        $slices_raw = ZapPopPop_Pro_Gamify::text($el, 'slices', self::DEFAULT_SLICES);
        $btn   = ZapPopPop_Pro_Gamify::text($el, 'btnText', __('SPIN', 'zappoppop-pro'));
        $win   = ZapPopPop_Pro_Gamify::text($el, 'winMsg', __('Congratulations! You won {prize}!', 'zappoppop-pro'));
        $size  = max(80, min((int) round((float) (isset($el['width']) ? $el['width'] : 280)), (int) round((float) (isset($el['height']) ? $el['height'] : 280))));
        $dur   = ZapPopPop_Pro_Gamify::int($el, 'wheelDuration', 4, 2, 10);
        $once  = ZapPopPop_Pro_Gamify::flag($el, 'wheelOnce', true);
        $txt   = ZapPopPop_Pro_Gamify::hex(isset($el['wheelTextColor']) ? $el['wheelTextColor'] : '', '#ffffff');
        $bbg   = ZapPopPop_Pro_Gamify::hex(isset($el['wheelBtnBg']) ? $el['wheelBtnBg'] : '', '#ffffff');
        $bfg   = ZapPopPop_Pro_Gamify::hex(isset($el['wheelBtnColor']) ? $el['wheelBtnColor'] : '', '#111827');
        $ptr   = ZapPopPop_Pro_Gamify::hex(isset($el['wheelPointerColor']) ? $el['wheelPointerColor'] : '', '#111827');
        $cols  = ZapPopPop_Pro_Gamify::colors(isset($el['wheelColors']) ? $el['wheelColors'] : '');
        return '<div class="zappoppop-layer-item zappoppop-element zappoppop-wheel-wrapper ' . $anim_class . '" data-wheel-duration="' . $dur . '" data-wheel-once="' . ($once ? '1' : '0') . '" data-wheel-win="' . esc_attr($win) . '" style="' . $style_attr . ';position:relative;display:flex;align-items:center;justify-content:center;overflow:visible;">'
            . '<canvas class="zappoppop-wheel-canvas" width="' . $size . '" height="' . $size . '" data-slices="' . esc_attr($slices_raw) . '" data-colors="' . esc_attr(implode(',', $cols)) . '" data-text="' . esc_attr($txt) . '" style="width:' . $size . 'px;height:' . $size . 'px;max-width:100%;max-height:100%;border-radius:50%;display:block;"></canvas>'
            . '<input type="hidden" name="prize">'
            . '<div style="position:absolute;top:-2px;left:50%;transform:translateX(-50%);width:0;height:0;border-left:9px solid transparent;border-right:9px solid transparent;border-top:15px solid ' . esc_attr($ptr) . ';z-index:3;"></div>'
            . '<button type="button" class="zappoppop-wheel-spin-btn" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:38%;height:38%;border-radius:50%;background:' . esc_attr($bbg) . ';border:none;box-shadow:0 2px 8px rgba(0,0,0,0.3);font-weight:800;font-size:12px;color:' . esc_attr($bfg) . ';cursor:pointer;line-height:1.1;padding:4px;">' . esc_html($btn) . '</button>'
            . '<div class="zappoppop-wheel-result" role="status" aria-live="polite" style="display:none;position:absolute;left:8%;right:8%;bottom:6%;z-index:4;background:rgba(17,24,39,.92);color:#fff;border-radius:10px;padding:8px 10px;text-align:center;font-weight:800;font-size:13px;line-height:1.3;"></div>'
            . '</div>';
    }
}
