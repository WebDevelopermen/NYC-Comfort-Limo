<?php
/**
 * Field lists for vehicles and pages. Admin forms, saving and reading all use these lists.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Fields: key => [ label, type, help, choices ]. */
function nccore_vehicle_fields(): array {
	return array(
		'booking_id' => array( 'Booking ID', 'text', 'Used in links such as /booking/?car=cadillac-escalade. Do not change it.' ),
		'class'      => array( 'Class', 'text', 'For example Sedan, SUV or Limousine' ),
		'people'     => array( 'Passengers, up to', 'number', 'Empty means: staff check every request for this vehicle' ),
		'bags'       => array( 'Bags, up to', 'number', 'Empty shows "On Request"' ),
		'hourly'     => array( 'Price per hour, $', 'price', 'Empty shows "On Request"' ),
		'min_hours'  => array( 'Minimum hours', 'number', 'Only if this vehicle differs from the normal minimum' ),
		'daily'      => array( 'Price per day, $', 'price', 'Base price of a full day, before fees and discount' ),
		'day_total'  => array( 'Fixed full-day package price, $', 'price', 'Final price with fees and discount. Usually empty: then it is calculated from the day price, the fees and the discount under Fees and Minimums.' ),
		'per_mile'   => array( 'Price per mile, $', 'price', 'Final price with everything included. For trips from any address to any address. Empty: your team sends a quote.' ),
		'min_fare'   => array( 'Lowest fare per trip, $', 'price', 'Final price. Used when the miles come to less than this.' ),
		'jfk_lga'    => array( 'JFK and LaGuardia, $', 'price', 'One way' ),
		'ewr'        => array( 'Newark, $', 'price', 'One way' ),
		'teb'        => array( 'Teterboro, $', 'price', 'One way' ),
		'character'  => array( 'Character', 'text', 'A few words, for example "Understated and quiet"' ),
		'best'       => array( 'Best for', 'text', 'For example "Airport runs, daily business travel"' ),
		'amenities'  => array( 'Amenities, one per line', 'textarea', 'Only what the client has confirmed' ),
		'photo_note' => array( 'Note under the photo', 'text', 'For example "Photo shows a similar stretch limousine."' ),
		'gallery'    => array( 'More photos', 'ids', '' ),
		'confirm'    => array( 'To be confirmed', 'textarea', 'A private note for staff. Never shown to visitors.' ),
	);
}

function nccore_page_types(): array {
	return array(
		''        => 'Normal page',
		'service' => 'Service',
		'area'    => 'Area',
		'airport' => 'Airport',
		'rates'   => 'Rates',
		'policy'  => 'Policy',
	);
}

function nccore_page_fields(): array {
	return array(
		'type'      => array( 'Page type', 'select', 'Services, areas and airports appear automatically in lists across the site.', nccore_page_types() ),
		'h1'        => array( 'Large heading', 'text', 'Empty uses the page title. The title itself is the short name in menus and lists.' ),
		'short'     => array( 'One-line description', 'text', 'Shown where other pages link to this one' ),
		'vehicle'   => array( 'Car at the top of the page', 'vehicle', 'The photo comes from Vehicles' ),
		'place'     => array( 'Place on the map', 'place', 'The map at the top opens here' ),
		'point'     => array( 'Distances measured from', 'text', 'Areas only, for example "Garden City"' ),
		'near'      => array( 'Towns in this area', 'text', 'Areas only' ),
		'full'      => array( 'Full airport name', 'text', 'Airports only' ),
		'town'      => array( 'Airport location', 'text', 'Airports only' ),
		'miles_jfk' => array( 'Miles to JFK', 'number', 'Areas only. Approximate road miles' ),
		'miles_lga' => array( 'Miles to LaGuardia', 'number', '' ),
		'miles_ewr' => array( 'Miles to Newark', 'number', '' ),
		'miles_teb' => array( 'Miles to Teterboro', 'number', '' ),
	);
}

function nccore_seo_fields(): array {
	return array(
		'seo_title' => array( 'Search title', 'text', 'About 60 characters. Empty uses the page title.' ),
		'seo_desc'  => array( 'Search description', 'textarea', 'About 155 characters' ),
		'seo_image' => array( 'Sharing image', 'ids', '' ),
		'noindex'   => array( 'Hide from search engines', 'checkbox', '' ),
	);
}

/** Reads a field of a vehicle or page. */
function nccore_field( int $post_id, string $key ): string {
	$value = get_post_meta( $post_id, "_nccore_$key", true );
	return is_scalar( $value ) ? (string) $value : '';
}

/** Choices for a field, including the ones that depend on other data. */
function nccore_field_choices( array $field ): array {
	if ( 'vehicle' === $field[1] ) {
		return array( '' => 'No car' ) + wp_list_pluck( nccore_vehicles( true ), 'name', 'id' );
	}
	if ( 'place' === $field[1] ) {
		return array( '' => 'Not on the map' ) + nccore_map_places();
	}
	return $field[3] ?? array();
}

/** Prints form rows for a field list. */
function nccore_render_fields( array $fields, int $post_id ): void {
	echo '<div class="nccore-fields">';
	foreach ( $fields as $key => $field ) {
		nccore_render_field( "nccore[$key]", "nccore-$key", $field, nccore_field( $post_id, $key ) );
	}
	echo '</div>';
}

function nccore_render_field( string $name, string $id, array $field, string $value ): void {
	list( $label, $type, $help ) = $field;
	$choices = nccore_field_choices( $field );
	printf( '<div class="nccore-field nccore-field--%s"><label for="%s">%s</label>', esc_attr( $type ), esc_attr( $id ), esc_html( $label ) );
	if ( $choices ) {
		printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $choices as $option => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( $value, (string) $option, false ), esc_html( $text ) );
		}
		echo '</select>';
	} elseif ( 'textarea' === $type ) {
		printf( '<textarea id="%s" name="%s" rows="3">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
	} elseif ( 'checkbox' === $type ) {
		printf( '<input type="checkbox" id="%s" name="%s" value="1"%s>', esc_attr( $id ), esc_attr( $name ), checked( $value, '1', false ) );
	} elseif ( 'ids' === $type ) {
		printf( '<div class="nccore-media" data-multiple="%s"><input type="hidden" id="%s" name="%s" value="%s"><div class="nccore-thumbs">', 'nccore-gallery' === $id ? '1' : '', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		foreach ( array_filter( explode( ',', $value ) ) as $image ) {
			echo wp_get_attachment_image( (int) $image, 'thumbnail' );
		}
		echo '</div><button type="button" class="button nccore-pick">Choose</button> <button type="button" class="button-link nccore-clear">Remove</button></div>';
	} elseif ( 'password' === $type ) {
		printf( '<input type="password" id="%s" name="%s" value="" autocomplete="off" placeholder="%s">', esc_attr( $id ), esc_attr( $name ), $value ? 'Saved. Type to replace' : '' );
	} else {
		$input = array( 'number' => 'number', 'email' => 'email', 'url' => 'url' )[ $type ] ?? 'text';
		$extra = array( 'number' => ' min="0" step="1"', 'price' => ' inputmode="decimal"' )[ $type ] ?? '';
		printf( '<input type="%s" id="%s" name="%s" value="%s"%s>', esc_attr( $input ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), $extra ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed strings above.
	}
	if ( $help ) {
		printf( '<p class="description">%s</p>', esc_html( $help ) );
	}
	echo '</div>';
}

/** Saves a field list. The caller checks the nonce and permission. */
function nccore_save_fields( int $post_id, array $fields ): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked by the caller, values cleaned below.
	$input = isset( $_POST['nccore'] ) && is_array( $_POST['nccore'] ) ? wp_unslash( $_POST['nccore'] ) : array();
	foreach ( $fields as $key => $field ) {
		$raw     = $input[ $key ] ?? '';
		$choices = nccore_field_choices( $field );
		$value   = nccore_sanitize_field( $choices ? 'select' : $field[1], is_scalar( $raw ) ? (string) $raw : '', $choices );
		nccore_set_field( $post_id, $key, $value );
	}
}

function nccore_set_field( int $post_id, string $key, string $value ): void {
	if ( '' === $value ) {
		delete_post_meta( $post_id, "_nccore_$key" );
	} else {
		update_post_meta( $post_id, "_nccore_$key", wp_slash( $value ) );
	}
}
