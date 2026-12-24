<?php
/**
 * Plugin Name:       NYC Comfort Core
 * Description:       Business data for NYC Comfort Limo: vehicles, prices, questions, booking requests, map, redirects and search details. Keeps working if the theme changes.
 * Version:           1.3.1
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * License:           GPL-2.0-or-later
 * Text Domain:       nyc-comfort-core
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

define( 'NCCORE_VERSION', '1.3.1' );
define( 'NCCORE_FILE', __FILE__ );
define( 'NCCORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'NCCORE_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'settings', 'fields', 'types', 'data', 'pricing', 'map', 'blocks', 'booking', 'payments', 'requests', 'emails', 'mail', 'seo', 'redirects', 'importer' ) as $nccore_part ) {
	require_once NCCORE_DIR . "includes/$nccore_part.php";
}
if ( is_admin() ) {
	require_once NCCORE_DIR . 'includes/admin.php';
	require_once NCCORE_DIR . 'includes/admin-emails.php';
}

register_activation_hook( __FILE__, 'nccore_activate' );
register_deactivation_hook( __FILE__, 'nccore_deactivate' );

/** Registers content types, roles and addresses. Content is imported from the admin screen, never silently. */
function nccore_activate(): void {
	nccore_register_types();
	nccore_add_roles();
	update_option( 'nccore_version', NCCORE_VERSION );
	flush_rewrite_rules();
	if ( ! wp_next_scheduled( 'nccore_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nccore_daily' );
	}
}

function nccore_deactivate(): void {
	wp_clear_scheduled_hook( 'nccore_daily' );
	flush_rewrite_rules();
}

// A plugin update does not run the activation hook, so roles and addresses are refreshed here.
add_action(
	'admin_init',
	static function (): void {
		if ( get_option( 'nccore_version' ) !== NCCORE_VERSION ) {
			nccore_upgrade();
			nccore_add_roles();
			flush_rewrite_rules();
			update_option( 'nccore_version', NCCORE_VERSION );
		}
	}
);

/** Brings settings and requests from version 1.0 up to date. Safe to run more than once. */
function nccore_upgrade(): void {
	global $wpdb;
	foreach ( array( 'nc-quoted' => 'nc-approved', 'nc-declined' => 'nc-rejected' ) as $old => $new ) {
		$wpdb->update( $wpdb->posts, array( 'post_status' => $new ), array( 'post_type' => 'nccore_request', 'post_status' => $old ) ); // phpcs:ignore WordPress.DB, WordPress.Arrays
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_key' => '_nccore_last_status', 'meta_value' => $old ) ); // phpcs:ignore WordPress.DB, WordPress.Arrays
	}
	// Saved settings that still hold an old default move to the new one. Anything else is the owner's choice.
	$old = array(
		'business' => array(
			'name'     => 'NYC Comfort Limo',
			'excluded' => 'Sales tax, gratuity, tolls and parking are not included and are shown as separate lines in your written quote.',
		),
		'booking'  => array( 'copy' => '' ),
	);
	$from = (string) get_option( 'nccore_version', '1.0.0' );
	if ( version_compare( $from, NCCORE_VERSION, '<' ) ) {
		foreach ( array( 'business', 'booking', 'fees', 'smtp' ) as $group ) {
			$values = version_compare( $from, '1.1.0', '<' ) ? ( $old[ $group ] ?? array() ) : array();
			$saved  = get_option( "nccore_$group" );
			if ( is_array( $saved ) ) {
				// Settings that are new in this version are written with their default. WordPress would store them empty.
				foreach ( nccore_settings_fields( $group ) as $key => $field ) {
					if ( ! isset( $saved[ $key ] ) || ( $values[ $key ] ?? null ) === $saved[ $key ] ) {
						$saved[ $key ] = $field[2];
					}
				}
				update_option( "nccore_$group", $saved );
			}
		}
		if ( 'NYC Comfort Limo' === get_option( 'blogname' ) ) {
			update_option( 'blogname', nccore_business( 'name' ) );
		}
	}
	wp_cache_flush();
}
