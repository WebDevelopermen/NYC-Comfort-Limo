<?php
/**
 * Loads Vite assets: from the dev server while it runs, otherwise from the build in /dist.
 *
 * @package LuxuryChauffeur3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether this is a local or development site.
 */
function lc3d_is_local(): bool {
	return in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
}

/**
 * URL of the running Vite dev server, or an empty string.
 *
 * Vite refreshes the .vite-hot file every few seconds, so a file left behind
 * by a crashed server goes stale and the built assets are used again.
 */
function lc3d_dev_server_url(): string {
	$file = get_template_directory() . '/.vite-hot';

	if ( ! lc3d_is_local() || ! is_readable( $file ) ) {
		return '';
	}

	clearstatcache( true, $file );

	if ( time() - (int) filemtime( $file ) > 15 ) {
		return '';
	}

	return untrailingslashit( trim( (string) file_get_contents( $file ) ) );
}

/**
 * Files Vite built for one entry: file, css, imports.
 *
 * @param string $entry Entry path relative to the theme.
 */
function lc3d_built_files( string $entry ): array {
	static $manifest = null;
	if ( null === $manifest ) {
		$file     = get_template_directory() . '/dist/manifest.json';
		$manifest = is_readable( $file ) ? ( wp_json_file_decode( $file, array( 'associative' => true ) ) ?: array() ) : array();
	}
	return $manifest[ $entry ] ?? array();
}

/**
 * Enqueue one Vite entry.
 *
 * @param string $handle Script and style handle.
 * @param string $entry  Entry path relative to the theme, e.g. src/js/main.js.
 */
function lc3d_enqueue_entry( string $handle, string $entry ): void {
	$dev_url = lc3d_dev_server_url();

	if ( '' !== $dev_url ) {
		wp_enqueue_script_module( 'lc3d-vite-client', $dev_url . '/@vite/client', array(), null );
		wp_enqueue_script_module( $handle, $dev_url . '/' . $entry, array(), null );
		return;
	}

	$built = lc3d_built_files( $entry );

	if ( empty( $built['file'] ) ) {
		return;
	}

	$dist = get_template_directory_uri() . '/dist/';

	// File names are hashed, so no version query is needed.
	wp_enqueue_script_module( $handle, $dist . $built['file'], array(), null );

	foreach ( $built['css'] ?? array() as $index => $css ) {
		wp_enqueue_style( $handle . '-' . $index, $dist . $css, array(), null );
	}
}

// The plugin says when a page shows the city map. Only those pages load the map code.
add_action(
	'nccore_map_needed',
	static function (): void {
		lc3d_enqueue_entry( 'lc3d-map', 'src/js/map.js' );
		add_action( 'wp_head', 'lc3d_preload_map', 2 );
	}
);

/** The 3D part of the map starts downloading with the page, not after the first script has run. */
function lc3d_preload_map(): void {
	$city = lc3d_built_files( 'src/js/map/city.js' );
	if ( '' === lc3d_dev_server_url() && ! empty( $city['file'] ) ) {
		printf( '<link rel="modulepreload" href="%s">' . "\n", esc_url( get_template_directory_uri() . '/dist/' . $city['file'] ) );
	}
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		lc3d_enqueue_entry( 'lc3d-main', 'src/js/main.js' );

		// Local only: /?library-check=1 tests Three.js, GSAP and Lenis inside WordPress.
		if ( lc3d_is_local() && isset( $_GET['library-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			lc3d_enqueue_entry( 'lc3d-library-check', 'src/js/library-check.js' );
		}
	}
);
