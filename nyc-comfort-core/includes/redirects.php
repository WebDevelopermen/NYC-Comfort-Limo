<?php
/**
 * Old addresses. Edited under Settings, Redirects. One step only, never a chain.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

/** Redirects as [ old path => new path ]. */
function nccore_redirects(): array {
	$saved = get_option( 'nccore_redirects', array() );
	return is_array( $saved ) ? $saved : array();
}

function nccore_clean_path( string $path ): string {
	$path = (string) wp_parse_url( trim( $path ), PHP_URL_PATH );
	$path = '/' . trim( strtolower( rawurldecode( $path ) ), '/' ) . '/';
	return '//' === $path ? '/' : preg_replace( '#[^a-z0-9/_\-.]#', '', $path );
}

/** Reads the text box: one "old new" pair per line. */
function nccore_parse_redirects( string $text ): array {
	$list = array();
	foreach ( preg_split( '/\R/', $text ) as $line ) {
		$parts = preg_split( '/[\s,]+/', trim( $line ) );
		if ( count( $parts ) < 2 ) {
			continue;
		}
		$from = nccore_clean_path( $parts[0] );
		$to   = nccore_clean_path( $parts[1] );
		if ( '/' !== $from && $from !== $to ) {
			$list[ $from ] = $to;
		}
	}
	foreach ( $list as $from => $to ) { // Follow chains once, here, so visitors never do.
		$seen = array( $from => true );
		while ( isset( $list[ $to ] ) && ! isset( $seen[ $to ] ) ) {
			$seen[ $to ] = true;
			$to          = $list[ $to ];
		}
		if ( $to === $from ) {
			unset( $list[ $from ] );
		} else {
			$list[ $from ] = $to;
		}
	}
	return $list;
}

// Runs before WordPress guesses an address for a missing page.
add_action(
	'template_redirect',
	static function (): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '/' !== $home && str_starts_with( $path, rtrim( $home, '/' ) ) ) {
			$path = substr( $path, strlen( rtrim( $home, '/' ) ) );
		}
		$target = nccore_redirects()[ nccore_clean_path( $path ) ] ?? '';
		if ( '' === $target && is_author() ) {
			$target = '/about/'; // Author pages show the login name.
		}
		if ( '' !== $target ) {
			$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
			wp_safe_redirect( home_url( $target ) . ( $query && ! is_author() ? "?$query" : '' ), 301, 'NYC Comfort Core' );
			exit;
		}
	},
	1
);

// The same login name is also hidden from ?author=1 and the public user list.
add_filter(
	'rest_endpoints',
	static function ( array $endpoints ): array {
		if ( ! is_user_logged_in() ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}
);
