<?php
/**
 * Card payment in advance, on Stripe's own page (Checkout). Card numbers never touch this website.
 *
 * A request is "paid" only after Stripe itself says so. The browser coming back proves nothing:
 * the server asks Stripe when the customer returns, and again later in case the customer closed the page.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** The key for this situation. A test key never serves real customers, a live key never serves a test. */
function nccore_stripe_key( bool $test ): string {
	$test = $test || 'production' !== wp_get_environment_type();
	$key  = trim( $test ? nccore_secret( 'NCCORE_STRIPE_TEST', 'stripe_test' ) : nccore_secret( 'NCCORE_STRIPE_LIVE', 'stripe_live' ) );
	return preg_match( $test ? '/^(sk|rk)_test_\w+$/' : '/^(sk|rk)_live_\w+$/', $key ) ? $key : '';
}

function nccore_pay_on( bool $test ): bool {
	return '1' === nccore_setting( 'booking', 'pay_on' ) && '' !== nccore_stripe_key( $test ) && nccore_one_price();
}

/**
 * The amount a customer can pay now. Null when payments are off or our team must check the price first:
 * no price, an address without a known distance, or extra stops on a one-way or round trip.
 */
function nccore_payable( array $d, bool $test ): ?float {
	$trip = $d['trip'] ?? '';
	if ( ! nccore_pay_on( $test ) || 'full-day' === $trip || ( 'hourly' !== $trip && ( empty( $d['miles'] ) || ! empty( $d['stops'] ) ) ) ) {
		return null;
	}
	$estimate = nccore_estimate( $d, nccore_vehicles()[ $d['vehicle'] ] ?? null );
	return $estimate && $estimate['total'] >= 1 ? $estimate['total'] : null;
}

/** One call to Stripe. Null when it fails; the reason goes to the history of the request. */
function nccore_stripe( int $id, string $method, string $path, array $body = array(), string $once = '' ): ?array {
	$response = wp_remote_request(
		'https://api.stripe.com/v1/' . $path,
		array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array_filter(
				array(
					'Authorization'   => 'Bearer ' . nccore_stripe_key( '1' === get_post_meta( $id, '_nccore_test', true ) ),
					'Idempotency-Key' => $once,
				)
			),
			'body'    => $body ?: null,
		)
	);
	$data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( is_array( $data ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		return $data;
	}
	if ( 'POST' === $method ) {
		nccore_add_history( $id, 'Stripe could not open the card page', is_wp_error( $response ) ? $response->get_error_message() : sanitize_text_field( (string) ( $data['error']['code'] ?? $data['error']['type'] ?? 'No clear answer' ) ) );
	}
	return null;
}

/** The private address of one payment. It works for both ways back from Stripe: paid or not. */
function nccore_pay_url( int $id ): string {
	return add_query_arg(
		array(
			'nc_pay' => get_the_title( $id ),
			'code'   => substr( wp_hash( "nccore-pay-$id" ), 0, 20 ),
		),
		nccore_page_url( 'booking' )
	);
}

/** Opens a card page for a saved request. */
function nccore_pay_start( int $id, float $price, bool $test ): bool {
	$cents = (int) round( $price * 100 );
	$d     = nccore_request_data( $id );
	$body  = array(
		'mode'                 => 'payment',
		'payment_method_types' => array( 'card' ),
		'client_reference_id'  => get_the_title( $id ),
		'customer_email'       => $d['email'],
		'success_url'          => nccore_pay_url( $id ),
		'cancel_url'           => nccore_pay_url( $id ),
		'expires_at'           => time() + HOUR_IN_SECONDS,
		'line_items'           => array(
			array(
				'quantity'   => 1,
				'price_data' => array(
					'currency'     => 'usd',
					'unit_amount'  => $cents,
					'product_data' => array( 'name' => sprintf( 'Chauffeur ride %s, %s', get_the_title( $id ), nccore_vehicles()[ $d['vehicle'] ]['name'] ?? '' ) ),
				),
			),
		),
		'payment_intent_data'  => array( 'description' => 'Ride ' . get_the_title( $id ) ),
	);
	$session = nccore_stripe( $id, 'POST', 'checkout/sessions', $body, 'nccore-' . md5( home_url() . get_the_title( $id ) ) );
	if ( empty( $session['id'] ) || ! str_starts_with( (string) ( $session['url'] ?? '' ), 'https://' ) ) {
		return false;
	}
	update_post_meta( $id, '_nccore_pay_session', sanitize_text_field( $session['id'] ) );
	update_post_meta( $id, '_nccore_pay_link', esc_url_raw( $session['url'] ) );
	update_post_meta( $id, '_nccore_pay_cents', $cents );
	update_post_meta( $id, '_nccore_pay', 'open' );
	nccore_add_history( $id, sprintf( 'Card page opened for %s%s', nccore_money( $price ), $test ? ' (test)' : '' ) );
	// The customer may pay and close the page. Ask Stripe again after ten minutes and after the page has expired.
	wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'nccore_pay_check', array( $id, 1 ) );
	wp_schedule_single_event( time() + 65 * MINUTE_IN_SECONDS, 'nccore_pay_check', array( $id, 2 ) );
	return true;
}

/** The answer to the form when a request has an open or finished payment. */
function nccore_pay_answer( int $id ): ?WP_REST_Response {
	if ( '' === (string) get_post_meta( $id, '_nccore_pay', true ) ) {
		return null;
	}
	$open = 'open' === nccore_pay_refresh( $id );
	return new WP_REST_Response(
		array(
			'ok'        => true,
			'reference' => get_the_title( $id ),
			'pay'       => $open ? (string) get_post_meta( $id, '_nccore_pay_link', true ) : nccore_pay_url( $id ),
		),
		201
	);
}

/** Asks Stripe about an open payment. Returns open, paid or expired. */
function nccore_pay_refresh( int $id ): string {
	global $wpdb;
	$state = (string) get_post_meta( $id, '_nccore_pay', true );
	if ( 'open' !== $state ) {
		return $state;
	}
	$session = nccore_stripe( $id, 'GET', 'checkout/sessions/' . rawurlencode( (string) get_post_meta( $id, '_nccore_pay_session', true ) ) );
	$cents   = (int) get_post_meta( $id, '_nccore_pay_cents', true );
	if ( ! $session || ( $session['client_reference_id'] ?? '' ) !== get_the_title( $id ) ) {
		return $state;
	}
	$paid = 'paid' === ( $session['payment_status'] ?? '' ) && 'usd' === ( $session['currency'] ?? '' ) && (int) ( $session['amount_total'] ?? 0 ) === $cents;
	$next = $paid ? 'paid' : ( 'expired' === ( $session['status'] ?? '' ) ? 'expired' : 'open' );
	if ( 'open' === $next ) {
		return $next;
	}
	// Two checks can run at the same moment. The database lets only one of them change the state, so emails go out once.
	$won = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $next ), array( 'post_id' => $id, 'meta_key' => '_nccore_pay', 'meta_value' => 'open' ) ); // phpcs:ignore WordPress.DB
	wp_cache_delete( $id, 'post_meta' );
	if ( $won && $paid ) {
		update_post_meta( $id, '_nccore_pay_intent', sanitize_text_field( (string) ( $session['payment_intent'] ?? '' ) ) );
		if ( '' === (string) get_post_meta( $id, '_nccore_price', true ) ) {
			update_post_meta( $id, '_nccore_price', (string) ( $cents / 100 ) );
		}
		nccore_add_history( $id, 'Stripe confirmed the payment of ' . nccore_money( $cents / 100 ) );
		nccore_mail_request( $id );
	} elseif ( $won ) {
		nccore_add_history( $id, 'The customer did not pay. The card page has expired and nothing was charged' );
	}
	return $next;
}
add_action( 'nccore_pay_check', 'nccore_pay_refresh' );

/** One line for the desk and the emails. Empty when a request has no payment. */
function nccore_pay_text( int $id ): string {
	$sum  = nccore_money( (int) get_post_meta( $id, '_nccore_pay_cents', true ) / 100 );
	$test = '1' === get_post_meta( $id, '_nccore_test', true ) || 'production' !== wp_get_environment_type() ? ' (test, no real money)' : '';
	return array(
		'open'    => "$sum not paid yet",
		'paid'    => "$sum paid by card$test",
		'expired' => 'Not paid, the card page expired',
	)[ (string) get_post_meta( $id, '_nccore_pay', true ) ] ?? '';
}

/** Hours before pick-up until which a cancellation is free. */
function nccore_cancel_hours( ?array $vehicle ): int {
	return (int) nccore_setting( 'fees', $vehicle && preg_match( '/limo/i', $vehicle['class'] . ' ' . $vehicle['name'] ) ? 'cancel_limo' : 'cancel_hours' );
}

/** For staff: what the cancellation rule gives back right now, and where to do it. */
function nccore_pay_box( int $id ): string {
	$state = (string) get_post_meta( $id, '_nccore_pay', true );
	if ( '' === $state ) {
		return '';
	}
	$html = '<h3>Payment</h3><p><strong>' . esc_html( nccore_pay_text( $id ) ) . '</strong></p>';
	if ( 'paid' !== $state ) {
		return $html . '<p>The customer has got no email about this request yet. It is sent after the payment.</p>';
	}
	$d      = nccore_request_data( $id );
	$pickup = nccore_ny_time( $d['pickup_date'] ?? '', $d['pickup_time'] ?? '' );
	$hours  = nccore_cancel_hours( nccore_vehicles( true )[ $d['vehicle'] ?? '' ] ?? null );
	$sum    = (int) get_post_meta( $id, '_nccore_pay_cents', true ) / 100;
	if ( $pickup ) {
		$free  = nccore_now() <= $pickup->modify( "-$hours hours" );
		$share = $free ? 100 : max( 0, 100 - (int) nccore_setting( 'fees', 'cancel_fee' ) );
		$html .= '<p>' . esc_html( nccore_now() >= $pickup ? 'The pick-up time has passed. A customer who did not come gets no refund.' : sprintf( 'If the customer cancels now, the refund is %s (%d%%). Free cancellation ends %d hours before the pick-up.', nccore_money( round( $sum * $share / 100, 2 ) ), $share, $hours ) ) . '</p>';
	}
	$intent = (string) get_post_meta( $id, '_nccore_pay_intent', true );
	$test   = str_contains( (string) get_post_meta( $id, '_nccore_pay_session', true ), '_test_' ) ? 'test/' : '';
	return $html . ( $intent ? '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( "https://dashboard.stripe.com/{$test}payments/$intent" ) . '">Open in Stripe to refund</a></p>' : '' );
}

/** Text on pages that stays true whether payments are on or off. */
add_shortcode(
	'payment_rule',
	static fn(): string => nccore_pay_on( false )
		? 'You pay in advance by card on the secure page of Stripe. This website never sees your card number, and we do not take cash. Trips without an online price are not charged until you accept a quote'
		: 'This website does not take payments'
);

/** The request behind a private payment address, or 0. */
function nccore_pay_request(): int {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the code in the address is the key.
	$reference = isset( $_GET['nc_pay'] ) && is_string( $_GET['nc_pay'] ) ? sanitize_text_field( wp_unslash( $_GET['nc_pay'] ) ) : '';
	$code      = isset( $_GET['code'] ) && is_string( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	// phpcs:enable
	if ( '' === $reference ) {
		return 0;
	}
	$found = get_posts( array( 'post_type' => 'nccore_request', 'title' => $reference, 'post_status' => array_keys( nccore_statuses() ), 'fields' => 'ids', 'numberposts' => 1 ) ); // phpcs:ignore WordPress.Arrays
	return $found && hash_equals( substr( wp_hash( "nccore-pay-{$found[0]}" ), 0, 20 ), $code ) ? (int) $found[0] : 0;
}

add_action(
	'template_redirect',
	static function (): void {
		if ( isset( $_GET['nc_pay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
		}
	}
);

/** What the customer sees after Stripe. Empty when the address is not a payment address. */
function nccore_pay_result(): string {
	$id = nccore_pay_request();
	if ( ! $id ) {
		return '';
	}
	$state = nccore_pay_refresh( $id );
	$ref   = '<p class="nc-quiet">Your reference</p><p class="nc-reference">' . esc_html( get_the_title( $id ) ) . '</p>';
	if ( 'paid' === $state ) {
		return '<div class="nc-done" data-paid role="status"><h2>Payment received</h2><p>' . esc_html( sprintf( 'You paid %s by card. We are checking your ride and will email you once it is confirmed.', nccore_money( (int) get_post_meta( $id, '_nccore_pay_cents', true ) / 100 ) ) ) . '</p>' . $ref . '<p class="nc-quiet">Status: ' . esc_html( nccore_statuses()[ get_post_status( $id ) ] ?? 'New' ) . '. Your ride is booked when you get an email from us with the status Confirmed.</p></div>';
	}
	$again = nccore_page_url( 'booking' );
	if ( 'expired' === $state ) {
		return '<div class="nc-done" role="status"><h2>This payment has expired</h2><p>Nothing was charged. Please start your booking again.</p><p><a class="nc-button" href="' . esc_url( $again ) . '">Start again</a></p></div>';
	}
	return '<div class="nc-done" role="status"><h2>Your ride is not paid yet</h2><p>We have no payment for this ride. You can go back to the card page and finish it.</p>' . $ref . '<p><a class="nc-button" href="' . esc_url( (string) get_post_meta( $id, '_nccore_pay_link', true ) ) . '">Pay ' . esc_html( nccore_money( (int) get_post_meta( $id, '_nccore_pay_cents', true ) / 100 ) ) . '</a></p><p><a class="nc-link" href="' . esc_url( $again ) . '">Change the trip</a></p></div>';
}
