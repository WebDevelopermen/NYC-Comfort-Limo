<?php
/**
 * Emails screen: edit the words, see the result, send a test.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

function nccore_emails_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$list = nccore_email_templates();
	$key  = nccore_get( 'template' );
	$key  = isset( $list[ $key ] ) ? $key : array_key_first( $list );
	$own  = (array) ( ( (array) get_option( 'nccore_emails', array() ) )[ $key ] ?? array() );
	$base = admin_url( 'admin.php?page=nccore-emails' );
	$view = wp_nonce_url( admin_url( 'admin-post.php?action=nccore_preview&template=' . $key ), 'nccore_preview' );
	$text = array(
		'saved'    => array( 'success', 'Saved.' ),
		'reset'    => array( 'success', 'The built-in words are back.' ),
		'sent'     => array( 'success', 'The mail server accepted the test email. Check the inbox and the spam folder.' ),
		'preview'  => array( 'info', 'Emails are off on this site, so nothing was sent. The preview shows what would arrive.' ),
		'failed'   => array( 'error', 'The test email could not be sent: ' . (string) get_transient( 'nccore_test_error' ) ),
		'badaddr'  => array( 'error', 'Enter a valid email address for the test.' ),
	)[ nccore_get( 'done' ) ] ?? null;

	echo '<div class="wrap"><h1>Emails</h1><div class="nccore-brand"><img src="' . esc_url( nccore_logo_url( 'dark' ) ) . '" alt="' . esc_attr( nccore_business( 'name' ) ) . '"></div>';
	if ( $text ) {
		printf( '<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr( $text[0] ), esc_html( $text[1] ) );
	}
	echo '<div class="nccore-emails"><nav aria-label="Email templates">';
	foreach ( $list as $name => $template ) {
		printf( '<a href="%s"%s>%s</a>', esc_url( add_query_arg( 'template', $name, $base ) ), $name === $key ? ' aria-current="page"' : '', esc_html( $template[0] ) );
	}
	echo '</nav><div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h2>' . esc_html( $list[ $key ][0] ) . '</h2><p>An empty box uses the built-in words. You can write <code>{first_name}</code>, <code>{name}</code>, <code>{reference}</code>, <code>{status}</code>, <code>{vehicle}</code>, <code>{business}</code> and <code>{phone}</code>.</p>';
	wp_nonce_field( 'nccore_emails' );
	echo '<input type="hidden" name="action" value="nccore_emails"><input type="hidden" name="template" value="' . esc_attr( $key ) . '">';
	printf( '<p><label for="nc-subject"><strong>Subject</strong></label><br><input class="large-text" id="nc-subject" name="subject" value="%s" placeholder="%s"></p>', esc_attr( $own['subject'] ?? '' ), esc_attr( $list[ $key ][1] ) );
	printf( '<p><label for="nc-heading"><strong>Heading</strong></label><br><input class="large-text" id="nc-heading" name="heading" value="%s" placeholder="%s"></p>', esc_attr( $own['heading'] ?? '' ), esc_attr( $list[ $key ][2] ) );
	printf( '<p><label for="nc-text"><strong>Text</strong></label><br><textarea class="large-text" id="nc-text" name="text" rows="12" placeholder="%s">%s</textarea></p>', esc_attr( $list[ $key ][3] ), esc_textarea( $own['text'] ?? '' ) );
	echo '<p class="description">The logo, trip details, price and contact details are added by themselves.</p>';
	submit_button( 'Save', 'primary', 'save', false );
	echo ' ';
	submit_button( 'Use the built-in words', 'secondary', 'reset', false );
	echo '</form><hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h2>Send a test</h2><p>Sends this email with invented details.</p>';
	wp_nonce_field( 'nccore_test_mail' );
	echo '<input type="hidden" name="action" value="nccore_test_mail"><input type="hidden" name="template" value="' . esc_attr( $key ) . '"><p><label for="nc-to">Send to</label><br><input class="regular-text" type="email" id="nc-to" name="to" value="' . esc_attr( nccore_business( 'email' ) ) . '" required></p>';
	submit_button( 'Send test email', 'secondary', 'send', false );
	echo '</form></div><div class="nccore-preview"><p><strong>Preview</strong> with invented details. <a target="_blank" href="' . esc_url( $view ) . '">Open in a new tab</a>, <a target="_blank" href="' . esc_url( add_query_arg( 'plain', '1', $view ) ) . '">plain text</a></p><iframe title="Email preview" sandbox src="' . esc_url( $view ) . '"></iframe></div></div></div>';
}

/** The template named in a request, or an empty text. */
function nccore_posted_template(): string {
	// phpcs:ignore WordPress.Security.NonceVerification -- every caller has checked its nonce.
	$key = sanitize_key( $_REQUEST['template'] ?? '' );
	return isset( nccore_email_templates()[ $key ] ) ? $key : '';
}

function nccore_emails_back( string $key, string $done ): void {
	wp_safe_redirect( add_query_arg( array( 'template' => $key, 'done' => $done ), admin_url( 'admin.php?page=nccore-emails' ) ) ); // phpcs:ignore WordPress.Arrays
	exit;
}

add_action(
	'admin_post_nccore_emails',
	static function (): void {
		check_admin_referer( 'nccore_emails' );
		$key = nccore_posted_template();
		if ( ! current_user_can( 'manage_options' ) || ! $key ) {
			wp_die( 'You may not change emails.', '', array( 'response' => 403 ) );
		}
		$saved = (array) get_option( 'nccore_emails', array() );
		if ( isset( $_POST['reset'] ) ) {
			unset( $saved[ $key ] );
		} else {
			$saved[ $key ] = array(
				'subject' => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ),
				'heading' => sanitize_text_field( wp_unslash( $_POST['heading'] ?? '' ) ),
				'text'    => sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ),
			);
		}
		update_option( 'nccore_emails', $saved, false );
		nccore_emails_back( $key, isset( $_POST['reset'] ) ? 'reset' : 'saved' );
	}
);

add_action(
	'admin_post_nccore_preview',
	static function (): void {
		check_admin_referer( 'nccore_preview' );
		$key = nccore_posted_template();
		if ( ! current_user_can( 'manage_options' ) || ! $key ) {
			wp_die( 'You may not see this.', '', array( 'response' => 403 ) );
		}
		$mail = nccore_build_email( $key, nccore_email_sample( $key ) );
		nccore_print_email( $mail['html'], $mail['text'] );
	}
);

add_action(
	'admin_post_nccore_test_mail',
	static function (): void {
		check_admin_referer( 'nccore_test_mail' );
		$key = nccore_posted_template();
		if ( ! current_user_can( 'manage_options' ) || ! $key ) {
			wp_die( 'You may not send emails.', '', array( 'response' => 403 ) );
		}
		$to = sanitize_email( wp_unslash( $_POST['to'] ?? '' ) );
		if ( ! is_email( $to ) ) {
			nccore_emails_back( $key, 'badaddr' );
		}
		$data              = nccore_email_sample( $key );
		$data['reference'] = 'TEST';
		$state             = nccore_queue_mail( 0, $key, $data, $to, nccore_business( 'email' ) );
		// A test is not part of any request, so it is not kept or repeated.
		$test = get_posts( array( 'post_type' => 'nccore_mail', 'post_status' => 'private', 'post_parent' => 0, 'numberposts' => 20 ) ); // phpcs:ignore WordPress.Arrays
		foreach ( $test as $mail ) {
			set_transient( 'nccore_test_error', (string) get_post_meta( $mail->ID, '_nccore_mail_error', true ), 5 * MINUTE_IN_SECONDS );
			wp_clear_scheduled_hook( 'nccore_retry_mail', array( $mail->ID ) );
			wp_delete_post( $mail->ID, true );
		}
		nccore_emails_back( $key, in_array( $state, array( 'sent', 'preview' ), true ) ? $state : 'failed' );
	}
);
