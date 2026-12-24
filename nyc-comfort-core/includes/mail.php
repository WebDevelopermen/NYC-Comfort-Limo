<?php
/**
 * Emails. Nothing leaves a local or development site, and nothing leaves any site until "Send emails" is on.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

function nccore_mail_allowed(): bool {
	return '1' === nccore_setting( 'booking', 'send_email' ) && ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
}

// On a local site every email WordPress tries to send is stopped, not only ours.
add_filter(
	'pre_wp_mail',
	static function ( $stop ) {
		return in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ? true : $stop;
	}
);

/* ---------- Mail server ---------- */

// Only on sites that may send. Password resets and other WordPress emails use the same server.
add_action(
	'phpmailer_init',
	static function ( $mailer ): void {
		$host = nccore_setting( 'smtp', 'host' );
		if ( '' === $host || ! nccore_mail_allowed() ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host       = $host; // phpcs:disable WordPress.NamingConventions.ValidVariableName -- PHPMailer's names.
		$mailer->Port       = (int) nccore_setting( 'smtp', 'port' );
		$mailer->SMTPSecure = nccore_setting( 'smtp', 'secure' );
		$mailer->SMTPAuth   = '' !== nccore_setting( 'smtp', 'user' );
		$mailer->Username   = nccore_setting( 'smtp', 'user' );
		$mailer->Password   = nccore_secret( 'NCCORE_SMTP_PASSWORD', 'pass', 'smtp' );
		if ( str_ends_with( strtolower( $host ), 'gmail.com' ) ) {
			$mailer->Password = str_replace( ' ', '', $mailer->Password ); // Google shows app passwords in groups of four.
		}
		$mailer->Timeout    = 15;
		$mailer->Sender     = nccore_setting( 'smtp', 'from_email' ); // phpcs:enable
	}
);

/* ---------- Delivery log. One private post per email ---------- */

const NCCORE_MAIL_STATES = array(
	'sent'    => 'Sent',
	'failed'  => 'Failed',
	'retry'   => 'Failed, will try again',
	'sending' => 'Stopped while sending. Check the mailbox before you send it again',
	'preview' => 'Not sent, emails are off here',
);

/** Waiting time before each new attempt, in seconds. */
const NCCORE_MAIL_RETRY = array( 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS );

/**
 * Writes an email to the log and sends it. The request itself is already saved at this point.
 *
 * @return string State from NCCORE_MAIL_STATES.
 */
function nccore_queue_mail( int $request, string $template, array $data, string $to, string $reply_to ): string {
	$mail = nccore_build_email( $template, $data );
	$id   = wp_insert_post(
		array(
			'post_type'   => 'nccore_mail',
			'post_status' => 'private',
			'post_parent' => $request,
			'post_title'  => wp_slash( $mail['subject'] ),
			'post_author' => 0,
		)
	);
	if ( ! $id ) {
		return 'failed';
	}
	foreach ( array(
		'template' => $template,
		'to'       => $to,
		'reply_to' => $reply_to,
		'subject'  => $mail['subject'],
		'html'     => $mail['html'],
		'text'     => $mail['text'],
		'attempts' => 0,
		'state'    => 'retry',
	) as $key => $value ) {
		update_post_meta( $id, "_nccore_mail_$key", is_string( $value ) ? wp_slash( $value ) : $value );
	}
	return nccore_send_mail( $id );
}

/** Sends one logged email. Only one process can hold an email at a time, so it never goes out twice by accident. */
function nccore_send_mail( int $id ): string {
	$state = (string) get_post_meta( $id, '_nccore_mail_state', true );
	if ( ! nccore_mail_allowed() ) {
		update_post_meta( $id, '_nccore_mail_state', 'preview' );
		return 'preview';
	}
	if ( 'sending' === $state || ! update_post_meta( $id, '_nccore_mail_state', 'sending', $state ) ) {
		return 'sending';
	}
	$error    = '';
	$html     = (string) get_post_meta( $id, '_nccore_mail_html', true );
	$text     = (string) get_post_meta( $id, '_nccore_mail_text', true );
	$reply_to = (string) get_post_meta( $id, '_nccore_mail_reply_to', true );
	$plain    = static function ( $mailer ) use ( $text ): void {
		$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	};
	$failed   = static function ( $e ) use ( &$error ): void {
		$error = $e->get_error_message();
	};
	add_action( 'phpmailer_init', $plain );
	add_action( 'wp_mail_failed', $failed );
	// Header values are single lines already: the sender is cleaned by the settings, the address by is_email().
	$sent = wp_mail(
		(string) get_post_meta( $id, '_nccore_mail_to', true ),
		(string) get_post_meta( $id, '_nccore_mail_subject', true ),
		$html,
		array_filter(
			array(
				'Content-Type: text/html; charset=UTF-8',
				sprintf( 'From: %s <%s>', str_replace( array( '<', '>', '"' ), '', nccore_setting( 'smtp', 'from_name' ) ), nccore_setting( 'smtp', 'from_email' ) ),
				$reply_to ? "Reply-To: $reply_to" : '',
			)
		)
	);
	remove_action( 'phpmailer_init', $plain );
	remove_action( 'wp_mail_failed', $failed );

	$attempts = 1 + (int) get_post_meta( $id, '_nccore_mail_attempts', true );
	update_post_meta( $id, '_nccore_mail_attempts', $attempts );
	update_post_meta( $id, '_nccore_mail_time', nccore_now()->format( 'M j, Y, g:i A' ) );
	update_post_meta( $id, '_nccore_mail_error', wp_slash( $sent ? '' : ( $error ?: 'The mail server gave no reason.' ) ) );
	$state = 'sent';
	if ( ! $sent ) {
		$wait  = NCCORE_MAIL_RETRY[ $attempts - 1 ] ?? 0;
		$state = $wait ? 'retry' : 'failed';
		if ( $wait ) {
			wp_schedule_single_event( time() + $wait, 'nccore_retry_mail', array( $id ) );
		}
	}
	update_post_meta( $id, '_nccore_mail_state', $state );
	return $state;
}

add_action(
	'nccore_retry_mail',
	static function ( int $id ): void {
		if ( 'retry' === get_post_meta( $id, '_nccore_mail_state', true ) ) {
			nccore_send_mail( $id );
		}
	}
);

/** Emails of a request, newest first. */
function nccore_mails( int $request ): array {
	return get_posts(
		array(
			'post_type'   => 'nccore_mail',
			'post_status' => 'private',
			'post_parent' => $request,
			'numberposts' => 100,
			'orderby'     => 'ID',
			'order'       => 'DESC',
		)
	);
}

function nccore_mail_failed( int $request ): bool {
	foreach ( nccore_mails( $request ) as $mail ) {
		if ( in_array( get_post_meta( $mail->ID, '_nccore_mail_state', true ), array( 'failed', 'retry', 'sending' ), true ) ) {
			return true;
		}
	}
	return false;
}

/* ---------- When emails go out ---------- */

/**
 * A new request: one email to the team, one to the customer.
 *
 * @return string State of the customer's email, or an empty text when it is switched off.
 */
function nccore_mail_request( int $id ): string {
	$data = nccore_email_data( $id );
	$team = nccore_setting( 'booking', 'recipient' ) ?: nccore_business( 'email' );
	nccore_queue_mail( $id, 'admin_' . $data['kind'], $data, $team, $data['email'] );
	if ( '1' !== nccore_setting( 'booking', 'copy' ) ) {
		return '';
	}
	return nccore_queue_mail( $id, 'customer_' . $data['kind'], $data, $data['email'], nccore_business( 'email' ) );
}

/** A new status: one email to the customer. Called only after the status really changed. */
function nccore_mail_status( int $id, string $status ): string {
	$data = nccore_email_data( $id );
	return nccore_queue_mail( $id, nccore_status_template( $data['kind'], $status ), $data, $data['email'], nccore_business( 'email' ) );
}

// The log belongs to the request and disappears with it.
add_action(
	'before_delete_post',
	static function ( int $id ): void {
		if ( 'nccore_request' === get_post_type( $id ) ) {
			foreach ( nccore_mails( $id ) as $mail ) {
				wp_clear_scheduled_hook( 'nccore_retry_mail', array( $mail->ID ) );
				wp_delete_post( $mail->ID, true );
			}
		}
	}
);

/* ---------- Privacy: export, erase and automatic removal ---------- */

add_action(
	'nccore_daily',
	static function (): void {
		$days = (int) nccore_setting( 'booking', 'retention' );
		if ( $days < 1 ) {
			return;
		}
		$old = get_posts(
			array(
				'post_type'   => 'nccore_request',
				'post_status' => array_keys( nccore_statuses() ),
				'numberposts' => 200,
				'fields'      => 'ids',
				'date_query'  => array( array( 'before' => "$days days ago" ) ),
			)
		);
		foreach ( $old as $id ) {
			wp_delete_post( $id, true );
		}
	}
);

function nccore_requests_of( string $email ): array {
	return get_posts(
		array(
			'post_type'   => 'nccore_request',
			'post_status' => array_merge( array_keys( nccore_statuses() ), array( 'trash' ) ),
			'numberposts' => 500,
			'fields'      => 'ids',
			'meta_key'    => '_nccore_email', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => strtolower( trim( $email ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( array $list ): array {
		$list['nyc-comfort-core'] = array(
			'exporter_friendly_name' => 'Booking requests',
			'callback'               => static function ( string $email ): array {
				$data = array();
				foreach ( nccore_requests_of( $email ) as $id ) {
					$rows = array();
					foreach ( nccore_request_lines( $id ) as $label => $value ) {
						$rows[] = array(
							'name'  => $label,
							'value' => $value,
						);
					}
					$rows[] = array(
						'name'  => 'Status',
						'value' => nccore_statuses()[ get_post_status( $id ) ] ?? '',
					);
					foreach ( nccore_mails( $id ) as $mail ) {
						if ( str_starts_with( (string) get_post_meta( $mail->ID, '_nccore_mail_template', true ), 'admin_' ) ) {
							continue; // Only what was sent to the customer.
						}
						$rows[] = array(
							'name'  => 'Email: ' . $mail->post_title,
							'value' => get_post_meta( $mail->ID, '_nccore_mail_text', true ),
						);
					}
					$data[] = array(
						'group_id'    => 'nccore_requests',
						'group_label' => 'Booking requests',
						'item_id'     => "request-$id",
						'data'        => $rows,
					);
				}
				return array(
					'data' => $data,
					'done' => true,
				);
			},
		);
		return $list;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( array $list ): array {
		$list['nyc-comfort-core'] = array(
			'eraser_friendly_name' => 'Booking requests',
			'callback'             => static function ( string $email ): array {
				$ids = nccore_requests_of( $email );
				foreach ( $ids as $id ) {
					wp_delete_post( $id, true );
				}
				return array(
					'items_removed'  => count( $ids ),
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $list;
	}
);
