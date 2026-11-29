<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Scratch Card: palette button, inspector panel and visitor markup. The runtime lives in assets/js/front/gamify.js.
 */
class ZapPopPop_Pro_Element_Scratch {

    const TYPE = 'scratch';

    public static function label() {
        return __('Scratch Card', 'zappoppop-pro');
    }

    public static function after() {
        return 'wheel';
    }

    public static function is_form() {
        return false;
    }

    public static function style() {
        return 'opacity bg typo padding border shadow css';
    }

    public static function panel_file() {
        return 'elem-28-scratch.php';
    }

    public static function render(array $el, array $ctx) {
        $anim_class = $ctx['anim_class'];
        $style_attr = $ctx['style_attr'];
        $prize = ZapPopPop_Pro_Gamify::text($el, 'prizeText', ZapPopPop_Pro_Gamify::text(array('c' => isset($ctx['content']) ? $ctx['content'] : ''), 'c', __('YOU WON 25% OFF!', 'zappoppop-pro')));
        $foil  = ZapPopPop_Pro_Gamify::hex(isset($el['foilColor']) ? $el['foilColor'] : '', '#b4a26a');
        $pct   = ZapPopPop_Pro_Gamify::int($el, 'revealPct', 45, 10, 90);
        $hint  = ZapPopPop_Pro_Gamify::text($el, 'scratchHint', __('SCRATCH HERE', 'zappoppop-pro'));
        $brush = ZapPopPop_Pro_Gamify::int($el, 'scratchBrush', 16, 6, 60);
        $auto  = ZapPopPop_Pro_Gamify::flag($el, 'scratchAutoReveal', true);
        $pcol  = ZapPopPop_Pro_Gamify::hex(isset($el['scratchPrizeColor']) ? $el['scratchPrizeColor'] : '', '#3a2407');
        $fs    = ZapPopPop_Pro_Gamify::int($el, 'fontSize', 14, 8, 72);
        $w     = ZapPopPop_Pro_Gamify::int($el, 'width', 320, 40, 1600);
        $h     = ZapPopPop_Pro_Gamify::int($el, 'height', 130, 40, 1600);
        return '<div class="zappoppop-layer-item zappoppop-element zappoppop-scratch-wrapper ' . $anim_class . '" data-scratch-prize="' . esc_attr($prize) . '" style="' . $style_attr . ';position:relative;overflow:hidden;">'
            . '<div class="zappoppop-scratch-prize" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;text-align:center;padding:8px;color:' . esc_attr($pcol) . ';font-weight:800;font-size:' . $fs . 'px;border-radius:inherit;">' . esc_html($prize) . '</div>'
            . '<input type="hidden" name="prize">'
            . '<canvas class="zappoppop-scratch-canvas" width="' . $w . '" height="' . $h . '" data-foil="' . esc_attr($foil) . '" data-reveal="' . $pct . '" data-hint="' . esc_attr($hint) . '" data-brush="' . $brush . '" data-auto="' . ($auto ? '1' : '0') . '" style="position:absolute;inset:0;width:100%;height:100%;cursor:crosshair;border-radius:inherit;touch-action:none;"></canvas>'
            . '</div>';
    }
}
