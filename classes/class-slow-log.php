<?php
/**
 * SlowLog Class. Where the server's CPU goes (2026-12-03).
 *
 * Hostinger's resource chart showed the plan's 2 CPU cores at 100% several times a day, without saying what
 * caused it. This counts every request that reaches WordPress (cached pages never do), grouped by Manila
 * hour and endpoint: requests, wall time, CPU time (getrusage delta, so persistent PHP workers are measured
 * per request), the slowest one, and how many took 2 s or more. One small upsert per request.
 *
 * Endpoint = kind (page, ajax, cron, rest, admin, go) + path (group pages and wishlists folded together) +
 * action (AJAX action, or the mm_* hooks a cron run fired). Shown in Insights > Traffic > Server load and in
 * export section 7c. Kept 60 days.
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class SlowLog {
    const DB_VERSION = 1;
    const KEEP_DAYS  = 60;
    const SLOW_MS    = 2000;

    protected static $ru0 = null;
    protected static $hooks = array();
    protected static $cronHooks = null; // hook names that have scheduled events (cron requests only)

    public static function init() {
        self::$ru0 = function_exists( 'getrusage' ) ? getrusage() : null;
        add_action( 'init', array( __CLASS__, 'install' ), 0 );
        add_action( 'mm_insights_daily', array( __CLASS__, 'cleanup' ) );
        if ( defined( 'DOING_CRON' ) && DOING_CRON ) add_action( 'all', array( __CLASS__, 'hook' ) ); // which jobs a cron run did
        register_shutdown_function( array( __CLASS__, 'record' ) );
    }

    public static function table() {
        global $wpdb;

        return $wpdb->prefix . 'mm_slow';
    }

    public static function install() {
        if ( (int) get_option( 'mm_slow_db' ) >= self::DB_VERSION ) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( 'CREATE TABLE ' . self::table() . " (
            d date NOT NULL,
            h tinyint(3) unsigned NOT NULL,
            kind varchar(10) NOT NULL,
            path varchar(120) NOT NULL,
            action varchar(80) NOT NULL,
            bot tinyint(1) unsigned NOT NULL DEFAULT 0,
            n int(10) unsigned NOT NULL DEFAULT 0,
            ms bigint(20) unsigned NOT NULL DEFAULT 0,
            cpu bigint(20) unsigned NOT NULL DEFAULT 0,
            mx int(10) unsigned NOT NULL DEFAULT 0,
            slow int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (d,h,kind,path,action,bot),
            KEY d (d)
        ) " . $wpdb->get_charset_collate() . ';' );
        update_option( 'mm_slow_db', self::DB_VERSION, true ); // autoloaded: read on every request
    }

    public static function cleanup() {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE d < %s', wp_date( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
    }

    /** Cron requests: every scheduled job that ran (ours and plugins', e.g. Jetpack or LiteSpeed). */
    public static function hook( $tag ) {
        if ( ! is_string( $tag ) || isset( self::$hooks[ $tag ] ) || count( self::$hooks ) >= 8 ) return;
        if ( self::$cronHooks === null ) {
            self::$cronHooks = array();
            if ( function_exists( '_get_cron_array' ) ) foreach ( (array) _get_cron_array() as $events ) foreach ( (array) $events as $h => $x ) self::$cronHooks[ $h ] = 1;
        }
        if ( isset( self::$cronHooks[ $tag ] ) ) self::$hooks[ $tag ] = 1;
    }

    /** Which endpoint this request was: array( kind, path, action ). */
    protected static function endpoint() {
        $path = (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
        $path = '/' . trim( preg_replace( '~/+~', '/', $path ), '/' );
        $path = preg_replace( '~^/wishlist/[^/]+~', '/wishlist/*', $path );
        $path = preg_replace( '~^/wp-json/([^/]+(?:/[^/]+)?).*~', '/wp-json/$1', $path );
        if ( strlen( $path ) > 1 ) $path .= '/';

        if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
            $h = array_keys( self::$hooks );
            sort( $h );
            return array( 'cron', '/wp-cron.php', $h ? substr( implode( ',', $h ), 0, 80 ) : '(no job due)' );
        }
        if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) return array( 'ajax', '/wp-admin/admin-ajax.php', sanitize_key( (string) ( $_REQUEST['action'] ?? '' ) ) );
        if ( ! empty( $_GET['mm_go'] ) ) return array( 'go', '/?mm_go', sanitize_key( (string) ( $_GET['p'] ?? '' ) ) );
        if ( strpos( $path, '/wp-json/' ) === 0 ) return array( 'rest', $path, '' );
        if ( is_admin() ) return array( 'admin', $path, sanitize_key( (string) ( $_GET['page'] ?? '' ) ) );

        return array( 'page', $path, isset( $_GET['gid'] ) ? 'group' : '' );
    }

    public static function record() {
        global $wpdb;
        if ( empty( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->dbh ) || (int) get_option( 'mm_slow_db' ) < self::DB_VERSION ) return;
        if ( PHP_SAPI === 'cli' ) return;

        $start = (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? 0 );
        $ms = $start ? (int) round( ( microtime( true ) - $start ) * 1000 ) : 0;
        $cpu = 0;
        if ( self::$ru0 && function_exists( 'getrusage' ) ) {
            $r = getrusage();
            $t = function ( $x ) { return $x['ru_utime.tv_sec'] * 1000 + $x['ru_utime.tv_usec'] / 1000 + $x['ru_stime.tv_sec'] * 1000 + $x['ru_stime.tv_usec'] / 1000; };
            $cpu = max( 0, (int) round( $t( $r ) - $t( self::$ru0 ) ) );
        }

        list( $kind, $path, $action ) = self::endpoint();
        $ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
        $bot = ( $ua === '' || preg_match( '~bot|crawl|spider|slurp|preview|facebookexternalhit|mediapartners|curl|wget|python|scan|headless~i', $ua ) || ( class_exists( 'AISearch' ) && AISearch::botOf( $ua ) !== '' ) ) ? 1 : 0; // AI crawlers like meta-webindexer too
        $now = new DateTime( 'now', wp_timezone() );

        $wpdb->query( $wpdb->prepare(
            'INSERT INTO ' . self::table() . ' (d,h,kind,path,action,bot,n,ms,cpu,mx,slow) VALUES (%s,%d,%s,%s,%s,%d,1,%d,%d,%d,%d)
             ON DUPLICATE KEY UPDATE n = n + 1, ms = ms + VALUES(ms), cpu = cpu + VALUES(cpu), mx = GREATEST(mx, VALUES(mx)), slow = slow + VALUES(slow)',
            $now->format( 'Y-m-d' ), (int) $now->format( 'G' ), $kind, substr( $path, 0, 120 ), substr( $action, 0, 80 ), $bot, $ms, $cpu, $ms, $ms >= self::SLOW_MS ? 1 : 0
        ) );
    }

    /* ------------------------------------------------------------------ Insights */

    public static function summary( $p ) {
        global $wpdb;
        if ( (int) get_option( 'mm_slow_db' ) < self::DB_VERSION ) return null;
        $t = self::table();
        $w = $wpdb->prepare( 'WHERE d BETWEEN %s AND %s', $p[0], $p[1] );

        $tot = $wpdb->get_row( "SELECT SUM(n) n, SUM(ms) ms, SUM(cpu) cpu, SUM(slow) slow, SUM(CASE WHEN bot = 1 THEN cpu ELSE 0 END) botcpu FROM $t $w", ARRAY_A );
        $cpuAll = max( 1, (int) $tot['cpu'] );

        $top = $wpdb->get_results( "SELECT kind, path, action, SUM(n) n, SUM(ms) ms, SUM(cpu) cpu, MAX(mx) mx, SUM(slow) slow FROM $t $w GROUP BY kind, path, action ORDER BY cpu DESC LIMIT 20", ARRAY_A );
        $top = array_map( function ( $r ) use ( $cpuAll ) {
            $n = max( 1, (int) $r['n'] );
            return array( 'kind' => $r['kind'], 'path' => $r['path'], 'action' => $r['action'], 'n' => (int) $r['n'], 'avg' => (int) round( $r['ms'] / $n ), 'cpu' => (int) round( $r['cpu'] / $n ),
                'max' => (int) $r['mx'], 'slow' => (int) $r['slow'], 'share' => round( 100 * $r['cpu'] / $cpuAll, 1 ), 'cpu_min' => round( $r['cpu'] / 60000, 1 ) );
        }, $top );

        $hours = array_fill( 0, 24, 0 );
        foreach ( $wpdb->get_results( "SELECT h, SUM(cpu) cpu FROM $t $w GROUP BY h", ARRAY_A ) as $r ) $hours[ (int) $r['h'] ] = $r['cpu'] / 60000;
        // Average over the days that have data (the log started 2026-12-03), not the whole period.
        $days = max( 1, (int) $wpdb->get_var( "SELECT COUNT(DISTINCT d) FROM $t $w" ) );

        $since = $wpdb->get_var( "SELECT MIN(d) FROM $t" );

        return array(
            'requests' => (int) $tot['n'],
            'avg'      => $tot['n'] ? (int) round( $tot['ms'] / $tot['n'] ) : 0,
            'cpu_min'  => round( $tot['cpu'] / 60000, 1 ),
            'slow'     => (int) $tot['slow'],
            'bot_share' => round( 100 * $tot['botcpu'] / $cpuAll, 1 ),
            'top'      => $top,
            'hours'    => array_map( function ( $h, $v ) use ( $days ) { return array( 'name' => sprintf( '%02d:00', $h ), 'value' => round( $v / $days, 1 ) ); }, array_keys( $hours ), $hours ),
            'since'    => $since,
        );
    }

    public static function exportMd( $p, $table, $n ) {
        $s = self::summary( $p );
        $md = array( '## 7c. Server load (requests that reached WordPress; cached pages are not counted)' );
        if ( ! $s || ! $s['requests'] ) return implode( "\n", array_merge( $md, array( "_No data yet._\n" ) ) );
        $md[] = '- Counted since ' . $s['since'] . '. Requests: ' . $n( $s['requests'] ) . ', average ' . $s['avg'] . ' ms, CPU used ' . $s['cpu_min'] . ' min, ' . $n( $s['slow'] ) . ' took 2 s or more. Bots used ' . $s['bot_share'] . '% of the CPU. The plan has 2 CPU cores (2,880 CPU-minutes a day).';
        $md[] = '';
        $md[] = '### Endpoints by CPU used';
        $md[] = $table( array( 'Kind', 'Path', 'Action', 'Requests', 'Avg ms', 'Avg CPU ms', 'Max ms', '2s+', 'CPU min', 'Share' ), array_map( function ( $x ) use ( $n ) {
            return array( $x['kind'], $x['path'], $x['action'] !== '' ? $x['action'] : '-', $n( $x['n'] ), $x['avg'], $x['cpu'], $x['max'], $x['slow'], $x['cpu_min'], $x['share'] . '%' );
        }, $s['top'] ) );
        $md[] = '### CPU minutes per hour of day (Manila, average per day)';
        $md[] = $table( array( 'Hour', 'CPU min' ), array_map( function ( $x ) { return array( $x['name'], $x['value'] ); }, $s['hours'] ) );

        return implode( "\n", $md );
    }
}

SlowLog::init();
