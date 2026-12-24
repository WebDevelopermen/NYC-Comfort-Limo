<?php
/**
 * Deleting the plugin removes its settings and role. Vehicles, questions and booking requests stay in the
 * database, because they are business records. Define NCCORE_DELETE_EVERYTHING in wp-config.php to remove them too.
 *
 * @package NycComfortCore
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'nccore_version', 'nccore_site_done', 'nccore_smtp' ) as $nccore_option ) {
	delete_option( $nccore_option );
}
remove_role( 'nccore_booking_manager' );

if ( defined( 'NCCORE_DELETE_EVERYTHING' ) && NCCORE_DELETE_EVERYTHING ) {
	foreach ( array( 'nccore_business', 'nccore_booking', 'nccore_fees', 'nccore_emails', 'nccore_redirects', 'nccore_menus' ) as $nccore_option ) {
		delete_option( $nccore_option );
	}
	global $wpdb;
	$nccore_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('nccore_vehicle','nccore_faq','nccore_request','nccore_mail')" ); // phpcs:ignore WordPress.DB
	foreach ( $nccore_ids as $nccore_id ) {
		wp_delete_post( (int) $nccore_id, true );
	}
}
