<?php
/**
 * Reads vehicles, pages and questions for the blocks.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Vehicles in their admin order, keyed by booking ID.
 *
 * @param bool $hidden Include drafts (admin lists only).
 */
function nccore_vehicles( bool $hidden = false ): array {
	static $cache = array();
	if ( isset( $cache[ (int) $hidden ] ) ) {
		return $cache[ (int) $hidden ];
	}
	$list  = array();
	$posts = get_posts(
		array(
			'post_type'   => 'nccore_vehicle',
			'numberposts' => 100,
			'orderby'     => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'post_status' => $hidden ? array( 'publish', 'draft', 'private' ) : 'publish',
		)
	);
	foreach ( $posts as $post ) {
		$id          = nccore_field( $post->ID, 'booking_id' ) ?: $post->post_name;
		$list[ $id ] = array(
			'id'   => $id,
			'post' => $post->ID,
			'name' => $post->post_title,
			'text' => $post->post_excerpt,
			'url'  => get_permalink( $post ),
		);
		foreach ( array_keys( nccore_vehicle_fields() ) as $key ) {
			if ( 'booking_id' !== $key && 'confirm' !== $key ) {
				$list[ $id ][ $key ] = nccore_field( $post->ID, $key );
			}
		}
	}
	if ( did_action( 'wp_loaded' ) ) {
		$cache[ (int) $hidden ] = $list;
	}
	return $list;
}

/** The airport without its code and without the word Airport, for lists that show the code beside it. */
function nccore_airport_name( int $page ): string {
	$full = nccore_field( $page, 'full' );
	return (string) preg_replace( '/\s+(International\s+)?Airport$/', '', '' !== $full ? $full : get_the_title( $page ) );
}

function nccore_price( string $value ): string {
	if ( '' === $value ) {
		return nccore_business( 'on_request' );
	}
	return '$' . number_format( (float) $value, floor( (float) $value ) === (float) $value ? 0 : 2 );
}

function nccore_capacity( array $vehicle ): string {
	if ( '' === $vehicle['people'] ) {
		return 'Group size confirmed by our team';
	}
	$text = sprintf( 'Up to %d %s', $vehicle['people'], 1 === (int) $vehicle['people'] ? 'passenger' : 'passengers' );
	if ( '' !== $vehicle['bags'] ) {
		$text .= sprintf( ', %d %s', $vehicle['bags'], 1 === (int) $vehicle['bags'] ? 'bag' : 'bags' );
	} else {
		$text .= ', luggage confirmed by our team';
	}
	return $text;
}

function nccore_vehicle_image( array $vehicle, string $size = 'large', array $attr = array() ): string {
	$image = (int) get_post_thumbnail_id( $vehicle['post'] );
	return $image ? wp_get_attachment_image( $image, $size, false, $attr + array( 'sizes' => '(max-width: 820px) 100vw, 60vw' ) ) : '';
}

/** Published pages of one type: service, area or airport. */
function nccore_pages( string $type ): array {
	static $cache = array();
	if ( ! isset( $cache[ $type ] ) ) {
		$cache[ $type ] = get_posts(
			array(
				'post_type'   => 'page',
				'numberposts' => 100,
				'orderby'     => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'meta_key'    => '_nccore_type', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $type, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}
	return $cache[ $type ];
}

/** Airport pages keyed by map place: jfk, lga, ewr, teb. */
function nccore_airports(): array {
	$list = array();
	foreach ( nccore_pages( 'airport' ) as $page ) {
		$list[ nccore_field( $page->ID, 'place' ) ] = $page;
	}
	return $list;
}

/** Price field used for an airport. */
function nccore_airport_price_key( string $place ): string {
	return in_array( $place, array( 'jfk', 'lga' ), true ) ? 'jfk_lga' : $place;
}

function nccore_faqs( string $topic ): array {
	if ( '' === $topic ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'   => 'nccore_faq',
			'numberposts' => 100,
			'orderby'     => array( 'menu_order' => 'ASC' ),
			'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'nccore_topic',
					'field'    => 'slug',
					'terms'    => $topic,
				),
			),
		)
	);
}

function nccore_page_url( string $slug ): string {
	$page = get_page_by_path( $slug );
	return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : home_url( "/$slug/" );
}

function nccore_booking_url( array $args = array() ): string {
	return add_query_arg( array_map( 'rawurlencode', array_filter( $args ) ), nccore_page_url( 'booking' ) );
}
