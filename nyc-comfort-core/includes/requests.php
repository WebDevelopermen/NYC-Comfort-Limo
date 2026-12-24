<?php
/**
 * The request desk in the admin area: list, filters, export, details, status, customer message, notes and emails.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

function nccore_kind( int $id ): string {
	return 'contact' === get_post_meta( $id, '_nccore_kind', true ) ? 'contact' : 'booking';
}

/* ---------- Menu ---------- */

add_action(
	'admin_menu',
	static function (): void {
		$list = 'edit.php?post_type=nccore_request';
		add_submenu_page( $list, 'Bookings', 'Bookings', 'edit_nccore_requests', $list . '&nccore_kind=booking' );
		add_submenu_page( $list, 'Messages', 'Messages', 'edit_nccore_requests', $list . '&nccore_kind=contact' );
		add_submenu_page( $list, 'Email log', 'Email log', 'edit_nccore_requests', 'nccore-mail-log', 'nccore_mail_log_page' );
	}
);

/** Count of new requests beside the menu item. */
add_action(
	'admin_menu',
	static function (): void {
		global $menu;
		$new = (int) ( wp_count_posts( 'nccore_request' )->{'nc-new'} ?? 0 );
		foreach ( $new ? (array) $menu : array() as $i => $item ) {
			if ( 'edit.php?post_type=nccore_request' === ( $item[2] ?? '' ) ) {
				$menu[ $i ][0] .= sprintf( ' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $new ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	},
	99
);

/* ---------- List ---------- */

add_filter(
	'manage_nccore_request_posts_columns',
	static fn() => array(
		'cb'     => '<input type="checkbox">',
		'title'  => 'Reference',
		'status' => 'Status',
		'who'    => 'Customer',
		'trip'   => 'Trip or message',
		'when'   => 'Pick-up, New York time',
		'car'    => 'Vehicle',
		'price'  => 'Price',
		'date'   => 'Received',
	)
);

function nccore_status_badge( string $status ): string {
	return sprintf( '<span class="nccore-status nccore-status--%s">%s</span>', esc_attr( $status ), esc_html( nccore_statuses()[ $status ] ?? $status ) );
}

add_action(
	'manage_nccore_request_posts_custom_column',
	static function ( string $column, int $id ): void {
		$d = nccore_request_data( $id );
		switch ( $column ) {
			case 'who':
				echo esc_html( $d['name'] ?? '' ) . '<br>' . esc_html( $d['phone'] ?? '' ) . '<br>' . esc_html( $d['email'] ?? '' );
				break;
			case 'trip':
				echo 'contact' === nccore_kind( $id )
					? esc_html( 'Message: ' . ( $d['topic'] ?? '' ) )
					: esc_html( ( $d['pickup'] ?? '' ) . ( ! empty( $d['dropoff'] ) ? ' to ' . $d['dropoff'] : '' ) ) . '<br>' . esc_html( NCCORE_TRIPS[ $d['trip'] ?? '' ] ?? '' );
				break;
			case 'when':
				$moment = isset( $d['pickup_date'] ) ? nccore_ny_time( $d['pickup_date'], $d['pickup_time'] ) : null;
				echo $moment ? esc_html( $moment->format( 'D, M j, Y, g:i A' ) ) : '';
				break;
			case 'car':
				echo esc_html( nccore_vehicles( true )[ $d['vehicle'] ?? '' ]['name'] ?? '' );
				break;
			case 'price':
				$price    = (string) get_post_meta( $id, '_nccore_price', true );
				$estimate = nccore_request_estimate( $id );
				echo '' !== $price ? '<strong>' . esc_html( nccore_money( (float) $price ) ) . '</strong>' : ( $estimate ? esc_html( nccore_money( (float) $estimate['total'] ) ) . '<br>estimate' : '' );
				echo '' !== nccore_pay_text( $id ) ? '<br>' . esc_html( nccore_pay_text( $id ) ) : '';
				break;
			case 'status':
				echo nccore_status_badge( (string) get_post_status( $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function.
				if ( nccore_mail_failed( $id ) ) {
					echo '<br><strong class="nccore-warning">Email failed</strong>';
				}
				break;
		}
	},
	10,
	2
);

add_filter( 'manage_edit-nccore_request_sortable_columns', static fn( array $c ) => $c + array( 'when' => 'nccore_when' ) );

/** A filter value from the address. */
function nccore_get( string $key ): string {
	return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- filters of a list. Actions check their own nonce.
}

/** Filters above the list. */
add_action(
	'restrict_manage_posts',
	static function ( string $type ): void {
		if ( 'nccore_request' !== $type ) {
			return;
		}
		$sets = array(
			'nccore_kind' => array( 'Kind', array( '' => 'Bookings and messages', 'booking' => 'Bookings', 'contact' => 'Messages' ) ),
			'nccore_trip' => array( 'Type of ride', array( '' => 'All types of ride' ) + NCCORE_TRIPS ),
			'nccore_car'  => array( 'Vehicle', array( '' => 'All vehicles' ) + wp_list_pluck( nccore_vehicles( true ), 'name', 'id' ) ),
		);
		foreach ( $sets as $name => list( $label, $choices ) ) {
			printf( '<label class="screen-reader-text" for="%1$s">%2$s</label><select id="%1$s" name="%1$s">', esc_attr( $name ), esc_html( $label ) );
			foreach ( $choices as $value => $text ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( nccore_get( $name ), (string) $value, false ), esc_html( $text ) );
			}
			echo '</select>';
		}
		foreach ( array( 'nccore_from' => 'Pick-up from', 'nccore_to' => 'to' ) as $name => $label ) {
			printf( '<label class="nccore-date">%s <input type="date" name="%s" value="%s"></label>', esc_html( $label ), esc_attr( $name ), esc_attr( nccore_get( $name ) ) );
		}
		printf( '<label class="nccore-date"><input type="checkbox" name="nccore_failed" value="1"%s> Failed emails</label>', checked( nccore_get( 'nccore_failed' ), '1', false ) );
	}
);

add_action(
	'manage_posts_extra_tablenav',
	static function ( string $which ): void {
		if ( 'top' !== $which || 'nccore_request' !== ( get_current_screen()->post_type ?? '' ) || ! current_user_can( 'edit_others_nccore_requests' ) ) {
			return;
		}
		$keep = array( 'action' => 'nccore_export' );
		foreach ( array( 'nccore_kind', 'nccore_trip', 'nccore_car', 'nccore_from', 'nccore_to', 'nccore_failed', 'post_status', 's', 'm' ) as $key ) {
			if ( '' !== nccore_get( $key ) ) {
				$keep[ $key ] = rawurlencode( nccore_get( $key ) );
			}
		}
		printf( '<div class="alignleft actions"><a class="button" href="%s">Export this list</a></div>', esc_url( wp_nonce_url( add_query_arg( $keep, admin_url( 'admin-post.php' ) ), 'nccore_export' ) ) );
	}
);

/** Turns the filters in the address into query parts. Used by the list and the export. */
function nccore_request_filter(): array {
	$meta = array();
	$args = array();
	$add  = static function ( string $key, $value, string $compare = '=' ) use ( &$meta ): void {
		$meta[] = compact( 'key', 'value', 'compare' );
	};
	if ( in_array( nccore_get( 'nccore_kind' ), array( 'booking', 'contact' ), true ) ) {
		$add( '_nccore_kind', nccore_get( 'nccore_kind' ) );
	}
	if ( isset( nccore_vehicles( true )[ nccore_get( 'nccore_car' ) ] ) ) {
		$add( '_nccore_request', '"vehicle":' . wp_json_encode( nccore_get( 'nccore_car' ) ), 'LIKE' );
	}
	if ( isset( NCCORE_TRIPS[ nccore_get( 'nccore_trip' ) ] ) ) {
		$add( '_nccore_request', '"trip":' . wp_json_encode( nccore_get( 'nccore_trip' ) ), 'LIKE' );
	}
	foreach ( array( 'nccore_from' => array( '>=', ' 00:00' ), 'nccore_to' => array( '<=', ' 23:59' ) ) as $key => list( $compare, $time ) ) {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', nccore_get( $key ) ) ) {
			$add( '_nccore_when', nccore_get( $key ) . $time, $compare );
		}
	}
	$search = nccore_get( 's' );
	if ( preg_match( '/^(NC|TEST)-/i', $search ) ) {
		$args['s'] = $search;
	} elseif ( '' !== $search ) { // Name, phone, email, address or message.
		$args['s'] = '';
		$add( '_nccore_request', substr( (string) wp_json_encode( $search, JSON_UNESCAPED_UNICODE ), 1, -1 ), 'LIKE' );
	}
	if ( nccore_get( 'nccore_failed' ) ) {
		$mails            = get_posts(
			array(
				'post_type'   => 'nccore_mail',
				'post_status' => 'private',
				'numberposts' => 500,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_nccore_mail_state',
						'value'   => array( 'failed', 'retry', 'sending' ),
						'compare' => 'IN',
					),
				),
			)
		);
		$args['post__in'] = array_map( 'intval', array_unique( wp_list_pluck( $mails, 'post_parent' ) ) ) ?: array( 0 );
	}
	if ( $meta ) {
		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return $args;
}

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'nccore_request' !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( 'nccore_when' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_nccore_when' );
			$query->set( 'orderby', 'meta_value' );
		}
		foreach ( nccore_request_filter() as $key => $value ) {
			$query->set( $key, $value );
		}
	}
);

/** A text that a spreadsheet must not run as a formula. */
function nccore_csv_cell( string $value ): string {
	return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

add_action(
	'admin_post_nccore_export',
	static function (): void {
		if ( ! current_user_can( 'edit_others_nccore_requests' ) ) {
			wp_die( 'You may not export requests.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nccore_export' );
		$status = nccore_get( 'post_status' );
		$ids    = get_posts(
			nccore_request_filter() + array(
				'post_type'   => 'nccore_request',
				'post_status' => isset( nccore_statuses()[ $status ] ) ? $status : array_keys( nccore_statuses() ),
				'm'           => absint( nccore_get( 'm' ) ) ?: '',
				'numberposts' => 5000,
				'fields'      => 'ids',
			)
		);
		$labels = array( 'Name', 'Phone', 'Email', 'Topic', 'Message', 'Service', 'Type of ride', 'Hours', 'Days', 'Area', 'Pick-up', 'Extra stops', 'Destination', 'Pick-up time', 'Return', 'Vehicle', 'Passengers', 'Bags', 'Flight', 'Notes' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="requests-' . nccore_now()->format( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- tells Excel that this is UTF-8.
		fputcsv( $out, array_merge( array( 'Reference', 'Received', 'Kind', 'Status', 'Price', 'Estimate' ), $labels ), ',', '"', '' );
		foreach ( $ids as $id ) {
			$lines    = nccore_request_lines( $id );
			$estimate = nccore_request_estimate( $id );
			$row      = array(
				get_the_title( $id ),
				get_the_date( 'Y-m-d H:i', $id ),
				'contact' === nccore_kind( $id ) ? 'Message' : 'Booking',
				nccore_statuses()[ get_post_status( $id ) ] ?? '',
				(string) get_post_meta( $id, '_nccore_price', true ),
				$estimate ? (string) $estimate['total'] : '',
			);
			foreach ( $labels as $label ) {
				$row[] = nccore_csv_cell( $lines[ $label ] ?? '' );
			}
			fputcsv( $out, $row, ',', '"', '' );
		}
		exit;
	}
);

// Requests have no author, so "Mine" means nothing here.
add_filter( 'views_edit-nccore_request', static fn( array $views ) => array_diff_key( $views, array( 'mine' => 1 ) ) );

// Nothing here may be published or quick-edited into another state.
add_filter( 'post_row_actions', static fn( array $actions, WP_Post $post ) => 'nccore_request' === $post->post_type ? array_diff_key( $actions, array( 'inline hide-if-no-js' => 1 ) ) : $actions, 10, 2 );
add_filter( 'bulk_actions-edit-nccore_request', static fn( array $actions ) => array_diff_key( $actions, array( 'edit' => 1 ) ) );

// Restoring from the bin gives back the old status instead of "draft".
add_filter( 'wp_untrash_post_status', static fn( $status, $id, $before ) => 'nccore_request' === get_post_type( $id ) ? $before : $status, 10, 3 );

// WordPress would say "Last Modified" above the date, because our statuses are not "published".
add_filter( 'post_date_column_status', static fn( $status, $post ) => 'nccore_request' === $post->post_type ? 'Received' : $status, 10, 2 );

/* ---------- One request ---------- */

add_action(
	'add_meta_boxes_nccore_request',
	static function ( WP_Post $post ): void {
		remove_meta_box( 'submitdiv', 'nccore_request', 'side' );
		remove_meta_box( 'slugdiv', 'nccore_request', 'normal' );
		add_meta_box( 'nccore-request', 'contact' === nccore_kind( $post->ID ) ? 'Message' : 'Booking request', 'nccore_request_box', 'nccore_request', 'normal', 'high' );
		add_meta_box( 'nccore-mail', 'Emails', 'nccore_mail_box', 'nccore_request', 'normal' );
		add_meta_box( 'nccore-history', 'History', 'nccore_history_box', 'nccore_request', 'normal' );
		add_meta_box( 'nccore-status', 'Status', 'nccore_status_box', 'nccore_request', 'side', 'high' );
		add_meta_box( 'nccore-note', 'Staff note', 'nccore_note_box', 'nccore_request', 'side' );
	}
);

function nccore_request_box( WP_Post $post ): void {
	$d = nccore_request_data( $post->ID );
	echo '<p class="nccore-ref"><strong>' . esc_html( $post->post_title ) . '</strong> ' . nccore_status_badge( $post->post_status ) . ' Received ' . esc_html( get_the_date( 'F j, Y, g:i A', $post ) ) . '</p><table class="widefat striped"><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
	foreach ( nccore_request_lines( $post->ID ) as $label => $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( 'booking' === nccore_kind( $post->ID ) ) {
		$car = nccore_vehicles( true )[ $d['vehicle'] ?? '' ] ?? null;
		if ( $car && ( '' === $car['people'] || '' === $car['bags'] ) ) {
			echo '<p class="nccore-warning">The size of this vehicle is not published. Check that it fits the group before you approve.</p>';
		}
		$estimate = nccore_request_estimate( $post->ID );
		if ( $estimate ) {
			echo '<h3>' . ( nccore_one_price() ? 'What is inside the final price' : 'Estimate the customer saw' ) . '</h3><table class="widefat striped nccore-sum"><tbody>';
			foreach ( $estimate['lines'] as list( $label, $amount ) ) {
				echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( nccore_money( (float) $amount ) ) . '</td></tr>';
			}
			echo '</tbody><tfoot><tr><th scope="row">' . ( nccore_one_price() ? 'Final price' : 'Estimated total' ) . '</th><td><strong>' . esc_html( nccore_money( (float) $estimate['total'] ) ) . '</strong></td></tr></tfoot></table>';
		} else {
			echo '<p>No published price covers this trip, so the customer saw no estimate.' . ( $car && '' !== $car['daily'] && 'full-day' === ( $d['trip'] ?? '' ) ? ' One full day in New York City with this vehicle is ' . esc_html( nccore_money( (float) nccore_total( $car, 'daily' ) ) ) . '. More days or places outside the city need your own quote.' : '' ) . '</p>';
		}
	}
	echo nccore_pay_box( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function.
	printf(
		'<p><a class="button" href="%s">Call</a> <a class="button" href="%s">Write an email</a> <a class="button" target="_blank" rel="noopener" href="%s">WhatsApp</a></p>',
		esc_url( nccore_phone_link( $d['phone'] ?? '' ), array( 'tel' ) ),
		esc_url( 'mailto:' . ( $d['email'] ?? '' ) . '?subject=' . rawurlencode( 'Your request ' . $post->post_title ) ),
		esc_url( 'https://wa.me/' . preg_replace( '/\D/', '', $d['phone'] ?? '' ) )
	);
}

function nccore_status_box( WP_Post $post ): void {
	$kind = nccore_kind( $post->ID );
	wp_nonce_field( 'nccore_request', 'nccore_request_nonce' );
	echo '<p><label for="nccore-set-status"><strong>Status</strong></label><br><select id="nccore-set-status" name="nccore_status" style="width:100%">';
	foreach ( nccore_statuses( $kind ) as $status => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $status ), selected( $post->post_status, $status, false ), esc_html( $label ) );
	}
	echo '</select></p>';
	if ( 'booking' === $kind ) {
		printf( '<p><label for="nccore-price"><strong>Price for the customer, $</strong></label><br><input id="nccore-price" name="nccore_price" type="text" inputmode="decimal" value="%s" style="width:100%%"><span class="description">Full price with all fees. Shown in the Approved, Confirmed and Completed emails.</span></p>', esc_attr( (string) get_post_meta( $post->ID, '_nccore_price', true ) ) );
	}
	printf( '<p><label for="nccore-message"><strong>Message to the customer</strong></label><br><textarea id="nccore-message" name="nccore_message" rows="5" style="width:100%%">%s</textarea><span class="description">Goes out with the next status email.</span></p>', esc_textarea( (string) get_post_meta( $post->ID, '_nccore_message', true ) ) );
	echo '<p><button type="submit" class="button button-primary">Save</button></p><p class="description"><strong>A new status emails the customer.</strong> Saving without a new status sends nothing.</p><details><summary>What each status means</summary><dl class="nccore-help">';
	foreach ( nccore_status_help( $kind ) as $label => $text ) {
		echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $text ) . '</dd>';
	}
	echo '</dl></details>';
}

function nccore_note_box( WP_Post $post ): void {
	echo '<p><label for="nccore-note-text">Only staff see this. It is never sent.</label><br><textarea id="nccore-note-text" name="nccore_note" rows="5" style="width:100%">' . esc_textarea( (string) get_post_meta( $post->ID, '_nccore_note', true ) ) . '</textarea></p><p><button type="submit" class="button">Save</button></p>';
}

function nccore_history_box( WP_Post $post ): void {
	echo '<table class="widefat striped"><thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead><tbody>';
	foreach ( array_reverse( get_post_meta( $post->ID, '_nccore_history' ) ) as $line ) {
		$item = json_decode( $line, true );
		if ( is_array( $item ) ) {
			echo '<tr><td>' . esc_html( $item['time'] ?? '' ) . '</td><td>' . esc_html( $item['who'] ?? '' ) . '</td><td>' . esc_html( $item['what'] ?? '' ) . ( empty( $item['note'] ) ? '' : '<br><em>' . nl2br( esc_html( $item['note'] ) ) . '</em>' ) . '</td></tr>';
		} else {
			echo '<tr><td colspan="3">' . esc_html( $line ) . '</td></tr>'; // Written by version 1.0.
		}
	}
	echo '</tbody></table>';
}

/** One row per email, with links to read it and send it again. */
function nccore_mail_rows( array $mails, bool $with_request = false ): void {
	echo '<table class="widefat striped nccore-mails"><thead><tr>' . ( $with_request ? '<th>Request</th>' : '' ) . '<th>Email</th><th>To</th><th>Result</th><th>Last try</th><th></th></tr></thead><tbody>';
	foreach ( $mails as $mail ) {
		$get    = static fn( string $key ) => (string) get_post_meta( $mail->ID, "_nccore_mail_$key", true );
		$state  = $get( 'state' );
		$view   = wp_nonce_url( admin_url( 'admin-post.php?action=nccore_view_mail&mail=' . $mail->ID ), 'nccore_view_mail' );
		$resend = wp_nonce_url( admin_url( 'admin-post.php?action=nccore_resend&mail=' . $mail->ID ), 'nccore_resend_' . $mail->ID );
		echo '<tr>' . ( $with_request ? '<td><a href="' . esc_url( (string) get_edit_post_link( $mail->post_parent ) ) . '">' . esc_html( get_the_title( $mail->post_parent ) ) . '</a></td>' : '' );
		printf(
			'<td>%s</td><td>%s</td><td><strong class="nccore-mail--%s">%s</strong>%s</td><td>%s%s</td><td><a class="button button-small" target="_blank" href="%s">Read</a> <a class="button button-small" href="%s">Send again</a></td></tr>',
			esc_html( $get( 'subject' ) ),
			esc_html( $get( 'to' ) ),
			esc_attr( $state ),
			esc_html( NCCORE_MAIL_STATES[ $state ] ?? $state ),
			$get( 'error' ) ? '<br>' . esc_html( $get( 'error' ) ) : '',
			esc_html( $get( 'time' ) ?: get_the_date( 'M j, Y, g:i A', $mail ) ),
			(int) $get( 'attempts' ) > 1 ? '<br>' . esc_html( $get( 'attempts' ) . ' tries' ) : '',
			esc_url( $view ),
			esc_url( $resend )
		);
	}
	echo '</tbody></table>';
}

function nccore_mail_box( WP_Post $post ): void {
	$mails = nccore_mails( $post->ID );
	if ( ! nccore_mail_allowed() ) {
		echo '<p>Emails are switched off on this site. They are written here instead, exactly as they would be sent.</p>';
	}
	if ( $mails ) {
		nccore_mail_rows( $mails );
	} else {
		echo '<p>No emails yet.</p>';
	}
}

function nccore_mail_log_page(): void {
	if ( ! current_user_can( 'edit_nccore_requests' ) ) {
		return;
	}
	$state = nccore_get( 'state' );
	$page  = max( 1, absint( nccore_get( 'paged' ) ) );
	$args  = array(
		'post_type'      => 'nccore_mail',
		'post_status'    => 'private',
		'posts_per_page' => 50,
		'paged'          => $page,
		'orderby'        => 'ID',
		'order'          => 'DESC',
	);
	if ( isset( NCCORE_MAIL_STATES[ $state ] ) ) {
		$args['meta_key']   = '_nccore_mail_state'; // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_value'] = $state; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	$query = new WP_Query( $args );
	$base  = admin_url( 'edit.php?post_type=nccore_request&page=nccore-mail-log' );
	echo '<div class="wrap"><h1>Email log</h1><p>Every email about a request. "Sent" means that the mail server accepted it. A failed email is tried again after 5 minutes, 30 minutes and 2 hours.</p>';
	echo '<ul class="subsubsub"><li><a href="' . esc_url( $base ) . '">All</a></li>';
	foreach ( array( 'sent' => 'Sent', 'retry' => 'Waiting for another try', 'failed' => 'Failed', 'preview' => 'Not sent, emails off' ) as $key => $label ) {
		printf( ' | <li><a href="%s"%s>%s</a></li>', esc_url( add_query_arg( 'state', $key, $base ) ), $key === $state ? ' class="current"' : '', esc_html( $label ) );
	}
	echo '</ul><br class="clear">';
	if ( $query->posts ) {
		nccore_mail_rows( $query->posts, true );
		$pages = paginate_links(
			array(
				'total'   => $query->max_num_pages,
				'current' => $page,
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
			)
		);
		echo '<p>' . wp_kses_post( (string) $pages ) . '</p>';
	} else {
		echo '<p>No emails here.</p>';
	}
	echo '</div>';
}

/** The email as it was sent. Scripts and forms are blocked, although the templates have none. */
add_action(
	'admin_post_nccore_view_mail',
	static function (): void {
		check_admin_referer( 'nccore_view_mail' );
		$id = absint( nccore_get( 'mail' ) );
		if ( ! current_user_can( 'edit_nccore_requests' ) || 'nccore_mail' !== get_post_type( $id ) ) {
			wp_die( 'You may not read this email.', '', array( 'response' => 403 ) );
		}
		nccore_print_email( (string) get_post_meta( $id, '_nccore_mail_html', true ), (string) get_post_meta( $id, '_nccore_mail_text', true ) );
	}
);

function nccore_print_email( string $html, string $text ): void {
	nocache_headers();
	header( "Content-Security-Policy: default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'" );
	$plain = '1' === nccore_get( 'plain' );
	header( 'Content-Type: ' . ( $plain ? 'text/plain' : 'text/html' ) . '; charset=utf-8' );
	echo $plain ? $text : $html; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text, or built and escaped by nccore_build_email().
	exit;
}

add_action(
	'admin_post_nccore_resend',
	static function (): void {
		$id = absint( nccore_get( 'mail' ) );
		check_admin_referer( 'nccore_resend_' . $id );
		$mail = get_post( $id );
		if ( ! $mail || 'nccore_mail' !== $mail->post_type || ! current_user_can( 'edit_post', $mail->post_parent ) ) {
			wp_die( 'You may not send this email.', '', array( 'response' => 403 ) );
		}
		wp_clear_scheduled_hook( 'nccore_retry_mail', array( $id ) );
		if ( 'sending' === get_post_meta( $id, '_nccore_mail_state', true ) ) {
			update_post_meta( $id, '_nccore_mail_state', 'retry' );
		}
		$state = nccore_send_mail( $id );
		nccore_add_history( $mail->post_parent, sprintf( 'Sent again by hand: "%s". %s', $mail->post_title, NCCORE_MAIL_STATES[ $state ] ) );
		wp_safe_redirect( add_query_arg( 'nccore_resent', $state, admin_url( "post.php?post={$mail->post_parent}&action=edit" ) ) );
		exit;
	}
);

/* ---------- Saving ---------- */

/**
 * Changes the status once. Two people saving at the same moment, or a double click, cannot send two emails:
 * the stored status is swapped only if it still has the old value.
 *
 * @return string State of the email, or an empty text when nothing changed.
 */
function nccore_change_status( int $id, string $status ): string {
	$names = nccore_statuses( nccore_kind( $id ) );
	$old   = (string) get_post_meta( $id, '_nccore_last_status', true );
	if ( '' === $old ) {
		$old = 'nc-new';
		update_post_meta( $id, '_nccore_last_status', $old );
	}
	if ( ! isset( $names[ $status ] ) || $old === $status || ! update_post_meta( $id, '_nccore_last_status', $status, $old ) ) {
		return '';
	}
	wp_update_post(
		array(
			'ID'          => $id,
			'post_status' => $status,
		)
	);
	$note = (string) get_post_meta( $id, '_nccore_message', true );
	$mail = nccore_mail_status( $id, $status );
	nccore_add_history( $id, sprintf( '%s changed to %s. Email: %s', nccore_statuses()[ $old ] ?? $old, $names[ $status ], strtolower( NCCORE_MAIL_STATES[ $mail ] ) ), $note );
	// The message went out with this email, so it must not go out again with the next one.
	delete_post_meta( $id, '_nccore_message' );
	return $mail;
}

add_action(
	'save_post_nccore_request',
	static function ( int $id ): void {
		static $busy = false;
		if ( $busy || ! isset( $_POST['nccore_request_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nccore_request_nonce'] ), 'nccore_request' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$busy = true;
		foreach ( array( 'note', 'message' ) as $key ) {
			$text = isset( $_POST[ "nccore_$key" ] ) && is_string( $_POST[ "nccore_$key" ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ "nccore_$key" ] ) ) : '';
			update_post_meta( $id, "_nccore_$key", wp_slash( $text ) );
		}
		if ( isset( $_POST['nccore_price'] ) && is_string( $_POST['nccore_price'] ) ) {
			$old   = (string) get_post_meta( $id, '_nccore_price', true );
			$price = nccore_sanitize_field( 'price', sanitize_text_field( wp_unslash( $_POST['nccore_price'] ) ) );
			if ( $old !== $price ) {
				update_post_meta( $id, '_nccore_price', $price );
				nccore_add_history( $id, '' === $price ? 'Price removed' : 'Price set to ' . nccore_money( (float) $price ) );
			}
		}
		$mail = nccore_change_status( $id, sanitize_key( $_POST['nccore_status'] ?? '' ) );
		$busy = false;
		add_filter( 'redirect_post_location', static fn( $url ) => add_query_arg( 'nccore_saved', $mail ?: 'none', $url ) );
	}
);

add_action(
	'admin_notices',
	static function (): void {
		if ( 'nccore_request' !== ( get_current_screen()->id ?? '' ) ) {
			return;
		}
		$state = nccore_get( 'nccore_resent' ) ?: nccore_get( 'nccore_saved' );
		$text  = array(
			'none'    => 'Saved. The status is the same, so the customer got no email.',
			'sent'    => 'Done. The mail server accepted the email.',
			'preview' => 'Saved. Emails are off on this site, so the email was only written to the log below.',
			'retry'   => 'Saved, but the email could not be sent. It will be tried again automatically. The reason is under Emails.',
			'failed'  => 'The email could not be sent. The reason is under Emails. Please call the customer.',
		)[ $state ] ?? '';
		if ( $text ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', in_array( $state, array( 'retry', 'failed' ), true ) ? 'error' : 'success', esc_html( $text ) );
		}
	}
);
add_filter( 'post_updated_messages', static fn( array $m ) => $m + array( 'nccore_request' => array_fill( 0, 11, '' ) ) );

// The admin form posts the old status too. WordPress must not turn a request into a draft.
add_filter(
	'wp_insert_post_data',
	static function ( array $data, array $post ): array {
		if ( 'nccore_request' === $data['post_type'] && ! isset( nccore_statuses()[ $data['post_status'] ] ) && 'trash' !== $data['post_status'] && ! empty( $post['ID'] ) ) {
			$data['post_status'] = get_post_status( $post['ID'] ) ?: 'nc-new';
		}
		return $data;
	},
	10,
	2
);
