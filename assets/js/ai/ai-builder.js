/* ZapPopPop Pro > Builder > Generate with AI modal: generate, apply changes (with a removable change history), try another, preview, open in builder. ES5. */
(function ($) {
    'use strict';
    var C = window.zappoppopProAiB || {}, T = C.i18n || {}, lastSpec = '', editUrl = '', busy = false;
    var changes = [], undo = []; /* changes = applied change notes (bullets); undo = removed bullets waiting to be reverted */
    var BTNS = '#zpp-aib-go, #zpp-aib-refine-go, #zpp-aib-another';

    function esc(s) { return $('<div>').text(String(s)).html(); }
    function $m() { return $('#zpp-aib-modal'); }
    function open() { $m().css('display', 'flex'); setTimeout(function () { $('#zpp-aib-brief').trigger('focus'); }, 30); }
    function close() { $m().hide(); }
    function sameOrigin(u) { return typeof u === 'string' && u.indexOf(window.location.origin + '/') === 0; }

    /* ZPP_AIB_USAGE: footer counter (used / limit) from the server's answer */
    function setUsage(u) {
        if (!u || typeof u.used === 'undefined') { return; }
        $('#zpp-aib-used').text(parseInt(u.used, 10) || 0);
        $('#zpp-aib-limit').text(parseInt(u.limit, 10) || 0);
        $('#zpp-aib-usage').toggleClass('is-full', (parseInt(u.used, 10) || 0) >= (parseInt(u.limit, 10) || 1));
    }

    function renderHist() {
        var $ul = $('#zpp-aib-hist').empty();
        $.each(changes, function (i, t) {
            var $x = $('<button type="button" class="zpp-aib-hist-x"></button>').attr({ 'data-i': i, title: T.removeChange || 'Remove this change', 'aria-label': (T.removeChange || 'Remove this change') + ': ' + t }).html('&times;');
            $ul.append($('<li></li>').append($('<span></span>').text(t)).append($x));
        });
        $ul.prop('hidden', !changes.length);
        $('#zpp-aib-hist-note').prop('hidden', !undo.length);
    }

    function run(mode) {
        var brief = $.trim($('#zpp-aib-brief').val()), change = $.trim($('#zpp-aib-change').val()), $r = $('#zpp-aib-result'), data;
        if (busy) { return; }
        if (mode === 'refine' ? (!change && !undo.length) : !brief) { $r.attr('class', 'zpp-aib-result is-error').text(mode === 'refine' ? (T.emptyChange || T.empty) : T.empty); return; }
        if (mode !== 'new' && !lastSpec) { $r.attr('class', 'zpp-aib-result is-error').text(T.nospec || T.error); return; }
        data = { action: 'zappoppop_pro_ai_generate', nonce: C.nonce, mode: mode, brief: brief, size: $('#zpp-aib-size').val() };
        if (mode !== 'new') { data.spec = lastSpec; data.changes = JSON.stringify(changes); }
        if (mode === 'refine') { data.change = change; data.revert = JSON.stringify(undo); }
        busy = true;
        $(BTNS).prop('disabled', true);
        $('#zpp-aib-send').prop('disabled', true);
        $('.zpp-aib-hist-x').prop('disabled', true);
        $r.attr('class', 'zpp-aib-result is-busy').text(T.working);
        $.ajax({ url: C.ajax_url, method: 'POST', timeout: 200000, data: data })
            .done(function (res) {
                var d = res && res.data ? res.data : {}, html;
                setUsage(d.usage);
                if (!res || !res.success) { $r.attr('class', 'zpp-aib-result is-error').html('<strong>' + esc(d.message || T.error) + '</strong>'); $('#zpp-aib-send').prop('disabled', !editUrl); return; }
                lastSpec = d.spec || '';
                editUrl = sameOrigin(d.edit_url) ? d.edit_url : '';
                if (mode === 'new') { changes = []; undo = []; }
                else if (mode === 'refine') { if (change) { changes.push(change); } undo = []; }
                else { undo = []; }
                html = '<strong>' + esc(T.done) + '</strong>';
                if (d.warnings && d.warnings.length) {
                    html += '<div class="zpp-aib-warn"><span>' + esc(T.warnings) + '</span><ul>';
                    $.each(d.warnings, function (i, w) { html += '<li>' + esc(w) + '</li>'; });
                    html += '</ul></div>';
                }
                if (d.preview_url) { html += '<div class="zpp-aib-prev"></div>'; }
                $r.attr('class', 'zpp-aib-result ' + (d.warnings && d.warnings.length ? 'is-warn' : 'is-ok')).html(html);
                if (d.preview_url && sameOrigin(d.preview_url)) {
                    $r.find('.zpp-aib-prev').append($('<iframe>').attr({ src: d.preview_url, title: T.preview || 'Popup preview' }).css('height', Math.max(300, Math.min(560, (parseInt(d.height, 10) || 400) + 60)) + 'px'));
                }
                if (lastSpec) { $('#zpp-aib-refine').prop('hidden', false); }
                if (mode === 'refine') { $('#zpp-aib-change').val(''); }
                $('#zpp-aib-send').prop('disabled', !editUrl);
            })
            .fail(function (x) {
                var m = x && x.responseJSON && x.responseJSON.data && x.responseJSON.data.message;
                setUsage(x && x.responseJSON && x.responseJSON.data && x.responseJSON.data.usage);
                $r.attr('class', 'zpp-aib-result is-error').text(m || T.error);
                $('#zpp-aib-send').prop('disabled', !editUrl);
            })
            .always(function () { busy = false; $(BTNS).prop('disabled', false); renderHist(); });
    }

    $(function () {
        $(document)
            .on('click.zppAib', '#zpp-aib-open', function (e) { if ($(this).hasClass('is-locked')) { return; } e.preventDefault(); open(); })
            .on('click.zppAib', '#zpp-aib-close, #zpp-aib-cancel', function (e) { e.preventDefault(); close(); })
            .on('click.zppAib', '#zpp-aib-modal', function (e) { if (e.target === this) { close(); } })
            .on('click.zppAib', '#zpp-aib-go', function () { lastSpec = ''; editUrl = ''; $('#zpp-aib-refine').prop('hidden', true); run('new'); })
            .on('click.zppAib', '#zpp-aib-refine-go', function () { run('refine'); })
            .on('click.zppAib', '#zpp-aib-another', function () { run('another'); })
            .on('click.zppAib', '.zpp-aib-hist-x', function (e) {
                var i = parseInt($(this).attr('data-i'), 10), t;
                e.preventDefault();
                if (busy || isNaN(i) || !changes[i]) { return; }
                t = changes.splice(i, 1)[0];
                undo.push(t);
                renderHist();
            })
            .on('click.zppAib', '#zpp-aib-send', function () {
                if (!editUrl || busy) { return; }
                if (window.confirm(T.leave || 'Open the new popup in the builder?')) { window.location.href = editUrl; }
            })
            .on('keydown.zppAib', function (e) { if (e.which === 27 && $m().is(':visible')) { close(); } });
        /* Typing in the modal must never trigger builder hotkeys (delete, nudge, copy...). */
        $('#zpp-aib-modal').on('keydown keyup keypress', function (e) { if (e.which !== 27) { e.stopPropagation(); } });
    });
})(jQuery);
