<?php
/**
 * Search titles, descriptions, sharing data, structured data and the sitemap.
 * Steps aside if Yoast SEO or Rank Math is active, so nothing is printed twice.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

function nccore_seo_off(): bool {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
}

function nccore_seo_id(): int {
	if ( is_home() ) {
		return (int) get_option( 'page_for_posts' );
	}
	return is_singular() ? (int) get_queried_object_id() : 0;
}

function nccore_seo_title(): string {
	$id    = nccore_seo_id();
	$brand = nccore_business( 'name' );
	$own   = $id ? nccore_field( $id, 'seo_title' ) : '';
	if ( $own ) {
		return $own;
	}
	if ( $id ) {
		return html_entity_decode( get_the_title( $id ) ) . ( 'nccore_vehicle' === get_post_type( $id ) ? ' with Chauffeur' : '' ) . " | $brand";
	}
	return '';
}

function nccore_seo_description(): string {
	$id = nccore_seo_id();
	if ( $id ) {
		$text = nccore_field( $id, 'seo_desc' ) ?: get_post_field( 'post_excerpt', $id );
		if ( 'nccore_vehicle' === get_post_type( $id ) && ! nccore_field( $id, 'seo_desc' ) ) {
			$price = '';
			foreach ( nccore_vehicles( true ) as $v ) {
				if ( $v['post'] === $id && '' !== $v['hourly'] ) {
					$price = nccore_public_price( $v, 'hourly' );
				}
			}
			$text .= $price ? ' From ' . $price . ' per hour with a professional chauffeur.' : ' With a professional chauffeur.';
		}
		return wp_strip_all_tags( $text );
	}
	if ( is_category() ) {
		$text = trim( wp_strip_all_tags( category_description() ) );
		return $text ?: sprintf( '%s: articles from the %s blog.', single_cat_title( '', false ), wp_specialchars_decode( nccore_business( 'name' ), ENT_QUOTES ) );
	}
	return '';
}

add_filter(
	'pre_get_document_title',
	static fn( $title ) => nccore_seo_off() ? $title : ( nccore_seo_title() ?: $title ),
	20
);
add_filter( 'document_title_separator', static fn() => '|' );
add_filter(
	'document_title_parts',
	static function ( array $parts ): array {
		if ( isset( $parts['site'] ) ) {
			$parts['site'] = nccore_business( 'name' );
		}
		return $parts;
	}
);

add_filter(
	'wp_robots',
	static function ( array $robots ): array {
		$id = nccore_seo_id();
		if ( ( $id && '1' === nccore_field( $id, 'noindex' ) ) || is_search() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}
);

function nccore_canonical(): string {
	$id = nccore_seo_id();
	if ( is_home() ) {
		$url = get_permalink( $id );
		return is_paged() ? get_pagenum_link( get_query_var( 'paged' ) ) : (string) $url;
	}
	if ( is_singular() ) {
		return (string) wp_get_canonical_url();
	}
	return is_category() ? (string) get_category_link( get_queried_object_id() ) : '';
}

function nccore_share_image( int $id ): int {
	$image = $id ? (int) nccore_field( $id, 'seo_image' ) : 0;
	if ( ! $image && $id ) {
		$image = (int) get_post_thumbnail_id( $id );
	}
	if ( ! $image ) {
		$car   = nccore_vehicles()[ ( $id ? nccore_field( $id, 'vehicle' ) : '' ) ?: 'cadillac-escalade' ] ?? null;
		$image = $car ? (int) get_post_thumbnail_id( $car['post'] ) : 0;
	}
	return $image;
}

add_action(
	'wp_head',
	static function (): void {
		if ( nccore_seo_off() || is_404() ) {
			return;
		}
		$id          = nccore_seo_id();
		$title       = wp_get_document_title();
		$description = nccore_seo_description();
		$url         = nccore_canonical();
		if ( $description ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
		}
		if ( $url && ! is_singular() ) { // WordPress prints it for single pages.
			printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		}
		$tags  = array(
			'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
			'og:site_name'   => nccore_business( 'name' ),
			'og:locale'      => 'en_US',
			'og:title'       => $title,
			'og:description' => $description,
			'og:url'         => $url,
		);
		$image = wp_get_attachment_image_src( nccore_share_image( $id ), 'full' );
		if ( $image ) {
			$tags += array(
				'og:image'        => $image[0],
				'og:image:width'  => $image[1],
				'og:image:height' => $image[2],
			);
		}
		foreach ( array_filter( $tags ) as $name => $value ) {
			printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $name ), esc_attr( (string) $value ) );
		}
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	},
	4
);

/* ---------- Structured data. Only facts that are visible on the page ---------- */

/** Collects the questions shown on the page. */
function nccore_faq_schema( string $question = '', string $answer = '' ): array {
	static $list = array();
	if ( $question ) {
		$list[ $question ] = array(
			'@type'          => 'Question',
			'name'           => $question,
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => trim( $answer ),
			),
		);
	}
	return array_values( $list );
}

add_action(
	'wp_footer',
	static function (): void {
		if ( is_404() || is_search() ) {
			return;
		}
		$id       = nccore_seo_id();
		$home     = home_url( '/' );
		$business = array(
			'@type'       => 'LocalBusiness',
			'@id'         => $home . '#business',
			'name'        => nccore_business( 'name' ),
			'description' => nccore_business( 'about' ),
			'url'         => $home,
			'telephone'   => nccore_business( 'phone' ),
			'email'       => nccore_business( 'email' ),
			'address'     => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => nccore_business( 'street' ),
				'addressLocality' => nccore_business( 'city' ),
				'addressRegion'   => nccore_business( 'region' ),
				'postalCode'      => nccore_business( 'postcode' ),
				'addressCountry'  => 'US',
			),
			'areaServed'  => array( 'New York', 'New Jersey', 'Connecticut' ),
		);
		$same     = array_values( array_filter( array_map( 'nccore_business', array_keys( nccore_social_networks() ) ) ) );
		if ( $same ) {
			$business['sameAs'] = $same;
		}
		$image = wp_get_attachment_image_url( nccore_share_image( 0 ), 'full' );
		if ( $image ) {
			$business['image'] = $image;
		}
		$graph = array(
			$business,
			array(
				'@type'     => 'WebSite',
				'@id'       => $home . '#website',
				'url'       => $home,
				'name'      => nccore_business( 'name' ),
				'publisher' => array( '@id' => $home . '#business' ),
			),
		);
		if ( $id && ! is_front_page() ) {
			$items = array();
			foreach ( nccore_trail( $id ) as $i => list( $label, $url ) ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => html_entity_decode( $label ),
					'item'     => $url,
				);
			}
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $items,
			);
			$type = nccore_field( $id, 'type' );
			if ( in_array( $type, array( 'service', 'area', 'airport' ), true ) ) {
				$graph[] = array(
					'@type'       => 'Service',
					'name'        => nccore_field( $id, 'h1' ) ?: get_the_title( $id ),
					'description' => nccore_seo_description(),
					'url'         => get_permalink( $id ),
					'provider'    => array( '@id' => $home . '#business' ),
					'areaServed'  => 'area' === $type ? html_entity_decode( get_the_title( $id ) ) : array( 'New York', 'New Jersey', 'Connecticut' ),
				);
			}
			if ( 'nccore_vehicle' === get_post_type( $id ) && '' !== nccore_field( $id, 'hourly' ) ) {
				$graph[] = array(
					'@type'       => 'Service',
					'name'        => html_entity_decode( get_the_title( $id ) ) . ' with chauffeur',
					'description' => get_post_field( 'post_excerpt', $id ),
					'url'         => get_permalink( $id ),
					'image'       => wp_get_attachment_image_url( nccore_share_image( $id ), 'full' ) ?: null,
					'provider'    => array( '@id' => $home . '#business' ),
					'offers'      => array(
						'@type'              => 'Offer',
						'priceSpecification' => array(
							'@type'         => 'UnitPriceSpecification',
							'price'         => nccore_field( $id, 'hourly' ),
							'priceCurrency' => 'USD',
							'unitCode'      => 'HUR',
						),
					),
				);
			}
			if ( 'post' === get_post_type( $id ) ) {
				$graph[] = array(
					'@type'         => 'Article',
					'headline'      => get_the_title( $id ),
					'description'   => nccore_seo_description(),
					'datePublished' => get_the_date( 'c', $id ),
					'dateModified'  => get_the_modified_date( 'c', $id ),
					'author'        => array( '@id' => $home . '#business' ),
					'publisher'     => array( '@id' => $home . '#business' ),
					'url'           => get_permalink( $id ),
				);
			}
		}
		$questions = nccore_faq_schema();
		if ( $questions ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'mainEntity' => $questions,
			);
		}
		printf(
			'<script type="application/ld+json">%s</script>' . "\n",
			wp_json_encode(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				),
				JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);
	},
	30
);

/* ---------- /favicon.ico, while the site icon is our own ---------- */

add_action(
	'do_faviconico',
	static function (): void {
		if ( 'brand-icon-2.png' === get_post_meta( (int) get_option( 'site_icon' ), '_nccore_file', true ) ) {
			wp_redirect( NCCORE_URL . 'assets/brand/favicon.ico?v=2' ); // phpcs:ignore WordPress.Security.SafeRedirect -- our own file.
			exit;
		}
	}
);

/* ---------- Login page with our logo ---------- */

add_action(
	'login_head', // After WordPress's own login styles.
	static function (): void {
		printf(
			'<style>body.login{background:#0e1b33}.login h1 a{width:300px;height:48px;background:url("%s") center/contain no-repeat}.login #nav a,.login #backtoblog a,.login .privacy-policy-link{color:#f4f7fb}.login #nav a:hover,.login #backtoblog a:hover{color:#ffb000}.login .button-primary{background:#ffb000;border-color:#ffb000;color:#0c1628}.login .button-primary:hover,.login .button-primary:focus{background:#ffc23d;border-color:#ffc23d;color:#0c1628}</style>',
			esc_url( nccore_logo_url( 'dark' ) )
		);
	},
	20
);
add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
add_filter( 'login_headertext', static fn() => nccore_business( 'name' ) );

/* ---------- Sitemap: WordPress builds it at /wp-sitemap.xml ---------- */

add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
add_filter(
	'wp_sitemaps_posts_query_args',
	static function ( array $args ): array {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'key'     => '_nccore_noindex',
				'compare' => 'NOT EXISTS',
			),
		);
		return $args;
	}
);
add_filter(
	'wp_sitemaps_posts_entry',
	static function ( array $entry, WP_Post $post ): array {
		$entry['lastmod'] = get_post_modified_time( 'c', true, $post );
		return $entry;
	},
	10,
	2
);
