/* ZPP_PRO_LIB_CLIENT: store templates in Popups Library (Preview, Download, Refresh). ES5. */
(function ($) {
    'use strict';
    var C = window.zappoppopProLib || {};
    var T = C.i18n || {};

    function post(data) {
        data.nonce = C.nonce;
        return $.post(C.ajax_url, data);
    }

    function msg(r) {
        return (r && r.data && r.data.message) ? r.data.message : (T.failed || '');
    }

    function note(text, ok) {
        $('.zpp-lib-store-note').remove();
        var $n = $('<div class="notice zpp-lib-store-note"><p></p></div>').addClass(ok ? 'notice-success' : 'notice-error');
        $n.find('p').text(text);
        $('.zappoppop-library-wrap').first().prepend($n);
        $('html, body').animate({ scrollTop: 0 }, 150);
    }

    /* Preview: the catalog thumbnail in a light box (no package is downloaded). */
    $(document).on('click', '.zpp-lib-store-preview', function () {
        var src = $(this).attr('data-image') || '';
        if (!src) { return; }
        $('.zpp-lib-lightbox').remove();
        var $box = $('<div class="zpp-lib-lightbox" role="dialog" aria-modal="true"><div class="zpp-lib-lightbox-in"><button type="button" class="button zpp-lib-lightbox-x"></button><img alt=""></div></div>');
        $box.find('img').attr('src', src);
        $box.find('.zpp-lib-lightbox-x').text(T.close || 'Close');
        $('body').append($box);
        $box.find('.zpp-lib-lightbox-x').trigger('focus');
    });
    $(document).on('click', '.zpp-lib-lightbox', function (e) {
        if (e.target === this || $(e.target).hasClass('zpp-lib-lightbox-x')) { $(this).remove(); }
    });
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' || e.keyCode === 27) { $('.zpp-lib-lightbox').remove(); }
    });

    /* Download: store -> My Templates. */
    $(document).on('click', '.zpp-lib-store-dl', function () {
        var $b = $(this);
        if ($b.prop('disabled')) { return; }
        $b.prop('disabled', true).text(T.downloading || '');
        post({ action: 'zappoppop_pro_lib_download', slug: $b.attr('data-slug') }).done(function (r) {
            if (r && r.success) {
                window.location.reload();
            } else {
                $b.prop('disabled', false).text(T.download || '');
                note(msg(r), false);
            }
        }).fail(function () {
            $b.prop('disabled', false).text(T.download || '');
            note(T.failed || '', false);
        });
    });

    /* Refresh the store list (the server allows one refresh every 30 seconds). */
    $(document).on('click', '#zpp-lib-store-refresh', function () {
        var $b = $(this);
        if ($b.prop('disabled')) { return; }
        $b.prop('disabled', true).text(T.refreshing || '');
        post({ action: 'zappoppop_pro_lib_refresh' }).done(function (r) {
            if (r && r.success) {
                window.location.reload();
            } else {
                $b.prop('disabled', false).text(T.refresh || '');
                note(msg(r), false);
            }
        }).fail(function () {
            $b.prop('disabled', false).text(T.refresh || '');
            note(T.failed || '', false);
        });
    });
})(jQuery);
