<?php
/**
 * RegistryGuides Class. More gift registry search pages (2026-11-29), to rank for "gift registry
 * Philippines" and the occasions store registries (SM, Rustan's, Crate & Barrel) list but we didn't:
 *
 * - /gift-registry-philippines/ : the registries hub. Online registry for any store vs a single-store
 *   registry, every occasion guide, FAQ.
 * - Birthday, kids birthday, bridal shower, anniversary, Christmas and First Communion guides.
 *
 * Same page shape as Landing::registryPages (type "registry", template-landing.php), created once by
 * Landing::seed; edits in WP Admin are kept. Ideas: "Label | store search words | max price".
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class RegistryGuides {
    const HUB = 'gift-registry-philippines';

    /** Footer "Gift registries" column: the biggest occasions, then a link to the hub. */
    const FOOTER = array( 'wedding', 'debut', 'baptism', 'baby-shower', 'birthday', 'christmas' );

    /** Occasion => slug of the guides in this file (merged into Landing::registrySlugs). */
    public static function slugs() {
        return array(
            'birthday'      => 'birthday-wishlist',
            'kiddie-party'  => 'kids-birthday-gift-ideas',
            'bridal-shower' => 'bridal-shower-registry',
            'anniversary'   => 'anniversary-gift-ideas',
            'christmas'     => 'christmas-wishlist',
            'communion'     => 'first-communion-gift-ideas',
        );
    }

    public static function init() {
        add_filter( 'wp_nav_menu_objects', array( __CLASS__, 'headerCta' ) );
        add_filter( 'nav_menu_link_attributes', array( __CLASS__, 'headerCtaAttrs' ), 10, 2 );
    }

    /**
     * Occasion of the registry page being viewed ('any' on My Wishlist and the hub), or null on other pages.
     */
    public static function currentOccasion() {
        if ( ! class_exists( 'Registries' ) || ! is_page() ) return null;
        if ( is_page_template( 'template-my-wishlist.php' ) ) return 'any';
        if ( ! is_page_template( 'template-landing.php' ) || ! function_exists( 'get_field' ) ) return null;

        $id = get_queried_object_id();
        if ( get_field( 'mm_type', $id ) !== 'registry' ) return null;

        return Registries::valid( (string) get_field( 'mm_occasion', $id ) );
    }

    /** Registry pages: the header "Create Group" button creates a registry instead (occasion picked). */
    public static function headerCta( $items ) {
        $occ = self::currentOccasion();
        if ( $occ === null ) return $items;

        foreach ( $items as $item ) {
            if ( isset( $item->url ) && strpos( (string) $item->url, '#create-group' ) !== false ) {
                $item->title = 'Create Registry';
                $item->url = Registries::createUrl( $occ );
                $item->mm_registry = $occ;
            }
        }

        return $items;
    }

    public static function headerCtaAttrs( $atts, $item ) {
        if ( ! empty( $item->mm_registry ) ) {
            $atts['data-mm-track'] = 'wishlist_cta';
            $atts['data-mm-slot'] = 'registry-guide-' . $item->mm_registry . ':header';
        }

        return $atts;
    }

    public static function isHub( $slug ) {
        return (string) $slug === self::HUB;
    }

    /** Hub link, or '' while it isn't published. */
    public static function hubUrl() {
        $pg = get_page_by_path( self::HUB );

        return ( $pg && $pg->post_status === 'publish' ) ? get_permalink( $pg ) : '';
    }

    public static function pages() {
        $free = array( 'Is it free?', 'Yes. Making and sharing a registry is free, with no app to install and no limit on items or guests.' );
        $cash = array( 'Can guests give cash instead?', 'Yes. Upload your own GCash, Maya or bank QR and add a short note. Guests scan it in their own app and the money goes straight to you; Manito Manita never handles it.' );
        $dupe = array( 'How do guests avoid buying the same gift?', 'Each item has an &ldquo;I&rsquo;ll get this&rdquo; button. Once a guest taps it, others see it&rsquo;s taken. For things you need several of, guests reserve one or more pieces and everyone sees how many are left.' );
        $p = array();

        $p[ self::HUB ] = array(
            'occasion' => 'any',
            'kw'       => 'gift registry philippines',
            'title'    => 'Free Online Gift Registry Philippines: Any Store, Any Occasion | Manito Manita',
            'desc'     => 'Make a free online gift registry for a wedding, binyag, debut, baby shower or birthday. Add items from Shopee, Lazada or any store, plus a GCash QR. Guests reserve, no duplicates.',
            'eyebrow'  => 'Gift registry &middot; Philippines',
            'h1'       => 'Free online gift registry <span>for any store, any occasion</span>',
            'lead'     => 'One list for your wedding, binyag, debut or birthday, with gifts from Shopee, Lazada or any shop you like. Share one link, guests reserve a gift, and nothing gets doubled.',
            'intro'    => 'What is a gift registry, and how does an online one work?',
            'body'     => '<p>A <strong>gift registry</strong> is a list of gifts you&rsquo;d love to receive for a big occasion, shared with your guests so they can pick something you actually need. In the Philippines, most people know registries from department stores, where you list items from that one store and guests buy them there.</p>'
                . '<p>An <strong>online gift registry</strong> on Manito Manita works with any store. Paste a link from Shopee, Lazada, a local shop on Instagram, or write the item down with no link at all. Say how many you need (8 plates, 3 swaddles), mark your top picks as Most wanted, and share one link on your invitation, wedding website or the family group chat.</p>'
                . '<p>Guests open the link without signing up and tap &ldquo;I&rsquo;ll get this&rdquo;, so others see it&rsquo;s taken. For weddings, baptisms and baby showers you see who reserved what, which makes thank-you notes easy; for birthdays and debuts it stays a surprise. If guests prefer to give cash, add your own GCash, Maya or bank QR.</p>'
                . '<h3>Online registry vs store registry</h3>'
                . '<div class="mml-table"><table>'
                . '<thead><tr><th></th><th>Manito Manita registry</th><th>Store registry</th></tr></thead>'
                . '<tbody>'
                . '<tr><th>Gifts from</th><td>Any store: Shopee, Lazada, local shops, or no link</td><td>That store&rsquo;s items only</td></tr>'
                . '<tr><th>Setting it up</th><td>On your phone in about 2 minutes</td><td>Online, in the app or at a branch, depending on the store</td></tr>'
                . '<tr><th>Guests need</th><td>Just your link, no account or app</td><td>The store&rsquo;s website, app or a store visit</td></tr>'
                . '<tr><th>Cash gifts</th><td>Your own GCash, Maya or bank QR; the money goes straight to you</td><td>Depends on the store</td></tr>'
                . '<tr><th>Occasions</th><td>Wedding, binyag, debut, baby shower, birthdays, housewarming and more</td><td>Usually weddings and babies, some stores more</td></tr>'
                . '<tr><th>Cost</th><td>Free</td><td>Usually free to register</td></tr>'
                . '</tbody></table></div>'
                . '<p>Already registered at a store you love? You can keep it and use Manito Manita for everything else: add the store registry link as one item, and list the gifts from other shops next to it.</p>',
            'faq'      => array(
                $free,
                array( 'What is the best gift registry in the Philippines?', 'It depends on where you want the gifts from. A store registry is good if everything you want is in one store. An online registry like Manito Manita lets you mix items from Shopee, Lazada and any shop in one list, add a cash QR, and guests only need the link.' ),
                array( 'Can I add items from Shopee and Lazada?', 'Yes. Paste the product link from Shopee, Lazada or any online shop. You can also add an item without a link, like &ldquo;any baby clothes, 6 to 12 months&rdquo;.' ),
                $dupe,
                $cash,
                array( 'Which occasions can I make a registry for?', 'Wedding, bridal shower, baptism (binyag), baby shower or gender reveal, first birthday, kiddie party, debut, birthday, graduation, housewarming or house blessing, despedida, anniversary, First Communion, retirement, Christmas, or any day.' ),
                array( 'Do guests need to sign up or download an app?', 'No. Guests open your link in any phone browser, see the list and tap &ldquo;I&rsquo;ll get this&rdquo;. Only you need a login to edit the list.' ),
                array( 'Can I keep my registry private?', 'Yes. Your registry is only shown to people who have the link, and it is never listed in search engines.' ),
            ),
            'related'  => array( 'wedding-gift-registry-philippines', 'baptism-gift-registry', 'debut-wishlist' ),
        );

        $p['birthday-wishlist'] = array(
            'occasion' => 'birthday',
            'kw'       => 'birthday wishlist',
            'title'    => 'Birthday Wishlist & Registry: Free Gift List You Can Share | Manito Manita',
            'desc'     => 'Make a free birthday wishlist with Shopee and Lazada links and share one link with family and friends. They reserve a gift, so you get what you want and nothing is doubled.',
            'eyebrow'  => 'Birthday &middot; Wishlist',
            'h1'       => 'Birthday wishlist <span>your friends can actually use</span>',
            'lead'     => 'Tired of &ldquo;Ano gusto mo?&rdquo; every year? Put what you&rsquo;d love in one list with shop links, share it, and let friends reserve a gift without spoiling the surprise.',
            'intro'    => 'How a birthday wishlist works',
            'body'     => '<p>A <strong>birthday wishlist</strong> (or birthday registry) is a list of gifts you&rsquo;d be happy to get, shared with the people who ask. It saves them the guessing and saves you from a drawer full of mugs.</p>'
                . '<p>Create your list with your name and birthday, add items with links from Shopee, Lazada or any store, and mark your top picks as Most wanted. Share the link in your barkada, office or family group chat, or add it to your birthday party invite.</p>'
                . '<p>Friends tap &ldquo;I&rsquo;ll get this&rdquo; so others know it&rsquo;s taken. Birthday lists keep reservations a surprise by default: you only see which items are taken, not who took them. Cash gifts work too, with your own GCash QR.</p>'
                . '<p>Shopping for someone&rsquo;s birthday without a list? The ideas below are grouped by budget, and each button opens the store already filtered to that price.</p>',
            'groups'   => array(
                array( 'Under &#8369;500', "Insulated tumbler | insulated tumbler | 500\nScented candle | scented candle | 500\nPhone accessories | phone accessories | 500\nSkincare mini set | skincare set | 500" ),
                array( '&#8369;500 to &#8369;1,500', "Perfume | perfume | 1500\nWireless earbuds | wireless earbuds | 1500\nSling bag | sling bag | 1500\nDesk lamp | led desk lamp | 1500" ),
                array( '&#8369;1,500 and up', "Smart watch | smart watch | 5000\nBluetooth speaker | bluetooth speaker | 3000\nInstax camera | instax mini | 6000\nMassage gun | massage gun | 3000" ),
            ),
            'faq'      => array(
                $free,
                array( 'Is it okay to share a birthday wishlist?', 'Yes, especially when people ask what you want. Share it when someone asks, or add a short note like &ldquo;No gift needed, but if you&rsquo;d like to&hellip;&rdquo; to keep it light.' ),
                $dupe,
                array( 'Will I see who reserved my gifts?', 'Not by default. Birthday lists keep it a surprise, so you only see which items are taken. You can change this anytime.' ),
                $cash,
                array( 'Can I use the same list every year?', 'Yes. Update the date and the items, and keep the same link.' ),
            ),
            'related'  => array( self::HUB, 'debut-wishlist', 'kids-birthday-gift-ideas' ),
        );

        $p['kids-birthday-gift-ideas'] = array(
            'occasion' => 'kiddie-party',
            'kw'       => 'kids birthday gift ideas',
            'title'    => 'Kids Birthday Gift Ideas Philippines by Budget + Free Wishlist | Manito Manita',
            'desc'     => 'Birthday gift ideas for kids 2 to 10, grouped by budget, with Shopee and Lazada buttons. Parents can share a free kiddie party wishlist so toys aren&rsquo;t doubled.',
            'eyebrow'  => 'Kiddie party &middot; Birthday',
            'h1'       => 'Kids birthday gift ideas <span>and a wishlist for the party</span>',
            'lead'     => 'Toys, books and art sets kids actually play with, grouped by budget. Parents: share one wishlist for the kiddie party so your child doesn&rsquo;t get three of the same toy.',
            'intro'    => 'What to give at a kiddie party',
            'body'     => '<p>A Filipino <strong>kiddie party</strong> usually means classmates, cousins and neighbors, and every guest brings a gift. The safest picks are things that build or create (blocks, art sets, puzzles), books for their reading level, and outdoor toys.</p>'
                . '<p>Parents can create a free <strong>kids birthday wishlist</strong> with the child&rsquo;s name and party date, add toys with shop links, and share it in the class or family group chat. Guests reserve a gift, and you can see who brought what for thank-you notes.</p>'
                . '<p>Buying for a kid&rsquo;s party? Use the ideas below; each button opens the store filtered to the budget.</p>',
            'groups'   => array(
                array( 'Under &#8369;500', "Story books | story books for kids | 500\nArt set | art set for kids | 500\nPlush toy | plush toy | 500\nKids tumbler | kids tumbler | 500" ),
                array( '&#8369;500 to &#8369;1,500', "Building blocks | building blocks kids | 1500\nBoard games | board games for kids | 1500\nJigsaw puzzle | jigsaw puzzle kids | 1000\nScience kit | science kit for kids | 1500" ),
                array( '&#8369;1,500 and up', "Kids scooter | kids scooter | 3000\nRemote control car | remote control car | 3000\nKids bike | kids bike | 5000\nKids smart watch | kids smart watch | 3000" ),
            ),
            'faq'      => array(
                $free,
                array( 'How much should I spend on a kids birthday gift?', 'For classmates and kiddie parties, &#8369;300 to &#8369;800 is common. Godparents and close family often spend more. A wishlist lets parents show options at every price.' ),
                array( 'What is a good gift for a 5 year old?', 'Building blocks, art and craft sets, picture books, puzzles, a scooter or a simple board game. Check the age on the box for small parts.' ),
                $dupe,
                $cash,
            ),
            'related'  => array( self::HUB, 'first-birthday-wishlist', 'birthday-wishlist' ),
        );

        $p['bridal-shower-registry'] = array(
            'occasion' => 'bridal-shower',
            'kw'       => 'bridal shower registry',
            'title'    => 'Bridal Shower Registry & Gift Ideas Philippines (Free) | Manito Manita',
            'desc'     => 'Make a free bridal shower registry with Shopee and Lazada links, or find bridal shower gift ideas by budget. Guests reserve a gift so nothing is doubled.',
            'eyebrow'  => 'Bridal shower &middot; Registry',
            'h1'       => 'Bridal shower registry <span>for the bride-to-be</span>',
            'lead'     => 'Robes, spa sets, kitchen tools and the little things for married life. Share one list for the bridal shower, and the barkada reserves what they&rsquo;ll bring.',
            'intro'    => 'How a bridal shower registry works',
            'body'     => '<p>A <strong>bridal shower</strong> is the bride&rsquo;s party with her closest friends before the wedding. Gifts are usually more personal than wedding gifts: self-care, lingerie, things for the new kitchen, or keepsakes.</p>'
                . '<p>The bride (or the maid of honor) creates a free <strong>bridal shower registry</strong> with her name and the shower date, adds items with shop links and quantities, and shares it in the group chat. Guests tap &ldquo;I&rsquo;ll get this&rdquo; and the bride sees who reserved what, so thank-yous are easy.</p>'
                . '<p>Keep it separate from the wedding registry: the bridal shower list is for personal gifts, the wedding list for the home.</p>',
            'groups'   => array(
                array( 'Under &#8369;1,000', "Satin robe | bridal robe | 1000\nScented candles | scented candle gift set | 1000\nJewelry box | jewelry box | 1000\nBath and body set | bath and body gift set | 1000" ),
                array( '&#8369;1,000 to &#8369;3,000', "Spa gift set | spa gift set | 3000\nKitchen utensil set | kitchen utensil set | 3000\nSatin pajama set | satin pajama set | 2000\nPerfume | perfume for women | 3000" ),
                array( '&#8369;3,000 and up', "Stand mixer | stand mixer | 8000\nAir fryer | air fryer | 5000\nDesigner perfume | designer perfume women | 7000\nGold jewelry | gold necklace | 10000" ),
            ),
            'faq'      => array(
                $free,
                array( 'What do you give at a bridal shower?', 'Personal gifts for the bride: a robe, spa or bath sets, lingerie, jewelry, kitchen tools or a keepsake. Bigger home items usually go on the wedding registry.' ),
                array( 'Who makes the bridal shower registry?', 'The bride or the maid of honor. Whoever makes it can share the link with the guests.' ),
                $dupe,
                $cash,
            ),
            'related'  => array( self::HUB, 'wedding-gift-registry-philippines', 'anniversary-gift-ideas' ),
        );

        $p['anniversary-gift-ideas'] = array(
            'occasion' => 'anniversary',
            'kw'       => 'anniversary gift ideas',
            'title'    => 'Anniversary Gift Ideas Philippines for Him, Her & Parents | Manito Manita',
            'desc'     => 'Anniversary gift ideas by budget for your partner or for your parents&rsquo; silver or golden anniversary, with Shopee and Lazada buttons. Plus a free wishlist to share.',
            'eyebrow'  => 'Anniversary &middot; Gift ideas',
            'h1'       => 'Anniversary gift ideas <span>for your partner or your parents</span>',
            'lead'     => 'From a monthsary surprise to your parents&rsquo; golden anniversary: gift ideas by budget, and a wishlist the family can share for the big ones.',
            'intro'    => 'What to give for an anniversary',
            'body'     => '<p>For a partner, the best <strong>anniversary gift</strong> is personal: a couple watch, a photo keepsake, perfume, or a date you plan together. For parents celebrating a <strong>silver (25th) or golden (50th) anniversary</strong> or a renewal of vows, the whole family usually chips in for something bigger.</p>'
                . '<p>Planning a party for your parents? Create a free <strong>anniversary wishlist</strong> with their names and the date, list what they&rsquo;d enjoy (a massage chair, a trip, new appliances), and share it with the titos, titas and cousins. Everyone reserves a part, so the gifts don&rsquo;t overlap.</p>',
            'groups'   => array(
                array( 'Under &#8369;1,000', "Photo frame | photo frame | 1000\nCouple keychain | couple keychain | 500\nScented candle | scented candle gift set | 1000\nPersonalized mug | personalized mug | 700" ),
                array( '&#8369;1,000 to &#8369;3,000', "Couple watch | couple watch | 3000\nPerfume | perfume | 3000\nSilver bracelet | silver bracelet | 3000\nWallet | leather wallet | 2000" ),
                array( '&#8369;3,000 and up', "Massager | massage chair cushion | 6000\nSmart watch | smart watch | 8000\nCoffee maker | coffee maker | 5000\nGold jewelry | gold necklace | 10000" ),
            ),
            'faq'      => array(
                $free,
                array( 'What is a good anniversary gift for parents?', 'Something the whole family gives together: a massager or massage chair, a staycation, new appliances, a family photo shoot, or jewelry for a silver or golden anniversary.' ),
                array( 'What are the traditional anniversary gifts?', 'Silver for the 25th anniversary and gold for the 50th are the best known. Paper (1st), wood (5th) and tin (10th) are also traditional.' ),
                $dupe,
                $cash,
            ),
            'related'  => array( self::HUB, 'wedding-gift-registry-philippines', 'birthday-wishlist' ),
        );

        $p['christmas-wishlist'] = array(
            'occasion' => 'christmas',
            'kw'       => 'christmas wishlist',
            'title'    => 'Christmas Wishlist Maker: Free List for Family, Ninongs & Ninangs | Manito Manita',
            'desc'     => 'Make a free Christmas wishlist with Shopee and Lazada links and share it with family and godparents. They reserve a gift, so nobody buys the same thing. No app needed.',
            'eyebrow'  => 'Christmas &middot; Wishlist',
            'h1'       => 'Christmas wishlist <span>for the whole family</span>',
            'lead'     => 'Titos, titas, ninongs and ninangs all ask the same question. Share one Christmas list with shop links, and they reserve a gift so nobody buys the same thing.',
            'intro'    => 'How a Christmas wishlist works',
            'body'     => '<p>Filipino Christmas means a lot of gift givers: parents, lolos and lolas, titos and titas, and every ninong and ninang. A <strong>Christmas wishlist</strong> answers &ldquo;Ano gusto mo?&rdquo; once, for everyone.</p>'
                . '<p>Create a list with your name (or your child&rsquo;s, for the inaanak gifts), add what you&rsquo;d love with links from Shopee, Lazada or any store, and share it in the family group chat. Each person taps &ldquo;I&rsquo;ll get this&rdquo;, and Christmas lists keep it a surprise: you only see which items are taken.</p>'
                . '<p>Doing an exchange gift instead? Draw names for your Monito Monita or Kris Kringle in a free group, where everyone adds a wishlist for their giver.</p>',
            'groups'   => array(
                array( 'Under &#8369;500', "Insulated tumbler | insulated tumbler | 500\nScented candle | scented candle | 500\nChocolates | chocolate gift box | 500\nKids story books | story books for kids | 500" ),
                array( '&#8369;500 to &#8369;1,500', "Skincare set | skincare gift set | 1500\nWireless earbuds | wireless earbuds | 1500\nPajama set | pajama set | 1000\nBuilding blocks | building blocks kids | 1500" ),
                array( '&#8369;1,500 and up', "Smart watch | smart watch | 5000\nAir fryer | air fryer | 4000\nBluetooth speaker | bluetooth speaker | 3000\nRemote control car | remote control car | 3000" ),
            ),
            'faq'      => array(
                $free,
                array( 'How do I make a Christmas wishlist for my child?', 'Create the list with your child&rsquo;s name, add the toys and clothes they want (with sizes), and share it with the godparents and family. You can make one list per child.' ),
                $dupe,
                array( 'Will I see who is giving what?', 'Not by default. Christmas lists keep it a surprise, so you only see which items are taken. You can change this anytime.' ),
                array( 'Is this the same as Monito Monita?', 'No. A Christmas wishlist is your own list for anyone who wants to give you something. For an exchange gift where everyone draws a name, create a free Monito Monita group instead.' ),
                $cash,
            ),
            'related'  => array( self::HUB, 'monito-monita-gift-ideas', 'kids-birthday-gift-ideas' ),
        );

        $p['first-communion-gift-ideas'] = array(
            'occasion' => 'communion',
            'kw'       => 'first communion gift ideas',
            'title'    => 'First Communion Gift Ideas & Confirmation Gifts + Free Registry | Manito Manita',
            'desc'     => 'First Communion and Confirmation gift ideas by budget, from rosaries to keepsakes, with Shopee and Lazada buttons. Parents can share a free gift registry with godparents.',
            'eyebrow'  => 'First Communion &middot; Confirmation',
            'h1'       => 'First Communion gift ideas <span>and a registry for godparents</span>',
            'lead'     => 'Rosaries, children&rsquo;s Bibles and keepsakes they&rsquo;ll keep for years. Ideas by budget, plus a list parents can share with ninongs and ninangs.',
            'intro'    => 'What to give for a First Communion or Confirmation',
            'body'     => '<p>A <strong>First Communion</strong> or <strong>Confirmation</strong> is a milestone for Catholic families, and the godparents usually give a gift to remember it by. Classic gifts are a rosary, a children&rsquo;s Bible or prayer book, a keepsake box, or a cross necklace.</p>'
                . '<p>Parents can create a free <strong>communion registry</strong> with the child&rsquo;s name and the date, list what they&rsquo;d like, and share it with the godparents. You can see who reserved what, so thank-you notes are easy.</p>',
            'groups'   => array(
                array( 'Under &#8369;500', "Rosary | rosary | 500\nPrayer book for kids | prayer book for kids | 500\nHoly card frame | religious photo frame | 500\nRosary pouch | rosary pouch | 300" ),
                array( '&#8369;500 to &#8369;1,500', "Children&rsquo;s Bible | bible for kids | 1500\nKeepsake box | keepsake box | 1000\nCross necklace | cross necklace | 1500\nAngel figurine | angel figurine | 1000" ),
                array( '&#8369;1,500 and up', "Silver rosary | silver rosary | 3000\nSilver cross necklace | silver cross necklace | 3000\nKids watch | kids watch | 2500\nGold cross pendant | gold cross pendant | 8000" ),
            ),
            'faq'      => array(
                $free,
                array( 'What do godparents give for a First Communion?', 'A rosary, a children&rsquo;s Bible, a cross necklace, a keepsake box or a framed photo of the day. Some also give cash in an envelope.' ),
                $dupe,
                $cash,
            ),
            'related'  => array( self::HUB, 'baptism-gift-registry', 'kids-birthday-gift-ideas' ),
        );

        foreach ( $p as $slug => $v ) {
            $p[ $slug ] += array( 'type' => 'registry' );
        }

        return $p;
    }
}

RegistryGuides::init();
