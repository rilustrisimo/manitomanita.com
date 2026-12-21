<?php
/**
 * GcashPay Class. PRO by GCash, confirmed by hand (2026-12-04).
 *
 * Nov 5 - Dec 3: 23 of 68 groups that started a PRO checkout gave up at PayPal's card form (no decline
 * logged). Manito Manita isn't a registered business, so no GCash gateway: the PRO sheet shows the owner's
 * GCash QR, the buyer sends PHP 199 and gives the GCash reference number or a receipt screenshot (one of
 * the two is required) plus name and email. The payment waits in WP Admin > GCash payments, where the
 * owner checks it against the GCash app and taps Confirm (the group gets PRO through Payments::grant, the
 * same path as PayPal: fields, Insights sale, GA4, organizer email) or Reject (with a reason, emailed).
 *
 * One pending payment per group; a reference number can't be used twice. Receipts are kept in
 * uploads/mm-gcash-private (denied to the web) and shown to admins only. Confirmed 8 am - 10 pm.
 *
 * Insights: pro_checkout "pro|gcash" (button tapped), pro_gcash "pro|submitted|confirmed|rejected".
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class GcashPay {
    const DB_VERSION = 1;
    const PAGE       = 'mm-gcash';
    const PRODUCT    = 'pro';
    const PAYEE      = 'RO**E FR****S I.';
    const MOBILE     = '0916 452 &bull;&bull;&bull;&bull;';
    const HOURS      = '8 am &ndash; 10 pm';
    const MAX_BYTES  = 8388608; // 8 MB

    public static function init() {
        add_action( 'init', array( __CLASS__, 'install' ), 0 );
        add_action( 'wp_ajax_mm_gcash_submit', array( __CLASS__, 'submit' ) );
        add_action( 'wp_ajax_nopriv_mm_gcash_submit', array( __CLASS__, 'submit' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_post_mm_gcash_decide', array( __CLASS__, 'decide' ) );
        add_action( 'admin_post_mm_gcash_receipt', array( __CLASS__, 'receipt' ) );
    }

    public static function table() {
        global $wpdb;

        return $wpdb->prefix . 'mm_gcash';
    }

    protected static function dir() {
        return trailingslashit( wp_upload_dir()['basedir'] ) . 'mm-gcash-private';
    }

    public static function install() {
        if ( (int) get_option( 'mm_gcash_db' ) >= self::DB_VERSION ) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( 'CREATE TABLE ' . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created datetime NOT NULL,
            gid bigint(20) unsigned NOT NULL DEFAULT 0,
            product varchar(20) NOT NULL DEFAULT 'pro',
            amount decimal(10,2) NOT NULL DEFAULT 0,
            ref varchar(32) NOT NULL DEFAULT '',
            receipt varchar(120) NOT NULL DEFAULT '',
            name varchar(100) NOT NULL DEFAULT '',
            email varchar(190) NOT NULL DEFAULT '',
            status varchar(12) NOT NULL DEFAULT 'pending',
            decided datetime NULL,
            note varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY gid (gid),
            KEY status (status),
            KEY ref (ref)
        ) " . $wpdb->get_charset_collate() . ';' );

        // Receipts are private: the folder refuses web requests (admins see them through receipt()).
        $dir = self::dir();
        if ( wp_mkdir_p( $dir ) ) {
            if ( ! file_exists( $dir . '/.htaccess' ) ) file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
            if ( ! file_exists( $dir . '/index.html' ) ) file_put_contents( $dir . '/index.html', '' );
        }
        update_option( 'mm_gcash_db', self::DB_VERSION, true );
    }

    /** The group's payment waiting for confirmation, or null. */
    public static function pending( $gid ) {
        global $wpdb;
        if ( ! $gid || (int) get_option( 'mm_gcash_db' ) < self::DB_VERSION ) return null;

        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE gid = %d AND status = 'pending' ORDER BY id DESC LIMIT 1", $gid ) ) ?: null;
    }

    protected static function pendingCount() {
        global $wpdb;
        if ( (int) get_option( 'mm_gcash_db' ) < self::DB_VERSION ) return 0;

        return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'pending'" );
    }

    /* ------------------------------------------------------------------ PRO sheet */

    /**
     * A GCash payment for this group waiting to be confirmed: shown above card / PayPal, so nobody pays twice.
     */
    public static function notice( $gid ) {
        $gid = (int) $gid;
        if ( ! $gid || get_field( 'pro', $gid ) ) return;
        $p = self::pending( $gid );
        if ( ! $p ) return;
        echo '<div class="mm-gcash mm-gcash--pending"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i><span><strong>A GCash payment for this group is being confirmed</strong> (sent ' . esc_html( mysql2date( 'M j, g:i a', $p->created ) ) . '). PRO turns on as soon as it&rsquo;s confirmed, within the day (' . self::HOURS . '). Didn&rsquo;t send it yourself? Wait for it before paying.</span></div>';
    }

    /**
     * "Pay with GCash" button and its panel, below card / PayPal. 2026-12-04 it was the first option: all 7
     * payment taps went to GCash, none to card/PayPal (instant), and only 1 real GCash payment came in.
     */
    public static function panel( $gid ) {
        $gid = (int) $gid;
        if ( ! $gid || get_field( 'pro', $gid ) || self::pending( $gid ) ) return; // pending: notice() above
        $amount = Payments::amount( self::PRODUCT );
        ?>
<div class="mm-pay__or mm-gcash__or"><span>or pay with GCash</span></div>
<div class="mm-gcash" data-mm-gcash>
    <button type="button" class="mm-gcash__open" data-mm-gcash-open aria-expanded="false" aria-label="Pay with GCash"><span>Pay with</span><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/gcash-logo.png' ); ?>" width="86" height="26" alt="GCash"></button>
    <p class="mm-gcash__note">Scan our QR &middot; PRO turns on once we confirm it (<?php echo self::HOURS; ?>)</p>
    <div class="mm-gcash__panel" data-mm-gcash-panel hidden>
        <ol class="mm-gcash__steps">
            <li>Scan with GCash and send exactly <strong>&#8369;<?php echo esc_html( number_format( $amount ) ); ?></strong> to <strong><?php echo esc_html( self::PAYEE ); ?></strong> <small>(<?php echo self::MOBILE; ?>)</small>.</li>
            <li>Then send us the <strong>reference number</strong> or a <strong>screenshot of the receipt</strong>.</li>
        </ol>
        <img class="mm-gcash__qr" src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/gcash-qr.jpg' ); ?>" width="243" height="300" alt="GCash QR code for <?php echo esc_attr( self::PAYEE ); ?>" loading="lazy">
        <a class="mm-gcash__dl" href="<?php echo esc_url( get_template_directory_uri() . '/assets/images/gcash-qr.jpg' ); ?>" download="manito-manita-gcash-qr.jpg"><i class="fa-solid fa-download" aria-hidden="true"></i> Download QR</a>
        <p class="mm-gcash__hint">Paying on this phone? Save the QR, then in GCash tap <strong>QR</strong> &rarr; <strong>Upload QR</strong> and pick it.</p>
        <form class="mm-gcash__form" data-mm-gcash-form novalidate>
            <input type="hidden" name="action" value="mm_gcash_submit">
            <input type="hidden" name="gid" value="<?php echo (int) $gid; ?>">
            <input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'mm_gcash' ) ); ?>">
            <label>GCash reference number <input type="text" name="ref" inputmode="numeric" autocomplete="off" placeholder="e.g. 1234 567 890123" maxlength="24"></label>
            <label class="mm-gcash__file">or receipt screenshot <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp"></label>
            <label>Your name <input type="text" name="name" autocomplete="name" maxlength="100" required></label>
            <label>Your email <input type="email" name="email" autocomplete="email" maxlength="190" required></label>
            <p class="mm-gcash__error" data-mm-gcash-error hidden></p>
            <button type="submit" class="mm-gcash__send">Send for confirmation</button>
            <p class="mm-gcash__fine">We confirm GCash payments <?php echo self::HOURS; ?>, usually within a few hours; sent after 10 pm, it&rsquo;s confirmed the next morning. We&rsquo;ll email you when PRO is on. Need exclusions? Wait for PRO before you shuffle.</p>
        </form>
        <div class="mm-gcash__done" data-mm-gcash-done hidden></div>
    </div>
</div>
<script>
(function(){
    var box = document.querySelector('[data-mm-gcash]'); if (!box) return;
    var open = box.querySelector('[data-mm-gcash-open]'), panel = box.querySelector('[data-mm-gcash-panel]'), form = box.querySelector('[data-mm-gcash-form]'), err = box.querySelector('[data-mm-gcash-error]'), done = box.querySelector('[data-mm-gcash-done]');
    var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, logged = false;
    open.addEventListener('click', function(){
        var show = panel.hidden; panel.hidden = !show; open.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show && !logged) { // funnel: "tapped GCash" (pro_checkout pro|gcash)
            logged = true; var f = new FormData();
            f.append('action', 'mm_pay_step'); f.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'mm_paypal' ) ); ?>); f.append('gid', <?php echo wp_json_encode( (string) $gid ); ?>); f.append('product', 'pro'); f.append('step', 'checkout'); f.append('detail', 'gcash');
            if (navigator.sendBeacon) navigator.sendBeacon(ajax, f);
            if (window.Theme && Theme.track) Theme.track('begin_checkout', { currency: 'PHP', value: <?php echo (float) $amount; ?>, payment_type: 'gcash' });
            setTimeout(function(){ panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
        }
    });
    form.addEventListener('submit', function(e){
        e.preventDefault(); err.hidden = true;
        var ref = form.ref.value.replace(/\D/g, ''), file = form.receipt.files[0];
        var fail = function(m){ err.textContent = m; err.hidden = false; };
        if (!ref && !file) return fail('Add the GCash reference number or a screenshot of the receipt.');
        if (ref && (ref.length < 10 || ref.length > 20)) return fail('The reference number should be the 13 digits on your GCash receipt.');
        if (!form.name.value.trim()) return fail('Add your name.');
        if (!/^\S+@\S+\.\S+$/.test(form.email.value.trim())) return fail('Add your email so we can tell you when PRO is on.');
        if (file && file.size > <?php echo (int) self::MAX_BYTES; ?>) return fail('That screenshot is too big. Please use one under 8 MB.');
        var btn = form.querySelector('button[type=submit]'); btn.disabled = true; btn.textContent = 'Sending…';
        fetch(ajax, { method: 'POST', body: new FormData(form), credentials: 'same-origin' }).then(function(r){ return r.json(); }).then(function(r){
            if (!r.success) { btn.disabled = false; btn.textContent = 'Send for confirmation'; return fail(r.data || 'Something went wrong. Please try again.'); }
            form.hidden = true; done.innerHTML = r.data; done.hidden = false;
            if (window.Theme && Theme.track) Theme.track('add_payment_info', { currency: 'PHP', value: <?php echo (float) $amount; ?>, payment_type: 'gcash' });
        }).catch(function(){ btn.disabled = false; btn.textContent = 'Send for confirmation'; fail('Network error. Please try again.'); });
    });
})();
</script>
        <?php
    }

    /* ------------------------------------------------------------------ Submit */

    public static function submit() {
        if ( ! wp_verify_nonce( (string) ( $_POST['nonce'] ?? '' ), 'mm_gcash' ) ) wp_send_json_error( 'This page has expired. Please reload it and try again.' );
        global $wpdb;

        $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
        $rk = 'mm_gcash_rl_' . md5( $ip );
        $tries = (int) get_transient( $rk );
        if ( $tries >= 6 ) wp_send_json_error( 'Too many tries. Please wait an hour, or email us.' );
        set_transient( $rk, $tries + 1, HOUR_IN_SECONDS );

        $gid = absint( $_POST['gid'] ?? 0 );
        $ref = substr( preg_replace( '/\D/', '', (string) ( $_POST['ref'] ?? '' ) ), 0, 32 );
        $name = sanitize_text_field( wp_unslash( (string) ( $_POST['name'] ?? '' ) ) );
        $email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
        $file = $_FILES['receipt'] ?? null;
        $hasFile = $file && ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_NO_FILE;

        if ( get_post_type( $gid ) !== 'groups' ) wp_send_json_error( 'We couldn&rsquo;t find this group. Please reload the page.' );
        if ( get_field( 'pro', $gid ) ) wp_send_json_error( 'This group is already PRO, so there&rsquo;s nothing to pay.' );
        if ( self::pending( $gid ) ) wp_send_json_error( 'A GCash payment for this group is already being confirmed. Please wait for it.' );
        if ( $ref === '' && ! $hasFile ) wp_send_json_error( 'Add the GCash reference number or a screenshot of the receipt.' );
        if ( $ref !== '' && ( strlen( $ref ) < 10 || strlen( $ref ) > 20 ) ) wp_send_json_error( 'The reference number should be the 13 digits on your GCash receipt.' );
        if ( $name === '' || ! is_email( $email ) ) wp_send_json_error( 'Add your name and a valid email.' );
        if ( $ref !== '' && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . " WHERE ref = %s AND status IN ('pending','confirmed') LIMIT 1", $ref ) ) ) {
            wp_send_json_error( 'This reference number was already sent. If you paid again, please email us.' );
        }

        $stored = '';
        if ( $hasFile ) {
            if ( ( $file['error'] ?? 1 ) !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) ) wp_send_json_error( 'The screenshot didn&rsquo;t upload. Please try again.' );
            if ( (int) $file['size'] > self::MAX_BYTES ) wp_send_json_error( 'That screenshot is too big. Please use one under 8 MB.' );
            $info = @getimagesize( $file['tmp_name'] );
            $ext = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' )[ $info[2] ?? 0 ] ?? '';
            if ( $ext === '' ) wp_send_json_error( 'Please upload the screenshot as a JPG or PNG image.' );
            self::install();
            $stored = wp_date( 'Ym' ) . '-' . wp_generate_password( 24, false ) . '.' . $ext;
            if ( ! @move_uploaded_file( $file['tmp_name'], self::dir() . '/' . $stored ) ) wp_send_json_error( 'We couldn&rsquo;t save the screenshot. Please send the reference number instead.' );
        }

        $amount = Payments::amount( self::PRODUCT );
        $wpdb->insert( self::table(), array(
            'created' => current_time( 'mysql' ), 'gid' => $gid, 'product' => self::PRODUCT, 'amount' => $amount, 'ref' => $ref,
            'receipt' => $stored, 'name' => substr( $name, 0, 100 ), 'email' => substr( $email, 0, 190 ), 'status' => 'pending',
        ), array( '%s', '%d', '%s', '%f', '%s', '%s', '%s', '%s', '%s' ) );
        $id = (int) $wpdb->insert_id;
        if ( ! $id ) wp_send_json_error( 'Something went wrong. Please try again.' );

        if ( class_exists( 'Insights' ) ) Insights::log( 'pro_gcash', $gid, 0, $amount, self::PRODUCT . '|submitted' );
        $group = (string) get_field( 'group_name', $gid );
        self::notifyOwner( $id, $gid, $group, $ref, $stored !== '', $name, $email, $amount );
        self::mailPayer( $email, 'We got your GCash payment for ' . $group, 'We&rsquo;re confirming your payment', array(
            '<p>Hi ' . esc_html( $name ) . ', thanks! We received your GCash payment details for <strong>' . esc_html( $group ) . '</strong>' . ( $ref !== '' ? ' (reference ' . esc_html( $ref ) . ')' : '' ) . '.</p>',
            '<p>We confirm payments ' . self::HOURS . ', usually within a few hours. We&rsquo;ll email you as soon as PRO is on for the group.</p>',
        ), $gid );

        wp_send_json_success( '<i class="fa-solid fa-circle-check" aria-hidden="true"></i><div><strong>Thanks, ' . esc_html( $name ) . '! We&rsquo;re confirming your payment.</strong><br>PRO turns on for ' . esc_html( $group ) . ' within the day (' . self::HOURS . '), usually within a few hours. We&rsquo;ll email you at ' . esc_html( $email ) . ' as soon as it&rsquo;s on.</div>' );
    }

    protected static function mailPayer( $to, $subject, $title, array $body, $gid ) {
        if ( ! is_email( $to ) || ! class_exists( 'Emails' ) ) return;
        Emails::send( $to, $subject, array(
            'essential' => true,
            'eyebrow'   => 'Manito Manita PRO',
            'title'     => $title,
            'body'      => $body,
            'card'      => Emails::groupCard( $gid ),
            'button'    => array( 'Open the group', Emails::groupLink( $gid ) ),
            'footer'    => 'You&rsquo;re getting this because you paid for PRO by GCash on Manito Manita. Questions? Just reply to this email.',
        ) );
    }

    protected static function notifyOwner( $id, $gid, $group, $ref, $hasReceipt, $name, $email, $amount ) {
        if ( ! class_exists( 'Emails' ) ) return;
        // Site admin plus Rouie's work inbox, each gets its own copy.
        $list = array_unique( array_filter( array( strtolower( (string) get_option( 'admin_email' ) ), 'rouie@eyorsogood.com' ), 'is_email' ) );
        foreach ( $list as $to ) Emails::send( $to, 'GCash to confirm: PHP ' . number_format( $amount ) . ' for ' . $group, array(
            'essential' => true,
            'eyebrow'   => 'GCash payment #' . $id,
            'title'     => 'Confirm a GCash payment',
            'body'      => array(
                '<p><strong>' . esc_html( $group ) . '</strong> &middot; &#8369;' . esc_html( number_format( $amount ) ) . '<br>Reference: <strong>' . ( $ref !== '' ? esc_html( $ref ) : '(none, receipt screenshot)' ) . '</strong>' . ( $hasReceipt ? ' &middot; receipt attached in admin' : '' ) . '<br>From: ' . esc_html( $name ) . ' (' . esc_html( $email ) . ')</p>',
                '<p>Check it in the GCash app (Inbox or Transactions), then tap Confirm or Reject.</p>',
            ),
            'button'    => array( 'Open GCash payments', admin_url( 'admin.php?page=' . self::PAGE . '#p' . $id ) ),
            'footer'    => 'Sent to the site admin and rouie@eyorsogood.com for each GCash PRO payment.',
        ) );
    }

    /* ------------------------------------------------------------------ Admin */

    public static function menu() {
        $n = self::pendingCount();
        add_menu_page( 'GCash payments', 'GCash payments' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), 'manage_options', self::PAGE, array( __CLASS__, 'screen' ), 'dashicons-money-alt', 58 );
    }

    public static function screen() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;
        $show = ( $_GET['show'] ?? 'pending' ) === 'all' ? 'all' : 'pending';
        $rows = $wpdb->get_results( 'SELECT * FROM ' . self::table() . ( $show === 'pending' ? " WHERE status = 'pending'" : '' ) . ' ORDER BY id DESC LIMIT 200' );
        $msg = sanitize_key( (string) ( $_GET['done'] ?? '' ) );

        echo '<div class="wrap"><h1>GCash payments</h1>';
        if ( $msg === 'confirmed' ) echo '<div class="notice notice-success"><p>Confirmed: the group is PRO now, and the payer and organizer were emailed.</p></div>';
        if ( $msg === 'rejected' ) echo '<div class="notice notice-warning"><p>Rejected: the payer was emailed the reason.</p></div>';
        if ( $msg === 'error' ) echo '<div class="notice notice-error"><p>' . esc_html( (string) ( $_GET['why'] ?? 'Something went wrong.' ) ) . '</p></div>';
        echo '<p>Check each payment in the GCash app (Inbox or Transactions): the reference number or receipt, and &#8369;' . esc_html( number_format( Payments::amount( self::PRODUCT ) ) ) . '. <strong>Confirm</strong> turns the group PRO exactly like a PayPal payment (organizer email, Insights sale). Confirm ' . self::HOURS . '.</p>';
        echo '<p><a class="button' . ( $show === 'pending' ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">Waiting (' . self::pendingCount() . ')</a> <a class="button' . ( $show === 'all' ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&show=all' ) ) . '">All</a></p>';

        if ( ! $rows ) { echo '<p><em>' . ( $show === 'pending' ? 'Nothing waiting. ' : '' ) . 'No GCash payments yet.</em></p></div>'; return; }

        echo '<table class="widefat striped" style="max-width:1200px"><thead><tr><th>Sent</th><th>Group</th><th>Paid by</th><th>Reference / receipt</th><th>Status</th><th style="width:300px">Check, then</th></tr></thead><tbody>';
        foreach ( $rows as $r ) {
            $gid = (int) $r->gid;
            $pro = (bool) get_field( 'pro', $gid );
            $members = class_exists( 'Groups' ) ? count( (array) Groups::memberIds( $gid ) ) : 0;
            echo '<tr id="p' . (int) $r->id . '">';
            echo '<td>#' . (int) $r->id . '<br>' . esc_html( mysql2date( 'M j, g:i a', $r->created ) ) . '<br><small>&#8369;' . esc_html( number_format( (float) $r->amount ) ) . ' &middot; ' . esc_html( $r->product ) . '</small></td>';
            echo '<td><strong>' . esc_html( (string) get_field( 'group_name', $gid ) ) . '</strong><br><small>' . $members . ' members &middot; ' . ( $pro ? '<span style="color:#1a7f37">PRO now</span>' : 'free' ) . '</small><br><a href="' . esc_url( Emails::groupLink( $gid ) ) . '" target="_blank" rel="noopener">Open group</a> &middot; <a href="' . esc_url( get_edit_post_link( $gid ) ) . '">Edit</a></td>';
            echo '<td>' . esc_html( $r->name ) . '<br><a href="mailto:' . esc_attr( $r->email ) . '">' . esc_html( $r->email ) . '</a></td>';
            echo '<td>' . ( $r->ref !== '' ? '<code style="font-size:14px">' . esc_html( trim( chunk_split( $r->ref, 4, ' ' ) ) ) . '</code>' : '<em>no number</em>' );
            if ( $r->receipt !== '' ) {
                $src = wp_nonce_url( admin_url( 'admin-post.php?action=mm_gcash_receipt&id=' . (int) $r->id ), 'mm_gcash_receipt_' . (int) $r->id );
                echo '<br><a href="' . esc_url( $src ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $src ) . '" alt="Receipt" style="margin-top:6px;max-width:140px;max-height:220px;border:1px solid #dcdcde;border-radius:6px"></a>';
            }
            echo '</td>';
            $badge = array( 'pending' => '#b26200', 'confirmed' => '#1a7f37', 'rejected' => '#b32d2e' )[ $r->status ] ?? '#646970';
            echo '<td><strong style="color:' . $badge . '">' . esc_html( ucfirst( $r->status ) ) . '</strong>' . ( $r->decided ? '<br><small>' . esc_html( mysql2date( 'M j, g:i a', $r->decided ) ) . '</small>' : '' ) . ( $r->note !== '' ? '<br><small>' . esc_html( $r->note ) . '</small>' : '' ) . '</td>';
            echo '<td>';
            if ( $r->status === 'pending' ) {
                $form = function ( $decision, $label, $class, $extra = '' ) use ( $r ) {
                    return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 4px 6px 0">'
                        . wp_nonce_field( 'mm_gcash_decide_' . (int) $r->id, '_wpnonce', true, false )
                        . '<input type="hidden" name="action" value="mm_gcash_decide"><input type="hidden" name="id" value="' . (int) $r->id . '"><input type="hidden" name="decision" value="' . $decision . '">'
                        . $extra . '<button class="button ' . $class . '"' . ( $decision === 'confirm' ? ' onclick="return confirm(\'Confirm this payment and turn the group PRO?\')"' : '' ) . '>' . $label . '</button></form>';
                };
                echo $form( 'confirm', 'Confirm &amp; make PRO', 'button-primary' );
                echo $form( 'reject', 'Reject', '', '<select name="reason" style="max-width:170px"><option value="ref">Reference not found</option><option value="amount">Amount doesn&rsquo;t match</option><option value="duplicate">Already used / duplicate</option><option value="unclear">Receipt not readable</option></select> ' );
                if ( $pro ) echo '<br><small style="color:#b26200">This group is already PRO (maybe paid by card too). Confirm only if it&rsquo;s right; refund by GCash if they paid twice.</small>';
            } else {
                echo '&mdash;';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function decide() {
        $id = absint( $_POST['id'] ?? 0 );
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( (string) ( $_POST['_wpnonce'] ?? '' ), 'mm_gcash_decide_' . $id ) ) wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
        global $wpdb;
        $r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
        $back = admin_url( 'admin.php?page=' . self::PAGE );
        if ( ! $r || $r->status !== 'pending' ) { wp_safe_redirect( add_query_arg( array( 'done' => 'error', 'why' => 'That payment was already handled.' ), $back ) ); exit; }

        $gid = (int) $r->gid;
        $group = (string) get_field( 'group_name', $gid );

        if ( ( $_POST['decision'] ?? '' ) === 'confirm' ) {
            // Same path as PayPal: PRO field, 3 unshuffle credits, order id on the group, Insights sale, GA4, organizer email.
            $ok = Payments::grant( $gid, $r->product, 'GCASH-' . ( $r->ref !== '' ? $r->ref : 'R' . $r->id ), (float) $r->amount );
            if ( $ok !== true ) { wp_safe_redirect( add_query_arg( array( 'done' => 'error', 'why' => 'Could not upgrade the group: ' . $ok ), $back ) ); exit; }
            $wpdb->update( self::table(), array( 'status' => 'confirmed', 'decided' => current_time( 'mysql' ) ), array( 'id' => $id ) );
            if ( class_exists( 'Insights' ) ) Insights::log( 'pro_gcash', $gid, 0, (float) $r->amount, $r->product . '|confirmed' );
            if ( strcasecmp( $r->email, (string) get_field( 'your_email', $gid ) ) !== 0 ) { // the organizer already gets "is now PRO"
                self::mailPayer( $r->email, $group . ' is now PRO', 'Your GCash payment is confirmed', array(
                    '<p>Hi ' . esc_html( $r->name ) . ', thanks for your payment! <strong>' . esc_html( $group ) . '</strong> is now <strong>Manito Manita PRO</strong>: no ads for everyone, and the organizer&rsquo;s PRO tools are unlocked.</p>',
                ), $gid );
            }
            wp_safe_redirect( add_query_arg( 'done', 'confirmed', $back ) );
            exit;
        }

        $reasons = array(
            'ref'       => 'We couldn&rsquo;t find a GCash payment with this reference number.',
            'amount'    => 'The amount we received doesn&rsquo;t match the PRO price (&#8369;' . number_format( (float) $r->amount ) . ').',
            'duplicate' => 'This payment was already used for a group.',
            'unclear'   => 'We couldn&rsquo;t read the receipt screenshot.',
        );
        $key = sanitize_key( (string) ( $_POST['reason'] ?? 'ref' ) );
        $why = $reasons[ $key ] ?? $reasons['ref'];
        $wpdb->update( self::table(), array( 'status' => 'rejected', 'decided' => current_time( 'mysql' ), 'note' => wp_strip_all_tags( html_entity_decode( $why, ENT_QUOTES, 'UTF-8' ) ) ), array( 'id' => $id ) );
        if ( class_exists( 'Insights' ) ) Insights::log( 'pro_gcash', $gid, 0, 0, $r->product . '|rejected' );
        self::mailPayer( $r->email, 'About your GCash payment for ' . $group, 'We couldn&rsquo;t confirm your GCash payment', array(
            '<p>Hi ' . esc_html( $r->name ) . ', ' . $why . '</p>',
            '<p>If you did pay, just reply to this email with a screenshot of the GCash receipt and we&rsquo;ll sort it out. You can also pay by card or PayPal from the group page.</p>',
        ), $gid );
        wp_safe_redirect( add_query_arg( 'done', 'rejected', $back ) );
        exit;
    }

    /** Streams a receipt screenshot to an admin (the folder itself refuses web requests). */
    public static function receipt() {
        $id = absint( $_GET['id'] ?? 0 );
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( (string) ( $_GET['_wpnonce'] ?? '' ), 'mm_gcash_receipt_' . $id ) ) wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
        global $wpdb;
        $f = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT receipt FROM ' . self::table() . ' WHERE id = %d', $id ) );
        $path = self::dir() . '/' . basename( $f );
        if ( $f === '' || ! is_file( $path ) ) wp_die( 'Receipt not found.', '', array( 'response' => 404 ) );
        $type = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' )[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] ?? 'application/octet-stream';
        nocache_headers();
        header( 'Content-Type: ' . $type );
        header( 'Content-Length: ' . filesize( $path ) );
        header( 'X-Robots-Tag: noindex' );
        readfile( $path );
        exit;
    }
}

GcashPay::init();
