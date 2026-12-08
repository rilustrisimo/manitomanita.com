<?php
/**
 * SupportAdmin: bulk tools for WP Admin > Support chats (SupportBot's mm_support_chat posts).
 *
 * - Bulk actions on the list: Mark new / pending / resolved / spam for the ticked chats.
 * - "Resolve answered chats": every New chat older than a day that the bot answered without asking for a
 *   person (no needs-person flag, no email left) becomes Resolved in one click.
 * - "Export chats for AI": the last N days of conversations as one Markdown file, to review the bot's answers.
 *
 * @author    eyorsogood.com, Rouie Ilustrisimo
 * @package   Eyorsogood
 * @version   1.0.0
 */

defined( 'ABSPATH' ) || die();

class SupportAdmin {
    const CPT = 'mm_support_chat';

    public static function init() {
        if ( ! is_admin() ) return;
        add_filter( 'bulk_actions-edit-' . self::CPT, array( __CLASS__, 'bulkActions' ) );
        add_filter( 'handle_bulk_actions-edit-' . self::CPT, array( __CLASS__, 'handleBulk' ), 10, 3 );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
        add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'tools' ) );
        add_action( 'admin_post_mm_support_resolve_answered', array( __CLASS__, 'resolveAnswered' ) );
        add_action( 'admin_post_mm_support_export', array( __CLASS__, 'export' ) );
    }

    protected static function statuses() {
        return class_exists( 'SupportBot' ) ? SupportBot::statuses() : array( 'new' => array( 'New' ), 'pending' => array( 'Pending' ), 'resolved' => array( 'Resolved' ), 'spam' => array( 'Spam' ) );
    }

    protected static function setStatus( $id, $s ) {
        update_post_meta( $id, '_mm_sc_status', $s );
        if ( $s === 'resolved' || $s === 'spam' ) delete_post_meta( $id, '_mm_sc_flag' );
    }

    public static function bulkActions( $actions ) {
        $out = array();
        foreach ( self::statuses() as $k => $s ) $out[ 'mm_mark_' . $k ] = 'Mark ' . strtolower( $s[0] );
        if ( isset( $actions['trash'] ) ) $out['trash'] = $actions['trash'];

        return $out;
    }

    public static function handleBulk( $redirect, $action, $ids ) {
        if ( strpos( $action, 'mm_mark_' ) !== 0 ) return $redirect;
        $s = substr( $action, 8 );
        if ( ! isset( self::statuses()[ $s ] ) ) return $redirect;
        $n = 0;
        foreach ( (array) $ids as $id ) {
            $id = (int) $id;
            if ( get_post_type( $id ) !== self::CPT || ! current_user_can( 'edit_post', $id ) ) continue;
            self::setStatus( $id, $s );
            $n++;
        }

        return add_query_arg( array( 'mm_marked' => $n, 'mm_as' => $s ), remove_query_arg( array( 'mm_marked', 'mm_as' ), $redirect ) );
    }

    public static function notice() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || $screen->id !== 'edit-' . self::CPT || ! isset( $_GET['mm_marked'] ) ) return;
        $s = sanitize_key( (string) ( $_GET['mm_as'] ?? '' ) );
        $label = self::statuses()[ $s ][0] ?? $s;
        echo '<div class="notice notice-success is-dismissible"><p>' . (int) $_GET['mm_marked'] . ' chat(s) marked ' . esc_html( strtolower( $label ) ) . '.</p></div>';
    }

    /** Buttons above the list: resolve answered chats, export for AI. */
    public static function tools( $which ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $which !== 'top' || ! $screen || $screen->id !== 'edit-' . self::CPT || ! current_user_can( 'edit_posts' ) ) return;
        $n = count( self::answeredIds() );
        echo '<div class="alignleft actions" style="display:flex;gap:6px;align-items:center;">';
        echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mm_support_resolve_answered' ), 'mm_sc_resolve' ) ) . '" onclick="return confirm(\'Mark ' . (int) $n . ' answered chats as resolved? Chats where the bot suggested a person, or the visitor left an email, stay as they are.\');"'
            . ( $n ? '' : ' disabled' ) . ' title="New chats older than a day, answered by the bot, no person asked for">Resolve answered chats (' . (int) $n . ')</a>';
        echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mm_support_export&days=7' ), 'mm_sc_export' ) ) . '">Export chats for AI (7 days)</a>';
        echo '</div>';
    }

    /** New chats older than a day, no needs-person flag, no email left: the bot handled them. */
    protected static function answeredIds() {
        return array_map( 'intval', get_posts( array(
            'post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => 5000, 'fields' => 'ids', 'no_found_rows' => true,
            'date_query' => array( array( 'column' => 'post_modified_gmt', 'before' => '1 day ago' ) ),
            'meta_query' => array(
                'relation' => 'AND',
                array( 'key' => '_mm_sc_status', 'value' => 'new' ),
                array( 'relation' => 'OR', array( 'key' => '_mm_sc_flag', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mm_sc_flag', 'value' => '' ) ),
                array( 'relation' => 'OR', array( 'key' => '_mm_sc_email', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mm_sc_email', 'value' => '' ) ),
            ),
        ) ) );
    }

    public static function resolveAnswered() {
        if ( ! current_user_can( 'edit_posts' ) || ! wp_verify_nonce( (string) ( $_GET['_wpnonce'] ?? '' ), 'mm_sc_resolve' ) ) wp_die( 'Not allowed.' );
        $n = 0;
        foreach ( self::answeredIds() as $id ) { self::setStatus( $id, 'resolved' ); $n++; }
        wp_safe_redirect( add_query_arg( array( 'post_type' => self::CPT, 'mm_marked' => $n, 'mm_as' => 'resolved' ), admin_url( 'edit.php' ) ) );
        exit;
    }

    /** The last N days of chats as Markdown: each question and the bot's answer, for an AI to check against the facts. */
    public static function export() {
        if ( ! current_user_can( 'edit_posts' ) || ! wp_verify_nonce( (string) ( $_GET['_wpnonce'] ?? '' ), 'mm_sc_export' ) ) wp_die( 'Not allowed.' );
        $days = max( 1, min( 60, (int) ( $_GET['days'] ?? 7 ) ) );
        $ids = get_posts( array(
            'post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => 3000, 'fields' => 'ids', 'no_found_rows' => true,
            'orderby' => 'modified', 'order' => 'DESC',
            'date_query' => array( array( 'column' => 'post_modified_gmt', 'after' => $days . ' days ago' ) ),
        ) );

        $md = array( '# Manito Manita help chat export', '- Chats updated in the last ' . $days . ' days: ' . count( $ids ), '- Generated: ' . wp_date( 'Y-m-d H:i' ), '' );
        $md[] = 'Check each bot answer against how the site works. List wrong or misleading answers (chat id, what was said, what is right), and which facts the bot is missing. Answers marked (quick) are fixed texts, (ai) are generated.';
        $md[] = '';
        foreach ( $ids as $id ) {
            $turns = class_exists( 'SupportBot' ) ? SupportBot::turns( $id ) : array();
            if ( ! $turns ) continue;
            $flag = get_post_meta( $id, '_mm_sc_flag', true );
            $md[] = '## Chat ' . $id . ' (' . get_post_meta( $id, '_mm_sc_status', true ) . ', page ' . get_post_meta( $id, '_mm_sc_page', true ) . ( $flag ? ', ' . $flag : '' ) . ')';
            foreach ( $turns as $t ) {
                $who = $t['r'] === 'u' ? 'Visitor' : 'Bot' . ( ! empty( $t['via'] ) ? ' (' . $t['via'] . ')' : '' ) . ( isset( $t['vote'] ) ? ( $t['vote'] > 0 ? ' [thumbs up]' : ' [thumbs down]' ) : '' );
                $text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $t['t'] ), ENT_QUOTES, 'UTF-8' ) ) );
                $md[] = '- **' . $who . ':** ' . $text;
            }
            $md[] = '';
        }

        nocache_headers();
        header( 'Content-Type: text/markdown; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="manito-help-chats-' . wp_date( 'Y-m-d' ) . '.md"' );
        echo implode( "\n", $md );
        exit;
    }
}

SupportAdmin::init();
