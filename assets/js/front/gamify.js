/* ZapPopPop Pro: visitor-side runtime for the Spin Wheel, Scratch Card and Countdown Timer elements.
   Markup comes from the Pro element classes; this file only reads their data-* attributes. */
(function (window, $) {
    'use strict';
    if (window.__zppGamify) { return; }
    window.__zppGamify = true;

    var PALETTE = ['#f43f5e', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#14b8a6', '#eab308'];
    var __ = (window.wp && wp.i18n && wp.i18n.__) ? wp.i18n.__ : function (t) { return t; };

    function confetti() {
        var core = window.ZapPopPopFront && window.ZapPopPopFront.Elements;
        if (core && typeof core.triggerConfetti === 'function') { try { core.triggerConfetti(); } catch (e) {} }
    }
    function closePopup($n) {
        $n.closest('.zappoppop-popup-wrap').find('.zappoppop-close-btn, .zappoppop-default-close').first().trigger('click');
    }

    /* ---- Countdown ---- */
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmt(sec, f) {
        if (f === 'msf') { var cs = Math.max(0, Math.round(sec * 100)); return pad(Math.floor(cs / 6000)) + ':' + pad(Math.floor(cs % 6000 / 100)) + ':' + pad(cs % 100); }
        sec = Math.max(0, sec);
        if (f === 'dhms') { return Math.floor(sec / 86400) + 'd ' + pad(Math.floor(sec % 86400 / 3600)) + ':' + pad(Math.floor(sec % 3600 / 60)) + ':' + pad(sec % 60); }
        if (f === 'hms') { return pad(Math.floor(sec / 3600)) + ':' + pad(Math.floor(sec % 3600 / 60)) + ':' + pad(sec % 60); }
        return pad(Math.floor(sec / 60)) + ':' + pad(sec % 60);
    }
    function initCountdowns() {
        $('.zappoppop-countdown-num').each(function () {
            var $n = $(this);
            if ($n.data('zppCd')) { return; }
            $n.data('zppCd', true);
            var total = parseInt($n.attr('data-seconds'), 10);
            if (isNaN(total)) { total = 600; }
            var format = $n.attr('data-format') || 'ms', expire = $n.attr('data-expire') || 'none';
            var redirect = $n.attr('data-redirect') || '', doneText = $n.attr('data-expired-text') || '';
            var key = 'zappoppopCd:' + (window.location.pathname || '') + ':' + ($n.attr('data-key') || '') + ':' + total;
            var endAt = Date.now() + total * 1000;
            if ($n.attr('data-persist') === '1') {
                try {
                    var saved = parseInt(window.localStorage.getItem(key), 10);
                    if (saved && saved > Date.now() - 86400000) { endAt = saved; } else { window.localStorage.setItem(key, String(endAt)); }
                } catch (e) {}
            }
            var timer;
            var fine = (format === 'msf');
            function left() { return fine ? Math.max(0, (endAt - Date.now()) / 1000) : Math.max(0, Math.round((endAt - Date.now()) / 1000)); }
            function paint() { $n.text(fmt(left(), format)); }
            function finish() {
                clearInterval(timer);
                $n.text(expire === 'text' ? doneText : fmt(0, format));
                $n.trigger('zappoppop:countdown_end');
                if (expire === 'redirect' && /^(https?:\/\/|\/)/i.test(redirect)) { window.location.href = redirect; }
                else if (expire === 'close') { closePopup($n); }
            }
            paint();
            if (left() <= 0) { finish(); return; }
            timer = setInterval(function () { if (left() <= 0) { finish(); } else { paint(); } }, fine ? 40 : 1000);
        });
    }

    /* ---- Spin Wheel ---- */
    function parseSlices(raw) {
        var out = [];
        String(raw || '').split(/[\r\n,]+/).forEach(function (part) {
            part = $.trim(part); if (!part) { return; }
            var w = 1, i = part.indexOf('|');
            if (i !== -1) { var n = parseFloat($.trim(part.slice(i + 1))); w = isNaN(n) ? 1 : Math.max(0, n); part = $.trim(part.slice(0, i)); }
            if (part) { out.push({ label: part, weight: w }); }
        });
        return out.slice(0, 12);
    }
    function pickIndex(slices) {
        var sum = 0, i;
        for (i = 0; i < slices.length; i++) { sum += slices[i].weight; }
        if (sum <= 0) { return Math.floor(Math.random() * slices.length); }
        var r = Math.random() * sum;
        for (i = 0; i < slices.length; i++) { r -= slices[i].weight; if (r < 0) { return i; } }
        return slices.length - 1;
    }
    function drawWheel(canvas, slices) {
        var ctx = canvas.getContext('2d'); if (!ctx) { return; }
        var custom = String(canvas.getAttribute('data-colors') || '').split(',').filter(function (c) { return /^#[0-9a-fA-F]{3,8}$/.test($.trim(c)); }).map($.trim);
        var cols = custom.length ? custom : PALETTE, txt = canvas.getAttribute('data-text') || '#ffffff';
        var size = canvas.width || 180, r = size / 2, arc = (2 * Math.PI) / slices.length;
        ctx.clearRect(0, 0, size, size);
        for (var i = 0; i < slices.length; i++) {
            var a0 = i * arc - Math.PI / 2;
            ctx.beginPath(); ctx.moveTo(r, r); ctx.arc(r, r, r - 2, a0, a0 + arc); ctx.closePath();
            ctx.fillStyle = cols[i % cols.length]; ctx.fill();
            ctx.strokeStyle = '#ffffff'; ctx.lineWidth = 2; ctx.stroke();
            ctx.save(); ctx.translate(r, r); ctx.rotate(a0 + arc / 2);
            ctx.textAlign = 'right'; ctx.fillStyle = txt;
            ctx.font = '800 ' + Math.max(9, Math.round(size * 0.05)) + 'px Montserrat, Arial, sans-serif';
            ctx.fillText(slices[i].label.substring(0, 14), r - 12, 4); ctx.restore();
        }
    }
    function initWheels() {
        $('.zappoppop-wheel-canvas').each(function () {
            var canvas = this;
            if ($(canvas).data('zppWheel')) { return; }
            $(canvas).data('zppWheel', true);
            var slices = parseSlices(canvas.getAttribute('data-slices'));
            if (slices.length < 2) { slices = parseSlices('10% OFF, FREE SHIPPING, 25% OFF, TRY AGAIN'); }
            $(canvas).data('zppSlices', slices);
            drawWheel(canvas, slices);
        });
        $('.zappoppop-wheel-spin-btn').each(function () {
            var $btn = $(this);
            if ($btn.data('zppBound')) { return; }
            $btn.data('zppBound', true);
            $btn.on('click', function () {
                if ($btn.data('busy') || ($btn.data('spun') && $btn.closest('.zappoppop-wheel-wrapper').attr('data-wheel-once') === '1')) { return; }
                var $wrap = $btn.closest('.zappoppop-wheel-wrapper'), canvas = $wrap.find('.zappoppop-wheel-canvas')[0];
                if (!canvas) { return; }
                var slices = $(canvas).data('zppSlices'), dur = parseInt($wrap.attr('data-wheel-duration'), 10) || 4;
                dur = Math.max(2, Math.min(10, dur));
                var idx = pickIndex(slices), sliceDeg = 360 / slices.length;
                var jitter = (Math.random() - 0.5) * sliceDeg * 0.6;
                var cur = ($(canvas).data('zppRot') || 0);
                var target = cur + (5 * 360) + (360 - ((idx + 0.5) * sliceDeg + jitter)) - (cur % 360);
                $btn.data('busy', true);
                $(canvas).data('zppRot', target).css({ transition: 'transform ' + dur + 's cubic-bezier(0.15, 0.9, 0.25, 1)', '-webkit-transform': 'rotate(' + target + 'deg)', transform: 'rotate(' + target + 'deg)' });
                setTimeout(function () {
                    var prize = slices[idx].label, $w = $btn.closest('.zappoppop-popup-wrap');
                    $btn.data('busy', false).data('spun', true);
                    $wrap.find('input[name="prize"]').val(prize);
                    $w.find('[data-token="prize"]').text(prize);
                    var msg = ($wrap.attr('data-wheel-win') || '').replace(/\{prize\}/g, prize);
                    if (msg) { $wrap.find('.zappoppop-wheel-result').text(msg).show(); }
                    $wrap.trigger('zappoppop:wheel_win', [prize]);
                    confetti();
                }, dur * 1000 + 100);
            });
        });
    }

    /* ---- Scratch Card ---- */
    function initScratch() {
        $('.zappoppop-scratch-canvas').each(function () {
            var canvas = this;
            if ($(canvas).data('zppScratch')) { return; }
            $(canvas).data('zppScratch', true);
            var ctx = canvas.getContext('2d'); if (!ctx) { return; }
            var w = canvas.width, h = canvas.height;
            var foil = canvas.getAttribute('data-foil') || '#b4a26a', hint = canvas.getAttribute('data-hint') || '';
            var need = (parseInt(canvas.getAttribute('data-reveal'), 10) || 45) / 100;
            var brush = parseInt(canvas.getAttribute('data-brush'), 10) || 16, auto = canvas.getAttribute('data-auto') !== '0';
            ctx.globalCompositeOperation = 'source-over';
            ctx.fillStyle = foil; ctx.fillRect(0, 0, w, h);
            if (hint) {
                ctx.fillStyle = 'rgba(255,255,255,0.9)';
                ctx.font = '800 ' + Math.max(11, Math.round(h * 0.12)) + 'px Montserrat, Arial, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(hint, w / 2, h / 2 + 4);
            }
            var drawing = false, revealed = false;
            function pos(e) {
                var rect = canvas.getBoundingClientRect(), t = e.touches && e.touches[0];
                var cx = t ? t.clientX : e.clientX, cy = t ? t.clientY : e.clientY;
                return { x: (cx - rect.left) * (w / (rect.width || w)), y: (cy - rect.top) * (h / (rect.height || h)) };
            }
            function check() {
                if (revealed) { return; }
                try {
                    var d = ctx.getImageData(0, 0, w, h).data, cleared = 0, n = 0;
                    for (var i = 3; i < d.length; i += 40) { n++; if (d[i] === 0) { cleared++; } }
                    if (n && cleared / n >= need) {
                        revealed = true;
                        var $wrap = $(canvas).closest('.zappoppop-scratch-wrapper');
                        $wrap.find('input[name="prize"]').val($wrap.attr('data-scratch-prize') || '');
                        $wrap.trigger('zappoppop:scratch_revealed');
                        if (auto) { $(canvas).fadeOut(250); }
                        confetti();
                    }
                } catch (err) {}
            }
            function scratch(e) {
                if (!drawing) { return; }
                var p = pos(e);
                ctx.globalCompositeOperation = 'destination-out';
                ctx.beginPath(); ctx.arc(p.x, p.y, brush, 0, Math.PI * 2); ctx.fill();
                check();
            }
            $(canvas).on('mousedown touchstart', function (e) { drawing = true; scratch(e.originalEvent || e); if (e.cancelable) { e.preventDefault(); } });
            $(document).on('mouseup touchend touchcancel', function () { drawing = false; });
            $(canvas).on('mousemove touchmove', function (e) { scratch(e.originalEvent || e); if (drawing && e.cancelable) { e.preventDefault(); } });
        });
    }

    function init() { initCountdowns(); initWheels(); initScratch(); }
    window.ZapPopPopProGamify = { init: init };
    $(init);
    $(document).on('zappoppop:popup_shown zappoppop:popup_opened', function () { setTimeout(init, 30); });
    $(window).on('load', init);
})(window, jQuery);
