<?php
/**
 * ShareLinks Class. Keeps the Secret Santa a secret when a wishlist has app "Share" links (2026-11-30).
 *
 * Links copied from the Share button in TikTok, Shopee or Lazada (vt.tiktok.com/..., ph.shp.ee/...,
 * s.shopee.ph/..., s.lazada.com.ph/...) carry the sharer's account: when the giver opens one while logged
 * into the app, the app can show the wishlist owner who opened it (TikTok: "opened your link"). Some are
 * also another affiliate's link, so the sale paid them instead of us.
 *
 * Nothing stored is changed. At click time (Affiliate::go) the share link is resolved once on our server
 * (cached), and only the product page is kept: Shopee /product/{shop}/{item}, Lazada without share params,
 * TikTok the path without any query. Shown links use a plain label ("TikTok link") instead of the raw URL.
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class ShareLinks {
    const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15';

    protected static function host( $url ) {
        $url = trim( (string) $url );
        if ( ! preg_match( '~^https?://~i', $url ) ) $url = 'https://' . ltrim( $url, '/' );

        return strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
    }

    protected static function ends( $host, $domain ) {
        return $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain;
    }

    /** Store of a link: 'tiktok', 'shopee', 'lazada' or ''. */
    public static function store( $url ) {
        $h = self::host( $url );
        if ( self::ends( $h, 'tiktok.com' ) ) return 'tiktok';
        if ( self::ends( $h, 'shopee.ph' ) || self::ends( $h, 'shp.ee' ) || self::ends( $h, 'shope.ee' ) ) return 'shopee';
        if ( self::ends( $h, 'lazada.com.ph' ) ) return 'lazada';

        return '';
    }

    /** Short share link that redirects to the page (the code itself is tied to the sharer). */
    public static function isShort( $url ) {
        $h = self::host( $url );
        if ( in_array( $h, array( 'vt.tiktok.com', 'vm.tiktok.com', 's.shopee.ph', 's.lazada.com.ph', 'c.lazada.com.ph' ), true ) ) return true;
        if ( self::ends( $h, 'shp.ee' ) || self::ends( $h, 'shope.ee' ) ) return true; // shp.ee, ph.shp.ee
        if ( self::ends( $h, 'tiktok.com' ) && preg_match( '~^/t/~', (string) parse_url( self::abs( $url ), PHP_URL_PATH ) ) ) return true;

        return false;
    }

    /** Any TikTok, Shopee or Lazada link the app could have tied to an account. */
    public static function handles( $url ) {
        return self::store( $url ) !== '';
    }

    protected static function abs( $url ) {
        $url = trim( (string) $url );

        return preg_match( '~^https?://~i', $url ) ? $url : 'https://' . ltrim( $url, '/' );
    }

    /** Label shown instead of a raw share link, or '' to keep the text. */
    public static function label( $url ) {
        if ( ! self::handles( $url ) || ( ! self::isShort( $url ) && ! parse_url( self::abs( $url ), PHP_URL_QUERY ) ) ) return ''; // short, or with a query (share params)

        return array( 'tiktok' => 'TikTok link', 'shopee' => 'Shopee link', 'lazada' => 'Lazada link' )[ self::store( $url ) ];
    }

    /**
     * The product page with nothing that identifies the sharer. '' when a short link can't be resolved.
     */
    public static function clean( $url ) {
        $url = self::abs( $url );
        if ( self::isShort( $url ) ) {
            $url = self::resolve( $url );
            if ( $url === '' ) return '';
        }

        $p = parse_url( $url );
        $host = strtolower( (string) ( $p['host'] ?? '' ) );
        $path = (string) ( $p['path'] ?? '/' );

        switch ( self::store( $url ) ) {
            case 'tiktok': // the sharer (unique_id, user_id, sec_user_id, u_code, device_id, chain_key...) is all in the query
                // Products: the app opens the item page only with these generic share fields (no account in them);
                // with the bare path it shows a search instead (phone-tested 2026-11-30).
                if ( preg_match( '~^/view/product/(\d+)~', $path, $m ) ) {
                    return 'https://www.tiktok.com/view/product/' . $m[1] . '?' . http_build_query( array(
                        '_svg' => 1, 'share_region' => 'PH', 'social_share_type' => 15, 'utm_source' => 'copy', 'utm_medium' => 'ios',
                        'utm_campaign' => 'client_share', 'tt_from' => 'copy', 'panel_source_v2' => 'share_panel', 'share_app_id' => 1180,
                    ) );
                }
                return 'https://' . $host . $path;

            case 'shopee': // /product/{shop}/{item}, /{slug}-i.{shop}.{item} or /{anything}/{shop}/{item}
                if ( preg_match( '~-i\.(\d+)\.(\d+)~', $path, $m ) || preg_match( '~^/[^/]+/(\d{3,})/(\d{3,})/?$~', $path, $m ) ) return 'https://shopee.ph/product/' . $m[1] . '/' . $m[2];
                break;
        }

        return class_exists( 'Involve' ) ? Involve::cleanUrl( $url ) : 'https://' . $host . $path;
    }

    /**
     * Follows a short link's redirects to the page (no cookies, so the app sees nobody). Cached 30 days;
     * a failure is cached for an hour so a broken link doesn't slow every click.
     */
    public static function resolve( $url ) {
        $key = 'mm_sl_' . md5( $url );
        $hit = get_transient( $key );
        if ( $hit !== false ) return $hit === '-' ? '' : (string) $hit;

        $out = '';
        $cur = $url;
        $until = microtime( true ) + 5; // the visitor is waiting on this click: 5 seconds at most in all
        for ( $hop = 0; $hop < 4; $hop++ ) {
            $left = $until - microtime( true );
            if ( $left < 0.5 ) break;
            $r = wp_remote_get( $cur, array( 'timeout' => min( 4, $left ), 'redirection' => 0, 'user-agent' => self::UA ) );
            if ( is_wp_error( $r ) ) break;

            $loc = (string) wp_remote_retrieve_header( $r, 'location' );
            if ( $loc === '' ) break;
            if ( strpos( $loc, '//' ) === 0 ) $loc = 'https:' . $loc;
            elseif ( strpos( $loc, '/' ) === 0 ) $loc = 'https://' . self::host( $cur ) . $loc;

            $cur = $loc;
            if ( ! self::isShort( $cur ) ) { $out = self::handles( $cur ) ? $cur : ''; break; }
        }

        set_transient( $key, $out !== '' ? $out : '-', $out !== '' ? 30 * DAY_IN_SECONDS : HOUR_IN_SECONDS );

        return $out;
    }
}
