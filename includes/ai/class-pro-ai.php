<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generate with AI (Pro): turns a plain-language brief into an inactive draft popup.
 *
 * Uses the platform, model and key saved in core (AI & MCP page). The request is made only when an admin
 * clicks Generate. The reply must be a ZapPopPop spec: it is validated by core, repaired once if it has
 * problems, then compiled and sanitised by core before it is saved as a draft. Nothing is ever published.
 */
class ZapPopPop_Pro_Ai {
    const NONCE = 'zappoppop_pro_ai';

    public static function boot() {
        if (!class_exists('ZapPopPop_Ai_Providers') || !class_exists('ZapPopPop_Ai_Spec')) { return; }
        add_action('admin_footer', array(__CLASS__, 'render_library_modal')); /* ZPP_LIB_AI_BTN: Library top-bar button opens the Builder dialog */
        add_filter('zappoppop_builder_ai_unlocked', array(__CLASS__, 'builder_unlocked')); /* ZPP_PRO_AI_BLD */
        add_action('zappoppop_builder_modals_end', array(__CLASS__, 'render_builder_modal'));
        if (is_admin()) {
            add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'), 30);
            add_action('wp_ajax_zappoppop_pro_ai_generate', array(__CLASS__, 'ajax_generate'));
        }
    }

    protected static function is_page() {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page slug only
        return $page === 'zappoppop-library';
    }

    protected static function is_builder() {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page slug only
        return $page === 'zappoppop-builder';
    }

    public static function render_library_modal() {
        if (self::is_page()) { self::render_builder_modal(); }
    }

    public static function builder_assets() {
        if (!(self::is_builder() || self::is_page()) || !ZapPopPop_Pro_Gate::unlocked() || !current_user_can('manage_options')) { return; }
        wp_enqueue_style('zappoppop-pro-ai-builder-css', ZAPPOPPOP_PRO_URL . 'assets/css/ai/ai-builder.css', array(), ZAPPOPPOP_PRO_VERSION);
        wp_enqueue_script('zappoppop-pro-ai-builder-js', ZAPPOPPOP_PRO_URL . 'assets/js/ai/ai-builder.js', array('jquery'), ZAPPOPPOP_PRO_VERSION, true);
        wp_localize_script('zappoppop-pro-ai-builder-js', 'zappoppopProAiB', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'i18n'     => array(
                'empty'       => __('Describe the popup you want first.', 'zappoppop-pro'),
                'working'     => __('Designing your popup... this can take up to a minute.', 'zappoppop-pro'),
                'done'        => __('Draft popup created.', 'zappoppop-pro'),
                'warnings'    => __('Left for you to check', 'zappoppop-pro'),
                'error'       => __('Something went wrong. Please try again.', 'zappoppop-pro'),
                'preview'     => __('Popup preview', 'zappoppop-pro'),
                'emptyChange' => __('Describe what to change first.', 'zappoppop-pro'),
                'nospec'      => __('Generate a popup first.', 'zappoppop-pro'),
                'leave'       => self::is_page() ? __('Open the new popup in the builder?', 'zappoppop-pro') : __('Open the new popup in the builder? Unsaved changes on this canvas will be lost.', 'zappoppop-pro'),
                'removeChange' => __('Remove this change', 'zappoppop-pro'),
            ),
        ));
    }

    public static function assets() {
        if (self::is_builder() || self::is_page()) { self::builder_assets(); }
        return;
        wp_add_inline_style('zappoppop-library-css', '#zpp-pro-ai-brief{width:100%;box-sizing:border-box}#zpp-pro-ai .zpp-ai-label{display:inline-block;margin:0 8px 0 0}#zpp-pro-ai .zpp-ai-result:empty{display:none}#zpp-pro-ai .zpp-ai-result{border-left:4px solid #c3c4c7;padding:10px 14px;background:#f6f7f7}#zpp-pro-ai .zpp-ai-result.is-ok{border-color:#00a32a;background:#f0f8f2}#zpp-pro-ai .zpp-ai-result.is-warn{border-color:#dba617;background:#fcf9e8}#zpp-pro-ai .zpp-ai-result.is-error{border-color:#d63638;background:#fcf0f1}#zpp-pro-ai .zpp-ai-warn span{display:block;font-weight:700;margin:8px 0 4px}#zpp-pro-ai .zpp-ai-warn ul{margin:0 0 0 18px;list-style:disc}#zpp-pro-ai .zpp-ai-result p{margin:10px 0 0}#zpp-pro-ai .zpp-ai-prev{margin:12px 0 0}#zpp-pro-ai .zpp-ai-prev iframe{display:block;width:100%;border:1px solid #dcdcde;border-radius:3px;background:#f1f5f9}#zpp-pro-ai .zpp-ai-refine{margin:14px 0 0}#zpp-pro-ai .zpp-ai-refine[hidden]{display:none}#zpp-pro-ai #zpp-pro-ai-change{width:100%;box-sizing:border-box}#zpp-pro-ai .zpp-ai-hist{list-style:none;margin:6px 0 8px;padding:0;display:flex;flex-wrap:wrap;gap:4px 16px}#zpp-pro-ai .zpp-ai-hist[hidden],#zpp-pro-ai .zpp-ai-hist-note[hidden]{display:none}#zpp-pro-ai .zpp-ai-hist li{display:inline-flex;align-items:center;gap:6px;margin:0;font-size:12px;line-height:1.4;color:#1d2327}#zpp-pro-ai .zpp-ai-hist li:before{content:"\\2022";color:#2271b1;font-weight:700}#zpp-pro-ai .zpp-ai-hist li span{overflow-wrap:anywhere}#zpp-pro-ai .zpp-ai-hist-x{margin:0;padding:0 2px;border:0;background:transparent;box-shadow:none;color:#787c82;font-size:16px;line-height:1;cursor:pointer}#zpp-pro-ai .zpp-ai-hist-x:hover,#zpp-pro-ai .zpp-ai-hist-x:focus{color:#d63638;outline:none}#zpp-pro-ai .zpp-ai-hist-x[disabled]{opacity:.4;cursor:not-allowed}');
        wp_enqueue_script('zappoppop-pro-ai-js', ZAPPOPPOP_PRO_URL . 'assets/js/ai/ai.js', array('jquery'), ZAPPOPPOP_PRO_VERSION, true);
        wp_localize_script('zappoppop-pro-ai-js', 'zappoppopProAi', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce(self::NONCE),
            'i18n'     => array(
                'empty'    => __('Describe the popup you want first.', 'zappoppop-pro'),
                'working'  => __('Designing your popup... this can take up to a minute.', 'zappoppop-pro'),
                'done'     => __('Draft popup created.', 'zappoppop-pro'),
                'open'     => __('Open in builder', 'zappoppop-pro'),
                'warnings' => __('Left for you to check', 'zappoppop-pro'),
                'error'    => __('Something went wrong. Please try again.', 'zappoppop-pro'),
                'preview'  => __('Popup preview', 'zappoppop-pro'),
                'emptyChange' => __('Describe what to change first.', 'zappoppop-pro'),
                'nospec'   => __('Generate a popup first.', 'zappoppop-pro'),
                'removeChange' => __('Remove this change', 'zappoppop-pro'),
            ),
        ));
    }

    /* ------------------------------------------------------------ page section */
    public static function render() {
        if (!current_user_can('manage_options')) { return; }
        ?>
        <div class="zpp-ai-slot-card" id="zpp-pro-ai">
            <h3><?php esc_html_e('Generate with AI', 'zappoppop-pro'); ?> <span class="zpp-pro-bullet"><?php esc_html_e('PRO', 'zappoppop-pro'); ?></span></h3>
            <?php if (!ZapPopPop_Pro_Gate::unlocked()) : ?>
                <p class="description"><?php esc_html_e('Generate with AI is part of ZapPopPop Pro. Activate your licence to turn a plain-language brief into a draft popup using your own AI key.', 'zappoppop-pro'); ?></p>
                <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=zappoppop-license')); ?>"><?php esc_html_e('Open licence page', 'zappoppop-pro'); ?></a></p>
            <?php else : ?>
                <p class="description"><?php /* translators: %s: URL of the AI & MCP settings page */ echo wp_kses(sprintf(__('Describe the popup in your own words. It uses the AI platform and key saved on the <a href="%s">AI & MCP page</a>, creates an inactive draft, and checks the layout for overlaps before saving. Usage is billed to your own AI account.', 'zappoppop-pro'), esc_url(admin_url('admin.php?page=zappoppop-ai'))), array('a' => array('href' => array()))); ?></p>
                <textarea id="zpp-pro-ai-brief" rows="5" maxlength="1200" placeholder="<?php echo esc_attr__('Example: A 300x600 sneaker drop popup with a countdown, one email field and a neon green button on a black background.', 'zappoppop-pro'); ?>"></textarea>
                <p>
                    <label class="zpp-ai-label" for="zpp-pro-ai-size"><?php esc_html_e('Size', 'zappoppop-pro'); ?></label>
                    <select id="zpp-pro-ai-size">
                        <option value=""><?php esc_html_e('Let the AI choose', 'zappoppop-pro'); ?></option>
                        <option value="300x600">300 x 600</option>
                        <option value="336x280">336 x 280</option>
                        <option value="120x240">120 x 240</option>
                        <option value="600x400">600 x 400</option>
                    </select>
                    <button type="button" class="button button-primary" id="zpp-pro-ai-go"><?php esc_html_e('Generate draft popup', 'zappoppop-pro'); ?></button>
                </p>
                <div id="zpp-pro-ai-result" class="zpp-ai-result" aria-live="polite"></div>
                <div id="zpp-pro-ai-refine" class="zpp-ai-refine" hidden>
                    <label for="zpp-pro-ai-change"><strong><?php esc_html_e('Want changes?', 'zappoppop-pro'); ?></strong></label>
                    <ul id="zpp-pro-ai-hist" class="zpp-ai-hist" aria-label="<?php esc_attr_e('Changes so far', 'zappoppop-pro'); ?>" hidden></ul>
                    <p id="zpp-pro-ai-hist-note" class="description zpp-ai-hist-note" hidden><?php esc_html_e('Removed changes will be undone the next time you click Apply changes.', 'zappoppop-pro'); ?></p>
                    <textarea id="zpp-pro-ai-change" rows="2" maxlength="600" placeholder="<?php echo esc_attr__('Example: make the button bigger and use a darker background.', 'zappoppop-pro'); ?>"></textarea>
                    <p>
                        <button type="button" class="button button-primary" id="zpp-pro-ai-refine-go"><?php esc_html_e('Apply changes', 'zappoppop-pro'); ?></button>
                        <button type="button" class="button" id="zpp-pro-ai-another"><?php esc_html_e('Try another design', 'zappoppop-pro'); ?></button>
                    </p>
                    <p class="description"><?php esc_html_e('Each result is saved as its own inactive draft, so earlier versions stay in your popups list.', 'zappoppop-pro'); ?></p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /* ------------------------------------------------------------ builder button + modal */
    public static function builder_unlocked($on) {
        return (current_user_can('manage_options') && ZapPopPop_Pro_Gate::unlocked()) ? true : (bool) $on;
    }

    public static function render_builder_modal() {
        if (!current_user_can('manage_options') || !ZapPopPop_Pro_Gate::unlocked()) { return; }
        ?>
        <div class="zpp-aib-backdrop" id="zpp-aib-modal" style="display:none;">
            <div class="zpp-aib-dlg" role="dialog" aria-modal="true" aria-labelledby="zpp-aib-title">
                <div class="zpp-aib-hd">
                    <h3 id="zpp-aib-title"><?php esc_html_e('Generate with AI', 'zappoppop-pro'); ?> <span class="zpp-pro-bullet"><?php esc_html_e('PRO', 'zappoppop-pro'); ?></span></h3>
                    <button type="button" class="zpp-aib-x" id="zpp-aib-close" aria-label="<?php esc_attr_e('Close', 'zappoppop-pro'); ?>">&times;</button>
                </div>
                <div class="zpp-aib-bd">
                    <p class="zpp-aib-note"><?php /* translators: %s: URL of the AI & MCP settings page */ echo wp_kses(sprintf(__('Describe the popup in your own words. It uses the AI platform and key saved on the <a href="%s" target="_blank" rel="noopener">AI & MCP page</a>, creates an inactive draft, and checks the layout for overlaps before saving. Usage is billed to your own AI account.', 'zappoppop-pro'), esc_url(admin_url('admin.php?page=zappoppop-ai'))), array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))); ?></p>
                    <label class="zpp-aib-l" for="zpp-aib-brief"><?php esc_html_e('Describe your popup', 'zappoppop-pro'); ?></label>
                    <textarea id="zpp-aib-brief" class="zpp-aib-in" rows="4" maxlength="1200" placeholder="<?php echo esc_attr__('Example: A 300x600 sneaker drop popup with a countdown, one email field and a neon green button on a black background.', 'zappoppop-pro'); ?>"></textarea>
                    <div class="zpp-aib-row">
                        <label class="zpp-aib-l" for="zpp-aib-size"><?php esc_html_e('Size', 'zappoppop-pro'); ?></label>
                        <select id="zpp-aib-size" class="zpp-aib-in zpp-aib-sel">
                            <option value=""><?php esc_html_e('Let the AI choose', 'zappoppop-pro'); ?></option>
                            <option value="300x600">300 x 600</option>
                            <option value="336x280">336 x 280</option>
                            <option value="120x240">120 x 240</option>
                            <option value="600x400">600 x 400</option>
                        </select>
                        <button type="button" class="zpp-aib-btn-b zpp-aib-blue" id="zpp-aib-go"><?php esc_html_e('Generate draft popup', 'zappoppop-pro'); ?></button>
                    </div>
                    <div id="zpp-aib-result" class="zpp-aib-result" aria-live="polite"></div>
                    <div id="zpp-aib-refine" class="zpp-aib-refine" hidden>
                        <label class="zpp-aib-l" for="zpp-aib-change"><?php esc_html_e('Want changes?', 'zappoppop-pro'); ?></label>
                        <ul id="zpp-aib-hist" class="zpp-aib-hist" aria-label="<?php esc_attr_e('Changes so far', 'zappoppop-pro'); ?>" hidden></ul>
                        <p id="zpp-aib-hist-note" class="zpp-aib-note" hidden><?php esc_html_e('Removed changes will be undone the next time you click Apply changes.', 'zappoppop-pro'); ?></p>
                        <textarea id="zpp-aib-change" class="zpp-aib-in" rows="2" maxlength="600" placeholder="<?php echo esc_attr__('Example: make the button bigger and use a darker background.', 'zappoppop-pro'); ?>"></textarea>
                        <div class="zpp-aib-row">
                            <button type="button" class="zpp-aib-btn-b zpp-aib-blue" id="zpp-aib-refine-go"><?php esc_html_e('Apply changes', 'zappoppop-pro'); ?></button>
                            <button type="button" class="zpp-aib-btn-b zpp-aib-ghost" id="zpp-aib-another"><?php esc_html_e('Try another design', 'zappoppop-pro'); ?></button>
                        </div>
                        <p class="zpp-aib-note"><?php esc_html_e('Each result is saved as its own inactive draft, so earlier versions stay in your popups list.', 'zappoppop-pro'); ?></p>
                    </div>
                </div>
                <div class="zpp-aib-ft">
                    <?php $zappoppop_use = self::usage(); ?>
                    <span id="zpp-aib-usage" class="zpp-aib-usage<?php echo $zappoppop_use['used'] >= $zappoppop_use['limit'] ? ' is-full' : ''; ?>" title="<?php esc_attr_e('AI requests you made in the last hour. Change the limit on the AI & MCP page.', 'zappoppop-pro'); ?>"><?php esc_html_e('Requests this hour:', 'zappoppop-pro'); ?> <b id="zpp-aib-used"><?php echo (int) $zappoppop_use['used']; ?></b> / <b id="zpp-aib-limit"><?php echo (int) $zappoppop_use['limit']; ?></b></span>
                    <button type="button" class="zpp-aib-btn-b zpp-aib-ghost" id="zpp-aib-cancel"><?php esc_html_e('Close', 'zappoppop-pro'); ?></button>
                    <button type="button" class="zpp-aib-btn-b zpp-aib-green" id="zpp-aib-send" disabled><?php esc_html_e('Open in builder', 'zappoppop-pro'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------ AJAX */
    /* ZPP_PRO_AI_HIST: JSON list of short texts from the modal; capped, every item sanitised. Runs after the nonce + capability check. */
    protected static function text_list($key) {
        $raw = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce is checked in ajax_generate(); JSON string is length-capped, decoded to an array and every item is sanitised below
        $arr = (is_string($raw) && strlen($raw) <= 8000) ? json_decode($raw, true) : array();
        $out = array();
        if (is_array($arr)) {
            foreach (array_slice($arr, 0, 12) as $item) {
                if (!is_string($item)) { continue; }
                $item = sanitize_text_field($item);
                $item = function_exists('mb_substr') ? mb_substr($item, 0, 600) : substr($item, 0, 600);
                if ($item !== '') { $out[] = $item; }
            }
        }
        return $out;
    }

    /* ZPP_PRO_AI_USAGE: live per-user count for the current hour + the saved limit (read only). */
    protected static function usage() {
        $s     = ZapPopPop_Ai_Providers::settings();
        $limit = max(1, (int) $s['hourly_limit']);
        return array('used' => max(0, (int) get_transient('zappoppop_ai_rate_' . get_current_user_id())), 'limit' => $limit);
    }

    protected static function fail($msg, $code = 400) {
        wp_send_json_error(array('message' => wp_strip_all_tags($msg), 'usage' => self::usage()), $code);
    }

    public static function ajax_generate() {
        if (!current_user_can('manage_options')) { self::fail(__('Unauthorized action.', 'zappoppop-pro'), 403); }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) { self::fail(__('Security check failed. Please refresh the page.', 'zappoppop-pro'), 403); }
        if (!ZapPopPop_Pro_Gate::unlocked()) { self::fail(__('A ZapPopPop Pro licence is required.', 'zappoppop-pro'), 403); }
        if (!ZapPopPop_Ai_Spec::enabled()) { self::fail(__('AI access is switched off on the AI & MCP page.', 'zappoppop-pro')); }

        $brief = isset($_POST['brief']) ? sanitize_textarea_field(wp_unslash($_POST['brief'])) : '';
        $brief = function_exists('mb_substr') ? mb_substr($brief, 0, 1200) : substr($brief, 0, 1200);
        /* ZPP_PRO_AI_REFINE: modes new | refine (apply a change note) | another (different concept). The earlier spec comes from the browser, is re-encoded here and is only prompt context. */
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'new';
        $mode = in_array($mode, array('new', 'refine', 'another'), true) ? $mode : 'new';
        if ($brief === '' && $mode !== 'refine') { self::fail(__('Describe the popup you want first.', 'zappoppop-pro')); }
        $prev = '';
        if ($mode !== 'new') {
            $prev_raw = isset($_POST['spec']) ? wp_unslash($_POST['spec']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON string: length-capped, decoded to an array and re-encoded below
            $prev_arr = (is_string($prev_raw) && strlen($prev_raw) <= 40000) ? json_decode($prev_raw, true) : null;
            if (!is_array($prev_arr)) { self::fail(__('The earlier design is missing. Generate a popup first.', 'zappoppop-pro')); }
            $prev = wp_json_encode($prev_arr);
        }
        $change = isset($_POST['change']) ? sanitize_textarea_field(wp_unslash($_POST['change'])) : '';
        $change = function_exists('mb_substr') ? mb_substr($change, 0, 600) : substr($change, 0, 600);
        /* ZPP_PRO_AI_HIST: change history sent by the modal (JSON lists of short texts). Prompt context only. */
        $changes = self::text_list('changes');
        $revert  = self::text_list('revert');
        if ($mode === 'refine' && $change === '' && !$revert) { self::fail(__('Describe what to change first.', 'zappoppop-pro')); }
        $size = isset($_POST['size']) ? sanitize_text_field(wp_unslash($_POST['size'])) : '';
        $size = in_array($size, array('300x600', '336x280', '120x240', '600x400'), true) ? $size : '';

        $creds = ZapPopPop_Ai_Providers::credentials();
        if (is_wp_error($creds)) { self::fail($creds->get_error_message()); }

        $system   = self::system_prompt();
        $size_line = ($size !== '' ? "\nUse exactly this size: " . str_replace('x', ' x ', $size) . ' px.' : '');
        if ($mode === 'refine') {
            $user_msg = "Here is the current popup design as JSON:\n" . $prev . ($brief !== '' ? "\n\nOriginal brief:\n" . $brief : '');
            if ($changes) { $user_msg .= "\n\nChanges the user already asked for (all of them stay applied):\n- " . implode("\n- ", $changes); }
            if ($revert) { $user_msg .= "\n\nThe user removed these earlier changes. Undo them and restore those parts to how the original brief describes them:\n- " . implode("\n- ", $revert); }
            $user_msg .= ($change !== '' ? "\n\nApply this new change" : "\n\nApply the requested undo") . " and return the complete updated JSON object only. Keep everything else the same." . ($change !== '' ? "\n" . $change : '');
        } elseif ($mode === 'another') {
            $user_msg = "Original brief:\n" . $brief . ($changes ? "\n\nThe user also asked for these changes (keep them in the new design):\n- " . implode("\n- ", $changes) : '') . "\n\nAn earlier attempt (JSON):\n" . $prev . "\n\nCreate a clearly different concept and layout for the same brief: a different composition, graphic idea and colour scheme." . $size_line;
        } else {
            $user_msg = "Design this popup:\n" . $brief . $size_line;
        }
        $messages = array(array('role' => 'user', 'content' => $user_msg));

        $text = self::ask($creds, $system, $messages);
        if (is_wp_error($text)) { self::fail($text->get_error_message()); }
        $json = self::extract_json($text);
        $check = ZapPopPop_Ai_Spec::create_draft($json, true);

        if (!$check['ok'] || !empty($check['warnings'])) {
            $problems = array_merge($check['errors'], $check['warnings']);
            $messages[] = array('role' => 'assistant', 'content' => $json !== '' ? $json : $text);
            $messages[] = array('role' => 'user', 'content' => "Fix every problem below and return the complete corrected JSON object only:\n- " . implode("\n- ", array_slice($problems, 0, 20)));
            $text2 = self::ask($creds, $system, $messages);
            if (!is_wp_error($text2)) {
                $json2 = self::extract_json($text2);
                $check2 = ZapPopPop_Ai_Spec::create_draft($json2, true);
                if ($check2['ok']) { $json = $json2; $check = $check2; }
            }
        }
        if (!$check['ok']) {
            self::fail(__('The AI reply was not a usable popup design.', 'zappoppop-pro') . ' ' . implode(' ', array_slice($check['errors'], 0, 3)));
        }
        $r = ZapPopPop_Ai_Spec::create_draft($json, false);
        if (!$r['ok']) { self::fail(implode(' ', $r['errors'])); }
        /* ZPP_PRO_AI_PREVIEW: core's admin-only front-end preview loads the saved draft by uid. */
        $spec = json_decode($json, true);
        $pw = (is_array($spec) && isset($spec['width'])) ? (int) $spec['width'] : 0;
        $ph = (is_array($spec) && isset($spec['height'])) ? (int) $spec['height'] : 0;
        $preview = add_query_arg(array('zappoppop_preview' => $r['uid'], 'zappoppop_frame' => 1, 'zappoppop_t' => time()), home_url('/'));
        wp_send_json_success(array('uid' => $r['uid'], 'spec' => $json, 'mode' => $mode, 'edit_url' => $r['edit_url'], 'preview_url' => esc_url_raw($preview), 'width' => max(100, min(1200, $pw > 0 ? $pw : 400)), 'height' => max(100, min(1200, $ph > 0 ? $ph : 400)), 'warnings' => $r['warnings'], 'provider' => $creds['provider'], 'model' => $creds['model'], 'usage' => self::usage()));
    }

    protected static function system_prompt() {
        $titles = array();
        $list = ZapPopPop_Ai_Abilities::run_list_templates(array());
        foreach (array_slice((array) $list['templates'], 0, 40) as $t) { $titles[] = $t['title']; }
        $s  = ZapPopPop_Ai_Spec::guide();
        $s .= "\n\nReply with ONE JSON object only. No markdown, no code fences, no commentary.";
        if ($titles) { $s .= "\nTemplates that already exist (do not repeat their concept or layout): " . implode('; ', $titles) . '.'; }
        return $s;
    }

    protected static function extract_json($text) {
        $text = is_string($text) ? trim($text) : '';
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        $a = strpos($text, '{'); $b = strrpos($text, '}');
        return ($a === false || $b === false || $b < $a) ? '' : substr($text, $a, $b - $a + 1);
    }

    /* ------------------------------------------------------------ provider calls */
    protected static function rate_ok($creds) {
        $key = 'zappoppop_ai_rate_' . get_current_user_id();
        $n   = (int) get_transient($key);
        if ($n >= (int) $creds['hourly_limit']) { return false; }
        set_transient($key, $n + 1, HOUR_IN_SECONDS);
        return true;
    }

    /** @return string|WP_Error The model's text reply. */
    protected static function ask($creds, $system, array $messages) {
        if (!self::rate_ok($creds)) { return new WP_Error('zappoppop_ai_rate', __('Hourly AI request limit reached. Raise it on the AI & MCP page or try later.', 'zappoppop-pro')); }
        $base = untrailingslashit($creds['base']);
        $max  = (int) $creds['max_tokens'];
        $headers = array('Content-Type' => 'application/json');
        switch ($creds['type']) {
            case 'anthropic':
                $url = $base . '/messages';
                $headers['x-api-key'] = $creds['key']; $headers['anthropic-version'] = '2023-06-01';
                $body = array('model' => $creds['model'], 'max_tokens' => $max, 'system' => $system, 'messages' => $messages);
                break;
            case 'gemini':
                $url = $base . '/models/' . rawurlencode($creds['model']) . ':generateContent';
                $headers['x-goog-api-key'] = $creds['key'];
                $contents = array();
                foreach ($messages as $m) { $contents[] = array('role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => array(array('text' => $m['content']))); }
                $body = array('systemInstruction' => array('parts' => array(array('text' => $system))), 'contents' => $contents,
                    'generationConfig' => array('maxOutputTokens' => $max, 'responseMimeType' => 'application/json'));
                break;
            default: /* openai, openai_compatible */
                $url = $base . '/chat/completions';
                if ($creds['key'] !== '') { $headers['Authorization'] = 'Bearer ' . $creds['key']; }
                $body = array('model' => $creds['model'], 'messages' => array_merge(array(array('role' => 'system', 'content' => $system)), $messages));
                if ($creds['type'] === 'openai') { $body['max_completion_tokens'] = $max; $body['response_format'] = array('type' => 'json_object'); }
                else { $body['max_tokens'] = $max; }
        }
        $args = array('timeout' => 90, 'redirection' => 0, 'headers' => $headers, 'body' => wp_json_encode($body));
        $resp = !empty($creds['local']) ? wp_remote_post($url, $args) : wp_safe_remote_post($url, $args);
        if (is_wp_error($resp)) { return new WP_Error('zappoppop_ai_http', __('Could not reach the AI service.', 'zappoppop-pro') . ' ' . wp_strip_all_tags($resp->get_error_message())); }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300) {
            if ($code === 401 || $code === 403) { return new WP_Error('zappoppop_ai_auth', __('The AI service rejected the API key.', 'zappoppop-pro')); }
            if ($code === 429) { return new WP_Error('zappoppop_ai_quota', __('The AI service is rate limiting this key or the account is out of credit.', 'zappoppop-pro')); }
            $msg = '';
            if (is_array($data)) {
                if (isset($data['error']['message']) && is_string($data['error']['message'])) { $msg = $data['error']['message']; }
                elseif (isset($data['error']) && is_string($data['error'])) { $msg = $data['error']; }
            }
            $msg = sanitize_text_field($msg);
            return new WP_Error('zappoppop_ai_status', sprintf(/* translators: 1: HTTP status code */ __('The AI service returned an error (%1$d).', 'zappoppop-pro'), $code) . ($msg !== '' ? ' ' . substr($msg, 0, 200) : ''));
        }
        /* ZPP_PRO_AI_PARSE: join every text block/part (thinking / thought parts are skipped); keep a short reason for empty replies. */
        $text = '';
        $why  = '';
        if (is_array($data)) {
            if ($creds['type'] === 'anthropic') {
                $types = array();
                $blocks = (isset($data['content']) && is_array($data['content'])) ? $data['content'] : array();
                foreach ($blocks as $blk) {
                    if (!is_array($blk)) { continue; }
                    $types[] = isset($blk['type']) && is_string($blk['type']) ? sanitize_key($blk['type']) : '?';
                    if (isset($blk['type'], $blk['text']) && $blk['type'] === 'text' && is_string($blk['text'])) { $text .= $blk['text']; }
                }
                $why = (isset($data['stop_reason']) && is_string($data['stop_reason']) ? sanitize_key($data['stop_reason']) : '') . ($types ? ' / ' . implode(',', $types) : '');
            } elseif ($creds['type'] === 'gemini') {
                $parts = (isset($data['candidates'][0]['content']['parts']) && is_array($data['candidates'][0]['content']['parts'])) ? $data['candidates'][0]['content']['parts'] : array();
                foreach ($parts as $part) {
                    if (is_array($part) && isset($part['text']) && is_string($part['text']) && empty($part['thought'])) { $text .= $part['text']; }
                }
                $why = (isset($data['candidates'][0]['finishReason']) && is_string($data['candidates'][0]['finishReason'])) ? sanitize_key($data['candidates'][0]['finishReason']) : '';
                if ($why === '' && isset($data['promptFeedback']['blockReason']) && is_string($data['promptFeedback']['blockReason'])) { $why = sanitize_key($data['promptFeedback']['blockReason']); }
            } else {
                if (isset($data['choices'][0]['message']['content']) && is_string($data['choices'][0]['message']['content'])) { $text = $data['choices'][0]['message']['content']; }
                $why = (isset($data['choices'][0]['finish_reason']) && is_string($data['choices'][0]['finish_reason'])) ? sanitize_key($data['choices'][0]['finish_reason']) : '';
            }
        }
        if (trim($text) === '') {
            $hint = (stripos($why, 'max_tokens') !== false || stripos($why, 'length') !== false) ? ' ' . __('The reply hit the token limit. Raise "Maximum tokens per popup" on the AI & MCP page.', 'zappoppop-pro') : '';
            return new WP_Error('zappoppop_ai_empty', __('The AI service returned an empty reply.', 'zappoppop-pro') . ($why !== '' ? ' (' . $why . ')' : '') . $hint);
        }
        return $text;
    }
}
