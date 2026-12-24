<?php
/**
 * Content types, statuses and the booking manager role.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'nccore_register_types' );

function nccore_register_types(): void {
	register_post_type(
		'nccore_vehicle',
		array(
			'labels'        => nccore_labels( 'Vehicle', 'Vehicles' ),
			'public'        => true,
			'has_archive'   => false, // /fleet/ is a normal page.
			'rewrite'       => array(
				'slug'       => 'fleet',
				'with_front' => false,
			),
			'menu_icon'     => 'dashicons-car',
			'menu_position' => 21,
			'supports'      => array( 'title', 'thumbnail', 'excerpt', 'page-attributes', 'revisions' ),
			'show_in_rest'  => true,
		)
	);
	register_post_type(
		'nccore_faq',
		array(
			'labels'              => nccore_labels( 'Question', 'FAQ' ),
			'public'              => false,
			'show_ui'             => true,
			'exclude_from_search' => true,
			'menu_icon'           => 'dashicons-editor-help',
			'menu_position'       => 22,
			'supports'            => array( 'title', 'editor', 'page-attributes' ),
			'show_in_rest'        => false,
		)
	);
	register_taxonomy(
		'nccore_topic',
		'nccore_faq',
		array(
			'labels'            => array(
				'name'          => 'Shown on',
				'singular_name' => 'Place',
				'add_new_item'  => 'Add a place',
				'search_items'  => 'Search',
				'all_items'     => 'All',
				'edit_item'     => 'Edit',
				'menu_name'     => 'Topics and pages',
			),
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
		)
	);
	register_post_type(
		'nccore_request',
		array(
			'labels'              => array(
				'name'          => 'Requests',
				'singular_name' => 'Request',
				'edit_item'     => 'Request',
				'search_items'  => 'Search requests',
				'not_found'     => 'No requests yet. New ones from the website appear here.',
				'all_items'     => 'All requests',
			),
			'public'              => false,
			'show_ui'             => true,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'can_export'          => false,
			'menu_icon'           => 'dashicons-clipboard',
			'menu_position'       => 20,
			'supports'            => false,
			'show_in_rest'        => false,
			'capability_type'     => array( 'nccore_request', 'nccore_requests' ),
			'map_meta_cap'        => true,
			'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
		)
	);
	register_post_type( // One post per email: the delivery log.
		'nccore_mail',
		array(
			'public'       => false,
			'show_ui'      => false,
			'can_export'   => false,
			'supports'     => false,
			'show_in_rest' => false,
		)
	);
	foreach ( nccore_statuses() as $status => $label ) {
		$count = $label . ' <span class="count">(%s)</span>';
		register_post_status(
			$status,
			array(
				'label'                     => $label,
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( $count, $count, 'nyc-comfort-core' ), // phpcs:ignore WordPress.WP.I18n
			)
		);
	}
	add_post_type_support( 'page', 'excerpt' );
}

function nccore_labels( string $one, string $many ): array {
	return array(
		'name'                  => $many,
		'singular_name'         => $one,
		'add_new'               => "Add $one",
		'add_new_item'          => "Add $one",
		'edit_item'             => "Edit $one",
		'new_item'              => "New $one",
		'view_item'             => "View $one",
		'search_items'          => "Search $many",
		'not_found'             => 'Nothing found',
		'all_items'             => "All $many",
		'featured_image'        => 'Main photo',
		'set_featured_image'    => 'Choose the main photo',
		'remove_featured_image' => 'Remove the main photo',
		'use_featured_image'    => 'Use as main photo',
	);
}

/** Statuses of one kind of request, or all of them. */
function nccore_statuses( string $kind = '' ): array {
	$booking = array(
		'nc-new'       => 'New',
		'nc-pending'   => 'Pending',
		'nc-approved'  => 'Approved',
		'nc-confirmed' => 'Confirmed',
		'nc-rejected'  => 'Rejected',
		'nc-cancelled' => 'Cancelled',
		'nc-completed' => 'Completed',
	);
	$contact = array(
		'nc-new'      => 'New',
		'nc-progress' => 'In Progress',
		'nc-resolved' => 'Resolved',
		'nc-closed'   => 'Closed',
		'nc-reopened' => 'Reopened',
	);
	return 'booking' === $kind ? $booking : ( 'contact' === $kind ? $contact : $booking + $contact );
}

/** What each status promises. Shown to staff beside the list. */
function nccore_status_help( string $kind ): array {
	return 'contact' === $kind ? array(
		'New'         => 'Nobody has looked at it yet.',
		'In Progress' => 'Someone is working on the answer.',
		'Resolved'    => 'The question is answered.',
		'Closed'      => 'Nothing more to do.',
		'Reopened'    => 'The customer came back with the same matter.',
	) : array(
		'New'       => 'Saved from the website. Nobody has looked at it yet.',
		'Pending'   => 'We are checking the car and the price.',
		'Approved'  => 'We can do this trip at the price below. The customer has not accepted yet, so it is not booked.',
		'Confirmed' => 'The customer accepted and the ride is booked.',
		'Rejected'  => 'We cannot do this trip.',
		'Cancelled' => 'The trip was called off.',
		'Completed' => 'The ride has taken place.',
	);
}

function nccore_request_caps(): array {
	$caps = array( 'edit_nccore_request', 'read_nccore_request', 'delete_nccore_request', 'publish_nccore_requests', 'read_private_nccore_requests' );
	foreach ( array( 'edit', 'delete' ) as $verb ) {
		foreach ( array( '', 'others_', 'published_', 'private_' ) as $which ) {
			$caps[] = "{$verb}_{$which}nccore_requests";
		}
	}
	return $caps;
}

function nccore_add_roles(): void {
	add_role( 'nccore_booking_manager', 'Booking manager', array( 'read' => true ) );
	foreach ( array( 'administrator', 'nccore_booking_manager' ) as $name ) {
		$role = get_role( $name );
		if ( ! $role ) {
			continue;
		}
		foreach ( nccore_request_caps() as $cap ) {
			$role->add_cap( $cap );
		}
	}
}

// Vehicles are a simple form, not a page layout.
add_filter( 'use_block_editor_for_post_type', static fn( $use, $type ) => 'nccore_vehicle' === $type ? false : $use, 10, 2 );
