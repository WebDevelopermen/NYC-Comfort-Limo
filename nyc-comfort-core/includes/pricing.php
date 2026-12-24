<?php
/**
 * Price estimates. The browser shows the same sums (assets/booking.js), but only this file's result is saved.
 *
 * The percentages and the way they are applied come from the client's published rate pages:
 * hourly rates are charged on the base price, airport rates on base price, gratuity and tolls together,
 * full days on base price and gratuity together, less a discount on the base price.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Fees as numbers. An empty setting counts as zero. */
function nccore_fees(): array {
	$fees = array();
	foreach ( array( 'gratuity', 'tax', 'card', 'admin', 'toll_jfk_lga', 'toll_ewr', 'toll_teb', 'min_hours', 'day_hours', 'day_discount', 'airport_miles', 'seat_price' ) as $key ) {
		$fees[ $key ] = (float) nccore_setting( 'fees', $key );
	}
	return $fees;
}

/** A full day has a price for New York City only. True when the customer says otherwise or an address is clearly in New Jersey or Connecticut. */
function nccore_outside_city( array $d ): bool {
	$places = implode( ' | ', array_merge( array( (string) ( $d['pickup'] ?? '' ), (string) ( $d['dropoff'] ?? '' ) ), (array) ( $d['stops'] ?? array() ) ) );
	return ! empty( $d['outside'] ) || preg_match( '/\b(ewr|teb|nj|ct|newark|teterboro|new jersey|connecticut)\b/i', $places );
}

/** Which airport price a trip uses, as [ price field, name ]. Null for no airport, or one at each end. */
function nccore_trip_airport( string $pickup, string $dropoff ): ?array {
	$find = static function ( string $text ): ?array {
		$list = array(
			// Kennedy Boulevard and LaGuardia Place are streets, not airports.
			array( '/(?:\bjfk\b|kennedy)(?!\W+(?:blvd|boulevard|dr|drive|st|street|ave|avenue|pl|place|plaza|center|library|high|school|community)\b)/i', 'jfk_lga', 'JFK' ),
			array( '/(?:la\s?guardia|\blga\b)(?!\W+(?:blvd|boulevard|dr|drive|st|street|ave|avenue|pl|place|plaza|center|library|high|school|community)\b)/i', 'jfk_lga', 'LaGuardia' ),
			array( '/\bewr\b|newark (liberty|airport|international)/i', 'ewr', 'Newark' ),
			array( '/teterboro|\bteb\b/i', 'teb', 'Teterboro' ),
		);
		foreach ( $list as list( $pattern, $key, $name ) ) {
			if ( preg_match( $pattern, $text ) ) {
				return array( $key, $name );
			}
		}
		return null;
	};
	$from = $find( $pickup );
	$to   = $find( $dropoff );
	return $from && $to ? null : ( $from ?? $to );
}

/** Adds the fees to one base price. Returns [ label, amount ] lines. */
function nccore_fee_lines( float $base, string $base_label, string $toll_key = '' ): array {
	$fees     = nccore_fees();
	$airport  = '' !== $toll_key; // Also true for a full day, which has the same sums without tolls.
	$gratuity = round( $base * $fees['gratuity'] / 100, 2 );
	$tolls    = $fees[ "toll_$toll_key" ] ?? 0.0;
	$taxed    = $airport ? $base + $gratuity + $tolls : $base;
	$number   = static fn( float $n ) => rtrim( rtrim( number_format( $n, 2 ), '0' ), '.' );
	$lines    = array(
		array( $base_label, $base ),
		array( 'Gratuity, ' . $number( $fees['gratuity'] ) . '%', $gratuity ),
		array( 'Airport tolls', $tolls ),
		array( 'Sales tax, ' . $number( $fees['tax'] ) . '%', round( $taxed * $fees['tax'] / 100, 2 ) ),
		array( 'Card fee, ' . $number( $fees['card'] ) . '%', round( $taxed * $fees['card'] / 100, 2 ) ),
		array( 'Admin fee', $fees['admin'] ),
	);
	return array_values( array_filter( $lines, static fn( $line ) => $line[1] > 0 ) );
}

/**
 * One full day: base price, fees, and the discount as the last line. The lines always add up to the total.
 * A fixed package price of the vehicle wins. The discount is then the difference.
 */
function nccore_day_lines( array $vehicle ): array {
	$fees  = nccore_fees();
	$base  = (float) $vehicle['daily'];
	$lines = nccore_fee_lines( $base, sprintf( 'Full day, up to %d hours', $fees['day_hours'] ), 'day' );
	$fixed = (string) ( $vehicle['day_total'] ?? '' );
	if ( '' !== $fixed ) {
		$off   = round( (float) $fixed - nccore_lines_total( $lines ), 2 );
		$label = $off < 0 ? 'Full-day discount' : 'Package adjustment';
	} else {
		$off   = -round( $base * min( 100, $fees['day_discount'] ) / 100, 2 );
		$label = 'Full-day discount, ' . rtrim( rtrim( number_format( $fees['day_discount'], 2 ), '0' ), '.' ) . '%';
	}
	if ( 0.0 !== $off + 0.0 ) {
		$lines[] = array( $label, $off );
	}
	return $lines;
}

function nccore_lines_total( array $lines ): float {
	return round( array_sum( array_column( $lines, 1 ) ), 2 );
}

/** Published price with fees for one hour, one full day or one airport trip. Null when there is no price. */
function nccore_total( array $vehicle, string $key ): ?float {
	if ( '' === ( $vehicle[ $key ] ?? '' ) ) {
		return null;
	}
	if ( 'daily' === $key ) {
		return nccore_lines_total( nccore_day_lines( $vehicle ) );
	}
	return nccore_lines_total( nccore_fee_lines( (float) $vehicle[ $key ], '', 'hourly' === $key ? '' : $key ) );
}

function nccore_min_hours( array $vehicle ): int {
	return max( 1, (int) ( '' !== ( $vehicle['min_hours'] ?? '' ) ? $vehicle['min_hours'] : nccore_fees()['min_hours'] ) );
}

/**
 * The estimate for a checked request.
 *
 * @return array{lines: array, total: float, basis: string}|null Null means: priced by staff.
 */
function nccore_estimate( array $d, ?array $vehicle ): ?array {
	if ( ! $vehicle || ! empty( $d['away'] ) ) { // Outside our area the team sets the price.
		return null;
	}
	$money = static fn( string $value ) => nccore_price( $value );
	if ( 'hourly' === ( $d['trip'] ?? '' ) ) {
		if ( '' === $vehicle['hourly'] ) {
			return null;
		}
		$hours = max( (int) $d['hours'], nccore_min_hours( $vehicle ) );
		$lines = nccore_fee_lines( (float) $vehicle['hourly'], '' );
		foreach ( $lines as &$line ) {
			$line[1] = round( $line[1] * $hours, 2 );
		}
		unset( $line );
		$lines[0][0] = sprintf( '%d hours at %s', $hours, $money( $vehicle['hourly'] ) );
		$basis       = 'hourly rate';
	} elseif ( 'full-day' === ( $d['trip'] ?? '' ) ) {
		// Only one day inside New York City has a published price. Everything else gets a written quote.
		if ( '' === $vehicle['daily'] || (int) ( $d['days'] ?? 1 ) > 1 || nccore_outside_city( $d ) ) {
			return null;
		}
		$lines = nccore_day_lines( $vehicle );
		$basis = 'full-day rate';
	} else {
		$airport = nccore_trip_airport( (string) ( $d['pickup'] ?? '' ), (string) ( $d['dropoff'] ?? '' ) );
		$miles   = (float) ( $d['miles'] ?? 0 );
		$legs    = 'round-trip' === $d['trip'] ? 2 : 1;
		if ( ! $airport || '' === $vehicle[ $airport[0] ] || $miles > nccore_fees()['airport_miles'] ) {
			$per_mile = (float) ( $vehicle['per_mile'] ?? 0 );
			if ( $per_mile <= 0 || $miles <= 0 ) {
				return null;
			}
			$fare = max( round( $per_mile * $miles, 2 ), (float) ( $vehicle['min_fare'] ?? 0 ) );
			return nccore_extras( $d, array( array( ( 2 === $legs ? '2 trips of ' : '' ) . round( $miles, 1 ) . ' miles', round( $fare * $legs, 2 ) ) ), 'price per mile' );
		}
		$lines = nccore_fee_lines( (float) $vehicle[ $airport[0] ], '', $airport[0] );
		foreach ( $lines as &$line ) {
			$line[1] = round( $line[1] * $legs, 2 );
		}
		unset( $line );
		$lines[0][0] = 2 === $legs ? sprintf( '2 trips at %s, %s', $money( $vehicle[ $airport[0] ] ), $airport[1] ) : sprintf( 'One way, %s', $airport[1] );
		$basis       = 'airport rate';
	}
	return nccore_extras( $d, $lines, $basis );
}

const NCCORE_SEATS = array(
	'infant'  => 'Infant seat, up to 1 year',
	'toddler' => 'Toddler seat, 1 to 3 years',
	'booster' => 'Booster seat, 3 to 6 years',
);

/** Adds child seats and the promo code to the lines of a trip. */
function nccore_extras( array $d, array $lines, string $basis ): array {
	$seats = count( array_intersect( array_keys( NCCORE_SEATS ), (array) ( $d['seats'] ?? array() ) ) );
	$each  = nccore_fees()['seat_price'];
	if ( $seats && $each > 0 ) {
		$lines[] = array( 'Child seats', round( $seats * $each, 2 ) );
	}
	$promo = nccore_promo( (string) ( $d['promo'] ?? '' ) );
	if ( $promo ) {
		$total   = nccore_lines_total( $lines );
		$lines[] = array( 'Promo code ' . $promo['code'], -min( $total, 'percent' === $promo['type'] ? round( $total * $promo['value'] / 100, 2 ) : $promo['value'] ) );
	}
	return array(
		'lines' => $lines,
		'total' => nccore_lines_total( $lines ),
		'basis' => $basis,
	);
}

/** Valid promo codes from the settings, by code. */
function nccore_promos(): array {
	$list = array();
	foreach ( preg_split( '/\R/', nccore_setting( 'fees', 'promos' ) ) as $line ) {
		if ( ! preg_match( '/^\s*([A-Za-z0-9_-]{3,30})\s+(?:(\d+(?:\.\d+)?)\s*%|\$\s*(\d+(?:\.\d+)?))(?:\s+(\d{4}-\d{2}-\d{2}))?\s*$/', $line, $m, PREG_UNMATCHED_AS_NULL ) ) {
			continue;
		}
		$value = (float) ( $m[2] ?? $m[3] );
		if ( $value <= 0 || ( null !== $m[2] && $value > 100 ) || ( ! empty( $m[4] ) && $m[4] < nccore_now()->format( 'Y-m-d' ) ) ) {
			continue;
		}
		$list[ strtoupper( $m[1] ) ] = array( 'code' => strtoupper( $m[1] ), 'type' => null !== $m[2] ? 'percent' : 'amount', 'value' => $value );
	}
	return $list;
}

function nccore_promo( string $code ): ?array {
	return nccore_promos()[ strtoupper( trim( $code ) ) ] ?? null;
}

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'nyc/v1',
			'/promo',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array( 'code' => array( 'required' => true, 'type' => 'string', 'maxLength' => 40 ) ),
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( ! nccore_rate_ok( 'promo', 20 ) ) {
						return new WP_Error( 'nccore_busy', 'Too many tries. Please call us with your code.', array( 'status' => 429 ) );
					}
					return nccore_promo( $request['code'] ) ?? new WP_Error( 'nccore_promo', 'This code is not valid.', array( 'status' => 404 ) );
				},
			)
		);
	}
);

/** The only things that can change a final price. */
const NCCORE_PRICE_CHANGE = 'It changes only if you change the trip, add stops or need extra waiting time.';

/** Customers see one price with everything inside. The single parts stay in the request for the team. */
function nccore_one_price(): bool {
	return '1' === nccore_setting( 'fees', 'one_price' ) && '1' === nccore_setting( 'fees', 'show_total' );
}

/** The price of one hour, day or airport trip as the customer sees it. */
function nccore_public_price( array $vehicle, string $key ): string {
	$total = nccore_one_price() ? nccore_total( $vehicle, $key ) : null;
	return null === $total ? nccore_price( $vehicle[ $key ] ) : nccore_money( $total );
}

/** What the prices contain, in one sentence. */
function nccore_price_note(): string {
	return nccore_one_price() ? 'This is the full price. Gratuity, sales tax, fees and tolls are included.' : nccore_business( 'excluded' );
}

/** Always two decimals, for sums. Table prices use nccore_price(). */
function nccore_money( float $amount ): string {
	return ( $amount < 0 ? '-' : '' ) . '$' . number_format( abs( $amount ), 2 );
}

/** "20% gratuity, 8.88% sales tax…" for rate pages and policies. */
function nccore_fee_text(): string {
	$fees  = nccore_fees();
	$n     = static fn( float $v ) => rtrim( rtrim( number_format( $v, 2 ), '0' ), '.' );
	$parts = array();
	foreach ( array( 'gratuity' => '%s%% gratuity', 'tax' => '%s%% sales tax', 'card' => 'a %s%% card fee' ) as $key => $text ) {
		if ( $fees[ $key ] > 0 ) {
			$parts[] = sprintf( $text, $n( $fees[ $key ] ) );
		}
	}
	if ( $fees['admin'] > 0 ) {
		$parts[] = 'a ' . nccore_money( $fees['admin'] ) . ' admin fee';
	}
	$last = array_pop( $parts );
	return $parts ? implode( ', ', $parts ) . ' and ' . $last : (string) $last;
}

add_shortcode(
	'price_rule',
	static function ( $atts ): string {
		$fees = nccore_fees();
		$key  = is_array( $atts ) ? sanitize_key( $atts[0] ?? '' ) : '';
		$rows = array(
			'fees'      => nccore_fee_text(),
			'min_hours' => (string) (int) $fees['min_hours'],
			'day_hours' => (string) (int) $fees['day_hours'],
			'cancel_limo'   => (string) (int) nccore_setting( 'fees', 'cancel_limo' ),
			'cancel_hours'  => (string) (int) nccore_setting( 'fees', 'cancel_hours' ),
			'cancel_fee'    => min( 100, (int) nccore_setting( 'fees', 'cancel_fee' ) ) . '%',
			'cancel_refund' => max( 0, 100 - (int) nccore_setting( 'fees', 'cancel_fee' ) ) . '%',
			'tolls'     => sprintf( '%s for JFK and LaGuardia, %s for Newark and %s for Teterboro', nccore_price( (string) $fees['toll_jfk_lga'] ), nccore_price( (string) $fees['toll_ewr'] ), nccore_price( (string) $fees['toll_teb'] ) ),
		);
		return esc_html( $rows[ $key ] ?? '' );
	}
);
