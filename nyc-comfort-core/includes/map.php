<?php
/**
 * Map data: places, saved routes, the light drawing used on inner pages and the optional address search.
 *
 * Land: US Census Bureau and NYC Open Data. Routes: OpenStreetMap contributors (ODbL).
 * Coordinates are metres east and north of Times Square.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Places a page can open on. */
function nccore_map_places(): array {
	return array(
		'manhattan'     => 'Manhattan',
		'brooklyn'      => 'Brooklyn',
		'queens'        => 'Queens',
		'bronx'         => 'The Bronx',
		'staten-island' => 'Staten Island',
		'long-island'   => 'Long Island',
		'westchester'   => 'Westchester',
		'new-jersey'    => 'New Jersey',
		'connecticut'   => 'Connecticut',
		'jfk'           => 'JFK Airport',
		'lga'           => 'LaGuardia Airport',
		'ewr'           => 'Newark Airport',
		'teb'           => 'Teterboro Airport',
		'region'        => 'The whole region',
	);
}

/** Ends of the saved routes: full name, short name, and the area page they belong to. */
function nccore_route_points(): array {
	return array(
		'jfk'         => array( 'JFK Airport', 'JFK', '' ),
		'lga'         => array( 'LaGuardia Airport', 'LaGuardia', '' ),
		'ewr'         => array( 'Newark Airport', 'Newark', '' ),
		'teb'         => array( 'Teterboro Airport', 'Teterboro', '' ),
		'midtown'     => array( 'Midtown Manhattan', 'Midtown', 'manhattan' ),
		'downtown'    => array( 'Downtown Manhattan', 'Downtown', 'manhattan' ),
		'brooklyn'    => array( 'Brooklyn', 'Brooklyn', 'brooklyn' ),
		'bronx'       => array( 'The Bronx', 'The Bronx', 'bronx' ),
		'whiteplains' => array( 'White Plains, Westchester', 'White Plains', 'westchester' ),
		'gardencity'  => array( 'Garden City, Long Island', 'Garden City', 'long-island' ),
		'greenwich'   => array( 'Greenwich, Connecticut', 'Greenwich', 'connecticut' ),
		'jerseycity'  => array( 'Jersey City, New Jersey', 'Jersey City', 'new-jersey' ),
	);
}

/** Version of all map files. A changed list must not come from the store of the browser. */
function nccore_map_version(): string {
	return NCCORE_VERSION . '-' . filemtime( NCCORE_DIR . 'assets/map/airports.json' );
}

function nccore_map_data( string $file ): array {
	static $cache = array();
	if ( ! isset( $cache[ $file ] ) ) {
		$cache[ $file ] = json_decode( (string) file_get_contents( NCCORE_DIR . "assets/map/$file.json" ), true ) ?: array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $cache[ $file ];
}

/** Centre x, centre y and width of the drawing, in metres. Height is always four fifths of the width. */
function nccore_map_view( string $place ): array {
	$views = array(
		'manhattan'     => array( 1500, 1500, 40000 ),
		'brooklyn'      => array( 1500, -6500, 50000 ),
		'queens'        => array( 6000, -5000, 52000 ),
		'bronx'         => array( 2500, 1500, 46000 ),
		'staten-island' => array( -2000, -9000, 54000 ),
		'long-island'   => array( 38000, 4000, 112000 ),
		'westchester'   => array( 10000, 24000, 100000 ),
		'new-jersey'    => array( -25000, 2000, 110000 ),
		'connecticut'   => array( 52000, 42000, 190000 ),
		'jfk'           => array( 6000, 4000, 80000 ),
		'lga'           => array( 8000, 6000, 76000 ),
		'ewr'           => array( 4000, 5000, 84000 ),
		'teb'           => array( 8000, 8000, 78000 ),
		'region'        => array( 8000, 9000, 112000 ),
	);
	return $views[ $place ] ?? array( 10000, 8000, 130000 );
}

/** Which shapes in the land file belong to a place. */
function nccore_map_shapes( string $place ): array {
	$shapes = array(
		'manhattan'     => array( 'Manhattan' ),
		'brooklyn'      => array( 'Brooklyn' ),
		'queens'        => array( 'Queens' ),
		'bronx'         => array( 'Bronx' ),
		'staten-island' => array( 'Staten Island' ),
		'long-island'   => array( 'Nassau County', 'Suffolk County' ),
		'westchester'   => array( 'Westchester County' ),
		'new-jersey'    => array( 'Sussex County', 'Morris County', 'Union County', 'Hudson County', 'Middlesex County', 'Monmouth County', 'Essex County', 'Bergen County', 'Passaic County' ),
		'connecticut'   => array( 'Connecticut' ),
		'region'        => array( 'Manhattan', 'Brooklyn', 'Queens', 'Bronx', 'Staten Island' ),
	);
	return $shapes[ $place ] ?? array();
}

/** Drops points that would not be visible at this scale (Douglas-Peucker). */
function nccore_simplify( array $points, float $tolerance ): array {
	$last = count( $points ) - 1;
	if ( $last < 2 ) {
		return $points;
	}
	$keep  = array(
		0     => true,
		$last => true,
	);
	$stack = array( array( 0, $last ) );
	while ( $stack ) {
		list( $a, $b ) = array_pop( $stack );
		$dx            = $points[ $b ][0] - $points[ $a ][0];
		$dy            = $points[ $b ][1] - $points[ $a ][1];
		$length        = hypot( $dx, $dy );
		$max           = 0;
		$at            = 0;
		for ( $i = $a + 1; $i < $b; $i++ ) {
			$px = $points[ $i ][0] - $points[ $a ][0];
			$py = $points[ $i ][1] - $points[ $a ][1];
			$d  = $length > 0 ? abs( $px * $dy - $py * $dx ) / $length : hypot( $px, $py );
			if ( $d > $max ) {
				$max = $d;
				$at  = $i;
			}
		}
		if ( $max > $tolerance ) {
			$keep[ $at ] = true;
			$stack[]     = array( $a, $at );
			$stack[]     = array( $at, $b );
		}
	}
	ksort( $keep );
	return array_values( array_intersect_key( $points, $keep ) );
}

/** Turns [x1, y1, x2, y2, …] into SVG path data in the drawing's 1000 by 800 space. */
function nccore_map_path( array $flat, array $view, bool $close ): string {
	list( $cx, $cy, $w ) = $view;
	$scale               = 1000 / $w;
	$points              = array_chunk( $flat, 2 );
	if ( $close ) {
		$points[] = $points[0];
		$half     = intdiv( count( $points ), 2 );
		$points   = array_merge( array_slice( nccore_simplify( array_slice( $points, 0, $half + 1 ), $w / 900 ), 0, -1 ), nccore_simplify( array_slice( $points, $half ), $w / 900 ) );
	} else {
		$points = nccore_simplify( $points, $w / 1600 );
	}
	$path = '';
	$px   = 0;
	$py   = 0;
	foreach ( $points as $i => $point ) {
		$x = (int) round( ( $point[0] - $cx ) * $scale + 500 );
		$y = (int) round( 400 - ( $point[1] - $cy ) * $scale );
		if ( 0 === $i ) {
			$path = "M$x $y";
		} elseif ( $x !== $px || $y !== $py ) {
			$path .= 'l' . ( $x - $px ) . ' ' . ( $y - $py );
		}
		$px = $x;
		$py = $y;
	}
	return $close ? $path . 'z' : $path;
}

/** The drawing without signs. Cached, because it only changes with the plugin version. */
function nccore_map_drawing( string $place ): string {
	$key   = 'nccore_map_' . md5( $place . NCCORE_VERSION . filemtime( __FILE__ ) );
	$saved = get_transient( $key );
	if ( is_string( $saved ) && '' !== $saved ) {
		return $saved;
	}
	$view                = nccore_map_view( $place );
	list( $cx, $cy, $w ) = $view;
	$lit                 = nccore_map_shapes( $place );
	$land                = '';
	$active              = '';
	foreach ( nccore_map_data( 'land' ) as $area ) {
		foreach ( $area['rings'] as $ring ) {
			$xs = array_filter( $ring, static fn( $i ) => 0 === $i % 2, ARRAY_FILTER_USE_KEY );
			$ys = array_filter( $ring, static fn( $i ) => 1 === $i % 2, ARRAY_FILTER_USE_KEY );
			if ( max( $xs ) < $cx - $w * 2.2 || min( $xs ) > $cx + $w * 1.2 || max( $ys ) < $cy - $w || min( $ys ) > $cy + $w || ( max( $xs ) - min( $xs ) < $w / 250 ) ) {
				continue;
			}
			$path = nccore_map_path( $ring, $view, true );
			if ( in_array( $area['name'], $lit, true ) ) {
				$active .= $path;
			} else {
				$land .= $path;
			}
		}
	}
	$routes = '';
	$data   = nccore_map_data( 'routes' );
	$wanted = array();
	foreach ( nccore_route_points() as $id => $point ) {
		if ( 'region' === $place ) {
			if ( '' !== $point[2] && 'downtown' !== $id ) {
				$wanted[ "jfk-$id" ] = 'side';
			}
		} elseif ( isset( $data['places'][ $place ] ) && '' !== $point[2] && isset( $data['routes'][ "$place-$id" ] ) ) {
			$wanted[ "$place-$id" ] = 'midtown' === $id ? 'main' : 'side';
		} elseif ( $point[2] === $place && 'downtown' !== $id ) {
			foreach ( array( 'lga', 'teb', 'ewr', 'jfk' ) as $airport ) {
				$wanted[ "$airport-$id" ] = 'jfk' === $airport ? 'main' : 'side';
			}
		}
	}
	asort( $wanted );
	foreach ( array_reverse( $wanted ) as $id => $class ) {
		$routes .= sprintf( '<path class="nc-route-%s" pathLength="1" d="%s"/>', $class, nccore_map_path( $data['routes'][ $id ]['path'], $view, false ) );
	}
	$svg = sprintf(
		'<svg viewBox="0 0 1000 800" aria-hidden="true" focusable="false"><path class="nc-land" d="%s"/>%s<g class="nc-routes">%s</g></svg>',
		$land,
		$active ? '<path class="nc-land-lit" d="' . $active . '"/>' : '',
		$routes
	);
	set_transient( $key, $svg, MONTH_IN_SECONDS );
	return $svg;
}

/** The drawing with road-sign labels that link to the matching pages. */
function nccore_map_figure( string $place, int $page_id = 0 ): string {
	list( $cx, $cy, $w ) = nccore_map_view( $place );
	$data                = nccore_map_data( 'routes' );
	$signs               = array();
	$airports            = nccore_airports();
	if ( isset( $airports[ $place ] ) ) {
		$signs[] = array( $data['places'][ $place ], strtoupper( $place ), '', true );
		foreach ( array( 'midtown', 'gardencity', 'greenwich', 'whiteplains' ) as $id ) {
			$point = nccore_route_points()[ $id ];
			$area  = get_page_by_path( $point[2] );
			$miles = $area ? nccore_field( $area->ID, "miles_$place" ) : '';
			$signs[] = array( $data['places'][ $id ], $point[1] . ( $miles ? " $miles mi" : '' ), $area ? get_permalink( $area ) : '', false );
		}
	} elseif ( 'region' === $place ) {
		foreach ( nccore_route_points() as $id => $point ) {
			$area = 'downtown' === $id || '' === $point[2] ? null : get_page_by_path( $point[2] );
			if ( $area ) {
				$signs[] = array( $data['places'][ $id ], html_entity_decode( get_the_title( $area ) ), get_permalink( $area ), false );
			}
		}
		if ( isset( $airports['jfk'] ) ) {
			$signs[] = array( $data['places']['jfk'], 'JFK', get_permalink( $airports['jfk'] ), true );
		}
	} else {
		foreach ( $airports as $id => $page ) {
			$miles   = $page_id ? nccore_field( $page_id, "miles_$id" ) : '';
			$signs[] = array( $data['places'][ $id ], strtoupper( $id ) . ( $miles ? " $miles mi" : '' ), get_permalink( $page ), false );
		}
	}
	$html = '';
	$used = array();
	foreach ( $signs as list( $at, $text, $url, $on ) ) {
		$x = ( ( $at[0] - $cx ) / $w + .5 ) * 100;
		$y = ( .5 - ( $at[1] - $cy ) / ( $w * .8 ) ) * 100;
		if ( $x < 2 || $x > 98 || $y < 6 || $y > 98 ) {
			continue;
		}
		foreach ( $used as $other ) { // Two signs on the same spot would hide each other.
			if ( abs( $other[0] - $x ) < 19 && abs( $other[1] - $y ) < 7 ) {
				continue 2;
			}
		}
		// On a phone the map is about 340 by 270 pixels: leave out a sign that would touch another one.
		$half  = ( strlen( $text ) * 8.6 + 22 ) / 6.8;
		$phone = true;
		foreach ( $used as $other ) {
			if ( $other[3] && abs( $other[0] - $x ) < $other[2] + $half && abs( $other[1] - $y ) < 13 ) {
				$phone = false;
			}
		}
		$used[] = array( $x, $y, $half, $phone );
		$html .= sprintf( '<%1$s class="nc-sign%2$s" style="left:%3$.1f%%;top:%4$.1f%%"%5$s><span>%6$s</span></%1$s>', $url ? 'a' : 'span', ( $on ? ' is-on' : '' ) . ( $phone ? '' : ' is-wide' ), $x, $y, $url ? ' href="' . esc_url( $url ) . '"' : '', esc_html( $text ) );
	}
	return '<div class="nc-map">' . nccore_map_drawing( $place ) . $html . '</div>';
}

/** Longitude and latitude of a saved place. */
function nccore_place_earth( string $id ): array {
	$at = nccore_map_data( 'routes' )['places'][ $id ];
	return array( round( $at[0] / ( 111320 * cos( deg2rad( 40.758 ) ) ) - 73.9855, 5 ), round( $at[1] / 110950 + 40.758, 5 ) );
}

/** Proves that an address and its position came from our own search, so nobody can pair a far address with a near position. */
function nccore_place_code( string $name, float $lon, float $lat ): string {
	return substr( wp_hash( sprintf( 'nccore-place|%s|%.5f|%.5f', $name, $lon, $lat ) ), 0, 16 );
}

/** New York neighbourhoods and well-known places for the suggestions: name => [lon, lat]. Made by tools/local/nyc-places.mjs. */
function nccore_nyc_places(): array {
	static $places = null;
	if ( null === $places ) {
		$places = array();
		foreach ( nccore_map_data( 'nyc-places' ) as $place ) {
			$places[ $place[0] ] = array( (float) $place[1], (float) $place[2] );
		}
	}
	return $places;
}

/** Airports in the USA: name => [lon, lat]. Made by tools/local/usa-data.mjs. */
function nccore_usa_airports(): array {
	static $airports = null;
	if ( null === $airports ) {
		$airports = array();
		foreach ( nccore_map_data( 'airports' ) as $airport ) {
			$airports[ strtolower( $airport[0] ) ] = array( (float) $airport[1], (float) $airport[2] );
		}
	}
	return $airports;
}

/** The area we drive in, as west, south, east, north. Trips that leave it have no online price. */
const NCCORE_AREA = array( -75.6, 39.4, -71.7, 42.1 );

/** True when a known end of the trip is outside our area. A typed address without a position stays with the staff anyway. */
function nccore_trip_away( string $pickup, string $dropoff, string $pickup_at = '', string $dropoff_at = '' ): bool {
	foreach ( array( nccore_place_point( $pickup, $pickup_at ), nccore_place_point( $dropoff, $dropoff_at ) ) as $point ) {
		if ( $point && ( $point['at'][0] < NCCORE_AREA[0] || $point['at'][0] > NCCORE_AREA[2] || $point['at'][1] < NCCORE_AREA[1] || $point['at'][1] > NCCORE_AREA[3] ) ) {
			return true;
		}
	}
	return false;
}

/** Position of an address: a saved place, or "lon,lat,code" from our own search. */
function nccore_place_point( string $name, string $at ): ?array {
	foreach ( nccore_route_points() as $id => $point ) {
		if ( 0 === strcasecmp( $point[0], $name ) ) {
			return array( 'id' => $id, 'at' => nccore_place_earth( $id ) );
		}
	}
	foreach ( nccore_nyc_places() as $known => $earth ) {
		if ( 0 === strcasecmp( $known, $name ) ) {
			return array(
				'id' => '',
				'at' => $earth,
			);
		}
	}
	$airport = nccore_usa_airports()[ strtolower( $name ) ] ?? null;
	if ( $airport ) {
		return array(
			'id' => '',
			'at' => $airport,
		);
	}
	if ( ! preg_match( '/^(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?),([a-f0-9]{16})$/', $at, $m ) || ! hash_equals( nccore_place_code( $name, (float) $m[1], (float) $m[2] ), $m[3] ) ) {
		return null;
	}
	return array( 'id' => '', 'at' => array( (float) $m[1], (float) $m[2] ) );
}

/** Road miles of a trip, worked out on the server. Null when an address or the road is not known. */
function nccore_trip_miles( string $pickup, string $dropoff, string $pickup_at = '', string $dropoff_at = '' ): ?float {
	$from = nccore_place_point( $pickup, $pickup_at );
	$to   = nccore_place_point( $dropoff, $dropoff_at );
	if ( ! $from || ! $to ) {
		return null;
	}
	$routes = nccore_map_data( 'routes' )['routes'];
	$saved  = $routes[ $from['id'] . '-' . $to['id'] ] ?? $routes[ $to['id'] . '-' . $from['id'] ] ?? null;
	if ( $saved ) {
		return (float) $saved['miles'];
	}
	if ( ! nccore_map_search_on() ) {
		return null;
	}
	$request = new WP_REST_Request( 'POST' );
	$request->set_param( 'from', $from['at'] );
	$request->set_param( 'to', $to['at'] );
	$route = nccore_find_route( $request );
	return is_wp_error( $route ) || $route->get_data()['miles'] <= 0 ? null : (float) $route->get_data()['miles'];
}

/** Everything the browser needs for the 3D map and route planner. */
function nccore_map_config(): array {
	$points = array();
	foreach ( nccore_route_points() as $id => $point ) {
		$points[ $id ] = array( $point[0], $point[1], nccore_place_earth( $id ) );
	}
	return array(
		'data'    => NCCORE_URL . 'assets/map/',
		'version' => nccore_map_version(),
		'places'  => $points,
		'nyc'     => nccore_map_data( 'nyc-places' ),
		'miles'   => array_map( static fn( $route ) => $route['miles'], nccore_map_data( 'routes' )['routes'] ),
		'area'    => NCCORE_AREA,
		'search'  => nccore_map_search_on() ? rest_url( 'nyc/v1/' ) : '',
	);
}

/* ---------- Address search and routing ---------- */

/**
 * Geoapify with a key. A local site without a key uses free community servers for testing:
 * Photon for addresses and FOSSGIS for roads. They promise no uptime, so a public site never uses them.
 */
function nccore_map_provider(): string {
	if ( 'geoapify' === nccore_setting( 'booking', 'map_provider' ) && '' !== nccore_secret( 'NCCORE_GEOAPIFY_KEY', 'map_key' ) ) {
		return 'geoapify';
	}
	return 'local' === wp_get_environment_type() ? 'open' : '';
}

function nccore_map_search_on(): bool {
	return '' !== nccore_map_provider();
}

add_action(
	'rest_api_init',
	static function (): void {
		if ( ! nccore_map_search_on() ) {
			return;
		}
		register_rest_route(
			'nyc/v1',
			'/places',
			array(
				'methods'             => 'POST', // POST keeps addresses out of server logs.
				'permission_callback' => '__return_true',
				'callback'            => 'nccore_search_places',
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'minLength'         => 3,
						'maxLength'         => 120,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			'nyc/v1',
			'/route',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'nccore_find_route',
				'args'                => array_fill_keys(
					array( 'from', 'to' ),
					array(
						'required' => true,
						'type'     => 'array',
						'minItems' => 2,
						'maxItems' => 2,
						'items'    => array( 'type' => 'number' ),
					)
				),
			)
		);
	}
);

function nccore_geoapify( string $path, array $args ) {
	$args['apiKey'] = nccore_secret( 'NCCORE_GEOAPIFY_KEY', 'map_key' );
	return nccore_map_ask( 'https://api.geoapify.com/v1/' . $path . '?' . http_build_query( $args ) );
}

/** One question to a map service. Saved answers are free and do not count towards the visitor's limit. */
function nccore_map_ask( string $url, int $timeout = 6 ) {
	$cache = 'nccore_geo_' . md5( $url );
	$saved = get_transient( $cache );
	if ( is_array( $saved ) ) {
		return $saved;
	}
	if ( ! nccore_rate_ok( 'map', 200 ) ) { // Suggestions while typing need several questions per address.
		return new WP_Error( 'nccore_busy', 'Too many searches. Please type the address instead.', array( 'status' => 429 ) );
	}
	$relay    = 'open' === nccore_map_provider() && defined( 'NCCORE_MAP_RELAY' ) ? NCCORE_MAP_RELAY : ''; // See playground/map-relay.mjs.
	$response = wp_remote_get(
		$relay ? $relay . '?u=' . rawurlencode( $url ) : $url,
		array(
			'timeout'    => $relay ? 14 : $timeout,
			'user-agent' => 'booking-form/1.0', // WordPress would send the address of this website.
		)
	);
	$body     = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $body ) ) {
		return new WP_Error( 'nccore_map', 'Address search is not available right now.', array( 'status' => 502 ) );
	}
	set_transient( $cache, $body, DAY_IN_SECONDS );
	return $body;
}

/** "350 5th Avenue, Manhattan, NY 10118" from the parts Photon returns. */
function nccore_photon_name( array $p ): string {
	$states = array(
		'Alabama'              => 'AL',
		'Alaska'               => 'AK',
		'Arizona'              => 'AZ',
		'Arkansas'             => 'AR',
		'California'           => 'CA',
		'Colorado'             => 'CO',
		'Connecticut'          => 'CT',
		'Delaware'             => 'DE',
		'District of Columbia' => 'DC',
		'Florida'              => 'FL',
		'Georgia'              => 'GA',
		'Hawaii'               => 'HI',
		'Idaho'                => 'ID',
		'Illinois'             => 'IL',
		'Indiana'              => 'IN',
		'Iowa'                 => 'IA',
		'Kansas'               => 'KS',
		'Kentucky'             => 'KY',
		'Louisiana'            => 'LA',
		'Maine'                => 'ME',
		'Maryland'             => 'MD',
		'Massachusetts'        => 'MA',
		'Michigan'             => 'MI',
		'Minnesota'            => 'MN',
		'Mississippi'          => 'MS',
		'Missouri'             => 'MO',
		'Montana'              => 'MT',
		'Nebraska'             => 'NE',
		'Nevada'               => 'NV',
		'New Hampshire'        => 'NH',
		'New Jersey'           => 'NJ',
		'New Mexico'           => 'NM',
		'New York'             => 'NY',
		'North Carolina'       => 'NC',
		'North Dakota'         => 'ND',
		'Ohio'                 => 'OH',
		'Oklahoma'             => 'OK',
		'Oregon'               => 'OR',
		'Pennsylvania'         => 'PA',
		'Rhode Island'         => 'RI',
		'South Carolina'       => 'SC',
		'South Dakota'         => 'SD',
		'Tennessee'            => 'TN',
		'Texas'                => 'TX',
		'Utah'                 => 'UT',
		'Vermont'              => 'VT',
		'Virginia'             => 'VA',
		'Washington'           => 'WA',
		'West Virginia'        => 'WV',
		'Wisconsin'            => 'WI',
		'Wyoming'              => 'WY',
	);
	$street = trim( ( $p['housenumber'] ?? '' ) . ' ' . ( $p['street'] ?? '' ) );
	$city   = $p['city'] ?? $p['county'] ?? '';
	$city   = 'New York' === $city && ! empty( $p['district'] ) ? $p['district'] : $city;
	$state  = $states[ $p['state'] ?? '' ] ?? ( $p['state'] ?? '' );
	$name   = $p['name'] ?? '';
	$parts  = array( $name, '' !== ( $p['street'] ?? '' ) && $street !== $name ? $street : '', $city !== $name ? $city : '', trim( ( $state !== $city ? $state : '' ) . ' ' . ( $p['postcode'] ?? '' ) ) );
	return implode( ', ', array_filter( $parts, static fn( $part ) => '' !== $part ) );
}

/** Which small picture a suggestion gets: air, food, shop, stay or none. */
function nccore_place_kind( string $key, string $value ): string {
	if ( 'aeroway' === $key || str_starts_with( $value, 'airport' ) ) {
		return 'air';
	}
	if ( in_array( $value, array( 'bakery', 'pastry', 'coffee', 'cafe', 'restaurant', 'fast_food', 'bar', 'pub', 'ice_cream', 'food_court' ), true ) || 'catering' === $key ) {
		return 'food';
	}
	if ( in_array( $value, array( 'hotel', 'motel', 'hostel', 'guest_house', 'apartment' ), true ) || 'accommodation' === $key ) {
		return 'stay';
	}
	return in_array( $key, array( 'shop', 'commercial' ), true ) || 'marketplace' === $value ? 'shop' : '';
}

function nccore_search_open( string $q ) {
	$body = nccore_map_ask(
		'https://photon.komoot.io/api/?' . http_build_query(
			array(
				'q'     => $q, // Any place in the USA. New York comes first.
				'lat'   => 40.75,
				'lon'   => -73.98,
				'limit' => 30, // Canada and Mexico are in the same frame and are left out below.
				'lang'  => 'en',
				'bbox'  => '-179.5,18.5,-66.5,71.5',
			)
		)
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$results = array();
	$number  = preg_match( '/^(\d[\d-]*)\s/', $q, $m ) ? $m[1] : '';
	$words   = array_filter( preg_split( '/[\s,]+/', mb_strtolower( $q ) ), static fn( $w ) => mb_strlen( $w ) > 2 );
	foreach ( $body['features'] ?? array() as $place ) {
		$p    = $place['properties'] ?? array();
		if ( 'US' !== ( $p['countrycode'] ?? '' ) ) {
			continue;
		}
		$town = preg_split( '/[\s,]+/', mb_strtolower( ( $p['city'] ?? '' ) . ' ' . ( $p['district'] ?? '' ) . ' ' . ( $p['state'] ?? '' ) ) );
		// Radio masts, borders, lakes, bus stops and footpaths are no pick-up points.
		if ( in_array( $p['osm_key'] ?? '', array( 'man_made', 'boundary', 'power', 'water', 'waterway' ), true ) || in_array( $p['osm_value'] ?? '', array( 'path', 'footway', 'construction', 'bus_stop', 'motorway', 'motorway_junction', 'industrial' ), true ) ) {
			continue;
		}
		$results[] = array(
			'formatted' => nccore_photon_name( $p ),
			'lon'       => $place['geometry']['coordinates'][0] ?? null,
			'lat'       => $place['geometry']['coordinates'][1] ?? null,
			'kind'      => nccore_place_kind( (string) ( $p['osm_key'] ?? '' ), (string) ( $p['osm_value'] ?? '' ) ),
			'exact'     => ( '' !== $number && ( $p['housenumber'] ?? '' ) === $number ? 10 : 0 ) + count( array_intersect( $words, $town ) ) + ( preg_replace( '/^the /', '', mb_strtolower( $p['name'] ?? '' ) ) === mb_strtolower( $q ) ? 1 : 0 ), // "bakery miami": the ones in Miami first.
		);
	}
	// The same station or park is often drawn several times, a few steps apart.
	$kept = array();
	foreach ( $results as $r ) {
		$r['first'] = str_replace( array( '–', '-' ), ' ', mb_strtolower( explode( ', ', $r['formatted'] )[0] ) );
		foreach ( $kept as $k ) {
			if ( $k['first'] === $r['first'] && abs( $k['lon'] - $r['lon'] ) < .004 && abs( $k['lat'] - $r['lat'] ) < .003 ) {
				continue 2;
			}
		}
		$kept[] = $r;
	}
	$results = $kept;
	usort( $results, static fn( $a, $b ) => $b['exact'] <=> $a['exact'] ); // The house itself before its street.
	return array( 'results' => $results );
}

function nccore_search_places( WP_REST_Request $request ) {
	$body = 'open' === nccore_map_provider() ? nccore_search_open( trim( (string) $request['q'] ) ) : nccore_geoapify(
		'geocode/autocomplete',
		array(
			'text'   => $request['q'],
			'limit'  => 8,
			'format' => 'json',
			'filter' => 'countrycode:us',
			'bias'   => 'proximity:-73.98,40.75',
		)
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$list = array();
	foreach ( $body['results'] ?? array() as $place ) {
		if ( isset( $place['formatted'], $place['lon'], $place['lat'] ) && count( $list ) < 8 ) {
			$name = mb_substr( sanitize_text_field( $place['formatted'] ), 0, 200 );
			if ( '' === $name || in_array( $name, array_column( $list, 'name' ), true ) ) {
				continue;
			}
			$at     = array( round( (float) $place['lon'], 5 ), round( (float) $place['lat'], 5 ) );
			$list[] = array(
				'name' => $name,
				'at'   => $at,
				'code' => nccore_place_code( $name, $at[0], $at[1] ),
				'kind' => $place['kind'] ?? nccore_place_kind( strtok( (string) ( $place['category'] ?? '' ), '.' ) ?: '', strtok( '.' ) ?: '' ),
			);
		}
	}
	return rest_ensure_response( $list );
}

/** The points of a packed road ("encoded polyline"), as [lon, lat]. It is about a tenth of the size of plain numbers. */
function nccore_unpack_road( string $packed ): array {
	$points = array();
	$at     = array( 0, 0 ); // Latitude, longitude.
	$end    = strlen( $packed );
	for ( $i = 0; $i < $end; ) {
		foreach ( array( 0, 1 ) as $axis ) {
			$value = 0;
			$shift = 0;
			do {
				if ( $i >= $end ) {
					return $points;
				}
				$bits   = ord( $packed[ $i++ ] ) - 63;
				$value |= ( $bits & 31 ) << $shift;
				$shift += 5;
			} while ( $bits >= 32 );
			$at[ $axis ] += $value & 1 ? ~( $value >> 1 ) : $value >> 1;
		}
		$points[] = array( $at[1] / 1e5, $at[0] / 1e5 );
	}
	return $points;
}

/** A road from the free servers, in the shape Geoapify uses. An answer takes less than a second, so a silent server is soon left for the next try. */
function nccore_route_open( array $from, array $to ) {
	$detail = hypot( ( $from[0] - $to[0] ) * .76, $from[1] - $to[1] ) > 1.5 ? 'simplified' : 'full'; // Far trips are drawn small.
	foreach ( array( 'https://routing.openstreetmap.de/routed-car', 'https://router.project-osrm.org' ) as $server ) {
		$body = nccore_map_ask( sprintf( '%s/route/v1/driving/%.5f,%.5f;%.5f,%.5f?overview=%s&geometries=polyline', $server, $from[0], $from[1], $to[0], $to[1], $detail ), 3 );
		if ( ! is_wp_error( $body ) ) {
			break;
		}
	}
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$route = $body['routes'][0] ?? null;
	return array(
		'features' => $route ? array(
			array(
				'properties' => array(
					'distance' => $route['distance'],
					'time'     => $route['duration'],
				),
				'geometry'   => array( 'coordinates' => array( nccore_unpack_road( (string) $route['geometry'] ) ) ),
			),
		) : array(),
	);
}

/** Metres between two points, the short way round the world. */
function nccore_crow( array $a, array $b ): float {
	$h = sin( deg2rad( $b[1] - $a[1] ) / 2 ) ** 2 + cos( deg2rad( $a[1] ) ) * cos( deg2rad( $b[1] ) ) * sin( deg2rad( $b[0] - $a[0] ) / 2 ) ** 2;
	return 12742000 * asin( min( 1, sqrt( $h ) ) );
}

function nccore_find_route( WP_REST_Request $request ) {
	$none = new WP_Error( 'nccore_no_route', 'No road route found.', array( 'status' => 404 ) );
	if ( nccore_crow( $request['from'], $request['to'] ) > 5000000 ) { // Farther than any drive we can show: an ocean lies between.
		return $none;
	}
	$point = static fn( $p ) => round( (float) $p[1], 5 ) . ',' . round( (float) $p[0], 5 );
	$body  = 'open' === nccore_map_provider() ? nccore_route_open( array_map( 'floatval', $request['from'] ), array_map( 'floatval', $request['to'] ) ) : nccore_geoapify(
		'routing',
		array(
			'waypoints' => $point( $request['from'] ) . '|' . $point( $request['to'] ),
			'mode'      => 'drive',
		)
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$route = $body['features'][0] ?? null;
	if ( ! $route ) {
		return $none;
	}
	$path = array();
	$ends = array_merge( ...array_values( $route['geometry']['coordinates'] ?? array( array() ) ) );
	// With water between two places the service stops at the nearest coast. That is no road to the place.
	if ( ! $ends || nccore_crow( $ends[0], $request['from'] ) > 8000 || nccore_crow( end( $ends ), $request['to'] ) > 8000 ) {
		return $none;
	}
	foreach ( $route['geometry']['coordinates'] ?? array() as $line ) {
		foreach ( $line as $c ) {
			$path[] = array( ( $c[0] + 73.9855 ) * 111320 * cos( deg2rad( 40.758 ) ), ( $c[1] - 40.758 ) * 110950 );
		}
	}
	if ( count( $path ) < 2 ) {
		return $none;
	}
	return rest_ensure_response(
		array(
			'miles'   => round( (float) ( $route['properties']['distance'] ?? 0 ) / 1609.34, 1 ),
			'minutes' => (int) round( (float) ( $route['properties']['time'] ?? 0 ) / 60 ),
			'path'    => array_map( 'intval', array_merge( ...( nccore_simplify( $path, max( 18, hypot( end( $path )[0] - $path[0][0], end( $path )[1] - $path[0][1] ) / 3000 ) ) ?: array( array() ) ) ) ),
		)
	);
}
