/* ZapPopPop Pro > Generate with AI (on the Popups Library page): generate, apply changes, try another design. */
(function ($) {
    'use strict';
    var C = window.zappoppopProAi || {}, T = C.i18n || {}, lastSpec = '', busy = false;
    var changes = [], undo = []; /* changes = applied change notes (bullets); undo = removed bullets waiting to be reverted */
    var $all = '#zpp-pro-ai-go, #zpp-pro-ai-refine-go, #zpp-pro-ai-another';
    function esc(s) { return $('<div>').text(String(s)).html(); }

    function renderHist() {
        var $ul = $('#zpp-pro-ai-hist').empty();
        $.each(changes, function (i, t) {
            var lbl = T.removeChange || 'Remove this change';
            $ul.append($('<li></li>').append($('<span></span>').text(t)).append($('<button type="button" class="zpp-ai-hist-x"></button>').attr({ 'data-i': i, title: lbl, 'aria-label': lbl + ': ' + t }).html('&times;')));
        });
        $ul.prop('hidden', !changes.length);
        $('#zpp-pro-ai-hist-note').prop('hidden', !undo.length);
    }

    function run(mode) {
        var brief = $.trim($('#zpp-pro-ai-brief').val()), change = $.trim($('#zpp-pro-ai-change').val()), $r = $('#zpp-pro-ai-result'), data;
        if (busy) { return; }
        if (mode === 'refine' ? (!change && !undo.length) : !brief) { $r.attr('class', 'zpp-ai-result is-error').text(mode === 'refine' ? (T.emptyChange || T.empty) : T.empty); return; }
        if (mode !== 'new' && !lastSpec) { $r.attr('class', 'zpp-ai-result is-error').text(T.nospec || T.error); return; }
        data = { action: 'zappoppop_pro_ai_generate', nonce: C.nonce, mode: mode, brief: brief, size: $('#zpp-pro-ai-size').val() };
        if (mode !== 'new') { data.spec = lastSpec; data.changes = JSON.stringify(changes); }
        if (mode === 'refine') { data.change = change; data.revert = JSON.stringify(undo); }
        busy = true;
        $($all).prop('disabled', true);
        $('.zpp-ai-hist-x').prop('disabled', true);
        $r.attr('class', 'zpp-ai-result').text(T.working);
        $.ajax({ url: C.ajax_url, method: 'POST', timeout: 200000, data: data })
            .done(function (res) {
                var d = res && res.data ? res.data : {}, html;
                if (!res || !res.success) { $r.attr('class', 'zpp-ai-result is-error').html('<strong>' + esc(d.message || T.error) + '</strong>'); return; }
                lastSpec = d.spec || '';
                if (mode === 'new') { changes = []; undo = []; }
                else if (mode === 'refine') { if (change) { changes.push(change); } undo = []; }
                else { undo = []; }
                html = '<strong>' + esc(T.done) + '</strong>';
                if (d.warnings && d.warnings.length) {
                    html += '<div class="zpp-ai-warn"><span>' + esc(T.warnings) + '</span><ul>';
                    $.each(d.warnings, function (i, w) { html += '<li>' + esc(w) + '</li>'; });
                    html += '</ul></div>';
                }
                if (d.preview_url) { html += '<div class="zpp-ai-prev"></div>'; }
                if (d.edit_url) { html += '<p><a class="button button-primary" href="' + esc(d.edit_url) + '">' + esc(T.open) + '</a></p>'; }
                $r.attr('class', 'zpp-ai-result ' + (d.warnings && d.warnings.length ? 'is-warn' : 'is-ok')).html(html);
                if (d.preview_url) {
                    $r.find('.zpp-ai-prev').append($('<iframe>').attr({ src: d.preview_url, title: T.preview || 'Popup preview', loading: 'lazy' }).css('height', Math.max(320, Math.min(720, (parseInt(d.height, 10) || 400) + 80)) + 'px'));
                }
                if (lastSpec) { $('#zpp-pro-ai-refine').prop('hidden', false); }
                if (mode === 'refine') { $('#zpp-pro-ai-change').val(''); }
            })
            .fail(function (x) {
                var m = x && x.responseJSON && x.responseJSON.data && x.responseJSON.data.message;
                $r.attr('class', 'zpp-ai-result is-error').text(m || T.error);
            })
            .always(function () { busy = false; $($all).prop('disabled', false); renderHist(); });
    }

    $(document).on('click', '.zpp-ai-hist-x', function (e) {
        var i = parseInt($(this).attr('data-i'), 10);
        e.preventDefault();
        if (busy || isNaN(i) || !changes[i]) { return; }
        undo.push(changes.splice(i, 1)[0]);
        renderHist();
    });
    $('#zpp-pro-ai-go').on('click', function () { lastSpec = ''; $('#zpp-pro-ai-refine').prop('hidden', true); run('new'); });
    $('#zpp-pro-ai-refine-go').on('click', function () { run('refine'); });
    $('#zpp-pro-ai-another').on('click', function () { run('another'); });
})(jQuery);
