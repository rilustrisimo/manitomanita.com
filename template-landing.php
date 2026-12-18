<?php
/**
 * Template Name: Landing
 *
 * Landing pages edited in WordPress: generator pages, gift guides, theme lists and legal pages.
 * Fields: includes/acf-json/group_mm_landing.json (read by Landing::fromPage). Titles, descriptions,
 * breadcrumbs and the sitemap come from Yoast. Uses mm-home.css plus .mml-* additions.
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @version   1.0.0
 */

/**
 * No direct access to this file.
 *
 * @since 1.0.0
 */
defined( 'ABSPATH' ) || die();

the_post();
$p = Landing::fromPage( get_the_ID() );
$slot = 'landing:' . $p['slug'];

// Registry guides send people to My Wishlist with the occasion picked; every other page creates a group.
$isReg = $p['type'] === 'registry';
$occ = $isReg ? Registries::get( $p['occasion'] ) : null;
$ctaUrl = $isReg ? Registries::createUrl( $p['occasion'] ) : '#create-group';
$ctaTxt = $isReg ? 'Create your ' . strtolower( wp_strip_all_tags( html_entity_decode( $occ['noun'] ) ) ) : 'Create a free group';
// The registries hub (/gift-registry-philippines/): every occasion instead of one occasion's gift ideas.
$isHub = $isReg && class_exists( 'RegistryGuides' ) && RegistryGuides::isHub( $p['slug'] );
if ( $isHub ) $ctaTxt = 'Create your free registry';
$ctaAttr = function ( $where ) use ( $isReg, $slot, $p ) {
	return $isReg
		? 'data-mm-track="wishlist_cta" data-mm-slot="' . esc_attr( 'registry-guide-' . $p['occasion'] . ( $where ? ':' . $where : '' ) ) . '"'
		: 'data-mm-track="create_group_click" data-mm-slot="' . esc_attr( $slot . ( $where ? ':' . $where : '' ) ) . '"';
};

get_header();

if ( $p['type'] === 'legal' ) : ?>
<div class="mm-home mm-landing mm-legal">
	<section class="mmh-hero mml-hero mml-legal-hero">
		<div class="mmh-wrap mmh-wrap--narrow">
			<nav class="mml-crumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a> <span aria-hidden="true">/</span> <span><?php echo esc_html( $p['h1'] ); ?></span></nav>
			<h1 class="mmh-hero__title"><?php echo esc_html( $p['h1'] ); ?></h1>
			<p class="mmh-hero__lead"><?php echo $p['lead']; ?></p>
			<?php if ( $p['updated'] ) : ?><p class="mml-updated">Last updated <?php echo esc_html( date_i18n( 'F j, Y', strtotime( $p['updated'] ) ) ); ?></p><?php endif; ?>
		</div>
	</section>
	<section class="mmh-section">
		<div class="mmh-wrap mmh-wrap--narrow mml-prose">
			<?php list( $legal, $toc ) = Landing::legalContent( $p['intro']['body'] ); ?>
			<?php if ( count( $toc ) > 2 ) : ?>
			<nav class="mml-toc" aria-label="Contents"><strong>Contents</strong><ol>
				<?php foreach ( $toc as $t ) : ?><li><a href="#<?php echo esc_attr( $t[0] ); ?>"><?php echo esc_html( $t[1] ); ?></a></li><?php endforeach; ?>
			</ol></nav>
			<?php endif; ?>
			<?php echo $legal; ?>
			<p class="mml-legal-contact">Questions? Email <a href="mailto:rouie@manitomanita.com">rouie@manitomanita.com</a>.</p>
		</div>
	</section>
</div>
<?php
	get_footer();
	return;
endif;
?>
<div class="mm-home mm-landing">
<script>(function(d){var r=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(r||!('IntersectionObserver' in window))return;d.className+=' mm-anim';setTimeout(function(){if(!window.mmRevealReady)d.className+=' mm-reveal-all';},3000);})(document.documentElement);</script>

	<section class="mmh-hero mml-hero" data-mm-hero>
		<span class="mmh-hero__glow mmh-hero__glow--3" aria-hidden="true"></span>
		<div class="mmh-wrap">
			<nav class="mml-crumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a> <span aria-hidden="true">/</span> <span><?php echo wp_strip_all_tags( $p['eyebrow'] ); ?></span></nav>
			<div class="mmh-hero__copy mml-hero__copy">
				<p class="mmh-eyebrow"><?php echo $p['eyebrow']; ?></p>
				<h1 class="mmh-hero__title"><?php echo $p['h1']; ?></h1>
				<p class="mmh-hero__lead"><?php echo $p['lead']; ?></p>
				<div class="mmh-hero__actions">
					<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary" <?php echo $ctaAttr( '' ); ?>><?php echo esc_html( $ctaTxt ); ?></a>
					<?php if ( $p['type'] === 'guide' || $p['type'] === 'list' || $isReg ) : ?>
						<a href="#ideas" class="mmh-btn mmh-btn--ghost"><?php echo $isHub ? 'See all occasions' : ( $p['type'] === 'list' ? 'See the themes' : 'See the gift ideas' ); ?></a>
					<?php else : ?>
						<a href="#how-it-works" class="mmh-btn mmh-btn--ghost">How it works</a>
					<?php endif; ?>
				</div>
				<ul class="mmh-hero__trust">
					<?php if ( $isReg ) : ?>
					<li><i class="fas fa-check"></i> Free, no app</li>
					<li><i class="fas fa-check"></i> Guests reserve, no duplicates</li>
					<li><i class="fas fa-check"></i> GCash QR for cash gifts</li>
					<?php else : ?>
					<li><i class="fas fa-check"></i> Free forever</li>
					<li><i class="fas fa-check"></i> No app, no sign-up</li>
					<li><i class="fas fa-check"></i> Works on any phone</li>
					<?php endif; ?>
				</ul>
			</div>
		</div>
	</section>

	<section class="mmh-section mmh-section--soft">
		<div class="mmh-wrap mmh-wrap--narrow mml-prose" data-reveal>
			<?php if ( $p['intro']['title'] ) : ?><h2 class="mmh-h2 mml-left"><?php echo $p['intro']['title']; ?></h2><?php endif; ?>
			<?php echo $p['intro']['body']; ?>
			<?php if ( $p['updated'] ) : ?><p class="mml-updated">Updated <?php echo esc_html( date_i18n( 'F Y', strtotime( $p['updated'] ) ) ); ?></p><?php endif; ?>
		</div>
	</section>

	<?php if ( $isReg ) : // what a registry looks like, then how to make one ?>
	<section class="mmh-section" id="how-it-works">
		<div class="mmh-wrap mml-reg">
			<div class="mml-reg__copy">
				<h2 class="mmh-h2 mml-left" data-reveal>How it works</h2>
				<ol class="mml-reg__steps" data-reveal>
					<li><span>1</span><div><strong>Create your list</strong>Add the date and the gifts you&rsquo;d love, with shop links and how many you need.</div></li>
					<li><span>2</span><div><strong>Share one link</strong>On your invitation as a QR, or in Messenger and Viber group chats. Guests don&rsquo;t sign up.</div></li>
					<li><span>3</span><div><strong>No double gifts</strong>Guests tap &ldquo;I&rsquo;ll get this&rdquo;. <?php echo $isHub ? 'See who reserved what, or keep it a surprise.' : ( $occ['seeres'] ? 'You see who reserved what, so thank-yous are easy.' : 'It stays a surprise until the day.' ); ?></div></li>
				</ol>
				<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary" data-reveal <?php echo $ctaAttr( 'steps' ); ?>><?php echo esc_html( $ctaTxt ); ?></a>
			</div>
			<?php $mockKey = $isHub ? 'wedding' : $p['occasion']; $mockOcc = Registries::get( $mockKey ); $mock = Registries::ideas( $mockKey ); $mockName = trim( str_replace( 'e.g.', '', Registries::forHint( $mockKey ) ) ); ?>
			<div class="mml-regmock" style="--wl-occ:<?php echo esc_attr( $mockOcc['accent'] ); ?>;" data-reveal aria-hidden="true">
				<div class="mml-regmock__head">
					<span class="mml-regmock__icon"><i class="<?php echo esc_attr( $mockOcc['icon'] ); ?>"></i></span>
					<div><strong><?php echo esc_html( $mockName ); ?>&rsquo;s <?php echo $mockOcc['noun']; ?></strong><small>In 24 days</small></div>
				</div>
				<ul>
					<li><span><?php echo esc_html( $mock[0]['label'] ); ?><em>2 of 6 reserved</em></span><b class="is-part">I&rsquo;ll get one</b></li>
					<li><span><?php echo esc_html( $mock[1]['label'] ); ?><em class="is-top">Most wanted</em></span><b class="is-done"><i class="fas fa-check"></i> Reserved</b></li>
					<li><span><?php echo esc_html( $mock[2]['label'] ); ?></span><b>I&rsquo;ll get this</b></li>
					<li class="mml-regmock__cash"><i class="fa-solid fa-qrcode"></i> Cash gift: scan with GCash or Maya</li>
				</ul>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( class_exists( 'Ads' ) ) : // sponsor booked for this page (fetched: this page is cached); registry guides show that occasion's registry sponsors ?>
	<div class="mmh-wrap mmh-wrap--narrow"><?php echo $isReg ? ( Registries::adsOpen() ? Ads::lazySlot( Registries::placement( $p['occasion'] ), $p['occasion'] ) : '' ) : Ads::lazySlot( 'guide', $p['slug'] ); ?></div>
	<?php endif; ?>

	<?php if ( $p['type'] === 'guide' ) : ?>
	<section class="mmh-section" id="ideas">
		<div class="mmh-wrap">
			<h2 class="mmh-h2" data-reveal><?php echo $p['heading'] !== '' ? $p['heading'] : 'Gift ideas under &#8369;' . esc_html( number_format( $p['budget'] ) ); ?></h2>
			<p class="mmh-sub" data-reveal><?php echo $p['sub'] !== '' ? $p['sub'] : 'Each button opens the store already filtered to &#8369;' . esc_html( number_format( $p['budget'] ) ) . ' and below.'; ?></p>
			<?php foreach ( $p['groups'] as $g ) : ?>
				<h3 class="mml-group" data-reveal><?php echo esc_html( $g[0] ); ?></h3>
				<div class="mml-ideas">
					<?php foreach ( $g[1] as $i => $idea ) : ?>
					<div class="mml-idea" data-reveal style="--d:<?php echo esc_attr( ( $i % 3 ) * 0.08 ); ?>s">
						<strong><?php echo esc_html( $idea[0] ); ?></strong>
						<div class="mml-idea__shops">
							<?php
							$cap = $idea[2] ?: $p['budget']; // a section can have its own price (e.g. weekly theme gifts)
							echo Affiliate::anchor( Affiliate::searchUrl( 'shopee', $idea[1], $cap ), 'Shopee', 'guide-' . $p['slug'], '', 'mml-shop mml-shop--shopee' );
							echo Affiliate::anchor( Affiliate::searchUrl( 'lazada', $idea[1], $cap ), 'Lazada', 'guide-' . $p['slug'], '', 'mml-shop mml-shop--lazada' );
							?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<div class="mml-tip" data-reveal>
				<i class="fas fa-gift"></i>
				<div><strong>Organizing the exchange?</strong> Create a free group: everyone adds a wishlist, so nobody has to guess. Gift ideas are picked within your budget automatically.</div>
			<a href="#create-group" class="mmh-btn mmh-btn--primary" data-mm-track="create_group_click" data-mm-slot="<?php echo esc_attr( $slot ); ?>:tip">Create a free group</a>
			</div>
		</div>
	</section>
	<?php elseif ( $isHub ) : ?>
	<section class="mmh-section mmh-section--soft" id="ideas">
		<div class="mmh-wrap">
			<h2 class="mmh-h2" data-reveal>Gift registries for every occasion</h2>
			<p class="mmh-sub" data-reveal>Pick yours for gift ideas by budget and tips, or start a list right away.</p>
			<div class="mml-occgrid">
				<?php $i = 0; foreach ( Registries::guides() as $gk => $gu ) : $go = Registries::get( $gk ); ?>
				<a class="mml-occgrid__card" href="<?php echo esc_url( $gu ); ?>" style="--wl-occ:<?php echo esc_attr( $go['accent'] ); ?>;--d:<?php echo esc_attr( ( $i++ % 4 ) * 0.06 ); ?>s" data-reveal>
					<span class="mml-occgrid__icon"><i class="<?php echo esc_attr( $go['icon'] ); ?>"></i></span>
					<span><?php echo $go['noun']; ?><small><?php echo $go['label']; ?></small></span>
				</a>
				<?php endforeach; ?>
			</div>
			<div class="mml-tip" data-reveal>
				<i class="fas fa-gift"></i>
				<div><strong>Something else?</strong> Retirement, a promotion or just because: pick &ldquo;Any occasion&rdquo; and share your list the same way.</div>
				<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary" <?php echo $ctaAttr( 'tip' ); ?>><?php echo esc_html( $ctaTxt ); ?></a>
			</div>
		</div>
	</section>
	<?php elseif ( $isReg ) : ?>
	<section class="mmh-section mmh-section--soft" id="ideas">
		<div class="mmh-wrap">
			<h2 class="mmh-h2" data-reveal><?php echo esc_html( wp_strip_all_tags( html_entity_decode( $occ['label'] ) ) ); ?> gift ideas by budget</h2>
			<p class="mmh-sub" data-reveal>Each button opens the store filtered to that price. Add the ones you like to your list.</p>
			<?php foreach ( $p['groups'] as $g ) : ?>
				<h3 class="mml-group" data-reveal><?php echo esc_html( $g[0] ); ?></h3>
				<div class="mml-ideas">
					<?php foreach ( $g[1] as $i => $idea ) : ?>
					<div class="mml-idea" data-reveal style="--d:<?php echo esc_attr( ( $i % 3 ) * 0.08 ); ?>s">
						<strong><?php echo esc_html( $idea[0] ); ?></strong>
						<div class="mml-idea__shops">
							<?php
							echo Affiliate::anchor( Affiliate::searchUrl( 'shopee', $idea[1], $idea[2] ), 'Shopee', 'registry-guide-' . $p['occasion'], '', 'mml-shop mml-shop--shopee' );
							echo Affiliate::anchor( Affiliate::searchUrl( 'lazada', $idea[1], $idea[2] ), 'Lazada', 'registry-guide-' . $p['occasion'], '', 'mml-shop mml-shop--lazada' );
							?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<div class="mml-tip" data-reveal>
				<i class="<?php echo esc_attr( $occ['icon'] ); ?>"></i>
				<div><strong>Make it a registry.</strong> Put the gifts you want in one list and share the link. Guests reserve what they&rsquo;ll bring, so nothing is doubled.</div>
				<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary" <?php echo $ctaAttr( 'tip' ); ?>><?php echo esc_html( $ctaTxt ); ?></a>
			</div>
		</div>
	</section>
	<?php elseif ( $p['type'] === 'list' ) : ?>
	<section class="mmh-section" id="ideas">
		<div class="mmh-wrap">
			<?php foreach ( $p['lists'] as $g ) : ?>
				<h3 class="mml-group" data-reveal><?php echo esc_html( $g[0] ); ?></h3>
				<ul class="mml-chips" data-reveal>
					<?php foreach ( $g[1] as $item ) : $tUrl = class_exists( 'GiftGuides' ) ? GiftGuides::themeUrl( $item ) : ''; // themes with their own gift idea page link to it ?>
					<li<?php echo $tUrl ? ' class="has-link"' : ''; ?>><?php echo $tUrl ? '<a href="' . esc_url( $tUrl ) . '">' . esc_html( $item ) . ' <i class="fas fa-arrow-right" aria-hidden="true"></i></a>' : esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>
			<div class="mml-tip" data-reveal>
				<i class="fas fa-shuffle"></i>
				<div><strong>Got your themes?</strong> Create a free group and shuffle names. Add <strong>Weekly Drops</strong> (PRO) and everyone gets this week&rsquo;s theme by email with gift ideas, plus a reveal at the end.</div>
				<a href="#create-group" class="mmh-btn mmh-btn--primary" data-mm-track="create_group_click" data-mm-slot="<?php echo esc_attr( $slot ); ?>:tip">Create a free group</a>
			</div>
		</div>
	</section>
	<?php else : ?>
	<section class="mmh-section" id="how-it-works">
		<div class="mmh-wrap">
			<h2 class="mmh-h2" data-reveal>How it works</h2>
			<ol class="mmh-steps">
				<li data-reveal><span class="mmh-steps__num">1</span><h3>Create your group</h3><p>Add a group name, the gift budget and the exchange date. Takes a minute.</p></li>
				<li data-reveal style="--d:.12s"><span class="mmh-steps__num">2</span><h3>Share the link</h3><p>Send it on Messenger, Viber or email. Members join, confirm their email and add a wishlist.</p></li>
				<li data-reveal style="--d:.24s"><span class="mmh-steps__num">3</span><h3>Shuffle</h3><p>One tap, and everyone privately sees their match, wishlist and gift ideas.</p></li>
			</ol>
			<div class="mmh-features">
				<?php
				$feat = array(
					array( 'fas fa-shuffle', 'Fair, private shuffle', 'Nobody gets themselves, and only you can see your match.' ),
					array( 'fas fa-list-check', 'Wishlists with links', 'Add what you want, with links to Lazada, Shopee and more.' ),
					array( 'fas fa-wand-magic-sparkles', 'Gift ideas within budget', 'Suggestions picked from your match&rsquo;s wishlist and the budget.' ),
				);
				foreach ( $feat as $i => $f ) : ?>
				<div class="mmh-feature" data-reveal style="--d:<?php echo esc_attr( $i * 0.1 ); ?>s">
					<span class="mmh-feature__icon"><i class="<?php echo esc_attr( $f[0] ); ?>"></i></span>
					<h3><?php echo $f[1]; ?></h3>
					<p><?php echo $f[2]; ?></p>
				</div>
				<?php endforeach; ?>
			</div>
			<div class="mmh-center mml-gap" data-reveal><a href="#create-group" class="mmh-btn mmh-btn--primary" data-mm-track="create_group_click" data-mm-slot="<?php echo esc_attr( $slot ); ?>:steps">Create a free group</a></div>
		</div>
	</section>
	<?php endif; ?>

	<section class="mmh-section mmh-section--soft" id="faq">
		<div class="mmh-wrap mmh-wrap--narrow">
			<h2 class="mmh-h2" data-reveal>Questions</h2>
			<div class="mmh-faq" data-reveal style="--d:.1s">
				<?php foreach ( $p['faq'] as $i => $q ) : ?>
				<details<?php echo $i === 0 ? ' open' : ''; ?>>
					<summary><?php echo $q[0]; ?></summary>
					<p><?php echo $q[1]; ?></p>
				</details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<?php if ( class_exists( 'Ads' ) && Ads::open() ) : ?>
	<section class="mmh-bizband mmh-bizband--plain" aria-label="Advertise with us">
		<div class="mmh-wrap mmh-wrap--narrow">
			<div class="mmh-bizband__card">
				<span class="mmh-bizband__icon" aria-hidden="true"><i class="fas fa-store"></i></span>
				<div class="mmh-bizband__txt"><strong><?php echo $isReg ? esc_html( wp_strip_all_tags( html_entity_decode( $occ['label'] ) ) ) . ' supplier or shop?' : ( $p['type'] === 'guide' ? 'Sell gifts like these?' : 'Have a shop or brand?' ); ?></strong><span><?php echo $isReg ? 'Feature your business on this guide and on every ' . esc_html( strtolower( wp_strip_all_tags( html_entity_decode( $occ['noun'] ) ) ) ) . ' guests open. Weekly or monthly, cancel anytime.' : ( $p['type'] === 'guide' ? 'Feature your shop on this guide and in front of people shopping for their Secret Santa gift.' : 'Reach Filipino gift buyers while they plan their exchange. Weekly or monthly, cancel anytime.' ); ?></span></div>
				<a href="<?php echo esc_url( home_url( '/advertise/' ) ); ?>" class="mmh-btn mmh-btn--ghost-dark" data-mm-track="advertise_cta" data-mm-slot="<?php echo esc_attr( 'landing-' . $p['slug'] ); ?>">Advertise with us</a>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<section class="mmh-section">
		<div class="mmh-wrap">
			<h2 class="mmh-h2" data-reveal><?php echo $isReg ? 'More gift registry guides' : 'More free tools and guides'; ?></h2>
			<div class="mml-related">
				<?php
			// Gift guides and theme lists always link to the Monito Monita gift ideas hub (pages made before it existed too).
			if ( class_exists( 'GiftGuides' ) && in_array( $p['type'], array( 'guide', 'list' ), true ) && $p['slug'] !== GiftGuides::HUB ) {
				$hub = get_page_by_path( GiftGuides::HUB );
				if ( $hub && $hub->post_status === 'publish' && ! in_array( (int) $hub->ID, $p['related'], true ) ) $p['related'] = array_merge( array( (int) $hub->ID ), array_slice( $p['related'], 0, 2 ) );
			}
			// Registry guides always link to the gift registry hub.
			if ( $isReg && ! $isHub && class_exists( 'RegistryGuides' ) ) {
				$hub = get_page_by_path( RegistryGuides::HUB );
				if ( $hub && $hub->post_status === 'publish' && ! in_array( (int) $hub->ID, $p['related'], true ) ) $p['related'] = array_merge( array( (int) $hub->ID ), array_slice( $p['related'], 0, 2 ) );
			}
			?>
			<?php foreach ( $p['related'] as $i => $r ) : if ( get_post_status( $r ) !== 'publish' ) continue; $rp = Landing::fromPage( $r ); ?>
				<a class="mml-related__card" href="<?php echo esc_url( get_permalink( $r ) ); ?>" data-reveal style="--d:<?php echo esc_attr( $i * 0.08 ); ?>s">
					<span class="mmh-eyebrow"><?php echo $rp['eyebrow']; ?></span>
					<strong><?php echo wp_strip_all_tags( $rp['h1'] ); ?></strong>
					<span class="mml-related__go">Open <i class="fas fa-arrow-right"></i></span>
				</a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="mmh-final">
		<div class="mmh-wrap mmh-center" data-reveal>
			<h2><?php echo $isReg ? 'Ready to share your list?' : 'Ready for this year&rsquo;s exchange?'; ?></h2>
			<p><?php echo $isReg ? 'Set it up in 2 minutes. Free, and guests don&rsquo;t need an account.' : 'Set it up in 2 minutes. Free forever.'; ?></p>
			<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary" <?php echo $ctaAttr( 'final' ); ?>><?php echo esc_html( $ctaTxt ); ?></a>
		</div>
	</section>

	<div class="mmh-sticky" data-mm-sticky aria-hidden="true">
		<a href="<?php echo esc_attr( $ctaUrl ); ?>" class="mmh-btn mmh-btn--primary mmh-btn--block" <?php echo $ctaAttr( 'sticky' ); ?> tabindex="-1"><?php echo esc_html( $ctaTxt ); ?></a>
	</div>
</div>
<?php
get_footer();
