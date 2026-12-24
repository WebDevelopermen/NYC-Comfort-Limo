<?php
/**
 * Business Settings and Booking Settings: one place for every shared detail.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Setting groups: key => [ label, type, default, help, choices ]. */
function nccore_settings_fields( string $group ): array {
	if ( 'business' === $group ) {
		return array(
			'name'       => array( 'Business name', 'text', 'NYC COMFORT LIMO', 'Used for the logo, footer and search details' ),
			'name_text'  => array( 'Name inside sentences', 'text', 'NYC Comfort Limo', 'Also the sender name of emails' ),
			'logo_dark'  => array( 'Logo for dark backgrounds', 'ids', '', 'Header, footer and emails. Use a wide PNG or WebP with a clear background. Empty uses the built-in logo.' ),
			'logo_light' => array( 'Logo for light backgrounds', 'ids', '', 'Shown when the homepage header turns white. Empty uses the built-in logo.' ),
			'phone'      => array( 'Phone', 'text', '+1 (917) 370-7661', 'Shown everywhere on the site' ),
			'whatsapp'   => array( 'WhatsApp number', 'text', '+1 (917) 370-7661', 'Leave empty to hide WhatsApp.' ),
			'wa_text'    => array( 'WhatsApp opening message', 'text', 'Hello NYC Comfort Limo, I would like to book a car.', '' ),
			'email'      => array( 'Public email', 'email', 'info@nyccomfortlimo.com', '' ),
			'street'     => array( 'Street', 'text', '91-25 183rd St', '' ),
			'city'       => array( 'City', 'text', 'New York', '' ),
			'region'     => array( 'State', 'text', 'NY', '' ),
			'postcode'   => array( 'ZIP code', 'text', '11423', '' ),
			'hours'      => array( 'Hours', 'text', '24 hours a day, 7 days a week', '' ),
			'area'       => array( 'Service area', 'text', 'New York, New Jersey and Connecticut', '' ),
			'about'      => array( 'One-line description', 'text', 'Luxury cars with professional chauffeurs, serving New York, New Jersey and Connecticut.', 'Shown in the footer.' ),
			'licence'    => array( 'TLC licence line', 'text', '', 'Fill this in only with the base name and number as the TLC lists them. Shown in the footer. Empty shows nothing.' ),
			'instagram'  => array( 'Instagram link', 'url', '', 'Social icons in the footer open these links in a new tab. Empty links are not shown.' ),
			'facebook'   => array( 'Facebook link', 'url', '', '' ),
			'linkedin'   => array( 'LinkedIn link', 'url', '', '' ),
			'x'          => array( 'X (Twitter) link', 'url', '', '' ),
			'pinterest'  => array( 'Pinterest link', 'url', '', '' ),
			'threads'    => array( 'Threads link', 'url', '', '' ),
			'excluded'   => array( 'What prices do not include', 'textarea', 'These are base prices. Gratuity, sales tax, the card fee, the admin fee, tolls and parking are added, and your written quote lists each one.', 'Shown under every price table.' ),
			'on_request' => array( 'Text for an empty price', 'text', 'On Request', '' ),
		);
	}
	if ( 'fees' === $group ) {
		return array(
			'gratuity'     => array( 'Gratuity, %', 'price', '20', '' ),
			'tax'          => array( 'Sales tax, %', 'price', '8.88', '' ),
			'card'         => array( 'Card fee, %', 'price', '3', '' ),
			'admin'        => array( 'Admin fee, $', 'price', '3.25', 'Per airport trip, per full day, or per hour on hourly bookings, as on the published rate pages' ),
			'toll_jfk_lga' => array( 'Tolls for JFK and LaGuardia, $', 'price', '20', 'Part of the published totals, per one-way trip' ),
			'toll_ewr'     => array( 'Tolls for Newark, $', 'price', '24', '' ),
			'toll_teb'     => array( 'Tolls for Teterboro, $', 'price', '24', '' ),
			'min_hours'    => array( 'Minimum hours for hourly bookings', 'number', '2', 'A vehicle can have its own minimum, set under Vehicles' ),
			'day_hours'    => array( 'Hours in a full day', 'number', '10', '' ),
			'airport_miles' => array( 'Airport price covers trips up to, miles', 'number', '30', 'Longer airport trips use the price per mile. Without a price per mile your team sends a quote.' ),
			'seat_price'   => array( 'Child seat, $ each', 'price', '25', 'Added to the final price' ),
			'promos'       => array( 'Promo codes, one per line', 'textarea', '', 'For example "SPRING10 10%" or "VIP20 $20". Add a last day like this: "SPRING10 10% 2027-05-31". Empty hides the promo box.' ),
			'day_discount' => array( 'Full-day discount, %', 'price', '25', 'Percent of the day price of each vehicle. Empty means no discount. A vehicle can have a fixed package price instead, set under Vehicles.' ),
			'show_total'   => array( 'Show estimated totals', 'checkbox', '1', 'On rate pages and in the booking form. When off, only base prices are shown.' ),
			'one_price'    => array( 'Show one final price', 'checkbox', '1', 'Customers see one price with gratuity, tax, fees and tolls inside. Your team still sees every part in the request. Needs "Show estimated totals".' ),
			'cancel_limo'  => array( 'Free cancellation for limousines, hours before pick-up', 'number', '24', 'Shown on the Cancellation Policy page' ),
			'cancel_hours' => array( 'Free cancellation for all other vehicles, hours before pick-up', 'number', '4', '' ),
			'cancel_fee'   => array( 'Charge for a later cancellation, %', 'number', '75', 'The rest is refunded' ),
		);
	}
	if ( 'smtp' === $group ) {
		return array(
			'from_name'  => array( 'Sender name', 'text', 'NYC Comfort Limo', '' ),
			'from_email' => array( 'Sender address', 'email', 'info@nyccomfortlimo.com', 'Must belong to the mailbox below' ),
			'host'       => array( 'SMTP server', 'text', '', 'Titan: smtp.titan.email. Gmail: smtp.gmail.com. Empty uses the mail function of the web host, which is less reliable.' ),
			'port'       => array( 'Port', 'number', '465', '465 for SSL, 587 for TLS' ),
			'secure'     => array( 'Encryption', 'select', 'ssl', '', array( 'ssl' => 'SSL', 'tls' => 'TLS (STARTTLS)' ) ),
			'user'       => array( 'User name', 'text', '', 'Usually the full email address' ),
			'pass'       => array( 'Password', 'password', '', 'For Gmail use an app password of 16 letters, never your normal password. Safer: define NCCORE_SMTP_PASSWORD in wp-config.php. Then this box is ignored.' ),
		);
	}
	return array(
		'open'             => array( 'Take requests online', 'checkbox', '1', 'When off, the form shows the phone number and WhatsApp instead.' ),
		'policies'         => array( 'Policies approved', 'checkbox', '', 'Tick after the client has approved the terms, cancellation and privacy texts.' ),
		'compliance'       => array( 'Licensing is verified', 'checkbox', '', 'Tick only after someone has checked that every ride is carried out by a properly licensed TLC base or partner. Until then a live website does not take requests.' ),
		'send_email'       => array( 'Send emails', 'checkbox', '', 'Off by default. While off, or on a local site, emails are only written to the request as a preview.' ),
		'recipient'        => array( 'Send new requests to', 'email', '', 'Your team gets every new request here. Change it at any time. It is never shown on the website. Leave empty to use the public email.' ),
		'copy'             => array( 'Email the customer an acknowledgement', 'checkbox', '1', 'Says the request was received, never that it is confirmed.' ),
		'notice'           => array( 'Minimum notice in minutes', 'number', '0', '0 means any time later than now in New York. The client has no published rule.' ),
		'max_days'         => array( 'How many days ahead', 'number', '730', '' ),
		'max_hours'        => array( 'Longest hourly booking in hours', 'number', '24', '' ),
		'max_trip_days'    => array( 'Longest full-day booking in days', 'number', '14', 'More than one day has no online price. Your team sends a written quote.' ),
		'limit'            => array( 'Requests per visitor per hour', 'number', '6', 'Protects against spam.' ),
		'retention'        => array( 'Delete old requests after days', 'number', '0', '0 keeps them. Ask the client before choosing a number.' ),
		'success'          => array( 'Message after sending', 'textarea', 'We have your request. It is not a booking yet: your ride is booked once we confirm it in writing.', '' ),
		'map_provider'     => array( 'Address search', 'select', 'none', 'Needs a Geoapify key. Without it a public site shows the saved places only. A local site uses a free test search.', array( 'none' => 'Off', 'geoapify' => 'Geoapify' ) ),
		'map_key'          => array( 'Geoapify key', 'password', '', 'Safer: define NCCORE_GEOAPIFY_KEY in wp-config.php.' ),
		'pay_on'           => array( 'Take card payments in advance', 'checkbox', '', 'Customers pay the final price on the secure page of Stripe. Trips without an online price stay a request for a quote.' ),
		'stripe_test'      => array( 'Stripe test key', 'password', '', 'Starts with sk_test_. Used on a local site and in a private test. No real money moves. Safer: define NCCORE_STRIPE_TEST in wp-config.php.' ),
		'stripe_live'      => array( 'Stripe live key', 'password', '', 'Starts with sk_live_. Used only on the live website while it takes requests. Safer: define NCCORE_STRIPE_LIVE in wp-config.php.' ),
		'pref_door'        => array( 'Door choices, one per line', 'textarea', "Open the door for me every time\nOnly at the pick-up\nOnly at the destination\nI open it myself", 'Empty hides the question.' ),
		'pref_temp'        => array( 'Temperature choices, one per line', 'textarea', "Cool, about 65 °F\nMild, about 70 °F\nWarm, about 75 °F", 'Empty hides the question.' ),
		'pref_music'       => array( 'Music choices, one per line', 'textarea', "Quiet ride\nMy own phone\nClassical\nJazz\nPop\nFor children", 'Empty hides the question.' ),
		'turnstile_site'   => array( 'Turnstile site key', 'text', '', 'Optional spam check by Cloudflare. Needs both keys.' ),
		'turnstile_secret' => array( 'Turnstile secret key', 'password', '', 'Safer: define NCCORE_TURNSTILE_SECRET in wp-config.php.' ),
	);
}

/** Reads one setting, with its default. */
function nccore_setting( string $group, string $key ): string {
	$saved = get_option( "nccore_$group", array() );
	if ( is_array( $saved ) && array_key_exists( $key, $saved ) ) {
		return (string) $saved[ $key ];
	}
	return (string) ( nccore_settings_fields( $group )[ $key ][2] ?? '' );
}

/** Online requests are open. A live website also needs the licensing check. */
function nccore_taking_requests(): bool {
	return '1' === nccore_setting( 'booking', 'open' ) && ( 'production' !== wp_get_environment_type() || '1' === nccore_setting( 'booking', 'compliance' ) );
}

/**
 * Private test: only a signed-in administrator who adds ?nc_test=1 sees the forms while they are closed.
 * It does not open requests for anybody else, and the licensing lock stays as it is.
 */
function nccore_private_test(): bool {
	return isset( $_GET['nc_test'] ) && '1' === $_GET['nc_test'] && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification -- only shows a form. Sending it checks a nonce.
}

/** The only addresses a private test may write to: the team address and the administrator's own. */
function nccore_test_addresses(): array {
	return array_values( array_unique( array_filter( array_map( 'strtolower', array( nccore_setting( 'booking', 'recipient' ) ?: nccore_business( 'email' ), (string) wp_get_current_user()->user_email ) ) ) ) );
}

// A page with the private form must never be stored by a cache.
add_action(
	'template_redirect',
	static function (): void {
		if ( nccore_private_test() ) {
			nocache_headers();
		}
	}
);

function nccore_business( string $key ): string {
	return nccore_setting( 'business', $key );
}

function nccore_phone_link( string $phone ): string {
	return 'tel:' . preg_replace( '/[^\d+]/', '', $phone );
}

function nccore_whatsapp_link( string $text = '' ): string {
	$number = preg_replace( '/\D/', '', nccore_business( 'whatsapp' ) );
	return $number ? 'https://wa.me/' . $number . '?text=' . rawurlencode( $text ?: nccore_business( 'wa_text' ) ) : '';
}

function nccore_address(): string {
	return trim( nccore_business( 'street' ) . ', ' . nccore_business( 'city' ) . ' ' . nccore_business( 'region' ) . ' ' . nccore_business( 'postcode' ), ', ' );
}

/** A secret from wp-config.php wins over the one stored in the database. */
function nccore_secret( string $constant, string $key, string $group = 'booking' ): string {
	return defined( $constant ) ? (string) constant( $constant ) : nccore_setting( $group, $key );
}

/** Text in page content can use [business phone] and stays correct when the setting changes. */
add_shortcode(
	'business',
	static function ( $atts ): string {
		$key = is_array( $atts ) ? sanitize_key( $atts[0] ?? '' ) : '';
		if ( 'address' === $key ) {
			return esc_html( nccore_address() );
		}
		if ( 'name' === $key ) {
			return esc_html( nccore_business( 'name_text' ) ); // Page text needs the sentence form.
		}
		$allowed = array( 'phone', 'email', 'street', 'city', 'region', 'postcode', 'hours', 'area' );
		return in_array( $key, $allowed, true ) ? esc_html( nccore_business( $key ) ) : '';
	}
);

add_action(
	'admin_init',
	static function (): void {
		foreach ( array( 'business', 'booking', 'fees', 'smtp' ) as $group ) {
			register_setting(
				"nccore_$group",
				"nccore_$group",
				array(
					'type'              => 'array',
					'sanitize_callback' => static fn( $input ) => nccore_sanitize_settings( $group, $input ),
					'show_in_rest'      => false,
				)
			);
		}
	}
);

function nccore_sanitize_settings( string $group, $input ): array {
	$input = is_array( $input ) ? $input : array();
	$clean = array();
	foreach ( nccore_settings_fields( $group ) as $key => $field ) {
		// A form leaves out only boxes that are not ticked. Any other missing field keeps its value.
		$value = $input[ $key ] ?? ( 'checkbox' === $field[1] ? '' : nccore_setting( $group, $key ) );
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'password' === $field[1] && '' === $value && empty( $input[ $key . '_clear' ] ) ) {
			$value = nccore_setting( $group, $key ); // An empty box keeps the saved key.
		}
		$clean[ $key ] = nccore_sanitize_field( $field[1], $value, $field[4] ?? array() );
		if ( 'email' === $field[1] && '' !== trim( $value ) && '' === $clean[ $key ] ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( "nccore_$group", $key, sprintf( '%s is not a valid email address, so the old one was kept.', $field[0] ) );
			}
			$clean[ $key ] = nccore_setting( $group, $key );
		}
	}
	return $clean;
}

/** Cleans a value by field type. Used by settings, vehicles and pages. */
function nccore_sanitize_field( string $type, string $value, array $choices = array() ): string {
	$value = trim( $value );
	switch ( $type ) {
		case 'email':
			return is_email( $value ) ? sanitize_email( $value ) : '';
		case 'url':
			return esc_url_raw( $value, array( 'https', 'http' ) );
		case 'checkbox':
			return $value ? '1' : '';
		case 'number':
			return '' === $value ? '' : (string) max( 0, (int) round( (float) $value ) );
		case 'price':
			$value = str_replace( array( '$', ',', ' ' ), '', $value );
			return is_numeric( $value ) && $value > 0 ? (string) round( (float) $value, 2 ) : '';
		case 'select':
			return array_key_exists( $value, $choices ) ? $value : (string) array_key_first( $choices );
		case 'textarea':
			return sanitize_textarea_field( $value );
		case 'ids':
			return implode( ',', array_filter( array_map( 'absint', explode( ',', $value ) ) ) );
		default:
			return sanitize_text_field( $value );
	}
}
