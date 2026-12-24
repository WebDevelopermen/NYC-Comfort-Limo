<?php
/**
 * Blocks. Each one reads the central data when the page is shown, so one edit updates every page.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Attribute => [ label, control, default, choices ]. Controls: text, textarea, select, toggle, number. */
function nccore_block_list(): array {
	$title    = array( 'Heading', 'text', '' );
	$text     = array( 'Text', 'textarea', '' );
	$airports = array( '' => 'Choose', 'jfk' => 'JFK', 'lga' => 'LaGuardia', 'ewr' => 'Newark', 'teb' => 'Teterboro' );
	$points   = array( '' => 'None' ) + array_map( static fn( $p ) => $p[0], nccore_route_points() );
	return array(
		'brand'           => array( 'Logo', array() ),
		'ride'            => array( 'Route planner with map', array( 'title' => array( 'Page heading (H1)', 'text', '' ), 'headline' => array( 'Line under the heading, can stay empty', 'text', '' ), 'text' => $text ) ),
		'scene'           => array(
			'Map scene',
			array(
				'view' => array(
					'Map view',
					'select',
					'midtown',
					array(
						'harbor'   => 'Harbor, with a route',
						'midtown'  => 'Midtown',
						'downtown' => 'Downtown',
						'park'     => 'Midtown from Central Park',
						'avenue'   => 'West side at night',
						'island'   => 'Out to Long Island',
						'region'   => 'The whole region',
						'contact'  => 'Over the harbor, low',
					),
				),
				'from' => array( 'Plan button: from', 'select', '', $points ),
				'to'   => array( 'Plan button: to', 'select', '', $points ),
				'mode' => array( 'Plan button: type of ride', 'select', '', array( '' => 'One way', 'hourly' => 'By the hour' ) ),
				'wide' => array( 'Wide panel', 'toggle', false ),
			),
		),
		'airports'        => array( 'Airport list on the map', array( 'title' => $title, 'text' => $text ) ),
		'fleet-finder'    => array( 'Fleet finder', array( 'title' => $title, 'text' => $text ) ),
		'vehicles'        => array(
			'Suggested vehicles',
			array(
				'title' => $title,
				'text'  => $text,
				'price' => array( 'Price to show', 'select', 'hourly', array( 'hourly' => 'Per hour', 'daily' => 'Per day', 'airport' => 'JFK and LaGuardia' ) ),
				'items' => array( 'Vehicles: one booking ID per line, then | and your reason', 'textarea', '' ),
			),
		),
		'vehicle-photo'   => array( 'Vehicle photo', array( 'vehicle' => array( 'Vehicle', 'select', '', 'vehicles' ) ) ),
		'rates'           => array(
			'Rate table',
			array(
				'type'    => array( 'Prices', 'select', 'all', array( 'all' => 'All prices', 'airport' => 'Airport', 'hourly' => 'Hourly', 'daily' => 'Daily', 'compare' => 'Compare vehicles' ) ),
				'airport' => array( 'Only this airport', 'select', '', $airports ),
				'title'   => $title,
				'text'    => $text,
			),
		),
		'distances'       => array(
			'Airport distances',
			array(
				'type'  => array( 'Show', 'select', 'table', array( 'table' => 'Every area and airport', 'area' => 'From this area page to the airports', 'airport' => 'From this airport page to the areas', 'midtown' => 'From Midtown to the airports' ) ),
				'title' => $title,
				'text'  => $text,
			),
		),
		'faq'             => array( 'Questions', array( 'title' => $title, 'topic' => array( 'Topic or page', 'select', '', 'topics' ) ) ),
		'page-links'      => array(
			'Links to pages',
			array(
				'title' => $title,
				'text'  => $text,
				'group' => array( 'All pages of a type', 'select', '', array( '' => 'Use the list below', 'service' => 'Services', 'area' => 'Areas', 'airport' => 'Airports' ) ),
				'pages' => array( 'Or one page address per line, then | label | text', 'textarea', '' ),
				'look'  => array( 'Look', 'select', 'list', array( 'list' => 'List', 'exits' => 'Large road-sign list', 'compact' => 'Small signs' ) ),
			),
		),
		'cta'             => array( 'Booking call', array( 'title' => $title, 'text' => $text ) ),
		'book-button'     => array( 'Book button', array( 'label' => array( 'Label', 'text', 'Book your ride' ) ) ),
		'contact-details' => array( 'Contact details', array( 'social' => array( 'Show social links', 'toggle', false ) ) ),
		'booking-form'    => array( 'Booking form', array() ),
		'contact-form'    => array( 'Contact form', array( 'title' => $title ) ),
		'latest-posts'    => array( 'Latest articles', array( 'title' => $title, 'count' => array( 'How many', 'number', 3 ) ) ),
		'page-hero'       => array( 'Page top', array() ),
		'page-index'      => array( 'On this page', array() ),
		'vehicle'         => array( 'Vehicle details', array() ),
		'header-actions'  => array( 'Phone and Book button', array() ),
		'map-credit'      => array( 'Copyright and map credit', array() ),
	);
}

add_filter(
	'block_categories_all',
	static fn( array $list ) => array_merge( array( array( 'slug' => 'nyc-comfort', 'title' => 'NYC Comfort Limo' ) ), $list )
);

add_action( 'init', 'nccore_register_blocks', 11 );

function nccore_register_blocks(): void {
	wp_register_script( 'nccore-editor', NCCORE_URL . 'assets/editor.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), (string) filemtime( NCCORE_DIR . 'assets/editor.js' ), true );
	wp_register_script_module( 'nccore-booking', NCCORE_URL . 'assets/booking.js', array(), (string) filemtime( NCCORE_DIR . 'assets/booking.js' ) );
	foreach ( nccore_block_list() as $name => list( $title, $controls ) ) {
		$attributes = array();
		foreach ( $controls as $key => $control ) {
			$attributes[ $key ] = array(
				'type'    => array( 'toggle' => 'boolean', 'number' => 'number' )[ $control[1] ] ?? 'string',
				'default' => $control[2],
			);
		}
		register_block_type(
			"nyc-comfort/$name",
			array(
				'api_version'           => 3,
				'title'                 => $title,
				'category'              => 'nyc-comfort',
				'icon'                  => 'location-alt',
				'attributes'            => $attributes,
				'uses_context'          => array( 'postId' ),
				'editor_script_handles' => array( 'nccore-editor' ),
				'supports'              => array(
					'html'     => false,
					'multiple' => ! in_array( $name, array( 'ride', 'booking-form', 'page-hero' ), true ),
				),
				'render_callback'       => 'nccore_render_' . str_replace( '-', '_', $name ),
			)
		);
	}
}

add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$blocks = array();
		$terms  = get_terms( array( 'taxonomy' => 'nccore_topic', 'hide_empty' => false ) );
		$extra  = array(
			'vehicles' => array( '' => 'Choose' ) + wp_list_pluck( nccore_vehicles( true ), 'name', 'id' ),
			'topics'   => array( '' => 'Choose' ) + ( is_array( $terms ) ? wp_list_pluck( $terms, 'name', 'slug' ) : array() ),
		);
		foreach ( nccore_block_list() as $name => list( $title, $controls ) ) {
			foreach ( $controls as $key => $control ) {
				$choices = $control[3] ?? array();
				$choices = is_string( $choices ) ? $extra[ $choices ] : $choices;
				$list    = array();
				foreach ( $choices as $value => $label ) {
					$list[] = array(
						'value' => (string) $value,
						'label' => $label,
					);
				}
				$controls[ $key ] = array(
					'label'   => $control[0],
					'type'    => $control[1],
					'default' => $control[2],
					'choices' => $list,
				);
			}
			$blocks[ $name ] = array(
				'title'    => $title,
				'controls' => (object) $controls,
			);
		}
		wp_add_inline_script( 'nccore-editor', 'window.nccoreBlocks = ' . wp_json_encode( $blocks ) . ';', 'before' );
	}
);

/* ---------- Small helpers ---------- */

/** Wraps a block. Returns nothing when there is nothing to show, so no empty bands appear. */
function nccore_wrap( string $class, string $inner, string $tag = 'section', array $extra = array() ): string {
	return '' === trim( $inner ) ? '' : sprintf( '<%1$s %2$s>%3$s</%1$s>', $tag, get_block_wrapper_attributes( array( 'class' => $class ) + $extra ), $inner );
}

function nccore_head( array $a, string $more = '' ): string {
	$title = $a['title'] ?? '';
	$text  = $a['text'] ?? '';
	return $title || $text ? sprintf( '<div class="nc-head">%s%s%s</div>', $title ? '<h2>' . esc_html( $title ) . '</h2>' : '', $text ? '<p>' . esc_html( $text ) . '</p>' : '', $more ) : '';
}

function nccore_current_id( ?WP_Block $block = null ): int {
	return (int) ( $block->context['postId'] ?? 0 ) ?: (int) get_queried_object_id() ?: (int) get_the_ID();
}

function nccore_button( string $label, string $url, string $class = 'nc-button' ): string {
	return sprintf( '<a class="%s" href="%s">%s</a>', esc_attr( $class ), esc_url( $url ), esc_html( $label ) );
}

function nccore_call_links( string $class = 'nc-link' ): string {
	$html = sprintf( '<a class="%s" href="%s">%s</a>', esc_attr( $class ), esc_url( nccore_phone_link( nccore_business( 'phone' ) ), array( 'tel' ) ), esc_html( nccore_business( 'phone' ) ) );
	$wa   = nccore_whatsapp_link();
	return $wa ? $html . sprintf( '<a class="%s" href="%s" target="_blank" rel="noopener">WhatsApp</a>', esc_attr( $class ), esc_url( $wa ) ) : $html;
}

/** The map data is needed by the 3D map (theme) and the planner (plugin). Printed once. */
function nccore_need_map(): void {
	if ( has_action( 'wp_footer', 'nccore_print_map_config' ) ) {
		return;
	}
	add_action( 'wp_footer', 'nccore_print_map_config', 1 );
	add_action( 'wp_head', 'nccore_preload_map', 2 );
	do_action( 'nccore_map_needed' );
}

/** The map data downloads together with the page. The addresses must match the ones the map asks for. */
function nccore_preload_map(): void {
	foreach ( array( 'land.json', 'buildings.bin', 'routes.json' ) as $file ) {
		printf( '<link rel="preload" as="fetch" crossorigin href="%s">' . "\n", esc_url( NCCORE_URL . 'assets/map/' . $file . '?v=' . nccore_map_version() ) );
	}
}

function nccore_print_map_config(): void {
	printf( '<script type="application/json" id="nccore-map">%s</script>', wp_json_encode( nccore_map_config(), JSON_HEX_TAG | JSON_HEX_AMP ) );
}

function nccore_need_booking_script(): void {
	wp_enqueue_script_module( 'nccore-booking' );
}

/** Small drawings for the steps of the booking form. */
function nccore_step_icon( string $name ): string {
	$paths = array(
		'trip'    => '<circle cx="6" cy="5.5" r="2.5"/><path d="M6 8v5.5a3.5 3.5 0 0 0 3.500 3.500h5"/><circle cx="17.500" cy="17" r="2.800"/>',
		'car'     => '<path d="M3 16.500v-4l2.200-.8L7.500 7h8l3 4.500 2.500.8v4.200h-2.200M14.300 16.500H9.200M4.200 16.500H3"/><circle cx="6.700" cy="16.700" r="2"/><circle cx="16.800" cy="16.700" r="2"/>',
		'you'     => '<circle cx="12" cy="8" r="3.600"/><path d="M4.800 20c.7-3.700 3.600-5.700 7.200-5.700s6.500 2 7.200 5.700"/>',
		'Send'    => '<path d="M21 3.500 3 10.500l6.800 2.700L12.500 20zM9.800 13.200 21 3.500"/>',
		'Payment' => '<rect x="2.800" y="5.500" width="18.400" height="13" rx="2"/><path d="M2.800 10h18.400M6.500 15h4"/>',
		'done'    => '<path d="m5.500 12.500 4.300 4.300L18.500 8"/>',
	);
	return '<svg class="' . ( 'done' === $name ? 'is-check' : 'is-icon' ) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/** The logo for dark and light bands. CSS shows the right one. Pictures can be changed under Business Settings. */
function nccore_render_brand(): string {
	$images = '';
	foreach ( array( 'dark', 'light' ) as $tone ) {
		$size    = wp_get_attachment_image_src( (int) nccore_business( "logo_$tone" ), 'full' );
		$ratio   = $size && $size[2] ? $size[1] / $size[2] : 875 / 128;
		$images .= sprintf( '<img class="is-on-%s" src="%s" alt="" width="%d" height="30">', $tone, esc_url( nccore_logo_url( $tone ) ), (int) round( 30 * $ratio ) );
	}
	return sprintf( '<a %s href="%s" rel="home">%s<span class="sr-only">%s, home</span></a>', get_block_wrapper_attributes( array( 'class' => 'nc-brand' ) ), esc_url( home_url( '/' ) ), $images, esc_html( nccore_business( 'name' ) ) );
}

// Menu links follow the page, even if its address changed after the menu was made, or it was a draft at that time.
foreach ( array( 'core/navigation-link', 'core/navigation-submenu' ) as $nccore_block ) {
	add_filter(
		"render_block_$nccore_block",
		static function ( string $html, array $block ): string {
			$id = (int) ( $block['attrs']['id'] ?? 0 );
			if ( ! $id || 'post-type' !== ( $block['attrs']['kind'] ?? '' ) || 'publish' !== get_post_status( $id ) ) {
				return $html;
			}
			$tag = new WP_HTML_Tag_Processor( $html );
			if ( $tag->next_tag( 'a' ) && ! str_contains( (string) $tag->get_attribute( 'href' ), '#' ) ) {
				$tag->set_attribute( 'href', get_permalink( $id ) );
			}
			return $tag->get_updated_html();
		},
		10,
		2
	);
}

/* ---------- Homepage ---------- */

function nccore_render_ride( array $a ): string {
	nccore_need_map();
	nccore_need_booking_script();
	$routes   = nccore_map_data( 'routes' )['routes'];
	ob_start();
	?>
	<div class="ride-copy">
		<h1><?php echo esc_html( $a['title'] ?: 'Premium chauffeurs across New York' ); ?></h1>
		<?php if ( '' !== $a['headline'] ) : ?><p class="ride-text"><?php echo esc_html( $a['headline'] ); ?></p><?php endif; ?>
		<?php if ( '' !== $a['text'] ) : ?><p class="ride-text"><?php echo esc_html( $a['text'] ); ?></p><?php endif; ?>
	</div>
	<form class="planner" id="booking" action="<?php echo esc_url( nccore_page_url( 'booking' ) ); ?>" aria-label="Plan your ride">
		<fieldset class="modes"><legend class="sr-only">Type of ride</legend>
			<?php foreach ( nccore_form_trips() as $value => $label ) : ?>
				<label><input type="radio" name="trip" value="<?php echo esc_attr( $value ); ?>"<?php checked( 'one-way', $value ); ?>><span><?php echo esc_html( $label ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
		<div class="points">
			<div class="point" data-field><label for="p-pickup">From</label><input id="p-pickup" name="pickup" data-place value="JFK Airport" autocomplete="off" maxlength="200"></div>
			<button class="swap" type="button" data-for="one-way round-trip"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 20V4M4 8l4-4 4 4M16 4v16M12 16l4 4 4-4"/></svg>Swap<span class="sr-only"> pick-up and destination</span></button>
			<div class="point" data-field data-for="one-way round-trip"><label for="p-dropoff">To</label><input id="p-dropoff" name="dropoff" data-place value="Midtown Manhattan" autocomplete="off" maxlength="200"></div>
			<div class="point" data-field data-for="hourly" hidden><label for="p-hours">Hours</label><input id="p-hours" name="hours" type="number" min="<?php echo esc_attr( (string) max( 1, (int) nccore_fees()['min_hours'] ) ); ?>" max="<?php echo esc_attr( nccore_setting( 'booking', 'max_hours' ) ); ?>" value="4" inputmode="numeric"></div>
		</div>
		<div class="when">
			<div data-field><label for="p-date">Date</label><input id="p-date" name="pickup_date" type="date"></div>
			<div data-field><label for="p-time">New York time</label><input id="p-time" name="pickup_time" type="time"></div>
		</div>
		<button class="go" type="submit">Choose a car</button>
		<p class="route-note" role="status"></p>
	</form>
	<p class="ride-miles" aria-hidden="true"><strong><?php echo esc_html( round( $routes['jfk-midtown']['miles'] ) ); ?> miles</strong><span>JFK to Midtown</span></p>
	<?php
	return nccore_wrap( 'ride', (string) ob_get_clean(), 'section', array( 'id' => 'ride' ) );
}

function nccore_render_scene( array $a, string $content ): string {
	nccore_need_map();
	$data = array_filter(
		array(
			'data-view' => $a['view'],
			'data-from' => $a['from'],
			'data-to'   => $a['to'],
			'data-mode' => $a['mode'],
		)
	);
	return nccore_wrap( 'scene' . ( $a['wide'] ? ' scene--wide' : '' ) . ( 'contact' === $a['view'] ? ' scene--contact' : '' ), '<div class="sheet">' . $content . '</div>', 'section', $data );
}

function nccore_render_airports( array $a ): string {
	nccore_need_map();
	$routes = nccore_map_data( 'routes' )['routes'];
	$list   = '';
	foreach ( nccore_airports() as $id => $page ) {
		$miles = round( $routes[ "$id-midtown" ]['miles'] );
		$list .= sprintf(
			'<li><a href="%s" data-air="%s"><strong>%s</strong><span>%s</span><span>%d miles</span></a></li>',
			esc_url( get_permalink( $page ) ),
			esc_attr( $id ),
			esc_html( strtoupper( $id ) ),
			esc_html( nccore_airport_name( $page->ID ) ),
			$miles
		);
	}
	return nccore_wrap( 'airports scene', '<div class="sheet"><h2>' . esc_html( $a['title'] ) . '</h2><ul class="airport-list">' . $list . '</ul>' . ( $a['text'] ? '<p class="small">' . esc_html( $a['text'] ) . '</p>' : '' ) . '</div>', 'section', array( 'id' => 'airports', 'data-view' => 'airports' ) );
}

/* ---------- Vehicles ---------- */

function nccore_render_fleet_finder( array $a ): string {
	$lanes = '';
	$fits  = array_filter( nccore_vehicles(), static fn( $v ) => (int) $v['people'] >= 2 && (int) $v['bags'] >= 2 );
	uasort( $fits, static fn( $a, $b ) => ( $a['people'] + $a['bags'] ) <=> ( $b['people'] + $b['bags'] ) );
	$best = array_key_first( $fits );
	foreach ( nccore_vehicles() as $v ) {
		$lanes .= sprintf(
			'<li class="lane%11$s" data-id="%1$s" data-name="%2$s" data-people="%3$s" data-bags="%4$s">%5$s<button class="lane-pick" type="button" aria-label="Show the %2$s"></button><span class="lane-name" aria-hidden="true">%2$s</span><div class="lane-info"><h3>%2$s</h3><p>%6$s</p><p>%7$s.</p><p class="lane-price">%8$s</p><div class="lane-links"><a class="go" href="%9$s">Request this car</a><a class="nc-link" href="%10$s">Prices and details</a></div></div></li>',
			esc_attr( $v['id'] ),
			esc_attr( $v['name'] ),
			esc_attr( $v['people'] ),
			esc_attr( $v['bags'] ),
			nccore_vehicle_image( $v, 'large', array( 'loading' => 'lazy', 'alt' => 'Black ' . $v['name'] ) ),
			esc_html( $v['text'] ),
			esc_html( $v['class'] . '. ' . nccore_capacity( $v ) ),
			esc_html( '' === $v['hourly'] ? nccore_business( 'on_request' ) : nccore_public_price( $v, 'hourly' ) . ' per hour' ),
			esc_url( nccore_booking_url( array( 'car' => $v['id'] ) ) ),
			esc_url( $v['url'] ),
			$best === $v['id'] ? ' best' : ''
		);
	}
	if ( ! $lanes ) {
		return '';
	}
	$finder = '<div class="finder"><label for="people">People <output id="people-out" for="people">2</output><input id="people" type="range" min="1" max="20" value="2" aria-describedby="nc-fit"></label><label for="bags">Bags <output id="bags-out" for="bags">2</output><input id="bags" type="range" min="0" max="14" value="2" aria-describedby="nc-fit"></label></div><p class="fit" id="nc-fit" role="status"></p>';
	return nccore_wrap( 'cars', '<div class="cars-head"><div><h2>' . esc_html( $a['title'] ) . '</h2>' . ( $a['text'] ? '<p>' . esc_html( $a['text'] ) . '</p>' : '' ) . '</div>' . $finder . '</div><ul class="lanes">' . $lanes . '</ul>', 'section', array( 'id' => 'cars' ) );
}

function nccore_render_vehicles( array $a ): string {
	$vehicles = nccore_vehicles();
	$key      = array( 'airport' => 'jfk_lga', 'daily' => 'daily' )[ $a['price'] ] ?? 'hourly';
	$unit     = array( 'airport' => 'to or from JFK and LaGuardia', 'daily' => 'per day' )[ $a['price'] ] ?? 'per hour';
	$html     = '';
	foreach ( preg_split( '/\R/', $a['items'] ) as $line ) {
		list( $id, $reason ) = array_pad( array_map( 'trim', explode( '|', $line, 2 ) ), 2, '' );
		$v                   = $vehicles[ $id ] ?? null;
		if ( ! $v ) {
			continue;
		}
		$price = '' === $v[ $key ] ? '<strong>' . esc_html( nccore_business( 'on_request' ) ) . '</strong>' : '<strong>' . esc_html( nccore_public_price( $v, $key ) ) . '</strong> <span>' . esc_html( $unit ) . '</span>' . ( 'daily' === $key && nccore_shown_total( $v, 'daily' ) ? '<small>' . esc_html( nccore_shown_total( $v, 'daily' ) . ' ' . nccore_total_words( 'daily' ) ) . '</small>' : '' );
		$html .= sprintf(
			'<li class="nc-car"><a class="nc-car-photo" href="%1$s" tabindex="-1" aria-hidden="true">%2$s</a><div><h3><a href="%1$s">%3$s</a></h3><p>%4$s</p><p class="nc-quiet">%5$s</p></div><div class="nc-car-side"><p class="nc-price">%6$s</p><a class="nc-link" href="%7$s">Request this car<span class="sr-only">: %3$s</span></a></div></li>',
			esc_url( $v['url'] ),
			nccore_vehicle_image( $v, 'medium_large', array( 'loading' => 'lazy', 'alt' => '', 'sizes' => '(max-width: 820px) 100vw, 64vw' ) ),
			esc_html( $v['name'] ),
			esc_html( $reason ?: $v['text'] ),
			esc_html( nccore_capacity( $v ) ),
			$price,
			esc_url( 'daily' === $key ? nccore_page_url( 'contact' ) : nccore_booking_url( array( 'car' => $id ) ) )
		);
	}
	return $html ? nccore_wrap( 'nc-sec nc-cars', nccore_head( $a ) . '<ul class="nc-car-list">' . $html . '</ul><p><a class="nc-link" href="' . esc_url( nccore_page_url( 'fleet' ) ) . '">Compare all vehicles</a></p>' ) : '';
}

function nccore_render_vehicle_photo( array $a ): string {
	$v = nccore_vehicles()[ $a['vehicle'] ] ?? null;
	return $v ? nccore_wrap( 'nc-photo', nccore_vehicle_image( $v, 'large', array( 'loading' => 'lazy', 'alt' => 'Black ' . $v['name'] ) ), 'figure' ) : '';
}

/** The main content of a single vehicle page. */
function nccore_render_vehicle( array $a, string $content, ?WP_Block $block = null ): string {
	$post = nccore_current_id( $block );
	$v    = null;
	foreach ( nccore_vehicles( true ) as $item ) {
		if ( $item['post'] === $post ) {
			$v = $item;
		}
	}
	if ( ! $v ) {
		return '';
	}
	$fees   = nccore_fees();
	$prices = array( 'hourly' => sprintf( 'By the hour, from %d hours', nccore_min_hours( $v ) ), 'daily' => sprintf( 'Full day, up to %d hours', $fees['day_hours'] ), 'jfk_lga' => 'JFK or LaGuardia, one way', 'ewr' => 'Newark, one way', 'teb' => 'Teterboro, one way' );
	$rows   = '';
	foreach ( $prices as $key => $label ) {
		$total = nccore_shown_total( $v, $key );
		$rows .= sprintf( '<div><dt>%s%s</dt><dd%s>%s</dd></div>', esc_html( $label ), $total ? '<small>' . esc_html( $total . ' ' . nccore_total_words( $key ) ) . '</small>' : '', '' === $v[ $key ] ? ' class="is-request"' : '', esc_html( nccore_public_price( $v, $key ) ) );
	}
	$facts = array(
		'Passengers' => '' === $v['people'] ? 'Confirmed by our team' : 'Up to ' . $v['people'],
		'Bags'       => '' === $v['bags'] ? 'Confirmed by our team' : 'Up to ' . $v['bags'],
		'Class'      => $v['class'],
		'Character'  => $v['character'],
		'Best for'   => $v['best'],
	);
	$list  = '';
	foreach ( array_filter( $facts ) as $label => $value ) {
		$list .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
	$extras = '';
	foreach ( array_filter( array_map( 'trim', preg_split( '/\R/', $v['amenities'] ) ) ) as $item ) {
		$extras .= '<li>' . esc_html( $item ) . '</li>';
	}
	$photos = '';
	foreach ( array_filter( explode( ',', $v['gallery'] ) ) as $image ) {
		$photos .= '<li>' . wp_get_attachment_image( (int) $image, 'large', false, array( 'loading' => 'lazy' ) ) . '</li>';
	}
	$all   = array_values( nccore_vehicles() );
	$at    = array_search( $v['id'], array_column( $all, 'id' ), true );
	$other = '';
	foreach ( array( 1, 2, 3 ) as $step ) {
		if ( false !== $at && count( $all ) > $step ) {
			$o      = $all[ ( $at + $step ) % count( $all ) ];
			$other .= $o['id'] . "\n";
		}
	}
	$html  = '<section class="nc-sec nc-spec"><div class="nc-board"><h2>Prices</h2><dl>' . $rows . '</dl><p class="nc-quiet">Per vehicle, in US dollars. ' . esc_html( nccore_price_note() ) . ( nccore_one_price() ? '' : ' <a href="' . esc_url( nccore_page_url( 'rates' ) ) . '#fees">See every fee</a>' ) . '</p>' . '<p class="nc-board-do">' . nccore_button( 'Request this car', nccore_booking_url( array( 'car' => $v['id'] ) ) ) . ' <a class="nc-link" href="' . esc_url( nccore_booking_url( array( 'car' => $v['id'], 'trip' => 'full-day' ) ) ) . '">Request a full day</a></p></div>';
	$html .= '<div class="nc-spec-facts"><h2>At a glance</h2><dl class="nc-facts-list">' . $list . '</dl>' . ( $extras ? '<h3>On board</h3><ul>' . $extras . '</ul>' : '' ) . '<p class="nc-quiet">Photos show typical vehicles. Model year, color and interior can differ. If a particular feature matters to you, mention it in your request.</p></div></section>';
	$html .= $photos ? '<section class="nc-sec nc-gallery"><h2>More photos</h2><ul>' . $photos . '</ul></section>' : '';
	return nccore_wrap( 'nc-vehicle', $html, 'div' ) . nccore_render_vehicles( array( 'title' => 'Other vehicles', 'text' => '', 'price' => 'hourly', 'items' => $other ) );
}

/* ---------- Prices and distances ---------- */

/** "$148.32" beside a base price. Empty when there is no price, totals are off, or the one price already is the total. */
function nccore_shown_total( array $vehicle, string $key ): string {
	if ( nccore_one_price() ) {
		return '';
	}
	$total = '1' === nccore_setting( 'fees', 'show_total' ) ? nccore_total( $vehicle, $key ) : null;
	return null === $total ? '' : nccore_money( $total );
}

/** What a total contains, in a few words. */
function nccore_total_words( string $key ): string {
	return 'daily' === $key && nccore_fees()['day_discount'] > 0 ? 'with fees and discount' : 'with fees';
}

/** The parts of a full day as signed sums for the rate table. */
function nccore_day_part( array $vehicle, string $part ): string {
	if ( '' === $vehicle['daily'] ) {
		return nccore_business( 'on_request' );
	}
	$lines = nccore_day_lines( $vehicle );
	$last  = end( $lines );
	$off   = preg_match( '/^(Full-day discount|Package adjustment)/', $last[0] ) ? $last[1] : 0.0;
	return nccore_money( 'off' === $part ? $off : nccore_lines_total( $lines ) - $off - (float) $vehicle['daily'] );
}

/** What is added to a base price, as one sign. */
function nccore_fee_panel( bool $tolls, string $type = '' ): string {
	$fees   = nccore_fees();
	$number = static fn( float $n ) => rtrim( rtrim( number_format( $n, 2 ), '0' ), '.' ) . '%';
	$rows   = array(
		'Gratuity'  => $fees['gratuity'] > 0 ? $number( $fees['gratuity'] ) : '',
		'Sales tax' => $fees['tax'] > 0 ? $number( $fees['tax'] ) : '',
		'Card fee'  => $fees['card'] > 0 ? $number( $fees['card'] ) : '',
		'Admin fee' => $fees['admin'] > 0 ? nccore_money( $fees['admin'] ) : '',
	);
	if ( $tolls ) {
		foreach ( array( 'toll_jfk_lga' => 'Tolls, JFK and LaGuardia', 'toll_ewr' => 'Tolls, Newark', 'toll_teb' => 'Tolls, Teterboro' ) as $key => $label ) { // phpcs:ignore WordPress.Arrays
			$rows[ $label ] = $fees[ $key ] > 0 ? nccore_money( $fees[ $key ] ) : '';
		}
	}
	if ( in_array( $type, array( 'all', 'daily' ), true ) && $fees['day_discount'] > 0 ) {
		$rows['Full-day discount'] = '-' . $number( $fees['day_discount'] );
	}
	$html = '';
	foreach ( array_filter( $rows ) as $label => $value ) {
		$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
	return $html ? '<div class="nc-fees" id="fees"><div><h3>' . ( 'daily' === $type ? 'How the total is built' : 'Added to every base price' ) . '</h3><p>' . esc_html( 'daily' === $type ? sprintf( 'One full day is up to %d hours in New York City. Sales tax and the card fee are charged on the base price and gratuity together. The discount is taken from the base price. Tolls, parking and extra time are not in this total. Your written quote lists them.', $fees['day_hours'] ) : nccore_business( 'excluded' ) ) . '</p></div><dl>' . $html . '</dl></div>' : '';
}

function nccore_render_rates( array $a ): string {
	$day  = sprintf( 'Up to %d hours', nccore_fees()['day_hours'] );
	$sets = array(
		'all'     => array( 'hourly' => 'Per hour', 'daily' => 'Per day', 'jfk_lga' => 'JFK and LaGuardia', 'ewr' => 'Newark', 'teb' => 'Teterboro' ),
		'airport' => array( 'jfk_lga' => 'JFK and LaGuardia', 'ewr' => 'Newark', 'teb' => 'Teterboro' ),
		'hourly'  => array( 'hourly' => 'Per hour', 'total_hourly' => 'Per hour, with fees', 'min_hours' => 'Minimum' ),
		'daily'   => '1' === nccore_setting( 'fees', 'show_total' ) && ! nccore_one_price() ? array( 'daily' => 'Base price', 'part_fees' => 'Fees', 'part_off' => 'Discount', 'total_daily' => 'Estimated total' ) : array( 'daily' => 'Per day', 'day_hours' => 'Service in one day' ),
		'compare' => array( 'people' => 'Passengers', 'bags' => 'Bags', 'character' => 'Character', 'best' => 'Best for', 'hourly' => 'Per hour' ),
	);
	$type = isset( $sets[ $a['type'] ] ) ? $a['type'] : 'all';
	$cols = $sets[ $type ];
	if ( 'airport' === $type && $a['airport'] ) {
		$key  = nccore_airport_price_key( $a['airport'] );
		$cols = array( $key => 'One way', "total_$key" => 'One way, with fees' );
	}
	if ( '1' !== nccore_setting( 'fees', 'show_total' ) || nccore_one_price() ) {
		$cols = array_filter( $cols, static fn( $key ) => ! str_starts_with( $key, 'total_' ), ARRAY_FILTER_USE_KEY );
	}
	$head = '<th scope="col">Vehicle</th>';
	foreach ( $cols as $label ) {
		$head .= '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	// Hourly, daily and one-way prices are different things, so the wide table names each group.
	$groups  = 'all' === $type ? '<tr class="nc-groups"><td></td><th scope="colgroup">By the hour</th><th scope="colgroup">By the day</th><th scope="colgroup" colspan="3">Airport, one way</th><td></td></tr>' : '';
	$rows    = '';
	$service = array( 'airport' => 'Airport Transfers', 'hourly' => 'Hourly Chauffeur' )[ $type ] ?? '';
	foreach ( nccore_vehicles() as $v ) {
		$cells = '';
		foreach ( $cols as $key => $label ) {
			$under = '';
			$money = in_array( $key, array( 'hourly', 'daily', 'jfk_lga', 'ewr', 'teb' ), true );
			if ( $money ) {
				$value = nccore_public_price( $v, $key );
				$total = 'airport' === $type && 1 < count( $cols ) && ! isset( $cols[ "total_$key" ] ) ? nccore_shown_total( $v, $key ) : '';
				$under = $total ? '<small>' . esc_html( $total ) . ' with fees</small>' : ( 'all' === $type && 'hourly' === $key ? '<small>from ' . nccore_min_hours( $v ) . ' hours</small>' : ( 'all' === $type && 'daily' === $key && nccore_shown_total( $v, 'daily' ) ? '<small>' . esc_html( nccore_shown_total( $v, 'daily' ) . ' ' . nccore_total_words( 'daily' ) ) . '</small>' : '' ) );
			} elseif ( str_starts_with( $key, 'total_' ) ) {
				$value = nccore_shown_total( $v, substr( $key, 6 ) ) ?: nccore_business( 'on_request' );
			} elseif ( str_starts_with( $key, 'part_' ) ) {
				$value = nccore_day_part( $v, substr( $key, 5 ) );
			} elseif ( 'min_hours' === $key ) {
				$value = nccore_min_hours( $v ) . ' hours';
			} elseif ( 'day_hours' === $key ) {
				$value = $day;
			} elseif ( '' === $v[ $key ] ) {
				$value = in_array( $key, array( 'people', 'bags' ), true ) ? 'Confirmed by our team' : '';
			} else {
				$value = $v[ $key ];
			}
			$cells .= sprintf( '<td data-label="%s"%s>%s%s</td>', esc_attr( $label ), $money ? ' class="nc-money' . ( '' === $v[ $key ] ? ' is-request' : '' ) . '"' : ( 'total_daily' === $key ? ' class="nc-sum' . ( '' === $v['daily'] ? ' is-request' : '' ) . '"' : '' ), esc_html( $value ), $under );
		}
		$rows .= sprintf(
			'<tr><th scope="row"><a href="%s">%s</a>%s</th>%s<td class="nc-do"><a class="nc-link" href="%s">Request<span class="sr-only"> the %s</span></a></td></tr>',
			esc_url( $v['url'] ),
			esc_html( $v['name'] ),
			'compare' === $type ? '' : '<span>' . esc_html( nccore_capacity( $v ) ) . '</span>',
			$cells,
			esc_url( 'daily' === $type ? nccore_page_url( 'contact' ) : nccore_booking_url( array( 'car' => $v['id'], 'service' => $service ) ) ),
			esc_html( $v['name'] )
		);
	}
	$note = 'compare' === $type ? '' : '<p class="nc-quiet">' . ( 'airport' === $type ? 'One way, per vehicle, in US dollars.' : 'Per vehicle, in US dollars.' ) . ( nccore_one_price() ? ' ' . esc_html( nccore_price_note() ) : '' ) . '</p>' . ( nccore_one_price() ? '' : nccore_fee_panel( in_array( $type, array( 'all', 'airport' ), true ), $type ) );
	return $rows ? nccore_wrap( "nc-sec nc-rates nc-rates--$type" . ( isset( $cols['min_hours'] ) || isset( $cols['day_hours'] ) || ( 'airport' === $type && $a['airport'] ) ? ' nc-rates--one' : '' ), nccore_head( $a ) . '<table><caption class="sr-only">' . esc_html( $a['title'] ?: 'Prices' ) . '</caption><thead>' . $groups . '<tr>' . $head . '<td></td></tr></thead><tbody>' . $rows . '</tbody></table>' . $note ) : '';
}

function nccore_render_distances( array $a, string $content, ?WP_Block $block = null ): string {
	$id       = nccore_current_id( $block );
	$airports = nccore_airports();
	$areas    = nccore_pages( 'area' );
	$row      = static fn( $url, $name, $miles, $sub = '' ) => '' === $miles ? '' : sprintf( '<li><a href="%s"><span>%s%s</span><span class="nc-miles">%s<small> miles</small></span></a></li>', esc_url( $url ), esc_html( $name ), $sub ? '<small>' . esc_html( $sub ) . '</small>' : '', esc_html( $miles ) );
	$list     = '';
	if ( 'table' === $a['type'] ) {
		$head = '<th scope="col">From</th>';
		foreach ( $airports as $place => $page ) {
			$head .= '<th scope="col"><a href="' . esc_url( get_permalink( $page ) ) . '"><abbr title="' . esc_attr( get_the_title( $page ) ) . '">' . esc_html( strtoupper( $place ) ) . '</abbr></a></th>';
		}
		$rows = '';
		foreach ( $areas as $area ) {
			$rows .= '<tr><th scope="row"><a href="' . esc_url( get_permalink( $area ) ) . '">' . esc_html( get_the_title( $area ) ) . '</a><span>' . esc_html( nccore_field( $area->ID, 'point' ) ) . '</span></th>';
			foreach ( $airports as $place => $page ) {
				$rows .= '<td data-label="' . esc_attr( strtoupper( $place ) ) . '">' . esc_html( nccore_field( $area->ID, "miles_$place" ) ) . '</td>';
			}
			$rows .= '</tr>';
		}
		return $rows ? nccore_wrap( 'nc-sec nc-rates nc-rates--miles', nccore_head( $a ) . '<table><caption class="sr-only">Approximate road miles from each area to each airport</caption><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>' ) : '';
	}
	if ( 'airport' === $a['type'] ) {
		$place = nccore_field( $id, 'place' );
		foreach ( $areas as $area ) {
			$list .= $row( get_permalink( $area ), get_the_title( $area ), $place ? nccore_field( $area->ID, "miles_$place" ) : '', nccore_field( $area->ID, 'point' ) );
		}
	} else {
		$from = 'midtown' === $a['type'] ? ( get_page_by_path( 'manhattan' )->ID ?? 0 ) : $id;
		foreach ( $airports as $place => $page ) {
			$list .= $row( get_permalink( $page ), get_the_title( $page ), nccore_field( $from, "miles_$place" ), nccore_field( $page->ID, 'town' ) );
		}
	}
	return $list ? nccore_wrap( 'nc-sec nc-distances', nccore_head( $a ) . '<ul class="nc-mile-sign">' . $list . '</ul>' ) : '';
}

/* ---------- Questions, links, calls ---------- */

function nccore_render_faq( array $a ): string {
	$html  = '';
	$items = nccore_faqs( $a['topic'] );
	foreach ( $items as $item ) {
		$answer = wpautop( do_shortcode( wp_kses_post( $item->post_content ) ) );
		$html  .= '<details><summary>' . esc_html( $item->post_title ) . '</summary><div>' . $answer . '</div></details>';
		nccore_faq_schema( $item->post_title, $answer );
	}
	if ( ! $html ) {
		return '';
	}
	$general = ! str_starts_with( $a['topic'], 'page-' );
	$more    = $general ? '' : sprintf( '<p>Need something else? <a href="%s">Contact us</a> or read the <a href="%s">full FAQ</a>.</p>', esc_url( nccore_page_url( 'contact' ) ), esc_url( nccore_page_url( 'faq' ) ) );
	return nccore_wrap( 'nc-sec nc-faq' . ( $general ? ' nc-faq--topic' : '' ), nccore_head( $a, $more ) . '<div class="nc-faq-list">' . $html . '</div>', 'section', array( 'id' => sanitize_title( $a['title'] ) ) );
}

function nccore_render_page_links( array $a, string $content, ?WP_Block $block = null ): string {
	$current = nccore_current_id( $block );
	$links   = array();
	if ( $a['group'] ) {
		foreach ( nccore_pages( $a['group'] ) as $page ) {
			$links[] = array( $page->ID, get_permalink( $page ), get_the_title( $page ), nccore_field( $page->ID, 'short' ) );
		}
	} else {
		foreach ( array_filter( array_map( 'trim', preg_split( '/\R/', $a['pages'] ) ) ) as $line ) {
			list( $slug, $label, $text ) = array_pad( array_map( 'trim', explode( '|', $line, 3 ) ), 3, '' );
			$page                        = get_page_by_path( trim( $slug, '/' ) );
			if ( $page && 'publish' === $page->post_status ) {
				$links[] = array( $page->ID, get_permalink( $page ), $label ?: get_the_title( $page ), $text ?: nccore_field( $page->ID, 'short' ) );
			}
		}
	}
	$html = '';
	foreach ( $links as list( $id, $url, $label, $text ) ) {
		if ( $id === $current ) {
			continue;
		}
		$photo = '';
		if ( 'exits' === $a['look'] && 'service' === $a['group'] ) {
			$car   = nccore_vehicles()[ nccore_field( $id, 'vehicle' ) ] ?? null;
			$photo = $car ? nccore_vehicle_image( $car, 'medium_large', array( 'loading' => 'lazy', 'alt' => '', 'sizes' => '40vw' ) ) : '';
		}
		$near  = 'exits' === $a['look'] ? nccore_field( $id, 'near' ) : '';
		$code  = 'airport' === nccore_field( $id, 'type' ) ? strtoupper( nccore_field( $id, 'place' ) ) : '';
		$html .= sprintf(
			'<li><a href="%s">%s<span class="nc-link-name">%s</span>%s%s</a></li>',
			esc_url( $url ),
			$photo . ( $code && 'compact' !== $a['look'] ? '<span class="nc-code">' . esc_html( $code ) . '</span>' : '' ),
			esc_html( $code && 'compact' !== $a['look'] ? nccore_airport_name( $id ) : $label ),
			'compact' === $a['look'] || ! $text ? '' : '<span class="nc-link-text">' . esc_html( $text ) . '</span>',
			$near ? '<span class="nc-quiet">' . esc_html( $near ) . '</span>' : ''
		);
	}
	if ( ! $html ) {
		return '';
	}
	if ( 'compact' === $a['look'] ) {
		return nccore_wrap( 'nc-signs', $html, 'ul' );
	}
	return nccore_wrap( "nc-sec nc-links nc-links--{$a['look']}" . ( $a['group'] ? " nc-links--{$a['group']}" : '' ), nccore_head( $a ) . '<ul>' . $html . '</ul>' );
}

function nccore_render_cta( array $a, string $content, ?WP_Block $block = null ): string {
	$id   = nccore_current_id( $block );
	$args = 'service' === nccore_field( $id, 'type' ) ? array( 'service' => html_entity_decode( get_the_title( $id ) ) ) : ( 'airport' === nccore_field( $id, 'type' ) ? array( 'service' => 'Airport Transfers' ) : array() );
	return nccore_wrap( 'nc-sec nc-cta', '<div><h2>' . esc_html( $a['title'] ) . '</h2><p>' . esc_html( $a['text'] ) . '</p></div><div class="nc-cta-actions">' . nccore_button( 'Book your ride', nccore_booking_url( $args ), 'nc-button nc-button--dark' ) . nccore_call_links() . '</div>' );
}

function nccore_render_book_button( array $a ): string {
	return nccore_wrap( 'nc-button-row', nccore_button( $a['label'], nccore_page_url( 'booking' ), 'go' ), 'p' );
}

/** Social profiles in footer order: key => [ name, official brand icon path on a 24 px grid ]. Icons: Simple Icons, CC0. */
function nccore_social_networks(): array {
	return array(
		'instagram' => array( 'Instagram', 'M7.0301.084c-1.2768.0602-2.1487.264-2.911.5634-.7888.3075-1.4575.72-2.1228 1.3877-.6652.6677-1.075 1.3368-1.3802 2.127-.2954.7638-.4956 1.6365-.552 2.914-.0564 1.2775-.0689 1.6882-.0626 4.947.0062 3.2586.0206 3.6671.0825 4.9473.061 1.2765.264 2.1482.5635 2.9107.308.7889.72 1.4573 1.388 2.1228.6679.6655 1.3365 1.0743 2.1285 1.38.7632.295 1.6361.4961 2.9134.552 1.2773.056 1.6884.069 4.9462.0627 3.2578-.0062 3.668-.0207 4.9478-.0814 1.28-.0607 2.147-.2652 2.9098-.5633.7889-.3086 1.4578-.72 2.1228-1.3881.665-.6682 1.0745-1.3378 1.3795-2.1284.2957-.7632.4966-1.636.552-2.9124.056-1.2809.0692-1.6898.063-4.948-.0063-3.2583-.021-3.6668-.0817-4.9465-.0607-1.2797-.264-2.1487-.5633-2.9117-.3084-.7889-.72-1.4568-1.3876-2.1228C21.2982 1.33 20.628.9208 19.8378.6165 19.074.321 18.2017.1197 16.9244.0645 15.6471.0093 15.236-.005 11.977.0014 8.718.0076 8.31.0215 7.0301.0839m.1402 21.6932c-1.17-.0509-1.8053-.2453-2.2287-.408-.5606-.216-.96-.4771-1.3819-.895-.422-.4178-.6811-.8186-.9-1.378-.1644-.4234-.3624-1.058-.4171-2.228-.0595-1.2645-.072-1.6442-.079-4.848-.007-3.2037.0053-3.583.0607-4.848.05-1.169.2456-1.805.408-2.2282.216-.5613.4762-.96.895-1.3816.4188-.4217.8184-.6814 1.3783-.9003.423-.1651 1.0575-.3614 2.227-.4171 1.2655-.06 1.6447-.072 4.848-.079 3.2033-.007 3.5835.005 4.8495.0608 1.169.0508 1.8053.2445 2.228.408.5608.216.96.4754 1.3816.895.4217.4194.6816.8176.9005 1.3787.1653.4217.3617 1.056.4169 2.2263.0602 1.2655.0739 1.645.0796 4.848.0058 3.203-.0055 3.5834-.061 4.848-.051 1.17-.245 1.8055-.408 2.2294-.216.5604-.4763.96-.8954 1.3814-.419.4215-.8181.6811-1.3783.9-.4224.1649-1.0577.3617-2.2262.4174-1.2656.0595-1.6448.072-4.8493.079-3.2045.007-3.5825-.006-4.848-.0608M16.953 5.5864A1.44 1.44 0 1 0 18.39 4.144a1.44 1.44 0 0 0-1.437 1.4424M5.8385 12.012c.0067 3.4032 2.7706 6.1557 6.173 6.1493 3.4026-.0065 6.157-2.7701 6.1506-6.1733-.0065-3.4032-2.771-6.1565-6.174-6.1498-3.403.0067-6.156 2.771-6.1496 6.1738M8 12.0077a4 4 0 1 1 4.008 3.9921A3.9996 3.9996 0 0 1 8 12.0077' ),
		'facebook' => array( 'Facebook', 'M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z' ),
		'linkedin' => array( 'LinkedIn', 'M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z' ),
		'x' => array( 'X (Twitter)', 'M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z' ),
		'pinterest' => array( 'Pinterest', 'M12.017 0C5.396 0 .029 5.367.029 11.987c0 5.079 3.158 9.417 7.618 11.162-.105-.949-.199-2.403.041-3.439.219-.937 1.406-5.957 1.406-5.957s-.359-.72-.359-1.781c0-1.663.967-2.911 2.168-2.911 1.024 0 1.518.769 1.518 1.688 0 1.029-.653 2.567-.992 3.992-.285 1.193.6 2.165 1.775 2.165 2.128 0 3.768-2.245 3.768-5.487 0-2.861-2.063-4.869-5.008-4.869-3.41 0-5.409 2.562-5.409 5.199 0 1.033.394 2.143.889 2.741.099.12.112.225.085.345-.09.375-.293 1.199-.334 1.363-.053.225-.172.271-.401.165-1.495-.69-2.433-2.878-2.433-4.646 0-3.776 2.748-7.252 7.92-7.252 4.158 0 7.392 2.967 7.392 6.923 0 4.135-2.607 7.462-6.233 7.462-1.214 0-2.354-.629-2.758-1.379l-.749 2.848c-.269 1.045-1.004 2.352-1.498 3.146 1.123.345 2.306.535 3.55.535 6.607 0 11.985-5.365 11.985-11.987C23.97 5.39 18.592.026 11.985.026L12.017 0z' ),
		'threads' => array( 'Threads', 'M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.164 1.43 1.783 3.631 2.698 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32L7.734 7.847c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.321.142 1.49.7 2.58 1.761 3.154 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65Zm1.003-11.69c-.242 0-.487.007-.739.021-1.836.103-2.98.946-2.916 2.143.067 1.256 1.452 1.839 2.784 1.767 1.224-.065 2.818-.543 3.086-3.71a10.5 10.5 0 0 0-2.215-.221z' ),
	);
}

function nccore_render_contact_details( array $a ): string {
	$html = '<address>' . nccore_call_links() . sprintf( '<a class="nc-link" href="mailto:%1$s">%1$s</a>', esc_attr( nccore_business( 'email' ) ) ) . '<span>' . esc_html( nccore_address() ) . '</span><span>' . esc_html( nccore_business( 'hours' ) ) . '</span>' . ( nccore_business( 'licence' ) ? '<span>' . esc_html( nccore_business( 'licence' ) ) . '</span>' : '' ) . '</address>';
	if ( $a['social'] ) {
		$social = '';
		foreach ( nccore_social_networks() as $key => list( $label, $icon ) ) {
			$url = nccore_business( $key );
			if ( $url ) {
				$social .= sprintf( '<li><a class="nc-social-link nc-social--%1$s" href="%2$s" target="_blank" rel="noopener noreferrer" title="%3$s"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="%4$s"/></svg><span class="sr-only">%3$s (opens in a new tab)</span></a></li>', esc_attr( $key ), esc_url( $url ), esc_html( $label ), esc_attr( $icon ) );
			}
		}
		$html .= $social ? '<ul class="nc-social" aria-label="' . esc_attr( nccore_business( 'name_text' ) ) . ' on social media">' . $social . '</ul>' : '';
	}
	return nccore_wrap( 'nc-contact-details', $html, 'div' );
}

function nccore_render_latest_posts( array $a ): string {
	$html = '';
	foreach ( get_posts( array( 'numberposts' => max( 1, min( 12, (int) $a['count'] ) ), 'post__not_in' => array( (int) get_queried_object_id() ) ) ) as $post ) { // phpcs:ignore WordPressVIPMinimum
		$html .= nccore_post_item( $post );
	}
	return $html ? nccore_wrap( 'nc-sec nc-posts', nccore_head( $a ) . '<ul>' . $html . '</ul><p><a class="nc-link" href="' . esc_url( nccore_page_url( 'blog' ) ) . '">All articles</a></p>' ) : '';
}

function nccore_post_item( WP_Post $post ): string {
	$category = get_the_category( $post->ID )[0]->name ?? '';
	return sprintf( '<li><a href="%s"><span class="nc-link-name">%s</span><span class="nc-link-text">%s</span><span class="nc-quiet">%s</span></a></li>', esc_url( get_permalink( $post ) ), esc_html( get_the_title( $post ) ), esc_html( $post->post_excerpt ), esc_html( $category ) );
}

/* ---------- Page top, index, header and footer pieces ---------- */

/** Breadcrumb trail as [ label, url ]. Also used for search data. */
function nccore_trail( int $id ): array {
	$trail   = array( array( 'Home', home_url( '/' ) ) );
	$parents = array(
		'service' => 'services',
		'area'    => 'service-areas',
		'airport' => 'service-areas',
		'rates'   => 'rates',
	);
	$parent  = $parents[ nccore_field( $id, 'type' ) ] ?? '';
	if ( 'nccore_vehicle' === get_post_type( $id ) ) {
		$parent = 'fleet';
	} elseif ( 'post' === get_post_type( $id ) ) {
		$parent = 'blog';
	}
	$page = $parent ? get_page_by_path( $parent ) : null;
	if ( $page && $page->ID !== $id ) {
		$trail[] = array( get_the_title( $page ), get_permalink( $page ) );
	}
	$trail[] = array( get_the_title( $id ), get_permalink( $id ) );
	return $trail;
}

function nccore_breadcrumbs( array $trail ): string {
	$html = '';
	$last = count( $trail ) - 1;
	foreach ( $trail as $i => list( $label, $url ) ) {
		$html .= $i === $last ? '<li aria-current="page">' . esc_html( html_entity_decode( $label ) ) . '</li>' : '<li><a href="' . esc_url( $url ) . '">' . esc_html( html_entity_decode( $label ) ) . '</a></li>';
	}
	return '<nav class="nc-crumbs" aria-label="Breadcrumb"><ol>' . $html . '</ol></nav>';
}

function nccore_render_page_hero( array $a, string $content, ?WP_Block $block = null ): string {
	if ( is_category() || is_tag() || is_date() || is_search() || is_404() ) {
		$title = is_search() ? sprintf( 'Search: %s', get_search_query( false ) ) : ( is_404() ? 'This address is not on our map' : single_term_title( '', false ) );
		$lead  = is_404() ? 'The page may have moved. Try one of these, or call us.' : ( is_category() ? wp_strip_all_tags( category_description() ) : '' );
		$trail = array( array( 'Home', home_url( '/' ) ), array( 'Blog', nccore_page_url( 'blog' ) ), array( (string) $title, '' ) );
		return nccore_wrap( 'nc-hero', '<div class="nc-hero-text">' . ( is_category() ? nccore_breadcrumbs( $trail ) : '' ) . '<h1>' . esc_html( (string) $title ) . '</h1>' . ( $lead ? '<p class="nc-lead">' . esc_html( $lead ) . '</p>' : '' ) . '</div>', 'header' );
	}
	$id = is_home() ? (int) get_option( 'page_for_posts' ) : nccore_current_id( $block );
	if ( ! $id ) {
		return '';
	}
	$type  = get_post_type( $id );
	$kind  = nccore_field( $id, 'type' );
	$place = nccore_field( $id, 'place' );
	$h1    = nccore_field( $id, 'h1' ) ?: get_the_title( $id );
	$lead  = get_post_field( 'post_excerpt', $id );
	$media = '';
	$look  = 'plain';
	$links = '';
	$args  = array();
	if ( 'nccore_vehicle' === $type ) {
		$look  = 'car nc-hero--vehicle';
		$media = get_the_post_thumbnail( $id, 'full', array( 'alt' => 'Black ' . get_the_title( $id ), 'fetchpriority' => 'high', 'loading' => 'eager', 'sizes' => '(max-width: 820px) 100vw, 70vw' ) );
		$note  = nccore_field( $id, 'photo_note' );
		$media .= $note ? '<figcaption class="nc-quiet">' . esc_html( $note ) . '</figcaption>' : '';
		$args  = array( 'car' => nccore_field( $id, 'booking_id' ) );
	} elseif ( 'post' !== $type && $place ) {
		$look  = 'map';
		$media = nccore_map_figure( $place, $id );
		$args  = 'airport' === $kind ? array( 'service' => 'Airport Transfers' ) : array();
	} elseif ( has_post_thumbnail( $id ) ) {
		$look  = 'car';
		$media = get_the_post_thumbnail( $id, 'full', array( 'fetchpriority' => 'high', 'loading' => 'eager', 'sizes' => '(max-width: 820px) 100vw, 60vw' ) );
	} elseif ( isset( nccore_vehicles()[ nccore_field( $id, 'vehicle' ) ] ) && 'post' !== $type ) {
		$look  = 'car';
		$car   = nccore_vehicles()[ nccore_field( $id, 'vehicle' ) ];
		$media = nccore_vehicle_image( $car, 'full', array( 'alt' => 'Black ' . $car['name'], 'fetchpriority' => 'high', 'loading' => 'eager', 'sizes' => '(max-width: 820px) 100vw, 60vw' ) );
		$args  = 'service' === $kind ? array( 'service' => html_entity_decode( get_the_title( $id ) ), 'car' => $car['id'] ) : array();
	}
	$slug = get_post_field( 'post_name', $id );
	if ( ! in_array( $slug, array( 'booking', 'contact' ), true ) && ! in_array( $kind, array( 'policy' ), true ) && 'post' !== $type && ! is_home() ) {
		$links = '<p class="nc-hero-actions">' . nccore_button( 'nccore_vehicle' === $type ? 'Request this car' : 'Book your ride', nccore_booking_url( $args ) ) . sprintf( '<a class="nc-link" href="%s">Call %s</a>', esc_url( nccore_phone_link( nccore_business( 'phone' ) ), array( 'tel' ) ), esc_html( nccore_business( 'phone' ) ) ) . '</p>';
	}
	$meta = '';
	if ( 'post' === $type ) {
		$category = get_the_category( $id )[0] ?? null;
		$meta     = '<p class="nc-quiet">' . ( $category ? '<a href="' . esc_url( get_category_link( $category ) ) . '">' . esc_html( $category->name ) . '</a>, ' : '' ) . '<time datetime="' . esc_attr( get_the_date( 'c', $id ) ) . '">' . esc_html( get_the_date( '', $id ) ) . '</time></p>';
	}
	$look .= mb_strlen( $h1 ) > 34 ? ' nc-hero--long' : '';
	return nccore_wrap( "nc-hero nc-hero--$look", '<div class="nc-hero-text">' . nccore_breadcrumbs( nccore_trail( $id ) ) . '<h1>' . esc_html( $h1 ) . '</h1>' . ( $lead ? '<p class="nc-lead">' . esc_html( $lead ) . '</p>' : '' ) . $meta . $links . '</div>' . ( $media ? ( str_starts_with( $look, 'map' ) ? $media : '<figure class="nc-hero-photo">' . $media . '</figure>' ) : '' ), 'header' );
}

/** Adds an ID to every second-level heading, so the index and links like /terms/#prices work. */
add_filter(
	'render_block_core/heading',
	static function ( string $html, array $block ): string {
		if ( 2 !== (int) ( $block['attrs']['level'] ?? 2 ) || preg_match( '/^\s*<h2[^>]*\sid=/', $html ) ) {
			return $html;
		}
		return preg_replace( '/<h2/', '<h2 id="' . esc_attr( sanitize_title( wp_strip_all_tags( $html ) ) ) . '"', $html, 1 );
	},
	10,
	2
);

function nccore_render_page_index( array $a, string $content, ?WP_Block $block = null ): string {
	$post = get_post( nccore_current_id( $block ) );
	if ( ! $post || ( 'post' !== $post->post_type && ! nccore_is_text_page( $post ) ) ) {
		return '';
	}
	$links = '';
	$walk  = static function ( array $blocks ) use ( &$walk, &$links ): void {
		foreach ( $blocks as $b ) {
			$title = '';
			if ( 'core/heading' === $b['blockName'] && 2 === (int) ( $b['attrs']['level'] ?? 2 ) ) {
				$title = trim( wp_strip_all_tags( $b['innerHTML'] ) );
			} elseif ( 'nyc-comfort/faq' === $b['blockName'] && '' !== ( $b['attrs']['title'] ?? '' ) && nccore_faqs( $b['attrs']['topic'] ?? '' ) ) {
				$title = $b['attrs']['title'];
			}
			if ( '' !== $title ) {
				$links .= '<li><a href="#' . esc_attr( sanitize_title( $title ) ) . '">' . esc_html( html_entity_decode( $title ) ) . '</a></li>';
			}
			$walk( $b['innerBlocks'] );
		}
	};
	$walk( parse_blocks( $post->post_content ) );
	return substr_count( $links, '<li>' ) < 3 ? '' : nccore_wrap( 'nc-index', '<p id="nc-index-title">On this page</p><ul>' . $links . '</ul>', 'nav', array( 'aria-labelledby' => 'nc-index-title' ) );
}

function nccore_render_header_actions(): string {
	return nccore_wrap( 'nc-header-actions', sprintf( '<a class="nc-phone" href="%s"><span class="sr-only">Call </span>%s</a>', esc_url( nccore_phone_link( nccore_business( 'phone' ) ), array( 'tel' ) ), esc_html( nccore_business( 'phone' ) ) ) . nccore_button( 'Book', nccore_page_url( 'booking' ), 'nc-button nc-button--small' ), 'div' );
}

function nccore_render_map_credit(): string {
	return nccore_wrap( 'nc-credit', sprintf( '© %s %s. Map: buildings from <a href="https://opendata.cityofnewyork.us/">NYC Open Data</a>, coastlines from the US Census Bureau, routes and places © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>. Distances are approximate.', esc_html( nccore_now()->format( 'Y' ) ), esc_html( nccore_business( 'name' ) ) ), 'p' );
}

/* ---------- Forms ---------- */

/** One labelled input. */
function nccore_input( string $name, string $label, string $type = 'text', array $attr = array(), string $class = '' ): string {
	$html = '';
	foreach ( $attr as $key => $value ) {
		$html .= true === $value ? " $key" : sprintf( ' %s="%s"', $key, esc_attr( (string) $value ) );
	}
	return sprintf( '<div class="nc-input %1$s" data-field="%2$s"><label for="f-%2$s">%3$s</label><input id="f-%2$s" name="%2$s" type="%4$s"%5$s></div>', esc_attr( $class ), esc_attr( $name ), esc_html( $label ), esc_attr( $type ), $html );
}

/** Parts shared by both forms: spam trap, signed time, optional Turnstile. */
function nccore_form_parts(): string {
	$html = '<div class="nc-trap" aria-hidden="true"><label for="f-website">Leave this empty</label><input id="f-website" name="website" type="text" tabindex="-1" autocomplete="off"></div><input type="hidden" name="stamp" value="' . esc_attr( nccore_form_stamp() ) . '">';
	if ( nccore_private_test() ) {
		$html .= '<input type="hidden" name="nc_test" value="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><p class="nc-quiet"><strong>Private test.</strong> Only you see this form. It writes only to ' . esc_html( implode( ' or ', nccore_test_addresses() ) ) . '.</p>';
	}
	if ( nccore_turnstile_on() ) {
		wp_enqueue_script( 'nccore-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		$html .= '<div class="cf-turnstile" data-sitekey="' . esc_attr( nccore_setting( 'booking', 'turnstile_site' ) ) . '"></div>';
	}
	return $html;
}

function nccore_closed_message(): string {
	return nccore_taking_requests() || nccore_private_test() ? '' : '<div class="nc-closed"><h2>Call us to book</h2><p>Online requests are closed at the moment. We still take bookings by phone and WhatsApp.</p><p>' . nccore_call_links() . '</p></div>';
}

function nccore_noscript(): string {
	return '<noscript><p class="nc-form-message is-error">This form needs JavaScript. You can also call ' . esc_html( nccore_business( 'phone' ) ) . ' or write to ' . esc_html( nccore_business( 'email' ) ) . '.</p></noscript>';
}

function nccore_render_booking_form(): string {
	$paid = nccore_pay_result();
	if ( $paid ) {
		nccore_need_booking_script();
		return nccore_wrap( 'nc-booking', $paid );
	}
	$closed = nccore_closed_message();
	if ( $closed ) {
		return nccore_wrap( 'nc-booking', $closed );
	}
	nccore_need_map();
	nccore_need_booking_script();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- links such as /booking/?car=… only preselect a choice.
	$car     = isset( $_GET['car'] ) && is_string( $_GET['car'] ) ? sanitize_key( wp_unslash( $_GET['car'] ) ) : '';
	$service = isset( $_GET['service'] ) && is_string( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : '';
	$trip    = isset( $_GET['trip'] ) && is_string( $_GET['trip'] ) ? sanitize_key( wp_unslash( $_GET['trip'] ) ) : '';
	$trip    = isset( nccore_form_trips()[ $trip ] ) ? $trip : ( 'Hourly Chauffeur' === $service ? 'hourly' : 'one-way' );
	// phpcs:enable
	$vehicles = nccore_vehicles();
	$services = sprintf( '<option value=""%s>Not sure yet</option>', selected( $service, '', false ) );
	foreach ( nccore_services() as $name ) {
		$services .= sprintf( '<option%s>%s</option>', selected( $service, $name, false ), esc_html( $name ) );
	}
	$cars = '';
	foreach ( $vehicles as $v ) {
		$prices = array();
		foreach ( array( 'hourly', 'per_mile', 'min_fare', 'jfk_lga', 'ewr', 'teb' ) as $key ) {
			$prices[ $key ] = $v[ $key ];
		}
		$cars .= sprintf(
			'<label class="nc-pick"><input type="radio" name="vehicle" value="%1$s" data-name="%2$s" data-people="%3$s" data-bags="%4$s" data-min="%10$d" data-prices="%5$s"%6$s>%7$s<span class="nc-pick-text"><strong>%2$s</strong><small>%8$s</small><small class="nc-pick-fit" hidden></small></span><span class="nc-pick-price" data-price>%9$s</span></label>',
			esc_attr( $v['id'] ),
			esc_attr( $v['name'] ),
			esc_attr( $v['people'] ),
			esc_attr( $v['bags'] ),
			esc_attr( (string) wp_json_encode( $prices ) ),
			checked( $car, $v['id'], false ) . ( preg_match( '/limo/i', $v['class'] . ' ' . $v['name'] ) ? ' data-limo' : '' ),
			nccore_vehicle_image( $v, 'medium', array( 'alt' => '', 'loading' => 'lazy', 'sizes' => '140px' ) ),
			esc_html( nccore_capacity( $v ) ),
			esc_html( '' === $v['hourly'] ? nccore_business( 'on_request' ) : nccore_public_price( $v, 'hourly' ) . ' per hour' ),
			nccore_min_hours( $v )
		);
	}
	$fees      = nccore_fees();
	$pay       = nccore_pay_on( nccore_private_test() );
	$last_step = $pay ? 'Payment' : 'Send';
	$max_hours = nccore_setting( 'booking', 'max_hours' );
	ob_start();
	?>
	<form class="nc-form" id="booking" data-type="booking" data-endpoint="<?php echo esc_url( rest_url( 'nyc/v1/request' ) ); ?>" data-request="<?php echo esc_attr( nccore_business( 'on_request' ) ); ?>" data-fees="<?php echo esc_attr( (string) wp_json_encode( $fees + array( 'show' => '1' === nccore_setting( 'fees', 'show_total' ), 'one' => nccore_one_price() ) ) ); ?>" data-pay="<?php echo $pay ? '1' : ''; ?>" data-stops="<?php echo esc_attr( (string) NCCORE_MAX_STOPS ); ?>" data-whatsapp="<?php echo esc_attr( preg_replace( '/\D/', '', nccore_business( 'whatsapp' ) ) ); ?>" novalidate>
		<nav class="nc-progress" aria-label="Steps of this form">
			<ol>
				<?php
				foreach ( array( 'trip' => 'Trip', 'car' => 'Car', 'you' => 'Details', 'pay' => $last_step ) as $id => $label ) {
					printf( '<li><a href="#%s"><span class="nc-dot">%s</span><span>%s</span></a></li>', esc_attr( $id ), nccore_step_icon( 'pay' === $id ? $last_step : $id ) . nccore_step_icon( 'done' ), esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				}
				?>
			</ol>
			<p class="nc-now" aria-hidden="true"></p>
		</nav>
		<fieldset class="nc-step" id="trip">
			<legend><h2>Your trip</h2></legend>
			<p class="nc-lead">Type an address, hotel or airport and choose it from the matches.</p>
			<div class="nc-modes" role="radiogroup" aria-label="Type of ride">
				<?php foreach ( nccore_form_trips() as $value => $label ) : ?>
					<label><input type="radio" name="trip" value="<?php echo esc_attr( $value ); ?>"<?php checked( $trip, $value ); ?>><span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<div class="nc-points">
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput -- nccore_input escapes its parts.
				echo nccore_input( 'pickup', 'Pick-up', 'text', array( 'data-place' => true, 'maxlength' => 200, 'autocomplete' => 'off', 'placeholder' => 'Address, airport or hotel', 'required' => true ) );
				echo nccore_input( 'dropoff', 'Destination', 'text', array( 'data-place' => true, 'maxlength' => 200, 'autocomplete' => 'off', 'placeholder' => 'Address, airport or hotel' ) );
				?>
			</div>
			<div class="nc-stops" data-field="stops"></div>
			<p class="nc-stops-add"><button class="nc-link" type="button" data-add-stop hidden>Add a stop on the way</button></p>
			<p class="route-note" role="status"></p>
			<div class="nc-row">
				<?php
				echo nccore_input( 'pickup_date', 'Pick-up date', 'date', array( 'required' => true ) );
				echo nccore_input( 'pickup_time', 'Pick-up time in New York', 'time', array( 'required' => true, 'value' => '10:00' ) );
				echo nccore_input( 'hours', 'Number of hours', 'number', array( 'min' => max( 1, (int) $fees['min_hours'] ), 'max' => $max_hours, 'value' => 4, 'inputmode' => 'numeric', 'data-for' => 'hourly' ) );
				?>
			</div>
			<div class="nc-row" data-for="round-trip" hidden>
				<?php
				echo nccore_input( 'return_date', 'Return date', 'date' );
				echo nccore_input( 'return_time', 'Return time, if you know it', 'time' );
				?>
			</div>
			<div class="nc-row">
				<?php
				echo nccore_input( 'passengers', 'Passengers', 'number', array( 'min' => 1, 'max' => 500, 'value' => 2, 'inputmode' => 'numeric', 'required' => true ) );
				echo nccore_input( 'bags', 'Bags', 'number', array( 'min' => 0, 'max' => 500, 'value' => 2, 'inputmode' => 'numeric' ) );
				echo nccore_input( 'flight', 'Airline and flight', 'text', array( 'placeholder' => 'If you fly', 'maxlength' => 60, 'autocomplete' => 'off' ) );
				?>
			</div>
			<p class="nc-next"><button class="nc-button" type="button" data-next="car">Choose a car</button></p>
		</fieldset>
		<fieldset class="nc-step" id="car" data-field="vehicle">
			<legend><h2>Your car</h2></legend>
			<p class="nc-fit" role="status"></p>
			<div class="nc-picks"><?php echo $cars; ?></div>
			<p class="nc-next"><button class="nc-button" type="button" data-next="you">Add your details</button><button class="nc-link" type="button" data-next="trip">Back</button></p>
		</fieldset>
		<fieldset class="nc-step" id="you">
			<legend><h2>Your details</h2></legend>
			<p class="nc-lead">We use these only for this ride.</p>
			<div class="nc-row">
				<?php
				echo nccore_input( 'name', 'Full name', 'text', array( 'maxlength' => 200, 'autocomplete' => 'name', 'required' => true ) );
				echo nccore_input( 'phone', 'Phone or WhatsApp', 'tel', array( 'maxlength' => 40, 'autocomplete' => 'tel', 'required' => true ) );
				?>
			</div>
			<?php
			echo nccore_input( 'email', 'Email, for your confirmation', 'email', array( 'maxlength' => 200, 'autocomplete' => 'email', 'required' => true ) );
			?>
			<div class="nc-seats" role="group" aria-labelledby="f-seats-title">
				<h3 id="f-seats-title">Child seats<?php echo $fees['seat_price'] > 0 ? ', ' . esc_html( nccore_price( (string) $fees['seat_price'] ) ) . ' each' : ''; ?></h3>
				<?php foreach ( NCCORE_SEATS as $value => $label ) : ?>
					<label class="nc-check"><input type="checkbox" name="seats" value="<?php echo esc_attr( $value ); ?>"><span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<details class="nc-more"><summary>Ride preferences</summary>
				<div class="nc-row">
					<?php foreach ( nccore_preferences() as $key => list( $label, $choices ) ) : ?>
						<div class="nc-input" data-field="<?php echo esc_attr( $key ); ?>"><label for="f-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><select id="f-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>"><option value="">Ask me in the car</option>
						<?php foreach ( $choices as $choice ) : ?>
							<option><?php echo esc_html( $choice ); ?></option>
						<?php endforeach; ?>
						</select></div>
					<?php endforeach; ?>
					<div class="nc-input" data-field="service"><label for="f-service">Service</label><select id="f-service" name="service"><?php echo $services; ?></select></div>
				</div>
			</details>
			<div class="nc-input" data-field="notes"><label for="f-notes">Notes for your chauffeur, such as a name sign</label><textarea id="f-notes" name="notes" rows="3" maxlength="3000"></textarea></div>
			<p class="nc-next"><button class="nc-button" type="button" data-next="pay"><?php echo $pay ? 'Go to payment' : 'Check and send'; ?></button><button class="nc-link" type="button" data-next="car">Back</button></p>
		</fieldset>
		<fieldset class="nc-step" id="pay">
			<legend><h2><?php echo $pay ? 'Pay by card' : 'Check and send'; ?></h2></legend>
			<dl class="nc-review"></dl>
			<p class="nc-pay-total"><span>Final price</span><strong></strong></p>
			<p class="nc-pay-note"></p>
			<?php if ( nccore_promos() ) : ?>
				<div class="nc-promo">
					<?php echo nccore_input( 'promo', 'Promo code', 'text', array( 'maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'data-endpoint' => rest_url( 'nyc/v1/promo' ) ) ); ?>
					<button class="nc-button nc-button--quiet" type="button" data-promo>Apply</button>
					<p class="nc-promo-note" role="status"></p>
				</div>
			<?php endif; ?>
			<p class="nc-cancel" data-limo="<?php echo esc_attr( nccore_setting( 'fees', 'cancel_limo' ) ); ?>" data-other="<?php echo esc_attr( nccore_setting( 'fees', 'cancel_hours' ) ); ?>" data-fee="<?php echo esc_attr( nccore_setting( 'fees', 'cancel_fee' ) ); ?>"></p>
			<?php echo nccore_form_parts(); ?>
			<?php if ( ! $pay && current_user_can( 'manage_options' ) ) : ?>
				<p class="nc-quiet"><strong>Only you see this note.</strong> Card payment is off. Add the Stripe key and tick "Take card payments in advance" in Booking Settings to show the payment button here.</p>
			<?php endif; ?>
		</fieldset>
		<?php echo nccore_noscript(); ?>
		<div class="nc-send">
			<p class="nc-form-message" role="alert"></p>
			<button class="nc-button" type="submit">Send request</button><button class="nc-link" type="button" data-next="you">Back</button>
			<?php if ( nccore_whatsapp_link() ) : ?>
				<button class="nc-link nc-whatsapp" type="button">Send by WhatsApp instead</button>
			<?php endif; ?>
			<p class="nc-quiet"><span class="nc-send-note"></span> Your ride is booked only when we send you the status Confirmed. Please read our <a href="<?php echo esc_url( nccore_page_url( 'terms' ) ); ?>">terms</a>, <a href="<?php echo esc_url( nccore_page_url( 'cancellation-policy' ) ); ?>">cancellation policy</a> and <a href="<?php echo esc_url( nccore_page_url( 'privacy-policy' ) ); ?>">privacy policy</a>.</p>
		</div>
		<?php // phpcs:enable ?>
	</form>
	<aside class="nc-ticket" aria-label="Your request">
		<div class="nc-ticket-map"><canvas aria-hidden="true"></canvas><div class="signs"></div></div>
		<div class="nc-ticket-text">
			<p class="nc-ticket-miles" hidden><strong></strong> <span></span></p>
			<dl class="nc-ticket-trip"></dl>
			<div class="nc-estimate" hidden><h2><?php echo nccore_one_price() ? 'Your price' : 'Estimate'; ?></h2><dl<?php echo nccore_one_price() ? ' hidden' : ''; ?>></dl><p class="nc-estimate-total"><span><?php echo nccore_one_price() ? 'Final price' : 'Estimated total'; ?></span><strong></strong></p></div>
			<p class="nc-quiet nc-ticket-rate"></p>
		</div>
	</aside>
	<?php
	return nccore_wrap( 'nc-booking', (string) ob_get_clean() );
}

function nccore_render_contact_form( array $a ): string {
	$closed = nccore_closed_message();
	$wa     = nccore_whatsapp_link();
	$ways   = sprintf( '<li><a href="%s"><span>Call</span><strong>%s</strong></a></li>', esc_url( nccore_phone_link( nccore_business( 'phone' ) ), array( 'tel' ) ), esc_html( nccore_business( 'phone' ) ) );
	$ways  .= $wa ? sprintf( '<li><a href="%s" target="_blank" rel="noopener"><span>WhatsApp</span><strong>Message us</strong></a></li>', esc_url( $wa ) ) : '';
	$ways  .= sprintf( '<li><a href="mailto:%1$s"><span>Email</span><strong>%1$s</strong></a></li>', esc_attr( nccore_business( 'email' ) ) );
	$ways  .= sprintf( '<li><a href="%s" target="_blank" rel="noopener"><span>Office</span><strong>%s</strong></a></li>', esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( nccore_address() ) ), esc_html( nccore_address() ) );
	$ways   = '<div class="nc-ways"><h2>Talk to us</h2><ul>' . $ways . '</ul><p class="nc-quiet">' . esc_html( nccore_business( 'hours' ) . '. ' . nccore_business( 'area' ) ) . '.</p></div>';
	if ( $closed ) {
		return nccore_wrap( 'nc-sec nc-contact', $ways . $closed );
	}
	nccore_need_booking_script();
	$topics = '';
	foreach ( nccore_topics() as $name ) {
		$topics .= '<option>' . esc_html( $name ) . '</option>';
	}
	$form  = '<form class="nc-form" id="message" data-type="contact" data-endpoint="' . esc_url( rest_url( 'nyc/v1/request' ) ) . '" novalidate><h2>' . esc_html( $a['title'] ?: 'Send a message' ) . '</h2><div class="nc-row">';
	$form .= nccore_input( 'name', 'Name', 'text', array( 'maxlength' => 200, 'autocomplete' => 'name', 'required' => true ) );
	$form .= nccore_input( 'phone', 'Phone', 'tel', array( 'maxlength' => 40, 'autocomplete' => 'tel', 'required' => true ) ) . '</div><div class="nc-row">';
	$form .= nccore_input( 'email', 'Email', 'email', array( 'maxlength' => 200, 'autocomplete' => 'email', 'required' => true ) );
	$form .= '<div class="nc-input" data-field="topic"><label for="f-topic">Topic</label><select id="f-topic" name="topic">' . $topics . '</select></div></div>';
	$form .= '<div class="nc-input" data-field="message"><label for="f-message">Message</label><textarea id="f-message" name="message" rows="5" maxlength="3000" required></textarea></div>';
	$form .= nccore_form_parts() . nccore_noscript() . '<div class="nc-send"><p class="nc-form-message" role="alert"></p><button class="nc-button" type="submit">Send message</button><p class="nc-quiet">You get a copy by email. See our <a href="' . esc_url( nccore_page_url( 'privacy-policy' ) ) . '">privacy policy</a>.</p></div></form>';
	return nccore_wrap( 'nc-sec nc-contact', $ways . $form );
}

/**
 * Pages made of plain text, such as policies or a page the team wrote without our sections.
 * The theme shows them in its reading layout.
 */
function nccore_is_text_page( WP_Post $post ): bool {
	return 'page' === $post->post_type && (
		'page-plain' === get_page_template_slug( $post )
		|| 'policy' === nccore_field( $post->ID, 'type' )
		|| ( '' !== trim( $post->post_content ) && ! str_contains( $post->post_content, '<!-- wp:nyc-comfort/' ) )
	);
}
