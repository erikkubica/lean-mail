<?php
/**
 * Uninstall: drops the log table and deletes all options.
 *
 * @package LeanMail
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'lean_mail_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table.
foreach ( array( 'lean_mail_settings', 'lean_mail_secrets', 'lean_mail_db_version' ) as $lean_mail_option ) {
	delete_option( $lean_mail_option );
}
wp_clear_scheduled_hook( 'lean_mail_purge' );
