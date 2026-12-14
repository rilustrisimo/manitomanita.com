<?php
/**
 * SaleDays Class. One short email the evening before the big shopping sales (11.11, 12.12; deals
 * start at midnight) to members of groups whose exchange is on or after the sale day:
 *  - Shuffled groups: "a gift for <match>" with the match's wishlist shop buttons + gift ideas within budget.
 *  - Not shuffled yet: gift ideas within the group budget.
 * Skipped: unconfirmed members, members who opted out of reminders, members whose gift is bought/given,
 * groups the organizer turned off. One email per inbox per sale (people in several groups get one).
 * PRO organizers get a heads-up at 9 am that day with a one-tap "turn it off for my group" link.
 *
 * Members' emails go out from 6 pm (Manila) the day before, in batches of BATCH every 2 minutes. Kill switch: option mm_sale_mail = '0'.
 * Admin preview: /?mm_sale_test=<group id>&sale=1111 (logged in as admin) emails you a sample.
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class SaleDays {
    const HOOK  = 'mm_sale_batch';
    const BATCH = 400; // per 2-minute run, and at most RUN_SECS of sending (Dec 2026: was 150 = 22.5k in 5 h)
    const RUN_SECS = 75;
    const MAX_SENDS = 35000;
    // One-off catch-up (2026-12-14): the 12.12 sale-eve email didn't go out (audience bug). Lazada extended its 12.12
    // sale until Dec 14, Shopee's Payday Sale starts Dec 15. Sends 8 am - 10 pm inside this window, same rules as
    // the sale-eve email (exchange on/after tomorrow, gift not bought, one per inbox, unsubscribe respected).
    const CATCHUP = array( 'key' => 'payday', 'label' => 'Payday Sale', 'from' => '2026-12-14 14:00', 'until' => '2026-12-15 13:00' ); // per sale: SES allows 50k a day, and the usual emails still need room
    const OFF   = '_mm_sale_off'; // group meta: organizer turned sale emails off

    public static function init() {
        add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
        add_action( 'init', array( __CLASS__, 'schedule' ) );
        add_action( self::HOOK, array( __CLASS__, 'run' ) );
        add_action( 'template_redirect', array( __CLASS__, 'routes' ), 5 );
        add_action( 'mm_see_match_top', array( __CLASS__, 'matchBanner' ), 5, 3 );
    }

    /**
     * See Match, from 3 days before a sale through the sale day: "12.12 sale in 2 days / tonight / today:
     * add <match>'s gift to your cart" with a Shopee search for their top wish within budget (placement
     * match-sale). Only when the exchange is on or after the sale day and the gift isn't bought yet.
     */
    public static function matchBanner( $uid, $pair, $gid ) {
        if ( ! $pair || ! class_exists( 'Affiliate' ) ) return;
        if ( in_array( get_post_meta( $uid, '_mm_gift_status', true ), array( 'bought', 'given' ), true ) ) return;
        $today = new DateTime( 'today', wp_timezone() );
        $ex = DateTime::createFromFormat( '!m/d/Y', (string) get_field( 'gift_exchange_date', $gid ), wp_timezone() );
        foreach ( self::sales() as $s ) {
            $day = new DateTime( wp_date( 'Y' ) . '-' . $s['md'], wp_timezone() );
            $days = (int) $today->diff( $day )->format( '%r%a' );
            if ( $days < 0 || $days > 3 ) continue;
            if ( $ex && $ex->format( 'Ymd' ) < $day->format( 'Ymd' ) ) continue; // exchange is before the sale
            $when = $days === 0 ? 'is on today' : ( $days === 1 ? 'starts tonight at midnight' : 'is in ' . $days . ' days' );
            $name = trim( (string) get_field( 'screen_name', $pair ) );
            $budget = Affiliate::budget( $gid );
            $kw = class_exists( 'Groups' ) ? trim( (string) Groups::wishKeywords( $pair ) ) : '';
            $btn = Affiliate::anchor( Affiliate::searchUrl( 'shopee', $kw !== '' ? $kw : 'gift', $budget ), '<i class="fas fa-bag-shopping"></i> ' . ( $kw !== '' ? 'Find &ldquo;' . esc_html( $kw ) . '&rdquo; on Shopee' : 'Browse gifts on Shopee' ), 'match-sale', $gid, 'mm-store mm-store--shopee' );
            echo '<section class="mm-sale"><div class="mm-sale__tag">' . esc_html( $s['label'] ) . '</div><div class="mm-sale__body">'
                . '<strong>The ' . esc_html( $s['label'] ) . ' sale ' . $when . '</strong>'
                . '<span>' . ( $days === 0 ? 'Check out ' . esc_html( $name ) . '&rsquo;s gift while the deals last' : 'Add ' . esc_html( $name ) . '&rsquo;s gift to your cart now, then check out when the deals open' ) . ( $budget ? ' (budget &#8369;' . number_format( $budget ) . ')' : '' ) . '.</span>'
                . $btn . '</div></section>';

            return;
        }
    }

    /** key => label and month-day. */
    public static function sales() {
        return array(
            '1111' => array( 'label' => '11.11', 'md' => '11-11' ),
            '1212' => array( 'label' => '12.12', 'md' => '12-12' ),
        );
    }

    public static function schedules( $s ) {
        $s['mm_two_min'] = array( 'interval' => 120, 'display' => 'Every 2 minutes (Manito Manita)' );

        return $s;
    }

    public static function schedule() {
        if ( ! wp_next_scheduled( self::HOOK ) ) wp_schedule_event( time() + 60, 'mm_two_min', self::HOOK );
    }

    protected static function saleOn( $time ) {
        foreach ( self::sales() as $k => $s ) if ( wp_date( 'm-d', $time ) === $s['md'] ) return $k;

        return '';
    }

    /** Meta keys are per sale and year, so next year sends again. */
    protected static function tag( $key ) {
        return $key . '_' . wp_date( 'Y' );
    }

    protected static function sig( $what ) {
        return substr( hash_hmac( 'sha256', $what, wp_salt( 'auth' ) ), 0, 24 );
    }

    /** The catch-up send window as timestamps. */
    public static function catchup() {
        $c = self::CATCHUP;
        $c['from_t']  = ( new DateTime( $c['from'], wp_timezone() ) )->getTimestamp();
        $c['until_t'] = ( new DateTime( $c['until'], wp_timezone() ) )->getTimestamp();

        return $c;
    }

    /** Sales plus the catch-up, for building emails (jobs() and the eve schedule use sales() only). */
    public static function allSales() {
        $c = self::catchup();

        return self::sales() + array( $c['key'] => array( 'label' => $c['label'], 'md' => '' ) );
    }

    /**
     * The send happening now (or just finished) for WP Admin: sale-eve from 6 pm the day before through the sale
     * day, or the catch-up window plus a day. null when nothing is due.
     */
    public static function status() {
        $c = self::catchup();
        $t = time();
        $key = ''; $start = 0; $end = 0;
        if ( $t >= $c['from_t'] - HOUR_IN_SECONDS && $t < $c['until_t'] + DAY_IN_SECONDS ) {
            $key = $c['key']; $start = $c['from_t']; $end = $c['until_t'];
        } else {
            foreach ( array( time() + DAY_IN_SECONDS, time() ) as $when ) {
                $k = self::saleOn( $when );
                if ( $k === '' ) continue;
                $eve = ( new DateTime( wp_date( 'Y-m-d', $when - DAY_IN_SECONDS ) . ' 18:00', wp_timezone() ) )->getTimestamp();
                if ( $t >= $eve - 9 * HOUR_IN_SECONDS ) { $key = $k; $start = $eve; $end = $eve + 5 * HOUR_IN_SECONDS; break; }
            }
        }
        if ( $key === '' ) return null;
        $tag = self::tag( $key );
        $left = count( self::groups( $key ) );
        $total = is_array( $list = get_transient( 'mm_sale_groups_' . $tag ) ) ? count( $list ) : $left;
        $sent = (int) get_option( 'mm_sale_sent_' . $tag, 0 );
        $state = $t < $start ? 'scheduled' : ( $t < $end && $left ? 'sending' : ( $left ? 'stopped' : 'done' ) );
        if ( $t >= $start + 30 * MINUTE_IN_SECONDS && ! $sent ) $state = 'problem';

        return array( 'key' => $key, 'label' => self::allSales()[ $key ]['label'], 'start' => $start, 'end' => $end, 'state' => $state,
            'sent' => $sent, 'groups' => $total, 'left' => $left, 'last' => (int) get_option( 'mm_sale_last_' . $tag, 0 ), 'off' => get_option( 'mm_sale_mail', '1' ) === '0' );
    }

    /** Alerts once when a send window is 30 minutes in and nothing has gone out (the 12.12 email failed silently). */
    protected static function watch( $key, $since ) {
        $tag = self::tag( $key );
        if ( time() - $since < 30 * MINUTE_IN_SECONDS || (int) get_option( 'mm_sale_sent_' . $tag, 0 ) || get_option( 'mm_sale_alerted_' . $tag ) ) return;
        update_option( 'mm_sale_alerted_' . $tag, time(), false );
        if ( class_exists( 'ErrorAlerts' ) ) ErrorAlerts::alert( 'sale_email', 'The ' . self::allSales()[ $key ]['label'] . ' email has sent 0 emails, 30 minutes after it should have started. Check WP Admin > Manito Emails > Automatic emails.', array( 'groups in audience' => count( self::groups( $key ) ) ) );
    }

    public static function run() {
        if ( get_option( 'mm_sale_mail', '1' ) === '0' ) return;
        $hour = (int) wp_date( 'G' );

        $c = self::catchup();
        if ( time() >= $c['from_t'] && time() < $c['until_t'] ) {
            if ( $hour >= 8 && $hour < 22 ) self::batch( $c['key'] );
            self::watch( $c['key'], $c['from_t'] );
            return;
        }

        $eve = self::saleOn( time() + DAY_IN_SECONDS ); // the sale is tomorrow
        if ( $eve === '' ) return;
        if ( $hour >= 9 ) self::headsUp( $eve );              // PRO organizers, with time to turn it off
        if ( $hour >= 18 && $hour < 23 ) { self::batch( $eve ); self::watch( $eve, ( new DateTime( wp_date( 'Y-m-d' ) . ' 18:00', wp_timezone() ) )->getTimestamp() ); } // members: add to cart tonight
    }

    /**
     * Groups made this season whose exchange is on or after the sale day (exchange date m/d/Y), nearest first.
     * One query (2026-12-08: it read each group's date with its own query, every 2 minutes, all evening), kept
     * 10 minutes; groups already done or turned off are skipped by the meta checks below.
     */
    protected static function groups( $key, $proOnly = false ) {
        global $wpdb;
        $tag = self::tag( $key );
        $list = get_transient( 'mm_sale_groups_' . $tag );
        if ( ! is_array( $list ) ) {
            $since = class_exists( 'Season' ) ? Season::seasonStart() : wp_date( 'Y' ) . '0901';
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID id, m.meta_value d FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'gift_exchange_date'
                 WHERE p.post_type = 'groups' AND p.post_status = 'publish' AND p.post_date >= %s",
                substr( $since, 0, 4 ) . '-' . substr( $since, 4, 2 ) . '-' . substr( $since, 6, 2 ) . ' 00:00:00'
            ) );
            $saleDay = wp_date( 'Ymd', time() + DAY_IN_SECONDS ); // only exchanges on or after the sale day
            $list = array();
            foreach ( (array) $rows as $r ) {
                // Raw ACF meta is Ymd (20261212); get_field() returns m/d/Y. 2026-12-14: parsing the raw value as m/d/Y
                // dropped every group, so the 12.12 email (and PRO heads-up) never sent. Accept both.
                $raw = trim( (string) $r->d );
                $d = DateTime::createFromFormat( '!Ymd', $raw, wp_timezone() ) ?: DateTime::createFromFormat( '!m/d/Y', $raw, wp_timezone() );
                if ( $d && $d->format( 'Ymd' ) >= $saleDay ) $list[ (int) $r->id ] = $d->format( 'Ymd' );
            }
            asort( $list ); // nearest exchange first: they buy soonest
            set_transient( 'mm_sale_groups_' . $tag, $list, 10 * MINUTE_IN_SECONDS );
        }

        // Done for this sale, or turned off by the organizer: one lookup, not one per group.
        $skip = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", '_mm_sale_done_' . $tag, self::OFF
        ) ) ) );
        $pro = $proOnly ? array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'pro' AND meta_value = '1'" ) ) ) : array();
        $out = array();
        foreach ( array_keys( $list ) as $gid ) {
            if ( isset( $skip[ $gid ] ) || ( $proOnly && ! isset( $pro[ $gid ] ) ) ) continue;
            $out[] = (int) $gid;
        }

        return $out;
    }

    /** The evening before: tell PRO organizers and give them an off switch. */
    protected static function headsUp( $key ) {
        $s = self::sales()[ $key ];
        $n = 0;
        foreach ( self::groups( $key, true ) as $gid ) {
            if ( $n >= 50 ) return;
            if ( ! add_post_meta( $gid, '_mm_sale_eve_' . self::tag( $key ), time(), true ) ) continue;
            $to = (string) get_field( 'your_email', $gid );
            if ( ! is_email( $to ) ) continue;
            list( $subject, $o ) = self::headsUpEmail( $key, $gid );
            Emails::send( $to, $subject, $o );
            $n++;
        }
    }

    /** The PRO organizer heads-up (9 am): array( subject, Emails options ). Used to send and to preview. */
    public static function headsUpEmail( $key, $gid ) {
        $s = self::sales()[ $key ];
        $name = (string) get_field( 'group_name', $gid );
        $budget = class_exists( 'Affiliate' ) ? Affiliate::budget( $gid ) : 0;
        $off = add_query_arg( array( 'mm_sale_off' => $gid, 's' => self::sig( 'off' . $gid ) ), home_url( '/' ) );
        return array( 'Tonight: a short ' . $s['label'] . ' gift email to your members', array( 'kind' => 'sale',
            'preheader' => 'One email with gift ideas within your budget. You can turn it off for ' . $name . '.',
            'eyebrow'   => $s['label'] . ' sale',
            'title'     => 'Heads-up for ' . esc_html( $name ),
            'body'      => array(
                '<p>Lazada and Shopee&rsquo;s <strong>' . $s['label'] . ' sale starts at midnight</strong>. At 6 pm today we&rsquo;ll send your members one short email with gift ideas' . ( $budget ? ' within your &#8369;' . number_format( $budget ) . ' budget' : '' ) . ', and after the shuffle, buttons to shop their match&rsquo;s wishlist.</p>',
                '<p>Members who already marked their gift as bought won&rsquo;t get it, and anyone can unsubscribe. Prefer your group not get it?</p>',
            ),
            'button'    => array( 'Turn it off for my group', $off ),
            'footer'    => 'You&rsquo;re getting this because you organize ' . esc_html( $name ) . ' (PRO) on Manito Manita.',
        ) );
    }

    /** Up to BATCH member emails for today's sale. */
    protected static function batch( $key ) {
        @set_time_limit( 110 );
        $tag = self::tag( $key );
        $inboxes = get_transient( 'mm_sale_inbox_' . $tag );
        $inboxes = is_array( $inboxes ) ? $inboxes : array();
        $sent = 0;
        $start = microtime( true );
        $total = (int) get_option( 'mm_sale_sent_' . $tag, 0 );
        if ( $total >= self::MAX_SENDS ) return;

        foreach ( self::groups( $key ) as $gid ) {
            if ( microtime( true ) - $start > self::RUN_SECS ) break;
            $members = Groups::memberIds( $gid );
            update_meta_cache( 'post', $members ); // one query for the whole group
            foreach ( $members as $uid ) {
                if ( $sent >= self::BATCH || $total + $sent >= self::MAX_SENDS || microtime( true ) - $start > self::RUN_SECS ) break 2;
                if ( get_post_meta( $uid, '_mm_sale_' . $tag, true ) || ! add_post_meta( $uid, '_mm_sale_' . $tag, time(), true ) ) continue; // handled in an earlier run
                if ( ! EmailCheck::isConfirmed( $uid ) || Emails::optedOut( $uid ) ) continue;
                if ( in_array( get_post_meta( $uid, '_mm_gift_status', true ), array( 'bought', 'given' ), true ) ) continue;
                $email = (string) get_field( 'email', $uid );
                $inbox = class_exists( 'Season' ) ? Season::inboxKey( $email ) : strtolower( $email );
                if ( isset( $inboxes[ $inbox ] ) ) continue;
                $inboxes[ $inbox ] = 1;
                if ( self::send( $key, $gid, $uid, $email ) ) $sent++;
            }
            if ( $sent < self::BATCH ) add_post_meta( $gid, '_mm_sale_done_' . $tag, time(), true ); // every member handled
        }

        set_transient( 'mm_sale_inbox_' . $tag, $inboxes, 3 * DAY_IN_SECONDS );
        update_option( 'mm_sale_last_' . $tag, time(), false ); // for the sending status in WP Admin
        if ( $sent ) update_option( 'mm_sale_sent_' . $tag, $total + $sent, false );
        if ( $sent && class_exists( 'Insights' ) ) Insights::log( 'sale_email', 0, 0, $sent, $key );
    }

    public static function send( $key, $gid, $uid, $to ) {
        list( $subject, $o ) = self::memberEmail( $key, $gid, $uid );

        return Emails::send( $to, $subject, $o );
    }

    /** One member's sale-eve email: array( subject, Emails options ). Used to send and to preview. */
    public static function memberEmail( $key, $gid, $uid ) {
        if ( $key === self::CATCHUP['key'] ) return self::catchupEmail( $gid, $uid );
        $s = self::sales()[ $key ];
        $name = (string) get_field( 'group_name', $gid );
        $budget = class_exists( 'Affiliate' ) ? Affiliate::budget( $gid ) : 0;
        $under = $budget ? ' under &#8369;' . number_format( $budget ) : '';
        $pair = get_field( 'matched', $gid ) ? (int) get_field( 'pair', $uid, false ) : 0;
        $pairName = $pair ? trim( (string) get_field( 'screen_name', $pair ) ) : '';
        $ideas = Affiliate::giftIdeasHtml( $gid, 'email-sale', true );

        if ( $pairName !== '' ) {
            $subject = $s['label'] . ' starts at midnight: a gift for ' . $pairName . $under;
            $o = array(
                'preheader' => 'Add ' . $pairName . '&rsquo;s gift to your cart tonight, then check out when the sale starts.',
                'title'     => 'Get ' . esc_html( $pairName ) . '&rsquo;s gift on ' . $s['label'],
                'highlight' => array( 'Your gift is for', $pairName ),
                'body'      => array( '<p>Lazada and Shopee&rsquo;s <strong>' . $s['label'] . ' sale starts at midnight</strong>. Add your gift for the ' . esc_html( $name ) . ' exchange to your cart tonight, then check out when the deals open. Here&rsquo;s what ' . esc_html( $pairName ) . ' wants, plus ideas' . $under . '.</p>' ),
                'button'    => array( 'See their wishlist', Emails::groupLink( $gid ) ),
                'raw'       => class_exists( 'EmailWishlist' ) ? EmailWishlist::html( $gid, $pair, $pairName, 'email-sale-item', 'email-sale-wish' ) . ( EmailWishlist::hasLinked( $pair ) ? '' : $ideas ) : Affiliate::shopEmailHtml( $gid, 'email-sale-wish', Groups::wishKeywords( $pair ), 'Shop for ' . $pairName ) . $ideas,
            );
        } else {
            $subject = $s['label'] . ' starts at midnight: exchange gift ideas' . $under;
            $o = array(
                'preheader' => 'Gift ideas' . $under . ' for the ' . $name . ' exchange, before the sale starts.',
                'title'     => $s['label'] . ' gift ideas' . $under,
                'body'      => array( '<p>Lazada and Shopee&rsquo;s <strong>' . $s['label'] . ' sale starts at midnight</strong>. Names in ' . esc_html( $name ) . ' haven&rsquo;t been drawn yet, so here are ideas' . $under . ' that work for almost anyone. Add a few to your cart tonight.</p>' ),
                'button'    => array( 'Open the group', Emails::groupLink( $gid ) ),
                'raw'       => $ideas,
            );
        }

        return array( html_entity_decode( $subject, ENT_QUOTES, 'UTF-8' ), $o + array( 'kind' => 'sale',
            'eyebrow'     => $s['label'] . ' sale tonight',
            'card'        => Emails::groupCard( $gid ),
            'unsubscribe' => $uid,
            'footer'      => 'You&rsquo;re getting this because you&rsquo;re in ' . esc_html( $name ) . ' on Manito Manita. We send this once, the evening before each big sale.',
        ) );
    }

    /** The catch-up email: Lazada 12.12 extended until tonight (Dec 14) and Shopee Payday from tomorrow (Dec 15). */
    public static function catchupEmail( $gid, $uid ) {
        $name = (string) get_field( 'group_name', $gid );
        $budget = class_exists( 'Affiliate' ) ? Affiliate::budget( $gid ) : 0;
        $under = $budget ? ' under &#8369;' . number_format( $budget ) : '';
        $pair = get_field( 'matched', $gid ) ? (int) get_field( 'pair', $uid, false ) : 0;
        $pairName = $pair ? trim( (string) get_field( 'screen_name', $pair ) ) : '';
        $ideas = Affiliate::giftIdeasHtml( $gid, 'email-payday', true );
        $lazada = wp_date( 'Ymd' ) <= '20261214'; // Lazada's extension ends tonight

        $news = $lazada
            ? 'Missed 12.12? You still have time: <strong>Lazada extended its 12.12 sale until tonight</strong> (December 14), and <strong>Shopee&rsquo;s Payday Sale starts tomorrow</strong>, December 15.'
            : '<strong>Shopee&rsquo;s Payday Sale is on today</strong>, December 15. A good time to get your exchange gift before the rush.';

        if ( $pairName !== '' ) {
            $subject = $lazada ? 'Missed 12.12? Get ' . $pairName . '&rsquo;s gift: Lazada ends tonight, Shopee Payday tomorrow' : 'Shopee Payday Sale today: get ' . $pairName . '&rsquo;s gift' . $under;
            $o = array(
                'preheader' => $lazada ? 'Lazada&rsquo;s 12.12 sale is extended until tonight, and Shopee&rsquo;s Payday Sale starts tomorrow.' : 'Shopee&rsquo;s Payday Sale is on today. Here&rsquo;s what ' . $pairName . ' wants.',
                'title'     => 'Still need ' . esc_html( $pairName ) . '&rsquo;s gift?',
                'highlight' => array( 'Your gift is for', $pairName ),
                'body'      => array( '<p>' . $news . ' Here&rsquo;s what ' . esc_html( $pairName ) . ' wants for the ' . esc_html( $name ) . ' exchange' . ( class_exists( 'EmailWishlist' ) && EmailWishlist::hasLinked( $pair ) ? '' : ', plus ideas' . $under ) . '.</p>' ),
                'button'    => array( 'See their wishlist', Emails::groupLink( $gid ) ),
                'raw'       => class_exists( 'EmailWishlist' ) ? EmailWishlist::html( $gid, $pair, $pairName, 'email-payday-item', 'email-payday-wish' ) . ( EmailWishlist::hasLinked( $pair ) ? '' : $ideas ) : $ideas,
            );
        } else {
            $subject = $lazada ? 'Missed 12.12? Exchange gift ideas' . $under . ': Lazada ends tonight' : 'Shopee Payday Sale today: exchange gift ideas' . $under;
            $o = array(
                'preheader' => $lazada ? 'Lazada&rsquo;s 12.12 sale is extended until tonight, and Shopee&rsquo;s Payday Sale starts tomorrow.' : 'Shopee&rsquo;s Payday Sale is on today.',
                'title'     => 'Exchange gift ideas' . $under,
                'body'      => array( '<p>' . $news . ' Names in ' . esc_html( $name ) . ' haven&rsquo;t been drawn yet, so here are ideas' . $under . ' that work for almost anyone.</p>' ),
                'button'    => array( 'Open the group', Emails::groupLink( $gid ) ),
                'raw'       => $ideas,
            );
        }

        return array( html_entity_decode( $subject, ENT_QUOTES, 'UTF-8' ), $o + array( 'kind' => 'sale',
            'eyebrow'     => $lazada ? 'Last chance for 12.12' : 'Shopee Payday Sale',
            'card'        => Emails::groupCard( $gid ),
            'unsubscribe' => $uid,
            'footer'      => 'You&rsquo;re getting this because you&rsquo;re in ' . esc_html( $name ) . ' on Manito Manita. We only send these around the biggest sales.',
        ) );
    }

    /** The live sending panel for WP Admin (Manito Emails): what's sending, how far along, and problems. */
    public static function statusHtml() {
        $st = self::status();
        if ( ! $st ) return '';
        $chips = array( 'scheduled' => array( 'is-scheduled', 'Starts ' . wp_date( 'M j, g:i A', $st['start'] ) ), 'sending' => array( 'is-sending', 'Sending now' ), 'stopped' => array( 'is-paused', 'Paused until the next sending hours' ), 'done' => array( 'is-sending', 'Finished' ), 'problem' => array( 'is-cancelled', 'Problem: nothing sent yet' ) );
        $c = $st['off'] ? array( 'is-cancelled', 'Turned off' ) : $chips[ $st['state'] ];
        $doneGroups = max( 0, $st['groups'] - $st['left'] );
        $pct = $st['groups'] ? (int) round( 100 * $doneGroups / $st['groups'] ) : 0;
        $h = '<div class="mmi-panel"><h3>' . esc_html( $st['label'] ) . ' email <span class="mmec-chip ' . $c[0] . '">' . esc_html( $c[1] ) . '</span></h3>';
        $h .= '<p><strong>' . number_format( $st['sent'] ) . '</strong> emails sent &middot; ' . number_format( $doneGroups ) . ' of ' . number_format( $st['groups'] ) . ' groups done &middot; last run ' . ( $st['last'] ? esc_html( human_time_diff( $st['last'] ) ) . ' ago' : 'not yet' ) . ' &middot; window ' . esc_html( wp_date( 'M j g:i A', $st['start'] ) . ' &ndash; ' . wp_date( 'M j g:i A', $st['end'] ) ) . '</p>';
        $h .= '<div style="height:8px;background:#f0f0f1;border-radius:4px;overflow:hidden;max-width:520px;"><div style="height:8px;width:' . $pct . '%;background:#1f8580;"></div></div>';
        if ( $st['state'] === 'problem' ) $h .= '<p style="color:#b32d2e;">Nothing has gone out 30 minutes into the window. ' . ( $st['groups'] ? 'The cron job may not be running.' : 'No groups match the audience: check the code.' ) . ' You also got an alert email.</p>';
        $h .= '<p class="mmi-muted">Refreshes when you reload this page. Sends about 400 every 2 minutes during sending hours; members who marked their gift bought, unsubscribed or already got one are skipped.</p></div>';

        return $h;
    }

    /* ------------------------------------------------------------------ Admin preview */

    /** Real groups to preview with: one shuffled (a member with a match), one not shuffled yet, one PRO. */
    protected static function samples() {
        $ids = get_posts( array( 'post_type' => 'groups', 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
        $today = wp_date( 'Ymd' );
        $out = array( 'shuffled' => null, 'open' => null, 'pro' => 0 );
        foreach ( $ids as $gid ) {
            $d = DateTime::createFromFormat( '!m/d/Y', (string) get_field( 'gift_exchange_date', $gid ), wp_timezone() );
            if ( ! $d || $d->format( 'Ymd' ) < $today ) continue;
            if ( ! $out['pro'] && get_field( 'pro', $gid ) ) $out['pro'] = (int) $gid;
            $members = Groups::memberIds( $gid );
            if ( count( $members ) < 3 ) continue;
            if ( get_field( 'matched', $gid ) ) {
                // Prefer a member whose match has wishes with shop links, so the preview shows the wishlist block.
                if ( ! $out['shuffled'] || empty( $out['linked'] ) ) foreach ( $members as $uid ) {
                    $pr = (int) get_field( 'pair', $uid, false );
                    if ( ! $pr ) continue;
                    $lk = class_exists( 'EmailWishlist' ) && EmailWishlist::hasLinked( $pr );
                    if ( ! $out['shuffled'] || $lk ) { $out['shuffled'] = array( (int) $gid, (int) $uid ); $out['linked'] = $lk; }
                    if ( $lk ) break;
                }
            } elseif ( ! $out['open'] ) {
                $out['open'] = array( (int) $gid, (int) $members[0] );
            }
            if ( $out['shuffled'] && ! empty( $out['linked'] ) && $out['open'] && $out['pro'] ) break;
        }

        return $out;
    }

    /** Manito Emails > Automatic emails > Preview: the three sale-eve emails rendered with real groups. */
    public static function previewScreen() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $key = isset( self::allSales()[ (string) ( $_GET['sale'] ?? '' ) ] ) ? (string) $_GET['sale'] : '1111';
        $label = self::allSales()[ $key ]['label'];
        $x = self::samples();
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=mm-emails&tab=automatic' ) ) . '">&larr; Automatic emails</a></p>';
        echo '<h2>' . esc_html( $label ) . ' sale-eve emails &middot; preview</h2>';
        echo '<p>';
        foreach ( self::allSales() as $k => $s ) echo '<a class="button' . ( $k === $key ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=mm-emails&tab=sale&sale=' . $k ) ) . '">' . esc_html( $s['label'] ) . '</a> ';
        echo '</p><p class="mmi-muted">Shown with real upcoming groups, exactly as the emails are built. Members get one at 6 pm the day before the sale; PRO organizers get the heads-up at 9 am that day. Nothing is sent from this page.</p>';

        $cards = array();
        if ( $x['shuffled'] ) $cards[] = array( 'Members of shuffled groups', 'With their match&rsquo;s name and wishlist shop buttons, plus ideas within budget.', self::memberEmail( $key, $x['shuffled'][0], $x['shuffled'][1] ) );
        if ( $x['open'] ) $cards[] = array( 'Members of groups not shuffled yet', 'Gift ideas within the group budget.', self::memberEmail( $key, $x['open'][0], $x['open'][1] ) );
        if ( $x['pro'] && isset( self::sales()[ $key ] ) ) $cards[] = array( 'PRO organizers (9 am heads-up)', 'With a one-tap link to turn it off for their group.', self::headsUpEmail( $key, $x['pro'] ) );
        if ( ! $cards ) { echo '<p>No upcoming groups to preview with yet.</p>'; return; }

        foreach ( $cards as $c ) {
            list( $subject, $o ) = $c[2];
            $html = Emails::render( $o );
            echo '<div class="mmi-panel"><h3>' . $c[0] . '</h3><p class="mmi-muted">' . $c[1] . '</p>';
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:10px 14px;max-width:960px;margin:0 0 12px;"><div style="font-weight:600;">' . esc_html( $subject ) . '</div><div style="color:#646970;font-size:13px;">' . esc_html( html_entity_decode( wp_strip_all_tags( (string) ( $o['preheader'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) ) . '</div></div>';
            echo '<div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;">';
            echo '<iframe title="Desktop preview" sandbox="" srcdoc="' . esc_attr( $html ) . '" style="flex:1 1 600px;max-width:680px;height:900px;border:1px solid #dcdcde;border-radius:8px;background:#f2f5f5;"></iframe>';
            echo '<iframe title="Phone preview" sandbox="" srcdoc="' . esc_attr( $html ) . '" style="flex:0 0 375px;width:375px;height:900px;border:1px solid #dcdcde;border-radius:18px;background:#f2f5f5;"></iframe>';
            echo '</div></div>';
        }
    }

    public static function routes() {
        if ( isset( $_GET['mm_sale_off'] ) ) {
            $gid = absint( $_GET['mm_sale_off'] );
            if ( $gid && get_post_type( $gid ) === 'groups' && hash_equals( self::sig( 'off' . $gid ), (string) ( $_GET['s'] ?? '' ) ) ) {
                update_post_meta( $gid, self::OFF, time() );
                wp_die( 'Sale-day emails are off for ' . esc_html( (string) get_field( 'group_name', $gid ) ) . '. Your members won&rsquo;t get them.', 'Turned off', array( 'response' => 200, 'link_url' => home_url( '/' ), 'link_text' => 'Manito Manita' ) );
            }
            wp_die( 'This link isn&rsquo;t valid.', 'Link not valid', array( 'response' => 400 ) );
        }

        if ( isset( $_GET['mm_sale_test'] ) && current_user_can( 'manage_options' ) ) {
            $gid = absint( $_GET['mm_sale_test'] );
            $key = isset( self::sales()[ (string) ( $_GET['sale'] ?? '' ) ] ) ? (string) $_GET['sale'] : '1111';
            $ids = get_post_type( $gid ) === 'groups' ? Groups::memberIds( $gid ) : array();
            $uid = $ids[0] ?? 0;
            foreach ( $ids as $m ) { $pr = (int) get_field( 'pair', $m, false ); if ( $pr && class_exists( 'EmailWishlist' ) && EmailWishlist::hasLinked( $pr ) ) { $uid = $m; break; } } // a member whose match has shop links
            if ( ! $gid ) { $x = self::samples(); if ( $x['shuffled'] ) list( $gid, $uid ) = $x['shuffled']; } // ?mm_sale_test=0: any upcoming shuffled group
            if ( ! $uid ) wp_die( 'That group has no confirmed members to preview as.' );
            $ok = self::send( $key, $gid, $uid, wp_get_current_user()->user_email );
            wp_die( $ok ? 'Preview sent to ' . esc_html( wp_get_current_user()->user_email ) . ' (as a member of that group).' : 'Could not send the preview.' );
        }
    }
}

SaleDays::init();
