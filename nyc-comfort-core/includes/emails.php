<?php
/**
 * Email templates: the words (editable), the branded HTML and the plain text.
 *
 * HTML emails use tables and inline styles on purpose. Outlook and Gmail ignore most other CSS.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Templates: key => [ name, subject, heading, text ].
 * {name}, {first_name}, {reference}, {status}, {vehicle}, {business} and {phone} are filled in.
 */
function nccore_email_templates(): array {
	return array(
		'admin_booking'     => array( 'To us: new booking request', 'New booking request {reference} from {name}', 'New booking request', 'Saved as New. The customer has been told that this is not a booking yet.' ),
		'customer_booking'  => array( 'To customer: booking request received', 'We received your request {reference}', 'We have your request', "Hello {first_name},\n\nThank you. We are checking the car and the price, and will write to you soon.\n\nThis is not a booking yet. Your ride is booked only when you get an email from us with the status Confirmed." ),
		'booking_new'       => array( 'Booking: back to New', 'Your request {reference} is open again', 'Your request is open again', "Hello {first_name},\n\nWe have reopened your request and will write to you again soon. It is not booked yet." ),
		'booking_pending'   => array( 'Booking: pending', 'We are checking your request {reference}', 'We are checking your trip', "Hello {first_name},\n\nWe are checking the car and the price for your trip. Nothing is booked yet, and you do not need to do anything." ),
		'booking_approved'  => array( 'Booking: approved', 'Your quote for {reference}: please confirm', 'We can take this trip', "Hello {first_name},\n\nGood news: we can take your trip. Please check the details below, then reply to this email or call us to accept.\n\nYour ride is not booked until you accept and we send you the status Confirmed." ),
		'booking_confirmed' => array( 'Booking: confirmed', 'Your ride is booked: {reference}', 'Your ride is booked', "Hello {first_name},\n\nYour ride is booked. Please check the details below and tell us straight away if something is wrong." ),
		'booking_rejected'  => array( 'Booking: rejected', 'We cannot take your trip {reference}', 'We cannot take this trip', "Hello {first_name},\n\nWe are sorry, we cannot take this trip. Nothing is booked. If your plans can change, call us and we will look for another way." ),
		'booking_cancelled' => array( 'Booking: cancelled', 'Your trip {reference} is cancelled', 'Your trip is cancelled', "Hello {first_name},\n\nThis trip is cancelled, and no car will come. If you did not expect this, call us straight away." ),
		'booking_completed' => array( 'Booking: completed', 'Thank you for riding with us: {reference}', 'Thank you for riding with us', "Hello {first_name},\n\nYour trip is complete. If you left something in the car, or if something was not right, reply to this email." ),
		'admin_contact'     => array( 'To us: new message', 'New message {reference} from {name}', 'New message from the website', 'Saved as New.' ),
		'customer_contact'  => array( 'To customer: message received', 'We received your message {reference}', 'We have your message', "Hello {first_name},\n\nThank you for writing to us. We will answer as soon as we can." ),
		'contact_new'       => array( 'Message: back to New', 'Your message {reference} is open again', 'Your message is open again', "Hello {first_name},\n\nWe will look at your message again and write to you." ),
		'contact_progress'  => array( 'Message: in progress', 'We are working on your message {reference}', 'We are working on it', "Hello {first_name},\n\nSomeone from our team is working on your message." ),
		'contact_resolved'  => array( 'Message: resolved', 'Your message {reference} is answered', 'Your question is answered', "Hello {first_name},\n\nWe believe your question is answered. If it is not, reply to this email." ),
		'contact_closed'    => array( 'Message: closed', 'Your message {reference} is closed', 'Your message is closed', "Hello {first_name},\n\nWe have closed this message. You can reply to this email at any time to open it again." ),
		'contact_reopened'  => array( 'Message: reopened', 'Your message {reference} is open again', 'Your message is open again', "Hello {first_name},\n\nWe have opened your message again and will write to you soon." ),
	);
}

/** Words of one template: the saved ones, or the built-in ones. */
function nccore_email_words( string $key ): array {
	$base  = nccore_email_templates()[ $key ] ?? array( '', '', '', '' );
	$saved = get_option( 'nccore_emails', array() );
	$own   = is_array( $saved ) && is_array( $saved[ $key ] ?? null ) ? $saved[ $key ] : array();
	return array(
		'label'   => $base[0],
		'subject' => ( $own['subject'] ?? '' ) ?: $base[1],
		'heading' => ( $own['heading'] ?? '' ) ?: $base[2],
		'text'    => ( $own['text'] ?? '' ) ?: $base[3],
	);
}

/** Template for a status, for example booking_approved. */
function nccore_status_template( string $kind, string $status ): string {
	return $kind . '_' . substr( $status, 3 );
}

/** Address of a built-in or uploaded logo. */
function nccore_logo_url( string $tone = 'dark', bool $email = false ): string {
	$id  = (int) nccore_business( "logo_$tone" );
	$url = $id ? (string) wp_get_attachment_image_url( $id, 'full' ) : '';
	// Email programs do not show SVG. The number changes with the logo, so no browser keeps showing an old one.
	return $url ?: NCCORE_URL . 'assets/brand/' . ( $email ? 'logo-email.png' : "logo-on-$tone.svg" ) . '?v=2';
}

/** Everything a template may show about one request. Staff notes are never part of it. */
function nccore_email_data( int $id ): array {
	$d     = nccore_request_data( $id );
	$kind  = get_post_meta( $id, '_nccore_kind', true ) === 'contact' ? 'contact' : 'booking';
	$lines = nccore_request_lines( $id );
	return array(
		'id'        => $id,
		'kind'      => $kind,
		'test'      => '1' === get_post_meta( $id, '_nccore_test', true ),
		'reference' => get_the_title( $id ),
		'status'    => nccore_statuses()[ get_post_status( $id ) ] ?? 'New',
		'name'      => $d['name'] ?? '',
		'email'     => $d['email'] ?? '',
		'vehicle'   => $lines['Vehicle'] ?? '',
		'lines'     => $lines,
		'pickup'    => $d['pickup'] ?? '',
		'stops'     => (array) ( $d['stops'] ?? array() ),
		'dropoff'   => $d['dropoff'] ?? '',
		'estimate'  => nccore_request_estimate( $id ),
		'price'     => (string) get_post_meta( $id, '_nccore_price', true ),
		'message'   => (string) get_post_meta( $id, '_nccore_message', true ),
	);
}

/** Invented details for previews and test emails. */
function nccore_email_sample( string $template ): array {
	$kind    = str_contains( $template, 'contact' ) ? 'contact' : 'booking';
	$status  = preg_match( '/^(?:booking|contact)_(.+)$/', $template, $m ) ? nccore_statuses()[ 'nc-' . $m[1] ] ?? 'New' : 'New';
	$cars    = nccore_vehicles();
	$car     = $cars['cadillac-escalade'] ?? reset( $cars );
	$trip    = array(
		'trip'    => 'one-way',
		'pickup'  => 'JFK Airport, Terminal 4',
		'dropoff' => '350 5th Ave, New York',
	);
	$when    = nccore_now()->modify( '+7 days' )->setTime( 15, 30 )->format( 'l, F j, Y \a\t g:i A' ) . ' New York time';
	$contact = array( 'Name' => 'Sample Customer', 'Phone' => '+1 (555) 010-0100', 'Email' => 'sample@example.com' ); // phpcs:ignore WordPress.Arrays
	$estimate = 'booking' === $kind && $car ? nccore_estimate( $trip, $car ) : null;
	return array(
		'id'        => 0,
		'kind'      => $kind,
		'reference' => 'NC-SAMPLE',
		'status'    => $status,
		'name'      => 'Sample Customer',
		'email'     => 'sample@example.com',
		'vehicle'   => $car['name'] ?? 'Vehicle',
		'lines'     => $contact + ( 'contact' === $kind ? array( 'Topic' => 'Something else', 'Message' => 'This is a sample message.' ) : array( 'Type of ride' => 'One way', 'Pick-up' => $trip['pickup'], 'Destination' => $trip['dropoff'], 'Pick-up time' => $when, 'Vehicle' => $car['name'] ?? '', 'Passengers' => '2', 'Bags' => '3', 'Flight' => 'Sample flight 100' ) ), // phpcs:ignore WordPress.Arrays
		'pickup'    => 'booking' === $kind ? $trip['pickup'] : '',
		'stops'     => array(),
		'dropoff'   => $trip['dropoff'],
		'estimate'  => $estimate,
		'price'     => in_array( $status, array( 'Approved', 'Confirmed', 'Completed' ), true ) && $estimate ? (string) $estimate['total'] : '',
		'message'   => preg_match( '/^(booking|contact)_/', $template ) ? 'Sample note from our team to you.' : '',
	);
}

/**
 * Builds one email.
 *
 * @return array{subject: string, html: string, text: string}
 */
function nccore_build_email( string $template, array $d ): array {
	$words = nccore_email_words( $template );
	$admin = str_starts_with( $template, 'admin_' );
	$fill  = static fn( string $text ) => strtr(
		$text,
		array(
			'{name}'       => $d['name'],
			'{first_name}' => strtok( $d['name'], ' ' ) ?: $d['name'],
			'{reference}'  => $d['reference'],
			'{status}'     => $d['status'],
			'{vehicle}'    => $d['vehicle'],
			'{business}'   => nccore_business( 'name_text' ),
			'{phone}'      => nccore_business( 'phone' ),
		)
	);
	$subject = ( empty( $d['test'] ) ? '' : '[TEST] ' ) . trim( preg_replace( '/\s+/', ' ', $fill( $words['subject'] ) ) );
	$heading = $fill( $words['heading'] );
	$body    = $fill( $words['text'] );
	$message = $admin ? '' : trim( $d['message'] );
	$price   = nccore_email_price( $d, $admin );

	// The route has its own drawing, so these rows are not repeated.
	$rows = array_diff_key( $d['lines'], array_flip( array( 'Pick-up', 'Extra stops', 'Destination' ) ) );
	if ( ! $admin ) {
		$rows = array_diff_key( $rows, array_flip( array( 'Phone', 'Email' ) ) );
	}
	$open = $admin && $d['id'] ? admin_url( 'post.php?post=' . $d['id'] . '&action=edit' ) : '';
	$foot = array( nccore_business( 'phone' ), nccore_business( 'email' ), nccore_address() );

	/* ---------- Plain text ---------- */
	$text = $heading . "\n" . nccore_business( 'name' ) . "\n\nReference: {$d['reference']}\nStatus: {$d['status']}\n\n$body\n";
	if ( $message ) {
		$text .= "\nMessage from our team:\n$message\n";
	}
	if ( $price ) {
		$parts = '';
		foreach ( $price['lines'] as list( $label, $amount ) ) {
			$parts .= "$label: " . nccore_money( (float) $amount ) . "\n";
		}
		$text .= "\n{$price['title']}: {$price['amount']}\n" . $parts . ( $price['note'] ? $price['note'] . "\n" : '' );
	}
	$text .= "\n";
	foreach ( $d['lines'] as $label => $value ) {
		if ( isset( $rows[ $label ] ) || in_array( $label, array( 'Pick-up', 'Extra stops', 'Destination' ), true ) ) {
			$text .= "$label: $value\n";
		}
	}
	$text .= ( $open ? "\nOpen the request: $open\n" : '' ) . "\n" . implode( "\n", $foot ) . "\n";

	/* ---------- HTML ---------- */
	$font  = "font-family:Overpass,'Segoe UI',Arial,Helvetica,sans-serif;";
	$badge = array(
		'Approved'    => array( '#16294b', '#ffffff' ),
		'Confirmed'   => array( '#1d6b43', '#ffffff' ),
		'Completed'   => array( '#1d6b43', '#ffffff' ),
		'Resolved'    => array( '#1d6b43', '#ffffff' ),
		'Rejected'    => array( '#8f2413', '#ffffff' ),
		'Cancelled'   => array( '#8f2413', '#ffffff' ),
		'Closed'      => array( '#465775', '#ffffff' ),
	)[ $d['status'] ] ?? array( '#ffb000', '#0c1628' );
	$para  = static fn( string $t, string $style = '' ) => '<p style="margin:0 0 14px;' . $font . 'font-size:16px;line-height:25px;color:#0c1628;' . $style . '">' . nl2br( esc_html( $t ) ) . '</p>';
	$copy  = '';
	foreach ( preg_split( '/\n{2,}/', trim( str_replace( "\r", '', $body ) ) ) as $part ) {
		$copy .= $para( $part );
	}

	$route = '';
	if ( $d['pickup'] ) {
		$stops = array_values( array_filter( array_merge( array( $d['pickup'] ), $d['stops'], array( $d['dropoff'] ) ) ) );
		foreach ( $stops as $i => $stop ) {
			$last   = $i === count( $stops ) - 1 && $i > 0;
			$label  = 0 === $i ? 'Pick-up' : ( $last && $d['dropoff'] ? 'Destination' : 'Stop' );
			$route .= '<tr><td width="30" valign="top" align="center" style="' . ( $last || 1 === count( $stops ) ? '' : 'background:linear-gradient(#ffb000,#ffb000) 13px 16px/4px 100% no-repeat;' ) . 'padding:5px 0 0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td width="10" height="10" style="width:10px;height:10px;font-size:1px;line-height:1px;border:4px solid #ffb000;border-radius:50%;background:' . ( $last ? '#ffb000' : '#16294b' ) . ';">&nbsp;</td></tr></table></td><td style="padding:0 0 ' . ( $last ? '0' : '18px' ) . ' 12px;' . $font . 'color:#ffffff;"><span style="font-size:14px;line-height:20px;color:#a9c0e4;">' . $label . '</span><br><span style="font-size:19px;line-height:25px;font-weight:bold;">' . esc_html( $stop ) . '</span></td></tr>';
		}
		$route = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#16294b;border-radius:12px;margin:6px 0 20px;"><tr><td style="padding:22px 22px 20px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $route . '</table></td></tr></table>';
	}

	$table = '';
	foreach ( $rows as $label => $value ) {
		$table .= '<tr><td valign="top" width="34%" style="padding:10px 12px 8px 0;border-top:1px solid #c3cfe0;' . $font . 'font-size:15px;line-height:22px;color:#465775;">' . esc_html( $label ) . '</td><td valign="top" style="padding:10px 0 8px;border-top:1px solid #c3cfe0;' . $font . 'font-size:15px;line-height:22px;color:#0c1628;font-weight:bold;word-break:break-word;">' . nl2br( esc_html( $value ) ) . '</td></tr>';
	}

	$money = '';
	if ( $price ) {
		foreach ( $price['lines'] as list( $label, $amount ) ) {
			$money .= '<tr><td style="padding:2px 0;' . $font . 'font-size:14px;line-height:21px;color:#465775;">' . esc_html( $label ) . '</td><td align="right" style="padding:2px 0;' . $font . 'font-size:14px;line-height:21px;color:#465775;">' . esc_html( nccore_money( $amount ) ) . '</td></tr>';
		}
		$money = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 0;border:2px solid #0e1b33;border-radius:12px;"><tr><td style="padding:16px 18px 14px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="' . $font . 'font-size:16px;line-height:24px;font-weight:bold;color:#0c1628;">' . esc_html( $price['title'] ) . '</td><td align="right" style="' . $font . 'font-size:26px;line-height:30px;font-weight:bold;color:#0c1628;">' . esc_html( $price['amount'] ) . '</td></tr>' . $money . '</table>' . ( $price['note'] ? '<p style="margin:8px 0 0;' . $font . 'font-size:14px;line-height:21px;color:#465775;">' . esc_html( $price['note'] ) . '</p>' : '' ) . '</td></tr></table>';
	}

	$note = $message ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 20px;background:#fff1cf;border-radius:12px;"><tr><td style="padding:16px 18px 4px;">' . $para( 'Message from our team', 'margin-bottom:4px;font-weight:bold;' ) . $para( $message ) . '</td></tr></table>' : '';
	$link = $open ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0;"><tr><td bgcolor="#ffb000" style="border-radius:8px;"><a href="' . esc_url( $open ) . '" style="display:inline-block;padding:14px 26px 12px;' . $font . 'font-size:16px;line-height:20px;font-weight:bold;color:#0c1628;text-decoration:none;">Open the request</a></td></tr></table>' : '';

	$html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . esc_html( $subject ) . '</title><style>@media (max-width:480px){.nc-pad{padding-left:20px!important;padding-right:20px!important}.nc-h1{font-size:28px!important;line-height:32px!important}}</style></head>'
		. '<body style="margin:0;padding:0;background:#dfe6f0;"><div style="display:none;max-height:0;overflow:hidden;">' . esc_html( $d['reference'] . ', ' . $d['status'] ) . '</div>'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#dfe6f0"><tr><td align="center" style="padding:24px 10px;">'
		. '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;">'
		. '<tr><td class="nc-pad" bgcolor="#0e1b33" style="padding:26px 34px 30px;background:#0e1b33;"><img src="' . esc_url( nccore_logo_url( 'dark', true ) ) . '" width="230" alt="' . esc_attr( nccore_business( 'name' ) ) . '" style="display:block;width:230px;max-width:100%;height:auto;border:0;' . $font . 'font-size:20px;font-weight:bold;color:#ffffff;">'
		. '<h1 class="nc-h1" style="margin:30px 0 16px;' . $font . 'font-size:34px;line-height:38px;letter-spacing:-.6px;font-weight:bold;color:#ffffff;">' . esc_html( $heading ) . '</h1>'
		. '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="' . $badge[0] . '" style="padding:7px 14px 5px;border-radius:6px;border:1px solid ' . ( '#16294b' === $badge[0] ? '#ffffff' : $badge[0] ) . ';' . $font . 'font-size:15px;line-height:18px;font-weight:bold;color:' . $badge[1] . ';">' . esc_html( $d['status'] ) . '</td><td style="padding:2px 0 0 14px;' . $font . 'font-size:16px;line-height:20px;color:#ffffff;">' . esc_html( $d['reference'] ) . '</td></tr></table></td></tr>'
		. '<tr><td class="nc-pad" style="padding:28px 34px 34px;">' . $copy . $note . $route
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-bottom:1px solid #c3cfe0;">' . $table . '</table>' . $money . $link . '</td></tr>'
		. '<tr><td class="nc-pad" bgcolor="#16294b" style="padding:24px 34px 24px;background:#16294b;' . $font . 'font-size:15px;line-height:24px;color:#a9c0e4;"><strong style="color:#ffffff;">' . esc_html( nccore_business( 'name' ) ) . '</strong><br><a href="' . esc_url( nccore_phone_link( $foot[0] ), array( 'tel' ) ) . '" style="color:#ffffff;">' . esc_html( $foot[0] ) . '</a><br><a href="mailto:' . esc_attr( $foot[1] ) . '" style="color:#ffffff;">' . esc_html( $foot[1] ) . '</a><br>' . esc_html( $foot[2] ) . '</td></tr></table>'
		. '<!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';

	return compact( 'subject', 'html', 'text' );
}

/** Which price an email shows: the one staff entered, or the estimate while the request is new. */
function nccore_email_price( array $d, bool $admin ): ?array {
	if ( '' !== $d['price'] && in_array( $d['status'], array( 'Approved', 'Confirmed', 'Completed' ), true ) ) {
		return array(
			'title'  => 'Approved' === $d['status'] ? 'Your quote' : 'Confirmed price',
			'amount' => nccore_money( (float) $d['price'] ),
			'lines'  => array(),
			'note'   => 'Approved' === $d['status'] ? 'In US dollars. Reply or call to accept this price.' : 'In US dollars.',
		);
	}
	if ( $d['estimate'] && in_array( $d['status'], array( 'New', 'Pending' ), true ) ) {
		if ( nccore_one_price() && ! $admin ) {
			return array(
				'title'  => 'Final price',
				'amount' => nccore_money( $d['estimate']['total'] ),
				'lines'  => array(),
				'note'   => nccore_price_note() . ' ' . NCCORE_PRICE_CHANGE,
			);
		}
		return array(
			'title'  => 'Estimate',
			'amount' => nccore_money( $d['estimate']['total'] ),
			'lines'  => $d['estimate']['lines'],
			'note'   => $admin ? 'Calculated from the published rates. Check it before you quote.' : 'Not a final price. ' . ( str_starts_with( $d['estimate']['basis'] ?? '', 'full-day' ) ? 'One day in New York City. Tolls, parking and extra time are not counted.' : 'Parking, extra stops, waiting time and long distances can change it.' ) . ' Your written quote counts.',
		);
	}
	if ( 'booking' === $d['kind'] && ! $d['estimate'] && in_array( $d['status'], array( 'New', 'Pending' ), true ) ) {
		return array(
			'title'  => 'Price',
			'amount' => nccore_business( 'on_request' ),
			'lines'  => array(),
			'note'   => $admin ? 'There is no published price for this trip. Enter one before you quote.' : 'We will send you the price in writing before anything is booked.',
		);
	}
	return null;
}
