<?php
/**
 * * SEO Class. Search presence for Manito Manita, on top of Yoast SEO (the live SEO plugin).
 *
 * - Homepage title / description / social image (versioned in code, not in Yoast settings).
 * - Private or utility pages (group dashboard, reset password) are noindex and out of the sitemap.
 * - Philippine English (en-PH) language and og:locale.
 * - WebApplication + Organization structured data on the homepage.
 * - /llms.txt: a plain summary of the site for AI search engines.
 *
 * Group dashboards keep their own title + noindex (Groups::groupMeta / groupWpRobots).
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

/**
 * No direct access to this file.
 *
 * @since 1.0.0
 */
defined( 'ABSPATH' ) || die();

/**
 * Class SEO
 */
class SEO {
    const DASHBOARD_PAGE = 23;
    const RESET_PAGE     = 1389;
    const OLD_GIFT_IDEAS = 77; // redirected to /exchange-gift-ideas-500-pesos/ (Landing::redirects)
    const FACEBOOK       = 'https://www.facebook.com/manitomanitaph';

    // 2026-11-09: "monito monita" had 675 impressions at 1.6% CTR. 2026-12-08: still 4.6% at position 1.9 (1,969 impressions,
    // Dec 2-5) while "manito manita" gets 26%: the searched spelling now leads; the brand query finds us either way.
    const HOME_TITLE = 'Monito Monita Online 2026: Free Bunutan Generator | Manito Manita';
    /** Search title / description overrides for other pages, by slug (beat what Yoast has stored). */
    const PAGES = array(
        // 2026-11-14: "Monito Monita Online: Free Name Draw in 2 Minutes (2026)" (was 2.5% CTR at position 3); replaced 2026-12-03 below.
        // 2026-12-03: low click rates in Search Console (Nov 3-29): 2.2% at position 3.9 / 1.1% at 6.6 / 0.6% at 3.7 /
        // 2.1% at 6.8. Year, "free", the Philippine angle and what you get (wishlists, OFW family) up front.
        'secret-santa-generator' => array(
            'Secret Santa Generator 2026: Free Name Draw with Wishlists (PH)',
            'Free Secret Santa generator for your office, barkada or family. Share one link, everyone joins by phone and adds a wishlist, and each person privately gets their match by email. No app, no sign-up.',
        ),
        'virtual-secret-santa' => array(
            'Virtual Secret Santa 2026: Free Online Draw for Remote Teams & OFW Families',
            'Do your Secret Santa online with remote teammates or family abroad. Free name draw, wishlists with shop links, shipping addresses and email reminders. Works on any phone, no app.',
        ),
        'kris-kringle-generator-philippines' => array(
            'Kris Kringle Generator Philippines 2026: Free Online Bunutan',
            'Free Kris Kringle name draw for your office or barkada Christmas party. Wishlists, gift ideas within your peso budget and private email matches. Set up in 2 minutes, no app.',
        ),
        // 2026-12-03 (second try; 2026-11-14 title stayed at 2.2%): lead with "generator", the word people search.
        'monito-monita-generator' => array(
            'Monito Monita Generator 2026: Free Online Draw with Wishlists',
            'Draw Monito Monita names online for free. Share one link, everyone joins by phone, adds a wishlist and gets their match by email. Gift ideas within your budget. No app needed.',
        ),
        // 2026-11-25: budget guides also carry the "Monito Monita" spelling (monitomonita.com targets it).
        // 2026-12-08: Dec 2-5 CTR 1.6% (300, 1,971 impressions) and 1.8% (500, 4,387) at position 6-7: shorter titles
        // that start with the searched words, and descriptions that promise useful picks people actually want.
        'exchange-gift-ideas-300-pesos' => array(
            'Exchange Gift Ideas Under ₱300 (2026): 24 Useful Picks',
            'Cheap but useful exchange gifts under ₱300 for Monito Monita, Kris Kringle or a class Christmas party. Every idea has a Shopee and Lazada link, so you can buy it in a minute.',
        ),
        'exchange-gift-ideas-500-pesos' => array(
            'Exchange Gift Ideas Under ₱500 (2026): 30 Useful Picks',
            'Gifts under ₱500 people actually use, for office Kris Kringle or Monito Monita: tech, self-care, home and food. Every idea has a Shopee and Lazada link to buy it fast.',
        ),
        'exchange-gift-ideas-1000-pesos' => array(
            '24 Exchange Gift Ideas Under ₱1,000 (2026): Monito Monita & Kris Kringle',
            'Exchange gift ideas worth ₱1,000 or less for office Kris Kringle and family Monito Monita: gadgets, home, self-care and more, with links to shop on Lazada and Shopee.',
        ),
        // 2026-11-29: registry guides also carry the other words people search ("christening", "baby registry").
        'baptism-gift-registry' => array(
            'Baptism & Christening Gift Registry: Free Binyag Gift List | Manito Manita',
            'Make a free baptism or christening (binyag) gift registry for your baby. Share one link with ninongs and ninangs, add Shopee and Lazada links, and avoid duplicate gifts.',
        ),
        'baby-shower-registry' => array(
            'Free Baby Registry & Baby Shower Registry Philippines | Manito Manita',
            'Make a free baby registry for your baby shower or gender reveal. Add diapers, bottles and essentials with Shopee and Lazada links, set quantities, and share one link. No duplicates.',
        ),
    );
    const HOME_DESC  = 'Free online Monito Monita draw for your Christmas party: share one link, everyone joins by phone, adds a wishlist and gets their match by email. Ready in 2 minutes, no app.';

    protected static $hooked = false;

    public static function init() {
        if ( self::$hooked ) return;
        self::$hooked = true;

        // Homepage metadata (Yoast).
        add_filter( 'wpseo_title', array( __CLASS__, 'title' ), 20 );
        add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'title' ), 20 );
        add_filter( 'wpseo_twitter_title', array( __CLASS__, 'title' ), 20 );
        add_filter( 'wpseo_metadesc', array( __CLASS__, 'description' ), 20 );
        add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'description' ), 20 );
        add_filter( 'wpseo_twitter_description', array( __CLASS__, 'description' ), 20 );
        add_filter( 'wpseo_opengraph_image', array( __CLASS__, 'image' ), 20 );
        add_filter( 'wpseo_twitter_image', array( __CLASS__, 'image' ), 20 );
        add_filter( 'wpseo_twitter_card_type', array( __CLASS__, 'cardType' ), 20 );
        add_action( 'wpseo_add_opengraph_images', array( __CLASS__, 'defaultImage' ) );

        // Utility pages: noindex + not in the sitemap.
        add_filter( 'wpseo_robots', array( __CLASS__, 'robots' ), 20 );
        add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( __CLASS__, 'sitemapExclude' ) );

        // Philippine English.
        add_filter( 'language_attributes', array( __CLASS__, 'lang' ) );
        add_filter( 'wpseo_locale', array( __CLASS__, 'locale' ) );
        add_filter( 'wpseo_og_locale', array( __CLASS__, 'locale' ) ); // Yoast 14+ name for the og:locale filter

        add_action( 'wp_head', array( __CLASS__, 'schema' ), 30 );
        add_action( 'init', array( __CLASS__, 'llms' ), 1 );
    }

    protected static function isHome() {
        return is_front_page() || is_page_template( 'template-homepage.php' );
    }

    protected static function pageOverride( $i ) {
        if ( ! is_page() ) return null;
        $slug = (string) get_post_field( 'post_name', get_queried_object_id() );

        if ( isset( self::PAGES[ $slug ] ) ) return self::PAGES[ $slug ][ $i ];
        // "Something X" theme guides: the title lives in GiftGuides (Yoast only got it once, when the page was made).
        if ( $i === 0 && strpos( $slug, 'something-' ) === 0 && class_exists( 'GiftGuides' ) ) {
            $p = GiftGuides::pages();
            if ( ! empty( $p[ $slug ]['title'] ) ) return html_entity_decode( $p[ $slug ]['title'], ENT_QUOTES, 'UTF-8' );
        }

        return null;
    }

    public static function title( $title ) {
        if ( self::isHome() ) return self::HOME_TITLE;

        return self::pageOverride( 0 ) ?? $title;
    }

    public static function description( $desc ) {
        if ( self::isHome() ) return self::HOME_DESC;

        return self::pageOverride( 1 ) ?? $desc;
    }

    public static function imageUrl() {
        return get_template_directory_uri() . '/assets/images/og-manitomanita.jpg';
    }

    public static function image( $img ) {
        // Homepage and any page without its own image get the branded card.
        return ( self::isHome() || ! $img ) ? self::imageUrl() : $img;
    }

    /**
     * Pages without their own image (e.g. landing pages) still get the branded share card.
     */
    public static function defaultImage( $images ) {
        if ( is_object( $images ) && method_exists( $images, 'has_images' ) && ! $images->has_images() ) {
            $images->add_image( array( 'url' => self::imageUrl(), 'width' => 1200, 'height' => 630, 'type' => 'image/jpeg' ) );
        }
    }

    public static function cardType( $type ) {
        return 'summary_large_image';
    }

    public static function robots( $robots ) {
        if ( is_page( self::DASHBOARD_PAGE ) && isset( $_GET['gid'] ) ) return 'noindex, nofollow'; // private group pages
        if ( is_page( array( self::DASHBOARD_PAGE, self::RESET_PAGE ) ) ) return 'noindex, follow';
        return $robots;
    }

    public static function sitemapExclude( $ids ) {
        return array_unique( array_merge( (array) $ids, array( self::DASHBOARD_PAGE, self::RESET_PAGE, self::OLD_GIFT_IDEAS ) ) );
    }

    public static function lang( $output ) {
        return preg_replace( '/lang="[^"]*"/', 'lang="en-PH"', $output );
    }

    public static function locale( $locale ) {
        return 'en_PH';
    }

    /**
     * Homepage: the app itself (free web application) and who runs it.
     */
    public static function schema() {
        if ( ! self::isHome() ) return;

        $home = home_url( '/' );
        $graph = array(
            '@context' => 'https://schema.org',
            '@graph'   => array(
                array(
                    '@type'  => 'Organization',
                    '@id'    => $home . '#mm-org',
                    'name'   => 'Manito Manita',
                    'url'    => $home,
                    'logo'   => get_template_directory_uri() . '/assets/images/logo.png',
                    'sameAs' => array_values( wp_list_pluck( Theme::socials(), 1 ) ),
                ),
                array(
                    '@type'               => 'WebApplication',
                    '@id'                 => $home . '#mm-app',
                    'name'                => 'Manito Manita',
                    'alternateName'       => array( 'Monito Monita generator', 'Kris Kringle generator', 'Secret Santa generator', 'Online bunutan' ),
                    'url'                 => $home,
                    'image'               => self::imageUrl(),
                    'description'         => self::HOME_DESC,
                    'applicationCategory' => 'LifestyleApplication',
                    'operatingSystem'     => 'Any (web browser)',
                    'inLanguage'          => 'en-PH',
                    'isAccessibleForFree' => true,
                    'offers'              => array( '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'PHP' ),
                    'featureList'         => array(
                        'Free name draw for Secret Santa, Kris Kringle and Monito Monita',
                        'Wishlists with links',
                        'Gift ideas within the group budget',
                        'Private match reveal and email notifications',
                        'Exclusions, unshuffle and organizer tools with PRO',
                    ),
                    'publisher'           => array( '@id' => $home . '#mm-org' ),
                ),
            ),
        );

        echo '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
    }

    /**
     * /llms.txt (https://llmstxt.org): what the site is, for AI search engines.
     */
    public static function llms() {
        $path = trim( (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
        if ( $path !== 'llms.txt' ) return;

        $home = home_url( '/' );
        $stats = class_exists( 'Groups' ) ? Groups::siteStats() : array( 'groups' => 0 );
        $groups = ! empty( $stats['groups'] ) ? number_format( $stats['groups'] ) . '+ groups' : 'thousands of groups';

        header( 'Content-Type: text/plain; charset=utf-8' );
        header( 'Cache-Control: public, max-age=86400' );

        echo "# Manito Manita\n\n";
        echo "> Free online Secret Santa, Kris Kringle and Monito Monita (Manito Manita) name generator, made in the Philippines. Used by {$groups}.\n\n";
        echo "Manito Manita lets anyone create a gift exchange group in about 2 minutes, share one link, and shuffle names so every member privately sees who they give a gift to. It is free forever with no sign-up and no app: members join with a name, screen name, email and password for that group.\n\n";
        echo "## Free features\n\n";
        echo "- Unlimited members, fair private shuffle (nobody gets themselves)\n";
        echo "- Wishlists with links (e.g. Lazada, Shopee)\n";
        echo "- Gift ideas within the group's spending minimum (in pesos)\n";
        echo "- Email notifications, exchange-day reminder, comments on wishlists\n\n";
        echo "## PRO (optional, PHP 199 one-time per group)\n\n";
        echo "- Exclusions (couples or family won't get each other)\n";
        echo "- Weekly Drops: an optional themed mini-gift each week with an email to everyone, and a reveal of who gave to whom\n";
        echo "- A co-organizer with their own password, and color themes for the group page\n";
        echo "- Anonymous Q&A: members ask the person they're giving to a question (size, likes, allergies) without revealing who they are\n";
        echo "- Unshuffle to let late joiners in (3 unshuffles included), reshuffle\n";
        echo "- Reminders, auto-shuffle, gift status board, remove or edit members, see matches, export, no ads\n\n";
        echo "## Key pages\n\n";
        echo "- [Home and group creation]({$home})\n";
        echo "- [How it works]({$home}#how-it-works)\n";
        echo "- [Free vs PRO]({$home}#pro)\n";
        echo "- [FAQ]({$home}#faq)\n";
        echo "- [My Wishlist (personal, any occasion)]({$home}my-wishlist/)\n";
        echo "- [Free online gift registry for any store and occasion: wedding, binyag, debut, baby shower, birthday]({$home}gift-registry-philippines/)\n";
        if ( class_exists( 'Ads' ) && Ads::open() ) echo "- [Advertise with us (for businesses)]({$home}advertise/)\n";
        echo "- Help: the \"Ask Manito\" chat on every page answers questions about the site\n\n";
        echo "## Social\n\n";
        foreach ( Theme::socials() as $s ) echo '- [' . $s[0] . '](' . $s[1] . ")\n";
        echo "\n";
        echo "## Terms\n\n";
        echo "Monito Monita / Manito Manita is the Filipino name for Secret Santa, often with weekly themed gifts in December. Kris Kringle is the name used in the Philippines, Australia and Ireland.\n";
        exit;
    }
}

SEO::init();
