<?php
/**
 * Quote requests: the same address and field names as the current site, checked again on the server.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

const NCCORE_MAX_STOPS = 5;

const NCCORE_TRIPS = array(
	'one-way'    => 'One way',
	'round-trip' => 'Round trip',
	'hourly'     => 'By the hour',
	'full-day'   => 'Full day',
);

/** What the form offers. Full days stay readable in older requests, but nobody can choose one online. */
function nccore_form_trips(): array {
	return array_diff_key( NCCORE_TRIPS, array( 'full-day' => 1 ) );
}

/** Choices for the ride: field => [ label, choices ]. An empty list hides the question. */
function nccore_preferences(): array {
	$list = array();
	foreach ( array( 'pref_door' => 'Doors', 'pref_temp' => 'Temperature', 'pref_music' => 'Music' ) as $key => $label ) {
		$choices = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', nccore_setting( 'booking', $key ) ) ) ) );
		if ( $choices ) {
			$list[ $key ] = array( $label, $choices );
		}
	}
	return $list;
}

function nccore_services(): array {
	return array_values( array_map( static fn( $page ) => html_entity_decode( get_the_title( $page ) ), nccore_pages( 'service' ) ) );
}

function nccore_topics(): array {
	return array_merge( nccore_services(), array( 'Existing booking', 'Something else' ) );
}

function nccore_now(): DateTimeImmutable {
	return new DateTimeImmutable( 'now', new DateTimeZone( 'America/New_York' ) );
}

/**
 * A New York date and time, or null when it does not exist.
 * On the spring clock change 02:30 does not exist, and PHP would silently move it.
 */
function nccore_ny_time( string $date, string $time ): ?DateTimeImmutable {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
		return null;
	}
	$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', "$date $time", new DateTimeZone( 'America/New_York' ) );
	return $moment && $moment->format( 'Y-m-d H:i' ) === "$date $time" ? $moment : null;
}

/**
 * Checks a request. Returns clean values and errors by field name.
 *
 * @param string $type  booking or contact.
 * @param array  $input Raw fields.
 */
function nccore_check_request( string $type, array $input ): array {
	$line   = static fn( $key, $max = 200 ) => mb_substr( sanitize_text_field( is_scalar( $input[ $key ] ?? '' ) ? (string) ( $input[ $key ] ?? '' ) : '' ), 0, $max );
	$box    = static fn( $key ) => mb_substr( sanitize_textarea_field( is_scalar( $input[ $key ] ?? '' ) ? (string) ( $input[ $key ] ?? '' ) : '' ), 0, 3000 );
	$errors = array();
	$clean  = array(
		'name'  => $line( 'name' ),
		'phone' => $line( 'phone', 40 ),
		'email' => $line( 'email' ),
	);
	if ( mb_strlen( $clean['name'] ) < 2 ) {
		$errors['name'] = 'Enter your name.';
	}
	if ( strlen( preg_replace( '/\D/', '', $clean['phone'] ) ) < 7 ) {
		$errors['phone'] = 'Enter a phone number we can reach you on.';
	}
	if ( ! is_email( $clean['email'] ) ) {
		$errors['email'] = 'Enter an email address, for example name@example.com.';
	}
	if ( 'contact' === $type ) {
		$clean['topic']   = in_array( $line( 'topic' ), nccore_topics(), true ) ? $line( 'topic' ) : 'Something else';
		$clean['message'] = $box( 'message' );
		if ( mb_strlen( $clean['message'] ) < 5 ) {
			$errors['message'] = 'Write a short message.';
		}
		return array( $clean, $errors );
	}

	$vehicles = nccore_vehicles();
	// The current site sends vehicle names, older links send IDs. Both are accepted.
	$vehicle = $line( 'vehicle' );
	if ( ! isset( $vehicles[ $vehicle ] ) ) {
		$vehicle = (string) ( array_search( $vehicle, wp_list_pluck( $vehicles, 'name' ), true ) ?: '' );
	}
	$car  = $vehicles[ $vehicle ] ?? null;
	$trip = str_replace( array( 'round trip', 'one way', 'full day' ), array( 'round-trip', 'one-way', 'full-day' ), strtolower( $line( 'trip' ) ) );
	$clean += array(
		'service'     => in_array( $line( 'service' ), nccore_services(), true ) ? $line( 'service' ) : '',
		'vehicle'     => $vehicle,
		'trip'        => isset( NCCORE_TRIPS[ $trip ] ) ? $trip : 'one-way',
		'pickup'      => $line( 'pickup' ),
		'dropoff'     => $line( 'dropoff' ),
		'pickup_date' => $line( 'pickup_date', 10 ),
		'pickup_time' => $line( 'pickup_time', 5 ),
		'return_date' => '',
		'return_time' => '',
		'hours'       => '',
		'days'        => '',
		'outside'     => '',
		'stops'       => array(),
		'passengers'  => '',
		'bags'        => '',
		'flight'      => $line( 'flight', 60 ),
		'notes'       => $box( 'notes' ),
		'seats'       => array_values( array_intersect( array_keys( NCCORE_SEATS ), is_array( $input['seats'] ?? null ) ? $input['seats'] : array() ) ),
		'promo'       => '',
		'miles'       => '',
		'away'        => '',
	);
	foreach ( nccore_preferences() as $key => $choice ) {
		$clean[ $key ] = in_array( $line( $key ), $choice[1], true ) ? $line( $key ) : '';
	}
	if ( '' !== $line( 'promo', 40 ) ) {
		$promo = nccore_promo( $line( 'promo', 40 ) );
		if ( $promo ) {
			$clean['promo'] = $promo['code'];
		} else {
			$errors['promo'] = 'This code is not valid. Remove it or check the spelling.';
		}
	}

	if ( ! $car ) {
		$errors['vehicle'] = 'Choose a vehicle from the list.';
	}
	if ( mb_strlen( $clean['pickup'] ) < 3 ) {
		$errors['pickup'] = 'Enter where to collect you.';
	} elseif ( 'one-way' === $clean['trip'] && '' !== $clean['dropoff'] && 0 === strcasecmp( $clean['pickup'], $clean['dropoff'] ) ) {
		$errors['dropoff'] = 'Choose a destination that differs from the pick-up.';
	}
	if ( ! in_array( $clean['trip'], array( 'hourly', 'full-day' ), true ) && mb_strlen( $clean['dropoff'] ) < 3 ) {
		$errors['dropoff'] = 'Enter where you are going.';
	}
	foreach ( array_slice( is_array( $input['stops'] ?? null ) ? $input['stops'] : array(), 0, 20 ) as $stop ) {
		$stop = mb_substr( sanitize_text_field( is_scalar( $stop ) ? (string) $stop : '' ), 0, 200 );
		if ( '' !== $stop ) {
			$clean['stops'][] = $stop;
		}
	}
	if ( count( $clean['stops'] ) > NCCORE_MAX_STOPS ) {
		$errors['stops'] = sprintf( 'Enter up to %d stops here, and the others in the notes.', NCCORE_MAX_STOPS );
		$clean['stops']  = array_slice( $clean['stops'], 0, NCCORE_MAX_STOPS );
	}

	$now    = nccore_now();
	$pickup = nccore_ny_time( $clean['pickup_date'], $clean['pickup_time'] );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $clean['pickup_date'] ) || ! nccore_ny_time( $clean['pickup_date'], '12:00' ) ) {
		$errors['pickup_date'] = 'Choose a pick-up date.';
	} elseif ( $clean['pickup_date'] < $now->format( 'Y-m-d' ) ) {
		$errors['pickup_date'] = 'That date has passed in New York.';
	} elseif ( $clean['pickup_date'] > $now->modify( '+' . max( 1, (int) nccore_setting( 'booking', 'max_days' ) ) . ' days' )->format( 'Y-m-d' ) ) {
		$errors['pickup_date'] = 'That date is too far ahead to quote online. Please call us.';
	} elseif ( ! preg_match( '/^\d{2}:\d{2}$/', $clean['pickup_time'] ) ) {
		$errors['pickup_time'] = 'Choose a pick-up time.';
	} elseif ( ! $pickup ) {
		$errors['pickup_time'] = 'That time does not exist in New York on this date, because the clocks change. Choose another time.';
	} elseif ( $pickup <= $now ) {
		$errors['pickup_time'] = sprintf( 'It is already %s in New York. Choose a later time.', $now->format( 'g:i A' ) );
	} elseif ( $pickup < $now->modify( '+' . (int) nccore_setting( 'booking', 'notice' ) . ' minutes' ) ) {
		$errors['pickup_time'] = 'That is very soon. Please call us so we can tell you what is available.';
	}

	if ( 'round-trip' === $clean['trip'] ) {
		$clean['return_date'] = $line( 'return_date', 10 );
		$clean['return_time'] = $line( 'return_time', 5 );
		$whole_day            = nccore_ny_time( $clean['return_date'], '12:00' );
		if ( ! $whole_day ) {
			$errors['return_date'] = 'Choose a return date.';
		} elseif ( $clean['return_date'] < $clean['pickup_date'] ) {
			$errors['return_date'] = 'The return is before the pick-up.';
		} elseif ( '' !== $clean['return_time'] ) { // The current site has no return time, so it stays optional.
			$return = nccore_ny_time( $clean['return_date'], $clean['return_time'] );
			if ( ! $return ) {
				$errors['return_time'] = 'Choose another return time.';
			} elseif ( $pickup && $return <= $pickup ) {
				$errors['return_time'] = 'The return is before the pick-up.';
			}
		}
	}
	if ( 'hourly' === $clean['trip'] ) {
		$hours = (int) $line( 'hours', 3 );
		$max   = max( 1, (int) nccore_setting( 'booking', 'max_hours' ) );
		if ( $hours < 1 || $hours > $max ) {
			$errors['hours'] = sprintf( 'Enter the number of hours, up to %d.', $max );
		} elseif ( $car && $hours < nccore_min_hours( $car ) ) {
			$errors['hours'] = sprintf( 'The %s is booked for at least %d hours.', $car['name'], nccore_min_hours( $car ) );
		}
		$clean['hours'] = (string) $hours;
	}
	if ( 'full-day' === $clean['trip'] ) {
		$days = '' === $line( 'days', 4 ) ? 1 : (int) $line( 'days', 4 );
		$max  = max( 1, (int) nccore_setting( 'booking', 'max_trip_days' ) );
		if ( $days < 1 || $days > $max ) {
			$errors['days'] = sprintf( 'Enter the number of days, up to %d.', $max );
		}
		$clean['days']    = (string) $days;
		$clean['outside'] = $line( 'outside', 3 ) ? '1' : '';
	}

	// "8 guests, 8 bags" is what the old form allowed in one box, so the first number is read.
	$people = $line( 'passengers', 60 );
	$people = preg_match( '/\d+/', $people, $found ) ? (int) $found[0] : 0;
	if ( $people < 1 || $people > 500 ) {
		$errors['passengers'] = 'Enter the number of passengers.';
	} elseif ( $car && '' !== $car['people'] && $people > (int) $car['people'] ) {
		$errors['vehicle'] = sprintf( 'The %s takes up to %d passengers. Choose a larger vehicle for %d.', $car['name'], $car['people'], $people );
	}
	$clean['passengers'] = (string) $people;
	$bags                = $line( 'bags', 4 );
	if ( '' !== $bags ) {
		$clean['bags'] = (string) min( 500, max( 0, (int) $bags ) );
		if ( $car && '' !== $car['bags'] && (int) $clean['bags'] > (int) $car['bags'] && ! isset( $errors['vehicle'] ) ) {
			$errors['vehicle'] = sprintf( 'The %s takes up to %d bags. Choose a larger vehicle for %d.', $car['name'], $car['bags'], (int) $clean['bags'] );
		}
	}
	$clean['away'] = nccore_trip_away( $clean['pickup'], $clean['dropoff'], $line( 'pickup_at', 80 ), $line( 'dropoff_at', 80 ) ) ? '1' : '';
	if ( ! $errors && in_array( $clean['trip'], array( 'one-way', 'round-trip' ), true ) ) {
		$clean['miles'] = (string) ( nccore_trip_miles( $clean['pickup'], $clean['dropoff'], $line( 'pickup_at', 80 ), $line( 'dropoff_at', 80 ) ) ?? '' );
	}
	return array( $clean, $errors );
}

/* ---------- Protection ---------- */

/** Counts requests per visitor per hour. The address is stored only as a one-way code. */
function nccore_rate_ok( string $what, int $limit ): bool {
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key   = 'nccore_rate_' . substr( wp_hash( $what . $ip . gmdate( 'YmdH' ) ), 0, 20 );
	$count = (int) get_transient( $key );
	if ( $count >= $limit ) {
		return false;
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	return true;
}

/** A signed time stamp in the form. It shows how long the visitor took, and survives page caching. */
function nccore_form_stamp(): string {
	$time = time();
	return $time . '.' . substr( wp_hash( "nccore-form-$time" ), 0, 16 );
}

function nccore_stamp_ok( string $stamp ): bool {
	list( $time, $code ) = array_pad( explode( '.', $stamp, 2 ), 2, '' );
	if ( ! ctype_digit( $time ) || ! hash_equals( substr( wp_hash( "nccore-form-$time" ), 0, 16 ), $code ) ) {
		return false;
	}
	$age = time() - (int) $time;
	return $age >= 2 && $age < 30 * DAY_IN_SECONDS;
}

function nccore_turnstile_on(): bool {
	return '' !== nccore_setting( 'booking', 'turnstile_site' ) && '' !== nccore_secret( 'NCCORE_TURNSTILE_SECRET', 'turnstile_secret' );
}

function nccore_turnstile_ok( string $token ): bool {
	if ( ! nccore_turnstile_on() ) {
		return true;
	}
	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout' => 6,
			'body'    => array(
				'secret'   => nccore_secret( 'NCCORE_TURNSTILE_SECRET', 'turnstile_secret' ),
				'response' => $token,
			),
		)
	);
	$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	return ! empty( $body['success'] );
}

/* ---------- The address the form posts to ---------- */

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'nyc/v1',
			'/request',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true', // Public form. Protected by the checks in the callback.
				'callback'            => 'nccore_receive_request',
			)
		);
	}
);

function nccore_receive_request( WP_REST_Request $request ) {
	$params = $request->get_params();
	$fail   = static fn( string $message, int $status, array $errors = array() ) => new WP_REST_Response(
		array(
			'ok'      => false,
			'message' => $message,
			'errors'  => (object) $errors,
		),
		$status
	);
	if ( strlen( $request->get_body() ) > 30000 ) {
		return $fail( 'That request is too large.', 413 );
	}
	// Browsers send Origin with every POST. A different site is refused.
	$origin = (string) $request->get_header( 'origin' );
	if ( $origin && 'null' !== $origin && wp_parse_url( $origin, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		return $fail( 'This form only works on our own website.', 403 );
	}
	// A private test needs an administrator with a valid REST nonce. Everybody else meets the lock.
	$test = ! empty( $params['test'] ) && current_user_can( 'manage_options' );
	if ( ! $test && ! nccore_taking_requests() ) {
		return $fail( 'Online requests are closed at the moment. Please call us.', 503 );
	}
	$type  = 'contact' === ( $params['type'] ?? '' ) ? 'contact' : 'booking';
	$input = isset( $params['fields'] ) && is_array( $params['fields'] ) ? $params['fields'] : array();
	$trap  = $params['website'] ?? '';
	$stamp = is_string( $params['stamp'] ?? null ) ? $params['stamp'] : '';
	if ( '' !== $trap || ! nccore_stamp_ok( $stamp ) ) {
		return $fail( 'We could not accept this form. Reload the page and try again, or call us.', 400 );
	}

	list( $clean, $errors ) = nccore_check_request( $type, $input );
	if ( $test && ! in_array( strtolower( $clean['email'] ), nccore_test_addresses(), true ) ) {
		$errors['email'] = 'A private test writes only to ' . implode( ' or ', nccore_test_addresses() ) . '.';
	}
	if ( $errors ) {
		return $fail( 'Please check the marked fields.', 422, $errors );
	}
	// The browser repeats its key when it sends the same form again after a lost connection.
	$key  = is_string( $params['key'] ?? null ) && preg_match( '/^[a-f0-9-]{16,64}$/', $params['key'] ) ? $params['key'] : '';
	$same = $key ? get_posts( array( 'post_type' => 'nccore_request', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1, 'meta_key' => '_nccore_key', 'meta_value' => $key ) ) : array(); // phpcs:ignore WordPress.Arrays, WordPress.DB.SlowDBQuery
	if ( $same ) {
		return nccore_pay_answer( (int) $same[0] ) ?? nccore_received( (int) $same[0], $type, '' );
	}
	// The customer pays exactly the price on the screen, or is told about the new one first.
	$price = 'booking' === $type ? nccore_payable( $clean, $test ) : null;
	if ( null !== $price && abs( (float) ( is_scalar( $params['price'] ?? null ) ? $params['price'] : 0 ) - $price ) > 0.004 ) {
		return $fail( sprintf( 'The price of this trip is %s. Please check it and press the button again.', nccore_money( $price ) ), 409, array( 'price' => (string) $price ) );
	}
	if ( ! $test && ! nccore_rate_ok( 'request', max( 1, (int) nccore_setting( 'booking', 'limit' ) ) ) ) {
		return $fail( 'You have sent several requests in the last hour. Please call us so we can help directly.', 429 );
	}
	if ( ! nccore_turnstile_ok( is_string( $params['turnstile'] ?? null ) ? $params['turnstile'] : '' ) ) {
		return $fail( 'The spam check did not pass. Please try again.', 400 );
	}

	$saved = nccore_save_request( $type, $clean, $test );
	if ( is_wp_error( $saved ) ) {
		return $fail( 'We could not save your request. Nothing was sent. Please call us.', 500 );
	}
	if ( $key ) {
		update_post_meta( $saved, '_nccore_key', $key );
	}
	// With a payment, the emails go out after Stripe has confirmed it.
	if ( null !== $price && nccore_pay_start( $saved, $price, $test ) ) {
		return nccore_pay_answer( $saved );
	}
	return nccore_received( $saved, $type, nccore_mail_request( $saved ), null !== $price );
}

/** The answer after a real save. It mentions an email only when one was handed to the mail server. */
function nccore_received( int $saved, string $type, string $mail, bool $no_card = false ): WP_REST_Response {
	$message = 'contact' === $type ? 'We have your message and will reply as soon as we can.' : nccore_setting( 'booking', 'success' );
	if ( $no_card ) {
		$message = 'We have your request, but the card page could not be opened. Nothing was charged. We will contact you about the payment.';
	}
	if ( 'sent' === $mail ) {
		$message .= ' We have sent a copy to your email address.';
	} elseif ( in_array( $mail, array( 'failed', 'retry' ), true ) ) {
		$message .= ' The copy to your email address could not be sent yet, so please write down the reference.';
	}
	return new WP_REST_Response(
		array(
			'ok'        => true,
			'reference' => get_the_title( $saved ),
			'message'   => $message,
		),
		201
	);
}

/**
 * Saves a request and returns its ID only after it can be read back.
 *
 * @return int|WP_Error
 */
function nccore_save_request( string $type, array $clean, bool $test = false ) {
	do {
		$reference = ( $test ? 'TEST-' : 'NC-' ) . nccore_now()->format( 'ymd' ) . '-' . strtoupper( substr( strtr( wp_generate_password( 12, false ), array( '0' => '', 'O' => '', 'o' => '', '1' => '', 'l' => '', 'I' => '', 'i' => '' ) ) . 'XXXX', 0, 4 ) );
	} while ( get_posts( array( 'post_type' => 'nccore_request', 'title' => $reference, 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1 ) ) ); // phpcs:ignore WordPress.Arrays
	$id = wp_insert_post(
		array(
			'post_type'   => 'nccore_request',
			'post_status' => 'nc-new',
			'post_title'  => $reference,
			'post_author' => 0,
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_post_meta( $id, '_nccore_kind', $type );
	if ( $test ) {
		update_post_meta( $id, '_nccore_test', '1' );
	}
	update_post_meta( $id, '_nccore_request', wp_slash( wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) ) );
	update_post_meta( $id, '_nccore_email', wp_slash( strtolower( $clean['email'] ) ) );
	update_post_meta( $id, '_nccore_when', ( $clean['pickup_date'] ?? '' ) . ' ' . ( $clean['pickup_time'] ?? '' ) );
	$estimate = 'booking' === $type ? nccore_estimate( $clean, nccore_vehicles()[ $clean['vehicle'] ] ?? null ) : null;
	if ( $estimate && '1' === nccore_setting( 'fees', 'show_total' ) ) {
		update_post_meta( $id, '_nccore_estimate', wp_slash( wp_json_encode( $estimate ) ) );
	}
	update_post_meta( $id, '_nccore_last_status', 'nc-new' );
	nccore_add_history( $id, $test ? 'Private test by an administrator, with the status New' : 'Received from the website with the status New' );
	if ( nccore_request_data( $id ) !== $clean ) {
		wp_delete_post( $id, true );
		return new WP_Error( 'nccore_save', 'The request could not be read back.' );
	}
	return $id;
}

function nccore_request_data( int $id ): array {
	$data = json_decode( (string) get_post_meta( $id, '_nccore_request', true ), true );
	return is_array( $data ) ? $data : array();
}

/** The estimate the customer saw. It stays as it was, even when prices change later. */
function nccore_request_estimate( int $id ): ?array {
	$data = json_decode( (string) get_post_meta( $id, '_nccore_estimate', true ), true );
	return is_array( $data ) && isset( $data['total'], $data['lines'] ) ? $data : null;
}

/** One line of history: when, who, what. */
function nccore_add_history( int $id, string $what, string $note = '' ): void {
	$user = wp_get_current_user();
	$line = array(
		'time' => nccore_now()->format( 'M j, Y, g:i A' ),
		'who'  => is_admin() && $user->exists() ? $user->display_name : 'Website',
		'what' => $what,
		'note' => $note,
	);
	add_post_meta( $id, '_nccore_history', wp_slash( wp_json_encode( $line, JSON_UNESCAPED_UNICODE ) ) );
}

/** Label and value pairs for emails and the admin screen. */
function nccore_request_lines( int $id ): array {
	$d    = nccore_request_data( $id );
	$car  = nccore_vehicles( true )[ $d['vehicle'] ?? '' ]['name'] ?? ( $d['vehicle'] ?? '' );
	$date = static function ( string $day, string $time ): string {
		$moment = nccore_ny_time( $day, $time ?: '12:00' );
		return $moment ? $moment->format( $time ? 'l, F j, Y \a\t g:i A' : 'l, F j, Y' ) . ( $time ? ' New York time' : '' ) : '';
	};
	$rows = array(
		'Name'          => $d['name'] ?? '',
		'Phone'         => $d['phone'] ?? '',
		'Email'         => $d['email'] ?? '',
		'Topic'         => $d['topic'] ?? '',
		'Message'       => $d['message'] ?? '',
		'Service'       => $d['service'] ?? '',
		'Type of ride'  => NCCORE_TRIPS[ $d['trip'] ?? '' ] ?? '',
		'Hours'         => $d['hours'] ?? '',
		'Days'          => ( $d['days'] ?? '' ) ? sprintf( '%d, up to %d hours a day', $d['days'], nccore_fees()['day_hours'] ) : '',
		'Area'          => ( $d['days'] ?? '' ) ? ( nccore_outside_city( $d ) ? 'Also outside New York City' : 'New York City' ) : '',
		'Pick-up'       => $d['pickup'] ?? '',
		'Extra stops'   => implode( "\n", (array) ( $d['stops'] ?? array() ) ),
		'Destination'   => $d['dropoff'] ?? '',
		'Pick-up time'  => isset( $d['pickup_date'] ) ? $date( $d['pickup_date'], $d['pickup_time'] ) : '',
		'Return'        => isset( $d['return_date'] ) ? $date( $d['return_date'], $d['return_time'] ) : '',
		'Vehicle'       => $car,
		'Passengers'    => $d['passengers'] ?? '',
		'Bags'          => $d['bags'] ?? '',
		'Flight'        => $d['flight'] ?? '',
		'Distance'      => ( $d['miles'] ?? '' ) ? 'About ' . $d['miles'] . ' miles' : '',
		'Child seats'   => implode( "\n", array_intersect_key( NCCORE_SEATS, array_flip( (array) ( $d['seats'] ?? array() ) ) ) ),
		'Doors'         => $d['pref_door'] ?? '',
		'Temperature'   => $d['pref_temp'] ?? '',
		'Music'         => $d['pref_music'] ?? '',
		'Promo code'    => $d['promo'] ?? '',
		'Payment'       => nccore_pay_text( $id ),
		'Notes'         => $d['notes'] ?? '',
	);
	return array_filter( $rows, static fn( $v ) => '' !== $v );
}
