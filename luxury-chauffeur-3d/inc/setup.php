<?php
/**
 * Theme setup: font preload, body classes, the fixed map layer and menus.
 *
 * @package LuxuryChauffeur3D
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function (): void {
		load_theme_textdomain( 'luxury-chauffeur-3d', get_template_directory() . '/languages' );
		add_theme_support( 'editor-styles' );
		add_theme_support( 'post-thumbnails' );
		foreach ( lc3d_built_files( 'src/js/main.js' )['css'] ?? array() as $css ) {
			add_editor_style( 'dist/' . $css );
		}
		add_editor_style( 'assets/editor.css' );
		remove_theme_support( 'core-block-patterns' );
	}
);

add_action(
	'wp_head',
	static function (): void {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( get_theme_file_uri( 'assets/fonts/overpass.woff2' ) ) );
		echo '<meta name="theme-color" content="#0e1b33">' . "\n";
	},
	1
);

/** Whether the page opens with the route planner over the city map. */
function lc3d_has_ride(): bool {
	return is_singular() && has_block( 'nyc-comfort/ride', get_queried_object_id() );
}

add_filter(
	'body_class',
	static function ( array $classes ): array {
		$classes[] = lc3d_has_ride() ? 'has-map' : 'no-map';
		if ( is_page( 'booking' ) ) {
			$classes[] = 'is-booking';
		}
		return $classes;
	}
);

add_action(
	'wp_body_open',
	static function (): void {
		if ( lc3d_has_ride() ) {
			echo '<div class="map"><canvas aria-hidden="true"></canvas><div class="signs"></div></div>';
		}
	}
);

add_action(
	'wp_footer',
	static function (): void {
		$page = get_page_by_path( 'booking' );
		if ( $page && ! is_page( 'booking' ) ) {
			printf( '<nav aria-label="Quick booking"><a class="mobile-book" href="%s">Book your ride</a></nav>', esc_url( lc3d_has_ride() ? '#booking' : get_permalink( $page ) ) );
		}
	}
);

/*
 * Menus live in Appearance > Editor > Navigation. The plugin creates them and stores their numbers,
 * because a template file cannot know them.
 */
function lc3d_menu_id( string $class_name ): int {
	$menus = get_option( 'nccore_menus', array() );
	return preg_match( '/nc-menu-([a-z]+)/', $class_name, $m ) && is_array( $menus ) ? (int) ( $menus[ $m[1] ] ?? 0 ) : 0;
}

add_filter(
	'render_block_data',
	static function ( array $block ): array {
		if ( 'core/navigation' === $block['blockName'] && empty( $block['attrs']['ref'] ) ) {
			$id = lc3d_menu_id( $block['attrs']['className'] ?? '' );
			if ( $id ) {
				$block['attrs']['ref'] = $id;
			}
		}
		return $block;
	}
);

/** The site editor shows the same menus. */
function lc3d_fill_menus( $template ) {
	if ( $template instanceof WP_Block_Template && str_contains( (string) $template->content, 'nc-menu-' ) ) {
		$template->content = preg_replace_callback(
			'/<!-- wp:navigation \{"className":"(nc-menu-[a-z]+)"/',
			static fn( $m ) => lc3d_menu_id( $m[1] ) ? sprintf( '<!-- wp:navigation {"ref":%d,"className":"%s"', lc3d_menu_id( $m[1] ), $m[1] ) : $m[0],
			$template->content
		);
	}
	return $template;
}
add_filter( 'get_block_file_template', 'lc3d_fill_menus' );
add_filter( 'get_block_template', 'lc3d_fill_menus' );
add_filter( 'get_block_templates', static fn( $list ) => array_map( 'lc3d_fill_menus', (array) $list ) );

/* A wide table scrolls sideways on a phone, so the keyboard must be able to reach it. */
add_filter(
	'render_block_core/table',
	static fn( string $html ): string => preg_replace( '/<figure /', '<figure tabindex="0" role="region" aria-label="Table, scrolls sideways on small screens" ', $html, 1 )
);

// Smooth page changes. Browsers decide before the main stylesheet arrives, so this rule comes first in the head.
add_action(
	'wp_head',
	static function (): void {
		echo "<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>\n";
	},
	0
);

// Text pages use the reading layout unless someone picked another template.
add_filter(
	'page_template_hierarchy',
	static function ( array $templates ): array {
		$page = get_queried_object();
		if ( $page instanceof WP_Post && function_exists( 'nccore_is_text_page' ) && ! get_page_template_slug( $page ) && nccore_is_text_page( $page ) ) {
			array_unshift( $templates, 'page-plain.php' );
		}
		return $templates;
	}
);

add_action( 'init', static fn() => register_block_pattern_category( 'nyc-comfort', array( 'label' => 'NYC Comfort Limo' ) ) );
