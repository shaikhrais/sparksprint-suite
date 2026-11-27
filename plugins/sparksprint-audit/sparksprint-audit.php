<?php
/**
 * Plugin Name: SparkSprint Audit
 * Description: Independent administrator-only activity log and manual backup/restore verification records.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-audit
 */

defined( 'ABSPATH' ) || exit;

final class SparkSprint_Audit {
    const SCHEMA_VERSION = '1';
    const SCHEMA_OPTION = 'spark_audit_schema_version';
    const CRON_HOOK = 'spark_audit_daily_retention';
    const RETENTION_DAYS = 90;
    const MAX_RECORDS = 2000;
    const PAGE_LIMIT = 100;
    const EVENTS = array( 'login_success', 'plugin_activated', 'plugin_deactivated', 'theme_switched', 'backup_verified', 'restore_verified' );
    const RESULTS = array( 'passed', 'failed', 'not_tested' );

    public static function boot() {
        register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
        register_deactivation_hook( __FILE__, array( __CLASS__, 'deactivate' ) );
        add_action( 'admin_init', array( __CLASS__, 'ensure_schema' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_post_spark_audit_manual', array( __CLASS__, 'manual_record' ) );
        add_action( 'wp_login', array( __CLASS__, 'login_success' ), 10, 2 );
        add_action( 'activated_plugin', array( __CLASS__, 'plugin_activated' ), 10, 2 );
        add_action( 'deactivated_plugin', array( __CLASS__, 'plugin_deactivated' ), 10, 2 );
        add_action( 'switch_theme', array( __CLASS__, 'theme_switched' ), 10, 3 );
        add_action( self::CRON_HOOK, array( __CLASS__, 'prune' ) );
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'spark_audit_events';
    }

    public static function activate( $network_wide = false ) {
        if ( $network_wide || is_multisite() ) {
            wp_die( esc_html__( 'SparkSprint Audit currently supports single-site WordPress installations only.', 'sparksprint-audit' ) );
        }
        if ( ! self::ensure_schema() ) {
            wp_die( esc_html__( 'Audit storage could not be initialized.', 'sparksprint-audit' ) );
        }
        self::prune();
    }

    public static function ensure_schema() {
        if ( is_multisite() ) {
            return false;
        }
        if ( self::SCHEMA_VERSION !== get_option( self::SCHEMA_OPTION ) ) {
            global $wpdb;
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $table = self::table();
            $collate = $wpdb->get_charset_collate();
            dbDelta( "CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                occurred_utc datetime NOT NULL,
                actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
                event_type varchar(32) NOT NULL,
                target varchar(160) NOT NULL DEFAULT '',
                result varchar(16) NOT NULL DEFAULT '',
                PRIMARY KEY  (id),
                KEY occurred_utc (occurred_utc)
            ) $collate;" );
            // Only mark the schema installed if the expected table exists.
            $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
            if ( $table !== $found ) {
                return false;
            }
            update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
        }
        return true;
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::CRON_HOOK );
        // Do not destroy records on deactivation.
    }

    public static function clean_target( $raw ) {
        if ( ! is_string( $raw ) ) {
            return '';
        }
        // Plugin/theme identifiers only. No absolute paths, query parameters or free-text notes.
        $raw = trim( $raw );
        if ( '' === $raw || strlen( $raw ) > 160 || ! preg_match( '|^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*$|D', $raw ) ) {
            return '';
        }
        foreach ( explode( '/', $raw ) as $part ) {
            if ( '.' === $part || '..' === $part ) {
                return '';
            }
        }
        return $raw;
    }

    public static function normalize_result( $value ) {
        return is_string( $value ) && in_array( $value, self::RESULTS, true ) ? $value : '';
    }

    private static function record( $event, $actor_id, $target = '', $result = '' ) {
        if ( ! in_array( $event, self::EVENTS, true ) || self::SCHEMA_VERSION !== get_option( self::SCHEMA_OPTION ) ) {
            return false;
        }
        global $wpdb;
        $inserted = $wpdb->insert( self::table(), array(
            'occurred_utc' => gmdate( 'Y-m-d H:i:s' ),
            'actor_id' => max( 0, (int) $actor_id ),
            'event_type' => $event,
            'target' => self::clean_target( $target ),
            'result' => self::normalize_result( $result ),
        ), array( '%s', '%d', '%s', '%s', '%s' ) );
        if ( false === $inserted ) {
            return false;
        }
        self::prune();
        return true;
    }

    public static function login_success( $login, $user ) {
        // Deliberately ignore $login, passwords, request headers, IP addresses and cookies.
        self::record( 'login_success', $user instanceof WP_User ? $user->ID : 0 );
    }

    public static function plugin_activated( $plugin, $network_wide ) {
        self::record( 'plugin_activated', get_current_user_id(), $plugin );
    }

    public static function plugin_deactivated( $plugin, $network_wide ) {
        self::record( 'plugin_deactivated', get_current_user_id(), $plugin );
    }

    public static function theme_switched( $new_name, $new_theme, $old_theme ) {
        self::record( 'theme_switched', get_current_user_id(), $new_theme instanceof WP_Theme ? $new_theme->get_stylesheet() : '' );
    }

    public static function prune() {
        if ( self::SCHEMA_VERSION !== get_option( self::SCHEMA_OPTION ) ) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE occurred_utc < %s', $table, $cutoff ) );
        // Delete older IDs beyond the latest MAX_RECORDS, no matter how fast they accumulate.
        $excess = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT %d,1', $table, self::MAX_RECORDS ) );
        if ( $excess ) {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, (int) $excess ) );
        }
    }

    public static function menu() {
        add_management_page( __( 'SparkSprint Audit', 'sparksprint-audit' ), __( 'SparkSprint Audit', 'sparksprint-audit' ), 'manage_options', 'sparksprint-audit', array( __CLASS__, 'render_page' ) );
    }

    public static function manual_record() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'sparksprint-audit' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'spark_audit_manual', 'spark_audit_nonce' );
        $event = isset( $_POST['event'] ) && is_string( $_POST['event'] ) ? wp_unslash( $_POST['event'] ) : '';
        $result = self::normalize_result( isset( $_POST['result'] ) && is_string( $_POST['result'] ) ? wp_unslash( $_POST['result'] ) : '' );
        if ( ! in_array( $event, array( 'backup_verified', 'restore_verified' ), true ) || '' === $result ) {
            wp_die( esc_html__( 'Choose a valid verification type and result.', 'sparksprint-audit' ), '', array( 'response' => 400 ) );
        }
        $ok = self::record( $event, get_current_user_id(), '', $result );
        wp_safe_redirect( add_query_arg( array( 'page' => 'sparksprint-audit', 'recorded' => $ok ? '1' : '0' ), admin_url( 'tools.php' ) ) );
        exit;
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        global $wpdb;
        echo '<div class="wrap"><h1>' . esc_html__( 'SparkSprint Audit', 'sparksprint-audit' ) . '</h1>';
        if ( self::SCHEMA_VERSION !== get_option( self::SCHEMA_OPTION ) ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Audit storage is not initialized. Check the staging database and plugin activation.', 'sparksprint-audit' ) . '</p></div></div>';
            return;
        }
        if ( isset( $_GET['recorded'] ) && is_string( $_GET['recorded'] ) && in_array( $_GET['recorded'], array( '1', '0' ), true ) ) {
            $ok = '1' === $_GET['recorded'];
            echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' inline"><p>' . ( $ok ? esc_html__( 'Manual result recorded.', 'sparksprint-audit' ) : esc_html__( 'The result could not be saved.', 'sparksprint-audit' ) ) . '</p></div>';
        }
        echo '<p>' . esc_html__( 'This is a limited WordPress activity history, not a tamper-proof audit trail or backup system. It records successful logins and lifecycle actions but not passwords, usernames, IP addresses, visitor data, or free-text notes.', 'sparksprint-audit' ) . '</p>';
        echo '<h2>' . esc_html__( 'Record a manual backup or restore verification', 'sparksprint-audit' ) . '</h2>';
        echo '<p>' . esc_html__( 'Choose the actual result of your separately performed check. Recording this result does not perform a backup, restore, or test.', 'sparksprint-audit' ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="spark_audit_manual">';
        wp_nonce_field( 'spark_audit_manual', 'spark_audit_nonce' );
        echo '<p><label for="spark-audit-event">' . esc_html__( 'Verification type', 'sparksprint-audit' ) . '</label> <select id="spark-audit-event" name="event"><option value="backup_verified">' . esc_html__( 'Backup verification', 'sparksprint-audit' ) . '</option><option value="restore_verified">' . esc_html__( 'Restore verification', 'sparksprint-audit' ) . '</option></select></p>';
        echo '<p><label for="spark-audit-result">' . esc_html__( 'Result', 'sparksprint-audit' ) . '</label> <select id="spark-audit-result" name="result"><option value="not_tested">' . esc_html__( 'Not tested', 'sparksprint-audit' ) . '</option><option value="passed">' . esc_html__( 'Passed', 'sparksprint-audit' ) . '</option><option value="failed">' . esc_html__( 'Failed', 'sparksprint-audit' ) . '</option></select></p>';
        submit_button( __( 'Record result', 'sparksprint-audit' ) );
        echo '</form><h2>' . esc_html__( 'Recent activity (UTC)', 'sparksprint-audit' ) . '</h2>';
        echo '<p>' . esc_html( sprintf( __( 'Showing the most recent %1$d records. Retention is at most %2$d days or %3$d records while the plugin is active.', 'sparksprint-audit' ), self::PAGE_LIMIT, self::RETENTION_DAYS, self::MAX_RECORDS ) ) . '</p>';
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT occurred_utc, actor_id, event_type, target, result FROM %i ORDER BY id DESC LIMIT %d', self::table(), self::PAGE_LIMIT ) );
        if ( ! empty( $wpdb->last_error ) ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Audit records could not be retrieved. Check database availability.', 'sparksprint-audit' ) . '</p></div></div>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr>';
        foreach ( array( 'Time (UTC)', 'Actor ID', 'Event', 'Component', 'Manual result' ) as $label ) {
            echo '<th scope="col">' . esc_html( $label ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if ( empty( $rows ) ) {
            echo '<tr><td colspan="5">' . esc_html__( 'No records available.', 'sparksprint-audit' ) . '</td></tr>';
        }
        foreach ( (array) $rows as $row ) {
            echo '<tr>';
            foreach ( array( $row->occurred_utc, (string) $row->actor_id, $row->event_type, $row->target, $row->result ) as $value ) {
                echo '<td>' . esc_html( $value ) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
}
SparkSprint_Audit::boot();
