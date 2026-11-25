/* =====================================================================
   File: medicare/assets/js/main.js
   jQuery behaviour for every page: toasts, add-to-cart, wishlist toggle,
   live search suggestions, testimonial slider, scroll-top.
   Endpoints used: ajax/cart.php, ajax/wishlist.php,
   ajax/search-suggest.php  (CSRF token read from <meta name="csrf-token">).
   ===================================================================== */
$(function () {
    var BASE = (window.MC && window.MC.base) || '/medicare/';
    $.ajaxSetup({ headers: { 'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content') } });

    /* ---------- toast ---------- */
    function toast(message, type) {
        var icon = type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
        var $t = $('<div class="toast align-items-center ' + (type || 'success') + '" role="alert">' +
                   '<div class="toast-body"><i class="fa-solid ' + icon + '"></i><span></span>' +
                   '<button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="toast"></button></div></div>');
        $t.find('span').text(message);               // .text() keeps it XSS-safe
        $('#toastBox').append($t);
        var t = new bootstrap.Toast($t[0], { delay: 3500 });
        $t.on('hidden.bs.toast', function () { $t.remove(); });
        t.show();
    }
    window.mcToast = toast;

    function ajaxError(xhr) {
        var msg = 'Something went wrong. Please try again.';
        if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
        return msg;
    }

    /* ---------- add to cart ---------- */
    $(document).on('click', '.js-add-to-cart', function () {
        var $btn = $(this), qty = parseInt($btn.data('qty'), 10) || 1;
        if ($btn.hasClass('loading')) return;
        $btn.addClass('loading');
        $.post(BASE + 'ajax/cart.php', { action: 'add', product_id: $btn.data('id'), quantity: qty }, null, 'json')
            .done(function (r) {
                $('.js-cart-count').text(r.cart_count);
                toast(r.message, 'success');
            })
            .fail(function (xhr) { toast(ajaxError(xhr), 'error'); })
            .always(function () { $btn.removeClass('loading'); });
    });

    /* ---------- wishlist ---------- */
    $(document).on('click', '.js-wishlist', function () {
        var $btn = $(this);
        $.post(BASE + 'ajax/wishlist.php', { product_id: $btn.data('id') }, null, 'json')
            .done(function (r) {
                $btn.toggleClass('active', r.added);
                $btn.find('i').toggleClass('fa-solid', r.added).toggleClass('fa-regular', !r.added);
                $('.js-wish-count').text(r.wishlist_count);
                toast(r.message, 'success');
            })
            .fail(function (xhr) {
                var r = xhr.responseJSON || {};
                toast(ajaxError(xhr), 'error');
                if (r.login_required && r.redirect) setTimeout(function () { window.location = r.redirect; }, 1300);
            });
    });

    /* ---------- live search suggestions ---------- */
    var searchTimer = null, $sug = $('#searchSuggest');
    $('#searchInput').on('input', function () {
        var q = $.trim($(this).val());
        clearTimeout(searchTimer);
        if (q.length < 2) { $sug.addClass('d-none').empty(); return; }
        searchTimer = setTimeout(function () {
            $.getJSON(BASE + 'ajax/search-suggest.php', { q: q }, function (r) {
                $sug.empty();
                if (!r.results.length) {
                    $sug.append($('<div class="ss-empty"></div>').text('No medicines found for "' + q + '"'));
                } else {
                    $.each(r.results, function (_, p) {
                        var $a = $('<a></a>').attr('href', p.url);
                        $a.append($('<img>').attr({ src: p.image, alt: '' }));
                        $a.append($('<div></div>').append($('<span></span>').text(p.name)).append($('<small></small>').text(p.pack || '')));
                        $a.append($('<span class="ss-price"></span>').text(p.price));
                        $sug.append($a);
                    });
                }
                $sug.removeClass('d-none');
            });
        }, 250);
    });
    $(document).on('click', function (e) {
        if (!$(e.target).closest('#searchForm').length) $sug.addClass('d-none');
    });
    $('#searchForm').on('submit', function (e) {
        if (!$.trim($('#searchInput').val())) e.preventDefault();   // ignore empty searches
    });

    /* ---------- dynamic category carousel ---------- */
    var catGrid = document.getElementById('categoryGrid');
    if (catGrid) {
        var catPrev = document.getElementById('catPrev');
        var catNext = document.getElementById('catNext');
        var catStep = function () {
            var card = catGrid.querySelector('.cat-card');
            return card ? card.getBoundingClientRect().width + 12 : 144;
        };
        var catUpdate = function () {
            var max = catGrid.scrollWidth - catGrid.clientWidth - 2;
            if (catPrev) catPrev.disabled = catGrid.scrollLeft <= 2;
            if (catNext) catNext.disabled = catGrid.scrollLeft >= max;
        };
        if (catNext) catNext.addEventListener('click', function () {
            catGrid.scrollBy({ left: catStep() * 2, behavior: 'smooth' });
        });
        if (catPrev) catPrev.addEventListener('click', function () {
            catGrid.scrollBy({ left: -catStep() * 2, behavior: 'smooth' });
        });
        catGrid.addEventListener('scroll', catUpdate, { passive: true });
        window.addEventListener('resize', catUpdate);
        catUpdate();
    }

    /* ---------- testimonial slider (scroll-snap + arrows + autoplay) ---------- */
    var track = document.getElementById('testiTrack');
    if (track) {
        var step = function () {
            var c = track.firstElementChild;
            return c ? c.getBoundingClientRect().width + 24 : 300;
        };
        var go = function (dir) {
            var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 5;
            if (dir > 0 && atEnd) track.scrollTo({ left: 0, behavior: 'smooth' });
            else if (dir < 0 && track.scrollLeft <= 5) track.scrollTo({ left: track.scrollWidth, behavior: 'smooth' });
            else track.scrollBy({ left: dir * step(), behavior: 'smooth' });
        };
        $('#testiNext').on('click', function () { go(1); });
        $('#testiPrev').on('click', function () { go(-1); });
        var auto = setInterval(function () { go(1); }, 5500);
        $('.testi-wrap').on('mouseenter', function () { clearInterval(auto); })
                        .on('mouseleave', function () { auto = setInterval(function () { go(1); }, 5500); });
    }

    /* ---------- scroll to top ---------- */
    var $top = $('#scrollTop');
    $(window).on('scroll', function () { $top.toggleClass('show', $(this).scrollTop() > 300); });
    $top.on('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
});
