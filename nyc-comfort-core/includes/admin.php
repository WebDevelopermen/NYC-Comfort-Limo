<?php
/**
 * Admin screens: settings, content import, vehicle and page forms, and simpler page lists.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Menus ---------- */

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page( 'Business Settings', 'Business Settings', 'manage_options', 'nccore-business', static fn() => nccore_settings_page( 'business', 'Business Settings', 'One change here updates the whole site.' ), 'dashicons-building', 23 );
		add_submenu_page( 'nccore-business', 'Booking Settings', 'Booking Settings', 'manage_options', 'nccore-booking', static fn() => nccore_settings_page( 'booking', 'Booking Settings', 'Rules for the request form, emails, and optional outside services.' ) );
		add_submenu_page( 'nccore-business', 'Fees and Minimums', 'Fees and Minimums', 'manage_options', 'nccore-fees', static fn() => nccore_settings_page( 'fees', 'Fees and Minimums', 'Used for estimates, rate pages and policy texts. Base prices are under Vehicles.' ) );
		add_submenu_page( 'nccore-business', 'Emails', 'Emails', 'manage_options', 'nccore-emails', 'nccore_emails_page' );
		add_submenu_page( 'nccore-business', 'Mail Server', 'Mail Server', 'manage_options', 'nccore-smtp', static fn() => nccore_settings_page( 'smtp', 'Mail Server', 'How emails leave this website. Nothing is sent until "Send emails" is on under Booking Settings.' ) );
		add_submenu_page( 'nccore-business', 'Redirects', 'Redirects', 'manage_options', 'nccore-redirects', 'nccore_redirects_page' );
		add_submenu_page( 'nccore-business', 'Content import', 'Content import', 'manage_options', 'nccore-import', 'nccore_import_page' );
		foreach ( array( 'service' => 'Services', 'area' => 'Areas', 'airport' => 'Airports' ) as $type => $label ) {
			add_submenu_page( 'edit.php?post_type=page', $label, $label, 'edit_pages', "edit.php?post_type=page&nccore_type=$type" );
		}
	}
);

function nccore_settings_page( string $group, string $title, string $intro ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $intro ) . '</p>';
	settings_errors();
	if ( 'booking' === $group && ! nccore_mail_allowed() ) {
		echo '<div class="notice notice-info inline"><p>Emails are off on this site. Requests are saved, and each one shows a preview of the email.</p></div>';
	}
	echo '<form method="post" action="options.php"><div class="nccore-fields">';
	settings_fields( "nccore_$group" );
	foreach ( nccore_settings_fields( $group ) as $key => $field ) {
		nccore_render_field( "nccore_{$group}[$key]", "nccore-$key", array( $field[0], $field[1], $field[3], $field[4] ?? array() ), nccore_setting( $group, $key ) );
	}
	echo '</div>';
	submit_button( 'Save' );
	echo '</form>';
	if ( 'booking' === $group ) {
		printf(
			'<hr><h2>Private test</h2><p>Test the real forms and emails while online requests stay closed for visitors. Only administrators can open these links. A test is marked TEST and writes only to %s.</p><p><a class="button" target="_blank" href="%s">Test the booking form</a> <a class="button" target="_blank" href="%s">Test the contact form</a></p>',
			esc_html( implode( ' or ', nccore_test_addresses() ) ),
			esc_url( add_query_arg( 'nc_test', '1', nccore_page_url( 'booking' ) ) ),
			esc_url( add_query_arg( 'nc_test', '1', nccore_page_url( 'contact' ) ) )
		);
	}
	echo '</div>';
}

/* ---------- Redirects ---------- */

function nccore_redirects_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['nccore_redirects'] ) ) {
		check_admin_referer( 'nccore_redirects' );
		update_option( 'nccore_redirects', nccore_parse_redirects( sanitize_textarea_field( wp_unslash( $_POST['nccore_redirects'] ) ) ) );
		echo '<div class="notice notice-success"><p>Saved.</p></div>';
	}
	$lines = array();
	foreach ( nccore_redirects() as $from => $to ) {
		$lines[] = "$from $to";
	}
	echo '<div class="wrap"><h1>Redirects</h1><p>One per line: the old address, a space, then the new one. Visitors and Google are sent on permanently.</p><form method="post">';
	wp_nonce_field( 'nccore_redirects' );
	echo '<textarea name="nccore_redirects" rows="24" class="large-text code" aria-label="Redirects">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
	submit_button( 'Save' );
	echo '</form></div>';
}

/* ---------- Import ---------- */

function nccore_import_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>Content import</h1><p>Adds the pages, vehicles, prices, questions, menus and redirects from the current website. You can run it again at any time. Anything you have edited stays as you left it.</p>';
	if ( isset( $_POST['nccore_import'] ) ) {
		check_admin_referer( 'nccore_import' );
		$log = ( new Nccore_Importer( ! empty( $_POST['nccore_replace'] ) ) )->run();
		printf( '<div class="notice notice-success"><p>%d added, %d updated, %d already up to date.</p></div>', (int) $log['created'], (int) $log['updated'], (int) $log['same'] );
		if ( $log['kept'] ) {
			echo '<h2>Left as you had them</h2><ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', $log['kept'] ) ) . '</li></ul>';
		}
	}
	echo '<form method="post">';
	wp_nonce_field( 'nccore_import' );
	echo '<p><label><input type="checkbox" name="nccore_replace" value="1"> Also replace the text of pages that were here before the first import. WordPress keeps the old text under Revisions.</label></p>';
	submit_button( 'Import content', 'primary', 'nccore_import' );
	echo '</form></div>';
}

/* ---------- Forms beside vehicles and pages ---------- */

add_action(
	'add_meta_boxes',
	static function ( string $type ): void {
		if ( 'nccore_vehicle' === $type ) {
			remove_meta_box( 'postexcerpt', $type, 'normal' );
			add_meta_box( 'postexcerpt', 'Short description', 'post_excerpt_meta_box', $type, 'normal', 'high' );
			add_meta_box( 'nccore-vehicle', 'Prices and details', static fn( $post ) => nccore_fields_box( $post, nccore_vehicle_fields() ), $type, 'normal', 'high' );
		}
		if ( 'page' === $type ) {
			add_meta_box( 'nccore-page', 'Page details', static fn( $post ) => nccore_fields_box( $post, nccore_page_fields() ), $type, 'normal', 'high' );
		}
		if ( in_array( $type, array( 'page', 'post', 'nccore_vehicle' ), true ) ) {
			add_meta_box( 'nccore-seo', 'Google and sharing', static fn( $post ) => nccore_fields_box( $post, nccore_seo_fields() ), $type, 'normal', 'default' );
		}
	}
);

function nccore_fields_box( WP_Post $post, array $fields ): void {
	wp_nonce_field( 'nccore_fields_' . $post->ID, 'nccore_fields_nonce', false );
	if ( isset( $fields['type'] ) ) { // Only show the fields that matter for this kind of page.
		$type = nccore_field( $post->ID, 'type' );
		$show = array(
			'area'    => array( 'type', 'h1', 'short', 'place', 'point', 'near', 'miles_jfk', 'miles_lga', 'miles_ewr', 'miles_teb' ),
			'airport' => array( 'type', 'h1', 'short', 'place', 'full', 'town' ),
		)[ $type ] ?? array( 'type', 'h1', 'short', 'vehicle', 'place' );
		foreach ( array_diff( array_keys( $fields ), $show ) as $key ) { // Hidden fields keep their values.
			printf( '<input type="hidden" name="nccore[%s]" value="%s">', esc_attr( $key ), esc_attr( nccore_field( $post->ID, $key ) ) );
			unset( $fields[ $key ] );
		}
	}
	nccore_render_fields( $fields, $post->ID );
}

add_action(
	'save_post',
	static function ( int $id, WP_Post $post ): void {
		if ( ! isset( $_POST['nccore_fields_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nccore_fields_nonce'] ), "nccore_fields_$id" ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		if ( 'nccore_vehicle' === $post->post_type ) {
			nccore_save_fields( $id, nccore_vehicle_fields() + nccore_seo_fields() );
		} elseif ( 'page' === $post->post_type ) {
			nccore_save_fields( $id, nccore_page_fields() + nccore_seo_fields() );
		} elseif ( 'post' === $post->post_type ) {
			nccore_save_fields( $id, nccore_seo_fields() );
		}
	},
	10,
	2
);

/* ---------- Lists ---------- */

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ): void {
		if ( ! $query->is_main_query() ) {
			return;
		}
		$type = isset( $_GET['nccore_type'] ) ? sanitize_key( $_GET['nccore_type'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a list filter.
		if ( 'page' === $query->get( 'post_type' ) && isset( nccore_page_types()[ $type ] ) && $type ) {
			$query->set( 'meta_key', '_nccore_type' );
			$query->set( 'meta_value', $type );
		}
		if ( in_array( $query->get( 'post_type' ), array( 'nccore_vehicle', 'nccore_faq' ), true ) && ! $query->get( 'orderby' ) ) {
			$query->set( 'orderby', 'menu_order' );
			$query->set( 'order', 'ASC' );
		}
	}
);

add_filter(
	'manage_nccore_vehicle_posts_columns',
	static fn( array $c ) => array(
		'cb'      => $c['cb'],
		'photo'   => 'Photo',
		'title'   => 'Vehicle',
		'size'    => 'People, bags',
		'hourly'  => 'Hour',
		'daily'   => 'Day',
		'jfk_lga' => 'JFK, LGA',
		'ewr'     => 'Newark',
		'teb'     => 'Teterboro',
		'confirm' => 'To be confirmed',
	)
);

add_action(
	'manage_nccore_vehicle_posts_custom_column',
	static function ( string $column, int $id ): void {
		if ( 'photo' === $column ) {
			echo get_the_post_thumbnail( $id, array( 120, 68 ) );
		} elseif ( 'size' === $column ) {
			echo esc_html( ( nccore_field( $id, 'people' ) ?: '?' ) . ', ' . ( nccore_field( $id, 'bags' ) ?: '?' ) );
		} elseif ( 'confirm' === $column ) {
			echo esc_html( nccore_field( $id, 'confirm' ) );
		} else {
			echo esc_html( nccore_price( nccore_field( $id, $column ) ) );
		}
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	static function (): void {
		$screen = get_current_screen();
		$ours   = $screen && ( str_contains( (string) $screen->id, 'nccore' ) || in_array( $screen->post_type, array( 'page', 'post' ), true ) );
		if ( $ours || ( $screen && str_contains( (string) $screen->id, 'nccore-' ) ) ) {
			wp_enqueue_media();
			wp_enqueue_style( 'nccore-admin', NCCORE_URL . 'assets/admin.css', array(), NCCORE_VERSION );
			wp_enqueue_script( 'nccore-admin', NCCORE_URL . 'assets/admin.js', array( 'jquery' ), NCCORE_VERSION, true );
		}
	}
);

// A booking manager lands on the requests, not on an empty dashboard.
add_filter(
	'login_redirect',
	static fn( $to, $asked, $user ) => $user instanceof WP_User && in_array( 'nccore_booking_manager', $user->roles, true ) ? admin_url( 'edit.php?post_type=nccore_request' ) : $to,
	10,
	3
);

/** One look at what still needs the client. */
add_action(
	'wp_dashboard_setup',
	static function (): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'nccore_open',
			'Before launch',
			static function (): void {
				$list = array();
				foreach ( nccore_vehicles( true ) as $v ) {
					$note = nccore_field( $v['post'], 'confirm' );
					if ( $note ) {
						$list[] = '<a href="' . esc_url( get_edit_post_link( $v['post'] ) ) . '">' . esc_html( $v['name'] ) . '</a>: ' . esc_html( $note );
					}
				}
				if ( '1' !== nccore_setting( 'booking', 'compliance' ) ) {
					$list[] = '<strong>Licensing is not verified.</strong> A live website takes no requests until this is ticked under Booking Settings.';
				}
				if ( '1' !== nccore_setting( 'booking', 'policies' ) ) {
					$list[] = 'The terms, cancellation and privacy texts are drafts until the client approves them.';
				}
				if ( '' === nccore_setting( 'smtp', 'host' ) ) {
					$list[] = 'No mail server is set.';
				}
				if ( ! nccore_mail_allowed() ) {
					$list[] = 'Emails are switched off.';
				}
				echo '<ul class="ul-disc"><li>' . implode( '</li><li>', $list ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}
		);
	}
);
