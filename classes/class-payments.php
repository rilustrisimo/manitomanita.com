<?php
/**
 * * Payments Class. PayPal checkout for PRO and unshuffle credits, verified on the server.
 *
 * The order is created here (amount and group fixed by the server) and captured here; the group
 * is only upgraded after PayPal confirms the capture is COMPLETED for the right amount. Each
 * order is applied once.
 *
 * Config (wp-config.php):
 *   define( 'PAYPAL_CLIENT_ID', '...' );
 *   define( 'PAYPAL_CLIENT_SECRET', '...' );
 *   define( 'PAYPAL_MODE', 'live' ); // or 'sandbox'
 *   define( 'GA4_MEASUREMENT_ID', 'G-...' ); // optional: server-side GA4 "purchase" events
 *   define( 'GA4_API_SECRET', '...' );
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
 * Class Payments
 */
class Payments {
    const CURRENCY  = 'PHP';
    const PAID_META = '_mm_paid_orders'; // order ids already applied to a group

    protected static $products = array(
        'pro'     => array( 'amount' => '199.00', 'label' => 'Manito Manita PRO' ),
        'credits' => array( 'amount' => '99.00',  'label' => 'Manito Manita PRO - 3 unshuffle credits' ),
        'plus'    => array( 'amount' => '99.00',  'label' => 'Manito Manita Member+' ), // one member's own card (MemberPlus)
    );

    protected static $hooked  = false;
    protected static $tracked = false; // GA4 purchase sent from the server for this request
    protected static $lastError = array(); // PayPal's error for the last failed request (name, issue, debug_id)

    /**
     * PayPal issues where the buyer's card or account said no (not a problem on our side). The buyer can
     * pay another way; these are logged, not emailed. INSTRUMENT_DECLINED can reopen the same checkout.
     */
    protected static $declines = array( 'INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED', 'PAYER_CANNOT_PAY', 'PAYER_ACCOUNT_RESTRICTED', 'PAYER_ACCOUNT_LOCKED_OR_CLOSED', 'CARD_EXPIRED', 'CARD_CLOSED', 'INSTRUMENT_BLOCKED', 'REDIRECT_PAYER_FOR_ALTERNATE_FUNDING', 'MAX_NUMBER_OF_PAYMENT_ATTEMPTS_EXCEEDED' );

    public static function init() {
        if ( self::$hooked ) return;
        self::$hooked = true;

        foreach ( array( 'mm_paypal_create' => 'ajaxCreate', 'mm_paypal_capture' => 'ajaxCapture', 'mm_pay_step' => 'ajaxStep' ) as $action => $method ) {
            add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
            add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
        }
        add_action( 'wp_head', array( __CLASS__, 'preconnect' ), 2 );
    }

    public static function enabled() {
        return defined( 'PAYPAL_CLIENT_ID' ) && PAYPAL_CLIENT_ID !== '' && defined( 'PAYPAL_CLIENT_SECRET' ) && PAYPAL_CLIENT_SECRET !== '';
    }

    protected static function api() {
        return ( defined( 'PAYPAL_MODE' ) && PAYPAL_MODE === 'sandbox' ) ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/';
    }

    /* ------------------------------------------------------------ Buttons */

    /**
     * PayPal buttons for a product ('pro' or 'credits') on the current group.
     */
    public static function buttons( $product ) {
        if ( ! self::enabled() ) {
            echo '<p class="mm-pay-off">Payments are temporarily unavailable. Please try again later.</p>';
            return;
        }

        $group = new Groups();
        $gid = (int) $group->getGroupId();

        // Card first (most Filipino buyers don't have PayPal), then PayPal. Both are PayPal checkouts.
        // Containers are per product: the PRO and credits sheets are both on the group page.
        $p = sanitize_key( $product );
        echo '<div class="mm-pay" data-mm-pay="' . esc_attr( $p ) . '">';
        echo '<p class="mm-pay__loading" data-mm-pay-loading><i class="fa-solid fa-spinner fa-spin"></i> Loading secure checkout&hellip;</p>';
        // 2026-12-03: 15 of 23 groups that never paid opened the card form and left within seconds (no decline
        // logged), so the debit card tip shows as the card form opens (hidden until then, to keep the sheet short).
        echo '<p class="mm-pay__tip" data-mm-pay-tip hidden><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><strong>Debit card?</strong> Turn on online payments in your bank app first.</span></p>';
        echo '<div id="mm-pay-card-' . esc_attr( $p ) . '" class="mm-pay__card"></div>';
        echo '<div class="mm-pay__or" hidden><span>or</span></div>';
        echo '<div id="mm-pay-pp-' . esc_attr( $p ) . '" class="mm-pay__paypal"></div>';
        echo '</div>';
        self::loader();
        ?>
<script>
    (function(){
        var wrap = document.querySelector('[data-mm-pay="<?php echo esc_js( $p ); ?>"]');
        if (!wrap) return;
        var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var gid = <?php echo wp_json_encode( (string) $gid ); ?>;
        var product = <?php echo wp_json_encode( $product ); ?>;
        var nonce = <?php echo wp_json_encode( wp_create_nonce( 'mm_paypal' ) ); ?>;
        var item = <?php echo wp_json_encode( array( 'item_id' => $product, 'item_name' => self::$products[ $product ]['label'], 'price' => (float) self::$products[ $product ]['amount'], 'quantity' => 1 ) ); ?>;

        function track(name, params){
            if (window.Theme && Theme.track) Theme.track(name, params);
        }

        function post(data){
            data.nonce = nonce;
            return fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data).toString()
            }).then(function(r){ return r.json(); });
        }

        // Site-side funnel log (Insights), so the steps still count when GA4 is blocked. Once per step per page.
        var stepsSent = {};
        function step(name, detail){
            if (stepsSent[name + detail]) return;
            stepsSent[name + detail] = 1;
            var f = new FormData();
            f.append('action', 'mm_pay_step'); f.append('nonce', nonce); f.append('gid', gid); f.append('product', product); f.append('step', name); f.append('detail', detail || '');
            if (navigator.sendBeacon) navigator.sendBeacon(ajaxUrl, f); else fetch(ajaxUrl, { method: 'POST', body: f, credentials: 'same-origin' });
        }
        // The PRO sheet (#make-pro) holds these buttons: log each time it opens, with the reason that opened it.
        var sheet = document.getElementById('make-pro');
        if (sheet && product === 'pro' && window.MutationObserver) {
            var open = false;
            new MutationObserver(function(){
                var now = sheet.style.display === 'flex';
                if (now && !open) { stepsSent = {}; step('sheet', (window.jQuery && jQuery(sheet).data('mmReason')) || 'header'); }
                open = now;
            }).observe(sheet, { attributes: true, attributeFilter: ['style'] });
        }

        function fail(message){
            document.getElementById('loader-overlay-paypal').style.display = 'none';
            alert(message || 'There was an issue processing your payment. Please try again.');
        }

        // Instant feedback while PayPal loads its secure card form (it's PayPal's own page, embedded).
        function cardLoading(){
            var box = document.getElementById('mm-pay-card-<?php echo esc_js( $p ); ?>');
            var tip = wrap.querySelector('[data-mm-pay-tip]');
            if (tip) tip.hidden = false;
            if (!box || document.getElementById('mm-card-wait')) return;
            var start = box.offsetHeight;
            var note = document.createElement('p');
            note.id = 'mm-card-wait';
            note.className = 'mm-pay__wait';
            note.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Opening secure card form\u2026';
            box.parentNode.insertBefore(note, box.nextSibling);
            var done = function(){ if (note.parentNode) note.parentNode.removeChild(note); };
            if (window.ResizeObserver) {
                var ro = new ResizeObserver(function(){ if (box.offsetHeight > start + 60) { done(); ro.disconnect(); } });
                ro.observe(box);
            }
            setTimeout(done, 6000);
            setTimeout(function(){ (tip || box).scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
        }

        var serverError = ''; // why our server refused to start the order, shown as is
        var lastSrc = '';     // card or paypal, for the cancel / error steps
        var cfg = {
            // Funnel order: begin_checkout when card/PayPal is tapped, add_payment_info when the details are
            // submitted (PayPal asks for the order only then), purchase when captured.
            onClick: function(data){
                var src = data ? data.fundingSource : '';
                lastSrc = src || '';
                if (src === 'card') cardLoading();
                track('begin_checkout', { currency: 'PHP', value: item.price, payment_type: src, items: [item] });
                step('checkout', src);
            },
            createOrder: function(data){
                track('add_payment_info', { currency: 'PHP', value: item.price, payment_type: data && data.paymentSource ? data.paymentSource : '', items: [item] });
                return post({ action: 'mm_paypal_create', gid: gid, product: product }).then(function(resp){
                    if(!resp.success){ serverError = resp.data || 'Could not start the payment.'; throw new Error(serverError); }
                    serverError = '';
                    return resp.data.id;
                });
            },
            onApprove: function(data, actions){
                document.getElementById('loader-overlay-paypal').style.display = 'flex';
                var sheets = jQuery('.pop-container:visible').hide();

                return post({ action: 'mm_paypal_capture', order: data.orderID, gid: gid }).then(function(resp){
                    if(resp.success){
                        // Sent from the browser only when the server couldn't (no GA4 API secret configured).
                        if(!resp.data || !resp.data.tracked) track('purchase', { transaction_id: data.orderID, currency: 'PHP', value: item.price, items: [item] });
                        jQuery('#reload').submit(); // reload the dashboard with PRO / the new credits
                    }else if(resp.data && resp.data.code === 'declined'){
                        // Card declined: nothing was charged. Bring the sheet back and let them pay another way.
                        document.getElementById('loader-overlay-paypal').style.display = 'none';
                        sheets.show();
                        alert(resp.data.message);
                        if (resp.data.retry && actions && actions.restart) return actions.restart();
                    }else{
                        fail(resp.data);
                    }
                }).catch(function(){
                    fail('Network error. If you were charged, please contact us with your PayPal receipt.');
                });
            },
            // Closed the PayPal / card window without paying (2026-12-03: 70 of 111 orders were never paid and
            // nothing said why; declines after approval were the only failure logged).
            onCancel: function(){ step('cancel', lastSrc); },
            onError: function(err){
                if (window.console) console.warn('PayPal', err);
                step('error', lastSrc + '_' + String((err && (err.message || err.name)) || err || 'unknown').replace(/[^a-z0-9]+/gi, '_').slice(0, 30));
                if (serverError) { fail(serverError); serverError = ''; return; } // our own message (e.g. already PRO)
                fail('The payment didn’t go through, so nothing was charged.\n\nIf you used a debit card, your bank may block online payments until you turn them on in your bank app. You can also try a credit card, or pay with PayPal.');
            }
        };

        function buttons(source, style, el){
            var b = paypal.Buttons(Object.assign({ fundingSource: source, style: style }, cfg));
            if (b.isEligible()) { b.render(el); return true; }
            return false;
        }

        // PayPal loads after the page (MMPayPal.when): when this sheet opens or scrolls near, a PRO button is
        // tapped, or a few seconds after the page has loaded, whichever comes first.
        var rendered = false;
        MMPayPal.when(wrap, function(){
            if (rendered) return;
            rendered = true;
            var loading = wrap.querySelector('[data-mm-pay-loading]');
            if (loading) loading.remove();
            var card = buttons(paypal.FUNDING.CARD, { layout: 'vertical', shape: 'rect', height: 48 }, '#mm-pay-card-<?php echo esc_js( $p ); ?>');
            var pp = buttons(paypal.FUNDING.PAYPAL, { layout: 'vertical', shape: 'rect', color: 'gold', label: 'paypal', height: 44 }, '#mm-pay-pp-<?php echo esc_js( $p ); ?>');
            var or = wrap.querySelector('.mm-pay__or');
            if (or) or.hidden = !(card && pp);
        });
    })();
</script>
        <?php
    }

    /**
     * One PayPal SDK per page, loaded after the page itself (it's ~670 KB with the buttons, so loading it up front
     * held back the member cards on phones). MMPayPal.when(el, cb) runs cb once the SDK is ready and one of these
     * happened: el's sheet opened or el came near the screen, a PRO/upgrade button was tapped, or 4 s after the
     * page finished loading. If the SDK fails, el shows "Try again". Member+ (mm-member-plus.js) reuses the same
     * script tag (data-mp-sdk).
     */
    protected static function loader() {
        static $done = false;
        if ( $done ) return;
        $done = true;
        $src = 'https://www.paypal.com/sdk/js?client-id=' . rawurlencode( PAYPAL_CLIENT_ID ) . '&currency=' . self::CURRENCY . '&locale=en_PH&disable-funding=paylater,venmo';
        ?>
<script>
    window.MMPayPal = window.MMPayPal || (function(){
        var src = <?php echo wp_json_encode( $src ); ?>, state = 'idle', waiting = [], started = false;
        function ready(){ return window.paypal && window.paypal.Buttons; }
        function load(){
            if (ready()) { state = 'ready'; return flush(); }
            if (state === 'loading') return;
            state = 'loading';
            var s = document.querySelector('script[data-mp-sdk]');
            if (s && s.getAttribute('data-mm-failed')) { s.remove(); s = null; }
            if (!s) {
                s = document.createElement('script');
                s.src = src; s.async = true; s.setAttribute('data-mp-sdk', '1');
                document.head.appendChild(s);
            }
            s.addEventListener('load', function(){ state = ready() ? 'ready' : 'failed'; flush(); });
            s.addEventListener('error', function(){ s.setAttribute('data-mm-failed', '1'); state = 'failed'; flush(); });
        }
        function flush(){
            var list = waiting; waiting = [];
            list.forEach(function(w){
                if (state === 'ready') { try { w.cb(); } catch (e) { if (window.console) console.warn('PayPal buttons', e); } }
                else if (state === 'failed') failed(w);
                else waiting.push(w);
            });
        }
        function failed(w){
            var box = w.el.querySelector('[data-mm-pay-loading]') || w.el;
            box.innerHTML = 'Checkout didn\u2019t load. <button type="button" class="mm-pay__retry">Try again</button>';
            box.querySelector('button').onclick = function(){
                box.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Loading secure checkout\u2026';
                state = 'idle'; waiting.push(w); load();
            };
        }
        function start(){ if (!started) { started = true; load(); } }
        // Triggers that start the download for every sheet on the page.
        document.addEventListener('click', function(e){
            var t = e.target && e.target.closest ? e.target.closest('#go-pro-btn, [data-mm-upsell], [data-mm-pro], .mm-pro-btn, [href*="pop=pro"], [data-mp-open], .mm-mp-chip') : null;
            if (t) start();
        }, true);
        var later = function(){ setTimeout(start, 4000); };
        if (document.readyState === 'complete') later(); else window.addEventListener('load', later);

        return {
            when: function(el, cb){
                var w = { el: el, cb: cb };
                // Visible sheet / near the screen: start now.
                var sheet = el.closest('.pop-container');
                var shown = function(){ return !sheet || (sheet.style.display && sheet.style.display !== 'none') || el.offsetParent !== null; };
                if (sheet && window.MutationObserver) new MutationObserver(function(){ if (shown()) start(); }).observe(sheet, { attributes: true, attributeFilter: ['style', 'class'] });
                if (window.IntersectionObserver) {
                    var io = new IntersectionObserver(function(es){ es.forEach(function(x){ if (x.isIntersecting) { start(); io.disconnect(); } }); }, { rootMargin: '600px' });
                    io.observe(el);
                }
                if (el.offsetParent !== null) start();
                if (state === 'ready') { try { cb(); } catch (e) {} return; }
                if (state === 'failed') { failed(w); return; }
                waiting.push(w);
            },
            start: start
        };
    })();
</script>
        <?php
    }

    /** Open the connection to PayPal early on group dashboards, so the buttons and card form load faster. */
    public static function preconnect() {
        if ( ! is_page( 23 ) || ! self::enabled() ) return;
        foreach ( array( 'https://www.paypal.com', 'https://www.paypalobjects.com', 'https://c.paypal.com' ) as $h ) {
            echo '<link rel="preconnect" href="' . esc_url( $h ) . '" crossorigin>' . "\n";
        }
    }

    /* --------------------------------------------------------------- AJAX */

    public static function ajaxCreate() {
        check_ajax_referer( 'mm_paypal', 'nonce' );

        $gid     = absint( $_POST['gid'] ?? 0 );
        $product = sanitize_key( (string) ( $_POST['product'] ?? '' ) );

        if ( ! self::enabled() || ! isset( self::$products[ $product ] ) || get_post_type( $gid ) !== 'groups' ) wp_send_json_error( 'Could not start the payment.' );

        $pro = (bool) get_field( 'pro', $gid );
        if ( $product === 'pro' && $pro ) wp_send_json_error( 'This group is already PRO.' );
        if ( $product === 'credits' && ! $pro ) wp_send_json_error( 'Credits are for PRO groups.' );

        // Member+: for one member's card; the order carries the member id (custom_id "gid:plus:uid").
        $uid = 0;
        if ( $product === 'plus' ) {
            $uid = absint( $_POST['uid'] ?? 0 );
            $why = class_exists( 'MemberPlus' ) ? MemberPlus::cantBuy( $uid, $gid ) : 'Member+ is not available right now.';
            if ( $why !== '' ) wp_send_json_error( $why );
        }

        $p = self::$products[ $product ];
        $order = self::request( 'POST', 'v2/checkout/orders', array(
            'intent'         => 'CAPTURE',
            'purchase_units' => array( array(
                'custom_id'   => $gid . ':' . $product . ( $uid ? ':' . $uid : '' ),
                'description' => $p['label'],
                'amount'      => array( 'currency_code' => self::CURRENCY, 'value' => $p['amount'] ),
            ) ),
            'application_context' => array(
                'brand_name'          => 'Manito Manita',
                'locale'              => 'en-PH',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action'         => 'PAY_NOW',
            ),
        ) );

        if ( empty( $order['id'] ) ) wp_send_json_error( 'Could not start the payment. Please try again.' );
        if ( class_exists( 'Insights' ) ) Insights::log( 'pro_order', $gid, $uid, (float) $p['amount'], $product );

        wp_send_json_success( array( 'id' => $order['id'] ) );
    }

    /**
     * Funnel beacon from the buttons: 'sheet' (PRO sheet opened, detail = reason) or 'checkout' (card or
     * PayPal tapped, detail = funding source). Logged as pro_sheet / pro_checkout; meta "product|detail".
     */
    public static function ajaxStep() {
        if ( ! wp_verify_nonce( (string) ( $_POST['nonce'] ?? '' ), 'mm_paypal' ) ) wp_die( '', '', array( 'response' => 403 ) );
        $step    = sanitize_key( (string) ( $_POST['step'] ?? '' ) );
        $product = sanitize_key( (string) ( $_POST['product'] ?? '' ) );
        $gid     = absint( $_POST['gid'] ?? 0 );
        if ( in_array( $step, array( 'sheet', 'checkout', 'cancel', 'error' ), true ) && isset( self::$products[ $product ] ) && get_post_type( $gid ) === 'groups' && class_exists( 'Insights' ) ) {
            Insights::log( 'pro_' . $step, $gid, 0, 0, $product . '|' . substr( sanitize_key( (string) ( $_POST['detail'] ?? '' ) ), 0, 40 ) );
        }
        wp_die( '', '', array( 'response' => 204 ) );
    }

    public static function ajaxCapture() {
        check_ajax_referer( 'mm_paypal', 'nonce' );

        $orderId = preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) ( $_POST['order'] ?? '' ) ) );

        if ( ! self::enabled() || $orderId === '' ) wp_send_json_error( 'Missing payment details.' );

        self::$lastError = array();
        $order = self::request( 'POST', 'v2/checkout/orders/' . $orderId . '/capture', new stdClass() );
        $error = self::$lastError; // why the capture failed, if it did

        // Already captured (e.g. a retried request): read the order instead.
        if ( empty( $order['status'] ) || $order['status'] !== 'COMPLETED' ) {
            $order = self::request( 'GET', 'v2/checkout/orders/' . $orderId );
        }

        $result = self::apply( $orderId, $order );

        if ( $result !== true ) {
            $unit    = $order['purchase_units'][0] ?? array();
            $capture = $unit['payments']['captures'][0] ?? array();
            $issue   = (string) ( $error['issue'] ?? '' );
            if ( $issue === '' && in_array( $capture['status'] ?? '', array( 'DECLINED', 'FAILED' ), true ) ) $issue = 'CAPTURE_' . $capture['status'];

            // Group: sent by the page, else from the order ("gid:product[:uid]"), so the alert names it.
            $custom = (string) ( $capture['custom_id'] ?? ( $unit['custom_id'] ?? '' ) );
            $gid    = absint( $_POST['gid'] ?? 0 ) ?: absint( strtok( $custom, ':' ) );
            $parts  = explode( ':', $custom );
            $product = sanitize_key( $parts[1] ?? '' );

            $reason = $result;
            if ( $issue !== '' ) $reason .= ' (' . $issue . ( ! empty( $error['detail'] ) ? ': ' . $error['detail'] : '' ) . ')';
            elseif ( ! empty( $error['name'] ) ) $reason .= ' (' . $error['name'] . ( ! empty( $error['detail'] ) ? ': ' . $error['detail'] : '' ) . ')';
            elseif ( empty( $order ) ) $reason .= ' (no answer from PayPal)';
            $context = array( 'order' => $orderId, 'group' => $gid ?: '(unknown)', 'product' => $product ?: '(unknown)' );
            if ( ! empty( $error['debug_id'] ) ) $context['paypal debug id'] = $error['debug_id'];

            error_log( 'Payments: order ' . $orderId . ' not applied (' . $reason . ')' );

            $declined = in_array( $issue, self::$declines, true ) || strpos( $issue, 'CAPTURE_' ) === 0;
            if ( $declined ) {
                // The bank / PayPal said no to this card or account: nothing was charged. Log it (no email).
                if ( class_exists( 'ErrorAlerts' ) ) ErrorAlerts::note( 'payment-declined', 'Payment declined: ' . $reason, $context );
                if ( class_exists( 'Insights' ) && $gid && get_post_type( $gid ) === 'groups' ) Insights::log( 'pro_declined', $gid, 0, 0, ( $product ?: 'pro' ) . '|' . strtolower( substr( $issue, 0, 40 ) ) );
                wp_send_json_error( array(
                    'code'    => 'declined',
                    'retry'   => $issue === 'INSTRUMENT_DECLINED', // the same checkout can be reopened to pick another card / PayPal
                    'message' => "Your bank declined this payment, so nothing was charged.\n\nMany Philippine debit cards are blocked for online payments until you turn them on in your bank app (look for \"online\" or \"international\" transactions). You can also try a credit card, or pay with PayPal.",
                ) );
            }

            do_action( 'mm_alert', 'payment', 'PRO payment not applied: ' . $reason, $context );
            wp_send_json_error( 'We could not confirm your payment. If you were charged, please contact us with your PayPal receipt.' );
        }

        wp_send_json_success( array( 'tracked' => self::$tracked ) );
    }

    /**
     * Upgrades the group for a COMPLETED order. Returns true, or a reason string.
     */
    protected static function apply( $orderId, $order ) {
        if ( ( $order['status'] ?? '' ) !== 'COMPLETED' ) return 'status ' . ( $order['status'] ?? 'unknown' );

        $unit    = $order['purchase_units'][0] ?? array();
        $capture = $unit['payments']['captures'][0] ?? array();
        $custom  = (string) ( $capture['custom_id'] ?? ( $unit['custom_id'] ?? '' ) );

        if ( ( $capture['status'] ?? '' ) !== 'COMPLETED' ) return 'capture ' . ( $capture['status'] ?? 'missing' );

        list( $gid, $product, $uid ) = array_pad( explode( ':', $custom, 3 ), 3, '' );
        $gid = absint( $gid );
        $uid = absint( $uid );

        if ( ! isset( self::$products[ $product ] ) || get_post_type( $gid ) !== 'groups' ) return 'unknown item ' . $custom;

        $amount = $capture['amount'] ?? array();
        if ( ( $amount['currency_code'] ?? '' ) !== self::CURRENCY || (float) ( $amount['value'] ?? 0 ) < (float) self::$products[ $product ]['amount'] ) return 'amount mismatch';

        if ( $product === 'plus' ) {
            if ( ! class_exists( 'MemberPlus' ) ) return 'Member+ unavailable';
            $ok = MemberPlus::unlock( $uid, $gid, $orderId );
            if ( $ok !== true ) return $ok;
            self::$tracked = self::ga4Purchase( $orderId, $product, (float) $amount['value'] );
            if ( class_exists( 'Insights' ) ) Insights::log( 'purchase', $gid, $uid, (float) $amount['value'], $product );

            return true;
        }

        return self::grant( $gid, $product, $orderId, (float) $amount['value'] );
    }

    /** Price of a product in PHP (e.g. 199.0 for PRO). */
    public static function amount( $product ) {
        return isset( self::$products[ $product ] ) ? (float) self::$products[ $product ]['amount'] : 0.0;
    }

    /**
     * Gives a group what it paid for (PRO or unshuffle credits): used by PayPal (apply) and by confirmed
     * GCash payments (GcashPay). Same fields, Insights sale, GA4 purchase and organizer email either way.
     * Returns true (also when this order id was already applied).
     */
    public static function grant( $gid, $product, $orderId, $value ) {
        $gid = absint( $gid );
        if ( ! in_array( $product, array( 'pro', 'credits' ), true ) || get_post_type( $gid ) !== 'groups' || $orderId === '' ) return 'unknown item';

        $paid = (array) get_post_meta( $gid, self::PAID_META, true );
        if ( in_array( $orderId, $paid, true ) ) return true; // already applied

        if ( $product === 'pro' ) {
            update_field( 'pro', true, $gid );
            if ( get_post_meta( $gid, 'unshuffle_credits', true ) === '' ) update_field( 'unshuffle_credits', 3, $gid );
        } else {
            update_field( 'unshuffle_credits', (int) get_field( 'unshuffle_credits', $gid ) + 3, $gid );
        }

        $paid[] = $orderId;
        update_post_meta( $gid, self::PAID_META, array_values( array_filter( $paid ) ) );

        $current = (string) get_field( 'order_id', $gid );
        update_field( 'order_id', $current !== '' ? $current . ',' . $orderId : $orderId, $gid );

        self::$tracked = self::ga4Purchase( $orderId, $product, (float) $value );
        if ( class_exists( 'Insights' ) ) Insights::log( 'purchase', $gid, 0, (float) $value, $product );
        if ( $product === 'pro' ) self::emailModerator( $gid );

        return true;
    }

    /**
     * GA4 Measurement Protocol "purchase" (counted even when the browser blocks analytics).
     */
    protected static function ga4Purchase( $orderId, $product, $value ) {
        if ( ! defined( 'GA4_MEASUREMENT_ID' ) || ! defined( 'GA4_API_SECRET' ) || ! GA4_MEASUREMENT_ID || ! GA4_API_SECRET ) return false;

        // The visitor's GA client id from the _ga cookie ("GA1.1.123.456" -> "123.456").
        $clientId = preg_match( '/^GA\d\.\d\.(\d+\.\d+)$/', (string) ( $_COOKIE['_ga'] ?? '' ), $m ) ? $m[1] : wp_rand() . '.' . time();

        $r = wp_remote_post( 'https://www.google-analytics.com/mp/collect?measurement_id=' . rawurlencode( GA4_MEASUREMENT_ID ) . '&api_secret=' . rawurlencode( GA4_API_SECRET ), array(
            'timeout' => 5,
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'client_id' => $clientId,
                'events'    => array( array(
                    'name'   => 'purchase',
                    'params' => array(
                        'transaction_id' => $orderId,
                        'currency'       => self::CURRENCY,
                        'value'          => $value,
                        'items'          => array( array( 'item_id' => $product === 'plus' ? 'member_plus' : $product, 'item_name' => self::$products[ $product ]['label'], 'price' => $value, 'quantity' => 1 ) ),
                    ),
                ) ),
            ) ),
        ) );

        return ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) < 300;
    }

    /**
     * Tells the moderator their group is now PRO (it may have been a gift from a member).
     */
    protected static function emailModerator( $gid ) {
        $to = (string) get_field( 'your_email', $gid );
        if ( ! is_email( $to ) ) return;

        $name = (string) get_field( 'group_name', $gid );
        $link = get_permalink( 23 ) . '?gid=' . $gid . '&pw=' . rawurlencode( (string) get_field( 'group_password', $gid ) );

        Emails::send( $to, $name . ' is now PRO', array(
            'preheader' => 'Ads are off for everyone, and your organizer tools are unlocked.',
            'eyebrow'   => 'Manito Manita PRO',
            'title'     => $name . ' is now PRO',
            'body'      => array(
                '<p>Your group has been upgraded to <strong>Manito Manita PRO</strong>. Ads are removed for everyone, and as the organizer you can now:</p>',
                '<ul><li>Add <strong>exclusions</strong> so couples or family don&rsquo;t get each other</li><li>Run <strong>Weekly Drops</strong>: a themed mini-gift each week, with a reveal at the end</li><li>Everyone can ask their match questions <strong>anonymously</strong> (sizes, likes, allergies)</li><li>Add a <strong>co-organizer</strong> and pick <strong>colors</strong> for your group page</li><li><strong>Unshuffle</strong> to let late joiners in (3 unshuffles included)</li><li>Send reminders, schedule an auto-shuffle and track gift status</li><li>Remove or edit members, see matches and export the group</li></ul>',
                '<p>Open your group, tap <strong>PRO Actions</strong> and enter your organizer password.</p>',
            ),
            'card'      => Emails::groupCard( $gid ),
            'button'    => array( 'Open PRO Actions', $link ),
            'footer'    => 'You&rsquo;re getting this because ' . esc_html( $name ) . ' was upgraded on Manito Manita.',
        ) );
    }

    /* ------------------------------------------------------------ PayPal */

    protected static function token() {
        $token = get_transient( 'mm_paypal_token' );
        if ( $token ) return $token;

        $r = wp_remote_post( self::api() . 'v1/oauth2/token', array(
            'timeout' => 20,
            'headers' => array( 'Authorization' => 'Basic ' . base64_encode( PAYPAL_CLIENT_ID . ':' . PAYPAL_CLIENT_SECRET ) ),
            'body'    => array( 'grant_type' => 'client_credentials' ),
        ) );

        $body = is_wp_error( $r ) ? array() : json_decode( wp_remote_retrieve_body( $r ), true );

        if ( empty( $body['access_token'] ) ) {
            error_log( 'Payments: PayPal authentication failed' );
            do_action( 'mm_alert', 'paypal', 'PayPal sign-in failed for PRO payments (check the client ID and secret in wp-config.php)' );
            return '';
        }

        set_transient( 'mm_paypal_token', $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 300 ) );

        return $body['access_token'];
    }

    protected static function request( $method, $path, $body = null ) {
        $token = self::token();
        if ( ! $token ) return array();

        $args = array(
            'method'  => $method,
            'timeout' => 30,
            'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
        );

        if ( $body !== null ) $args['body'] = wp_json_encode( $body );

        $r = wp_remote_request( self::api() . $path, $args );

        if ( is_wp_error( $r ) ) {
            error_log( 'Payments: ' . $path . ' ' . $r->get_error_message() );
            return array();
        }

        $code = (int) wp_remote_retrieve_response_code( $r );
        if ( $code === 401 ) delete_transient( 'mm_paypal_token' );

        $data = (array) json_decode( wp_remote_retrieve_body( $r ), true );
        if ( $code >= 400 ) {
            // PayPal's reason, e.g. UNPROCESSABLE_ENTITY / INSTRUMENT_DECLINED, plus its debug_id for PayPal support.
            self::$lastError = array(
                'http'     => $code,
                'name'     => sanitize_text_field( (string) ( $data['name'] ?? '' ) ),
                'issue'    => sanitize_text_field( (string) ( $data['details'][0]['issue'] ?? '' ) ),
                'detail'   => sanitize_text_field( (string) ( $data['details'][0]['description'] ?? ( $data['message'] ?? '' ) ) ),
                'debug_id' => sanitize_text_field( (string) ( $data['debug_id'] ?? '' ) ),
            );
        }

        return $data;
    }
}

Payments::init();
