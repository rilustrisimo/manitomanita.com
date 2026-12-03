<?php
/**
 * EmailWishlist Class. The match's own wishlist inside member emails (2026-12-03).
 *
 * Involve data (Nov 1 - Dec 2): a click on the match's wishlist earns about PHP 5.82 (17% buy), while the
 * email "Search Shopee / Search Lazada" buttons earned PHP 0.01 per click (4,313 clicks, 3 sales). So the
 * match, sale-eve and 3-day reminder emails now show up to 3 of the match's wishes, each with its own
 * product link (through Affiliate::link, so Involve tags and share-link cleaning still apply), plus a
 * button to the group page. Without linked wishes the old search block is shown.
 *
 * Placements: email-match-item, email-sale-item, email-reminder-item (compare with the old *-wish ones).
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class EmailWishlist {
    const MAX = 3;

    /** The match's wishes (pinned Top wish first), only those with text. */
    public static function wishes( $pair ) {
        $w = $pair ? get_field( 'my_wishlists', $pair ) : false;
        if ( ! is_array( $w ) ) return array();
        if ( class_exists( 'WishlistPlus' ) ) $w = WishlistPlus::order( $w, $pair );

        return array_values( array_filter( $w, function ( $x ) { return trim( wp_strip_all_tags( (string) ( $x['wishlist_description'] ?? '' ) ) ) !== ''; } ) );
    }

    /** First store link of a wish (Shopee, Lazada, any Involve store), or ''. */
    protected static function storeLink( array $w ) {
        foreach ( (array) ( $w['reference_links'] ?? array() ) as $l ) {
            $u = trim( (string) ( $l['link_url'] ?? '' ) );
            if ( $u !== '' && Affiliate::merchantFor( $u ) ) return $u;
        }

        return '';
    }

    /** True when at least one of the match's wishes has a store link (the generic ideas block can be dropped). */
    public static function hasLinked( $pair ) {
        foreach ( self::wishes( $pair ) as $w ) if ( self::storeLink( $w ) !== '' ) return true;

        return false;
    }

    /**
     * Email block: "What {name} wants" with up to 3 wishes and their product links, then a group button.
     * Falls back to the old keyword search block when no wish has a store link.
     */
    public static function html( $gid, $pair, $pairName, $placement, $searchPlacement ) {
        $pairName = trim( (string) $pairName );
        if ( ! $pair || $pairName === '' ) return '';

        $wishes = self::wishes( $pair );
        $linked = array_filter( $wishes, function ( $w ) { return self::storeLink( $w ) !== ''; } );
        if ( ! $linked ) return Affiliate::shopEmailHtml( $gid, $searchPlacement, Groups::wishKeywords( $pair ), 'Shop for ' . $pairName );

        // Wishes with a link first (they're the ones that earn), in the member's own order.
        $show = array_slice( array_merge( $linked, array_diff_key( $wishes, $linked ) ), 0, self::MAX );
        $more = count( $wishes ) - count( $show );
        $max = Affiliate::budget( $gid );

        $font = 'font-family:Arial,Helvetica,sans-serif;';
        $html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0 0;' . $font . 'background:#f3fbfb;border-radius:12px;">';
        $html .= '<tr><td style="padding:16px 18px 6px;">';
        $html .= '<div style="font-size:16px;font-weight:bold;color:#1b1b1b;">What ' . esc_html( $pairName ) . ' wants</div>';
        $html .= '<div style="margin-top:2px;font-size:13px;color:#6d6d6d;">From their wishlist' . ( $max > 0 ? ' &middot; budget &#8369;' . number_format( $max ) : '' ) . '</div>';
        $html .= '</td></tr>';

        foreach ( $show as $w ) {
            $text = wp_strip_all_tags( (string) $w['wishlist_description'] );
            $text = mb_strlen( $text ) > 90 ? esc_html( mb_substr( $text, 0, 88 ) ) . '&hellip;' : esc_html( $text );
            $url = self::storeLink( $w );
            $pic = ( $url !== '' && class_exists( 'RegistryPhotos' ) ) ? RegistryPhotos::pictureFor( $w, false ) : '';
            $store = $url !== '' ? Affiliate::merchantName( Affiliate::merchantFor( $url ) ) : '';

            $html .= '<tr><td style="padding:8px 18px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:10px;"><tr>';
            if ( $pic ) $html .= '<td width="64" style="padding:10px 0 10px 10px;vertical-align:top;"><img src="' . esc_url( $pic ) . '" width="56" height="56" alt="" style="display:block;width:56px;height:56px;border-radius:8px;object-fit:cover;"></td>';
            $html .= '<td style="padding:10px 12px;vertical-align:middle;' . $font . '">';
            $html .= '<div style="font-size:14px;line-height:1.4;color:#1b1b1b;">' . ( ! empty( $w['_mm_pin'] ) ? '<strong style="color:#c1782b;">Top wish:</strong> ' : '' ) . $text . '</div>';
            if ( $url !== '' ) {
                $html .= '<a href="' . esc_url( Affiliate::link( $url, $placement, $gid ) ) . '" target="_blank" rel="nofollow sponsored noopener" style="display:inline-block;margin-top:8px;padding:7px 14px;border-radius:999px;background:' . ( $store === 'Shopee' ? '#ee4d2d' : ( $store === 'Lazada' ? '#0f146d' : '#1f8580' ) ) . ';color:#ffffff;text-decoration:none;font-size:13px;font-weight:bold;">View on ' . esc_html( $store ) . '</a>';
            }
            $html .= '</td></tr></table></td></tr>';
        }

        $html .= '<tr><td style="padding:8px 18px 16px;' . $font . 'font-size:13px;">';
        $html .= '<a href="' . esc_url( Emails::groupLink( $gid ) ) . '" style="color:#1f8580;font-weight:bold;">' . ( $more > 0 ? 'See all ' . count( $wishes ) . ' wishes' : 'Open the group' ) . ' &rarr;</a>';
        $html .= '</td></tr></table>';

        return $html;
    }
}
