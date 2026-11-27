<?php
// Irreversible removal is invoked only by WordPress's explicit plugin-delete lifecycle.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
wp_clear_scheduled_hook( 'spark_audit_daily_retention' );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'spark_audit_events' ) );
delete_option( 'spark_audit_schema_version' );
