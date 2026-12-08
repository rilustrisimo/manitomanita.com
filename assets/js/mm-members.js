/**
 * Members list on the group page (MemberList): loads a member's wishlist and comments when their card is
 * opened (prefetched on hover / touch), "Show all N members" for big groups, and search across all rows.
 * Theme.js opens the popup and triggers 'mm:member-open' with the card and the popup body.
 */
jQuery(function ($) {
    var ajaxUrl = $('#ajax-url').val(), pending = {};

    function load($card) {
        var uid = String($card.attr('data-mm-member') || ''), $d = $card.find('.mm-member-details');
        if (!uid || !$d.length) return $.Deferred().reject('').promise();
        if ($d.attr('data-mm-details') !== '0') return $.Deferred().resolve().promise();
        if (pending[uid]) return pending[uid];

        pending[uid] = $.post(ajaxUrl, { action: 'mm_member_detail', uid: uid, gid: $.trim($('#groupid').text()), key: $('#mm-cards-key').val() })
            .then(function (r) {
                if (!r || !r.success) return $.Deferred().reject(r && r.data).promise();
                $d.html(r.data.html).attr('data-mm-details', '1');
                $card.find('.mm-member__meta').text(r.data.meta);
            })
            .always(function () { delete pending[uid]; });

        return pending[uid];
    }

    // Prefetch only when a mouse rests on a card (150 ms). 2026-12-04: prefetching on touchstart loaded a card for
    // every card a thumb crossed while scrolling (60k requests in a day, 3.6 per page view, a third of the CPU).
    // On touch screens the card loads when it's tapped; the popup shows a placeholder meanwhile.
    var hoverTimer = null;
    $(document).on('pointerenter', '#cards-container .mm-member', function (e) {
        var pt = e.originalEvent && e.originalEvent.pointerType;
        if (pt && pt !== 'mouse') return;
        var $c = $(this);
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(function () { load($c); }, 150);
    });
    $(document).on('pointerleave', '#cards-container .mm-member', function () { clearTimeout(hoverTimer); });

    $(document).on('mm:member-open', function (e, $card, $inner) {
        if ($card.find('.mm-member-details').attr('data-mm-details') === '1') return;
        var uid = $card.attr('data-mm-member');
        $inner.attr('data-mm-for', uid).append('<div class="mm-detail mm-detail--loading" aria-busy="true"><span></span><span></span><span></span></div>');

        load($card).then(function () {
            if ($inner.attr('data-mm-for') !== uid) return; // another card was opened meanwhile
            $inner.find('.mm-detail--loading').replaceWith($card.find('.mm-member-details').children().clone());
            $inner.find('.mm-pop-head__meta').text($card.find('.mm-member__meta').text());
        }, function (why) {
            if ($inner.attr('data-mm-for') !== uid) return;
            $inner.find('.mm-detail--loading').replaceWith('<p class="mm-detail__error">' + (why === 'reload'
                ? 'Please <a href="javascript:location.reload()">reload the page</a> to see this wishlist.'
                : 'Could not load this wishlist. <a href="#" data-mm-retry>Try again</a>') + '</p>');
        });
    });

    $(document).on('click', '[data-mm-member-popup] [data-mm-retry]', function (e) {
        e.preventDefault();
        var $inner = $(this).closest('[data-mm-member-popup]'), uid = $inner.attr('data-mm-for');
        $(this).closest('.mm-detail__error').remove();
        $(document).trigger('mm:member-open', [$('#cards-container .mm-member[data-mm-member="' + uid + '"]'), $inner]);
    });

    // Wishlist nudge above the list, for a member this device knows (2026-12-08, in the old Member+ bar's spot):
    // no wishlist yet, or wishes without a shop link. Gifts bought from a match's wishlist link earn the most
    // (Nov: about PHP 5.82 per click vs 1.40 for other wishlist clicks). Hidden 7 days when closed.
    function wishNudge() {
        $('.mm-wnudge').remove();
        var known = (window.mmVerified || []).map(String), $own = $();
        $.each(known, function (i, id) {
            var $c = $('#cards-container .mm-member[data-mm-member="' + id + '"]');
            if ($c.length && $c.attr('data-mm-wish') !== '2') { $own = $c; return false; }
        });
        if (!$own.length) return;
        try { if (Date.now() - parseInt(localStorage.getItem('mm_wnudge') || '0', 10) < 7 * 864e5) return; } catch (e) {}
        var empty = $own.attr('data-mm-wish') === '0', kind = empty ? 'empty' : 'link';
        $('<div class="mm-wnudge" role="note"></div>').attr('data-uid', $own.attr('data-mm-member')).attr('data-kind', kind)
            .append('<span class="mm-wnudge__icon" aria-hidden="true">' + (empty ? '\ud83c\udf81' : '\ud83d\udd17') + '</span>')
            .append(empty
                ? '<span class="mm-wnudge__text"><strong>Your Secret Santa can&rsquo;t see what you want yet</strong><span>Add a few wishes so they don&rsquo;t have to guess.</span></span>'
                : '<span class="mm-wnudge__text"><strong>Help your Secret Santa get it right</strong><span>Add a Shopee or Lazada link to a wish so they find the exact item.</span></span>')
            .append('<button type="button" class="mm-wnudge__go">' + (empty ? 'Add wishes' : 'Add a link') + '</button><button type="button" class="mm-wnudge__x" aria-label="Not now">&times;</button>')
            .insertBefore('#cards-container');
        if (window.Theme && Theme.track) Theme.track('wish_nudge', { action: 'view', kind: kind });
    }
    $(document).on('click', '.mm-wnudge__go', function () {
        var $n = $(this).closest('.mm-wnudge');
        if (window.Theme && Theme.track) Theme.track('wish_nudge', { action: 'click', kind: $n.attr('data-kind') });
        $('#cards-container .mm-member[data-mm-member="' + $n.attr('data-uid') + '"] .wish-btn').first().trigger('click');
    });
    $(document).on('click', '.mm-wnudge__x', function () {
        try { localStorage.setItem('mm_wnudge', String(Date.now())); } catch (e) {}
        $(this).closest('.mm-wnudge').remove();
    });
    var cards = document.getElementById('cards-container');
    if (cards && window.MutationObserver) {
        var wt;
        new MutationObserver(function () { clearTimeout(wt); wt = setTimeout(wishNudge, 150); }).observe(cards, { childList: true });
    }
    wishNudge();

    // Big groups: the first 40 rows, then everyone on tap. A search always looks through all rows.
    $(document).on('click', '#cards-container [data-mm-more]', function () {
        $('#cards-container').addClass('is-all');
        $(this).remove();
    });
    $(document).on('input search', '[data-mm-search-input]', function () {
        $('#cards-container').toggleClass('is-searching', $.trim($(this).val()) !== '');
    });
});
