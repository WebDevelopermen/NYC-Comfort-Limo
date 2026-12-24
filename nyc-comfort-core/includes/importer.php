<?php
/**
 * Puts the migrated content into WordPress. Safe to run again: anything edited since the last run is left alone.
 *
 * Every imported value is remembered. On the next run a value is replaced only if it still equals what was imported.
 *
 * @package NycComfortCore
 */

defined( 'ABSPATH' ) || exit;

class Nccore_Importer {

	private array $seed;
	private bool $replace;
	public array $log = array(
		'created' => 0,
		'updated' => 0,
		'same'    => 0,
		'kept'    => array(),
	);

	/**
	 * @param bool $replace Replace the text of pages that existed before the first import. WordPress keeps a revision.
	 */
	public function __construct( bool $replace = false ) {
		$this->replace = $replace;
		$this->seed    = json_decode( (string) file_get_contents( NCCORE_DIR . 'seed/content.json' ), true ) ?: array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Runs one step, or all of them. Steps keep each request short on slow hosting. */
	public function run( string $step = 'all' ): array {
		if ( ! $this->seed ) {
			$this->log['kept'][] = 'The seed file is missing or damaged. Nothing was imported.';
			return $this->log;
		}
		if ( ! get_option( 'timezone_string' ) && ! (float) get_option( 'gmt_offset' ) ) {
			update_option( 'timezone_string', 'America/New_York' ); // First, so that new pages get the right date.
		}
		wp_defer_term_counting( true );
		$steps = array( 'vehicles', 'faqs', 'pages', 'site' );
		foreach ( 'all' === $step ? $steps : array_intersect( $steps, array( $step ) ) as $name ) {
			$this->$name();
		}
		wp_defer_term_counting( false );
		return $this->log;
	}

	private function find( string $type, string $slug ): ?WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => $type,
				'name'        => $slug,
				'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'numberposts' => 1,
			)
		);
		return $posts[0] ?? null;
	}

	/** Creates or updates a post. Returns its ID. */
	private function save( string $type, string $slug, array $values, array $fields ): int {
		$post  = $this->find( $type, $slug );
		$known = $post ? json_decode( (string) get_post_meta( $post->ID, '_nccore_seed', true ), true ) : array();
		$known = is_array( $known ) ? $known : array();
		$old   = $post && ! $known;
		// A new WordPress has a sample privacy policy as a draft. Nobody has touched it, so it can be filled.
		$sample = $old && 'draft' === $post->post_status && $post->post_date === $post->post_modified;

		if ( ! $post ) {
			$id = wp_insert_post(
				wp_slash(
					$values + array(
						'post_type'   => $type,
						'post_name'   => $slug,
						'post_status' => 'publish',
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$this->log['kept'][] = "$slug: " . $id->get_error_message();
				return 0;
			}
			++$this->log['created'];
		} else {
			$id     = $post->ID;
			$change = array();
			foreach ( $values as $key => $value ) {
				if ( 'post_date' === $key ) {
					continue;
				}
				$now = (string) $post->$key;
				if ( $now === (string) $value ) {
					continue;
				}
				if ( ( isset( $known[ $key ] ) && md5( $now ) === $known[ $key ] ) || ( $old && ( $this->replace || $sample || '' === $now ) ) ) {
					$change[ $key ] = $value;
				} else {
					$this->log['kept'][] = "$slug: " . str_replace( 'post_', '', $key );
				}
			}
			if ( $sample ) {
				$change['post_status'] = 'publish';
			}
			if ( $change ) {
				wp_update_post( wp_slash( $change + array( 'ID' => $id ) ) );
				++$this->log['updated'];
			} else {
				++$this->log['same'];
			}
		}
		foreach ( $fields as $key => $value ) {
			$now = nccore_field( $id, $key );
			if ( $now !== (string) $value ) {
				// Same as last time: replace. Never imported and empty: fill. Anything else is the editor's choice.
				$mark = $known[ "f:$key" ] ?? null;
				if ( null === $mark ? '' === $now : md5( $now ) === $mark ) {
					nccore_set_field( $id, $key, (string) $value );
				} else {
					$this->log['kept'][] = "$slug: $key";
				}
			}
		}
		// Remember what WordPress really stored, because it tidies some values.
		$stored = get_post( $id );
		$marks  = array();
		foreach ( array_keys( $values ) as $key ) {
			$marks[ $key ] = (string) $stored->$key === (string) $values[ $key ] || ! $post ? md5( (string) $stored->$key ) : ( $known[ $key ] ?? md5( (string) $values[ $key ] ) );
		}
		foreach ( $fields as $key => $value ) {
			// A value the editor kept stays marked as theirs, so a later import never replaces it.
			$marks[ "f:$key" ] = nccore_field( $id, $key ) === (string) $value ? md5( (string) $value ) : ( $known[ "f:$key" ] ?? md5( (string) $value ) );
		}
		update_post_meta( $id, '_nccore_seed', wp_json_encode( $marks ) );
		return $id;
	}

	/** Adds a picture from the seed folder to the media library once. */
	private function image( string $file, string $alt, int $parent = 0 ): int {
		$path = NCCORE_DIR . 'seed/images/' . $file;
		if ( ! is_readable( $path ) ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_nccore_file', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $file, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$copy = wp_tempnam( $file );
		copy( $path, $copy );
		$id = media_handle_sideload(
			array(
				'name'     => $file,
				'tmp_name' => $copy,
			),
			$parent,
			$alt
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $copy );
			$this->log['kept'][] = "$file: " . $id->get_error_message();
			return 0;
		}
		update_post_meta( $id, '_nccore_file', $file );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}

	private function vehicles(): void {
		foreach ( $this->seed['vehicles'] as $v ) {
			$fields = array( 'booking_id' => $v['id'] );
			foreach ( array( 'class', 'people', 'bags', 'min_hours', 'hourly', 'daily', 'day_total', 'jfk_lga', 'ewr', 'teb', 'character', 'best', 'photo_note', 'confirm' ) as $key ) {
				$fields[ $key ] = (string) ( $v[ $key ] ?? '' );
			}
			$id = $this->save(
				'nccore_vehicle',
				$v['slug'],
				array(
					'post_title'   => $v['name'],
					'post_excerpt' => $v['text'],
					'menu_order'   => $v['order'],
				) + ( isset( $v['status'] ) ? array( 'post_status' => $v['status'] ) : array() ),
				$fields
			);
			if ( $id && $v['image'] && ! has_post_thumbnail( $id ) ) {
				$image = $this->image( str_replace( '.jpg', '.webp', $v['image'] ), 'Black ' . $v['name'], $id );
				if ( $image ) {
					set_post_thumbnail( $id, $image );
				}
			}
		}
	}

	private function faqs(): void {
		$names = wp_list_pluck( $this->seed['pages'], 'title', 'slug' );
		foreach ( $this->seed['faqs'] as $faq ) {
			$id = $this->save(
				'nccore_faq',
				$faq['slug'] ?? 'q-' . substr( md5( $faq['q'] . $faq['a'] ), 0, 10 ),
				array(
					'post_title'   => $faq['q'],
					'post_content' => $faq['a'],
					'menu_order'   => $faq['order'],
				),
				array()
			);
			if ( ! $id || get_the_terms( $id, 'nccore_topic' ) ) {
				continue;
			}
			$terms = array();
			foreach ( $faq['topics'] as $slug => $topic ) {
				$page = str_starts_with( $topic, 'page-' ) ? substr( $topic, 5 ) : '';
				$slug = $page ? $topic : sanitize_title( $topic );
				$term = get_term_by( 'slug', $slug, 'nccore_topic' );
				if ( ! $term ) {
					$new  = wp_insert_term( $page ? 'Page: ' . ( $names[ $page ] ?? $page ) : $topic, 'nccore_topic', array( 'slug' => $slug ) );
					$term = is_wp_error( $new ) ? null : get_term( $new['term_id'] );
				}
				if ( $term ) {
					$terms[] = $term->term_id;
				}
			}
			wp_set_object_terms( $id, $terms, 'nccore_topic' );
		}
	}

	private function pages(): void {
		foreach ( $this->seed['pages'] as $p ) {
			$values = array(
				'post_title'   => $p['title'],
				'post_excerpt' => $p['lead'],
				'post_content' => $p['content'],
				'menu_order'   => (int) ( $p['order'] ?? 0 ),
			) + ( isset( $p['status'] ) && ! $this->find( 'page', $p['slug'] ) ? array( 'post_status' => $p['status'] ) : array() );
			$fields = array(
				'h1'        => $p['h1'] === $p['title'] ? '' : $p['h1'],
				'vehicle'   => $p['vehicle'] ?? '',
				'seo_title' => $p['seo_title'],
				'seo_desc'  => $p['seo_desc'],
			);
			if ( 'post' === $p['kind'] ) {
				$values['post_date'] = $p['date'];
				$id                  = $this->save( 'post', $p['slug'], $values, $fields );
				if ( $id && ! get_post_meta( $id, '_nccore_category', true ) ) {
					$slug = sanitize_title( $p['category'] );
					$term = get_term_by( 'slug', $slug, 'category' );
					$term = $term ? $term->term_id : ( wp_insert_term( $p['category'], 'category', array( 'slug' => $slug ) )['term_id'] ?? 0 );
					wp_set_post_categories( $id, array( $term ) );
					update_post_meta( $id, '_nccore_category', 1 );
				}
				continue;
			}
			$fields += array(
				'type'  => 'general' === $p['type'] ? '' : $p['type'],
				'short' => $p['short'],
				'place' => $p['place'] ?? '',
				'point' => $p['point'] ?? '',
				'near'  => $p['near'] ?? '',
				'full'  => $p['full'] ?? '',
				'town'  => $p['town'] ?? '',
			);
			foreach ( $p['miles'] ?? array() as $airport => $miles ) {
				$fields[ "miles_$airport" ] = (string) $miles;
			}
			$this->save( 'page', $p['slug'], $values, $fields );
		}
	}

	/** Front page, menus, logo, redirects. Each is set only if it has not been set before. */
	private function site(): void {
		$done  = (array) get_option( 'nccore_site_done', array() );
		$front = $this->find( 'page', 'home' );
		$blog  = $this->find( 'page', 'blog' );
		if ( empty( $done['front'] ) && $front && $blog ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $front->ID );
			update_option( 'page_for_posts', $blog->ID );
			$policy = $this->find( 'page', 'privacy-policy' );
			if ( $policy ) {
				update_option( 'wp_page_for_privacy_policy', $policy->ID );
			}
			update_option( 'blogname', nccore_business( 'name' ) );
			update_option( 'blogdescription', 'Luxury chauffeur service in New York, New Jersey and Connecticut' );
			update_option( 'timezone_string', 'America/New_York' );
			update_option( 'date_format', 'F j, Y' );
			update_option( 'time_format', 'g:i A' );
			update_option( 'default_comment_status', 'closed' );
			update_option( 'default_ping_status', 'closed' );
			$done['front'] = true;
		}
		if ( '/%postname%/' !== get_option( 'permalink_structure' ) && empty( $done['links'] ) ) {
			global $wp_rewrite;
			$wp_rewrite->set_permalink_structure( '/%postname%/' );
			$done['links'] = true;
		}
		if ( 2 !== ( $done['brand'] ?? 0 ) ) {
			// Empty, or still a picture that an earlier version put there: use the new brand. Anything else is the team's choice.
			foreach ( array( 'site_logo' => 'brand-logo-2.png', 'site_icon' => 'brand-icon-2.png' ) as $option => $file ) { // phpcs:ignore WordPress.Arrays
				$now   = (int) get_option( $option );
				$image = $this->image( $file, nccore_business( 'name' ) );
				if ( $image && ( ! $now || ! get_post( $now ) || in_array( get_post_meta( $now, '_nccore_file', true ), array( 'emblem.webp', 'site-icon.png', 'brand-logo.png', 'brand-icon.png' ), true ) ) ) {
					update_option( $option, $image );
				}
			}
			$done['brand'] = 2;
		}
		if ( empty( $done['redirects'] ) ) {
			$lines = array_map( static fn( $r ) => $r[0] . ' ' . $r[1], $this->seed['redirects'] );
			update_option( 'nccore_redirects', nccore_redirects() + nccore_parse_redirects( implode( "\n", $lines ) ) );
			$done['redirects'] = true;
		}
		if ( empty( $done['samples'] ) ) {
			// The example post, page and comment of a new WordPress, only while nobody has changed them.
			foreach ( array( array( 'post', 'hello-world' ), array( 'page', 'sample-page' ) ) as list( $type, $slug ) ) {
				$sample = $this->find( $type, $slug );
				if ( $sample && $sample->post_date === $sample->post_modified ) {
					wp_trash_post( $sample->ID );
				}
			}
			$done['samples'] = true;
		}
		update_option( 'nccore_site_done', $done );
		$this->menus();
		flush_rewrite_rules();
	}

	private function menus(): void {
		$menus = (array) get_option( 'nccore_menus', array() );
		$group = static fn( string $type ): array => wp_list_pluck( array_filter( get_posts( array( 'post_type' => 'page', 'numberposts' => 100, 'orderby' => 'menu_order', 'order' => 'ASC', 'meta_key' => '_nccore_type', 'meta_value' => $type ) ) ), 'post_name' ); // phpcs:ignore
		$sets  = array(
			'main'    => array( 'Main menu', array( 'services' => $group( 'service' ), 'fleet' => array(), 'rates' => array( 'airport-rates', 'hourly-rates', 'daily-rates' ), 'service-areas' => array_merge( $group( 'area' ), $group( 'airport' ) ), 'about' => array(), 'contact' => array() ) ),
			'company' => array( 'Footer: company', array_fill_keys( array( 'about', 'fleet', 'rates', 'blog', 'contact', 'booking' ), array() ) ),
			'service' => array( 'Footer: services', array_fill_keys( $group( 'service' ), array() ) ),
			'help'    => array( 'Footer: help', array_fill_keys( array( 'faq', 'service-areas', 'safety-trust', 'cancellation-policy', 'terms', 'privacy-policy' ), array() ) ),
		);
		$attrs = function ( string $slug ): string {
			$page = $this->find( 'page', $slug );
			return $page && 'publish' === $page->post_status ? wp_json_encode(
				array(
					'label' => $page->post_title,
					'type'  => 'page',
					'id'    => $page->ID,
					'url'   => '/' . get_page_uri( $page ) . '/', // A page that was a draft a moment ago would give ?page_id=3 here.
					'kind'  => 'post-type',
				),
				JSON_UNESCAPED_SLASHES | JSON_HEX_AMP | JSON_HEX_TAG
			) : '';
		};
		foreach ( $sets as $key => list( $title, $items ) ) {
			if ( ! empty( $menus[ $key ] ) && get_post( $menus[ $key ] ) ) {
				continue;
			}
			$content = '';
			foreach ( $items as $slug => $children ) {
				$a = $attrs( (string) $slug );
				if ( ! $a ) {
					continue;
				}
				if ( $children ) {
					$content .= "<!-- wp:navigation-submenu $a -->\n";
					foreach ( $children as $child ) {
						$content .= '<!-- wp:navigation-link ' . $attrs( $child ) . " /-->\n";
					}
					$content .= "<!-- /wp:navigation-submenu -->\n";
				} else {
					$content .= "<!-- wp:navigation-link $a /-->\n";
				}
			}
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'wp_navigation',
						'post_status'  => 'publish',
						'post_title'   => $title,
						'post_content' => $content,
					)
				)
			);
			if ( $id ) {
				$menus[ $key ] = $id;
			}
		}
		update_option( 'nccore_menus', $menus );
	}
}
