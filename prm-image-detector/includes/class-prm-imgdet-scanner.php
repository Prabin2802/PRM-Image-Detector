<?php
/**
 * Image URL extraction and matching.
 *
 * @package PRM_Image_Detector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds image URLs in post content, featured images, custom fields, page-builder
 * data, site settings and (optionally) the rendered front-end page, and keeps only
 * those that match what the user is looking for.
 *
 * Every found URL is returned as:  url => array( 'source' => label, 'kinds' => string[] )
 * where kinds is any of: content, featured, meta, builder, css, widget, site, rendered.
 */
class PRM_Imgdet_Scanner {

	const IMAGE_EXTENSIONS = 'jpe?g|png|gif|webp|avif|svg|bmp|ico|tiff?';

	/**
	 * Lower-case search keywords (keyword mode). Empty means "match every image".
	 *
	 * @var string[]
	 */
	private $keywords = array();

	/**
	 * 'keyword' = match the keywords, 'external' = match any host that is not this site
	 * (or an allowed CDN).
	 *
	 * @var string
	 */
	private $mode = 'keyword';

	/**
	 * Keyword matching target: 'host' or 'url'.
	 *
	 * @var string
	 */
	private $match_mode = 'host';

	/**
	 * Hosts that are allowed in external mode (CDNs etc).
	 *
	 * @var string[]
	 */
	private $whitelist = array();

	/**
	 * Hosts that belong to this site (without www.).
	 *
	 * @var string[]
	 */
	private $own_hosts = array();

	/**
	 * Scan custom fields (page builders, ACF, etc).
	 *
	 * @var bool
	 */
	private $include_meta = true;

	/**
	 * Also fetch each published page's rendered HTML.
	 *
	 * @var bool
	 */
	private $deep = false;

	/**
	 * Scheme + host (+ port) of this site, used to resolve "/path/image.jpg" URLs.
	 *
	 * @var string
	 */
	private $origin = '';

	/**
	 * Constructor.
	 *
	 * @param array $args mode, keywords, match_mode, whitelist, include_meta, deep.
	 */
	public function __construct( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'mode'         => 'keyword',
				'keywords'     => array(),
				'match_mode'   => 'host',
				'whitelist'    => array(),
				'include_meta' => true,
				'deep'         => false,
			)
		);

		$this->mode         = ( 'external' === $args['mode'] ) ? 'external' : 'keyword';
		$this->keywords     = array_values( array_filter( array_map( 'strtolower', array_map( 'trim', (array) $args['keywords'] ) ) ) );
		$this->match_mode   = ( 'url' === $args['match_mode'] ) ? 'url' : 'host';
		$this->include_meta = (bool) $args['include_meta'];
		$this->deep         = (bool) $args['deep'];
		$this->own_hosts    = self::own_hosts();

		foreach ( (array) $args['whitelist'] as $entry ) {
			$entry = strtolower( trim( (string) $entry ) );
			$entry = preg_replace( '#^[a-z]+://#', '', $entry );
			$entry = preg_replace( '#[/?\#].*$#', '', $entry );
			$entry = ltrim( $entry, '*.' );
			if ( '' !== $entry ) {
				$this->whitelist[] = $entry;
			}
		}

		$home = wp_parse_url( home_url() );
		if ( ! empty( $home['scheme'] ) && ! empty( $home['host'] ) ) {
			$this->origin = $home['scheme'] . '://' . $home['host'] . ( ! empty( $home['port'] ) ? ':' . $home['port'] : '' );
		}
	}

	/**
	 * Hosts that belong to this site: home, site, content and uploads URLs.
	 * Subdomains are NOT included on purpose, because a staging copy such as
	 * staging.example.com is exactly what this tool is meant to find.
	 *
	 * @return string[]
	 */
	public static function own_hosts() {
		$urls = array( home_url(), site_url(), content_url() );

		$upload = wp_get_upload_dir();
		if ( ! empty( $upload['baseurl'] ) ) {
			$urls[] = $upload['baseurl'];
		}

		$hosts = array();
		foreach ( $urls as $url ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( $host ) {
				$hosts[] = self::strip_www( strtolower( $host ) );
			}
		}

		/**
		 * Filter the hosts treated as "this site".
		 *
		 * @param string[] $hosts Host names without "www.".
		 */
		return (array) apply_filters( 'prm_imgdet_own_hosts', array_values( array_unique( $hosts ) ) );
	}

	/**
	 * Remove a leading "www.".
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function strip_www( $host ) {
		return preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Is this host this site or an allowed CDN?
	 *
	 * @param string $host Lower-case host.
	 * @return bool
	 */
	private function is_allowed_host( $host ) {
		$host = self::strip_www( $host );

		if ( in_array( $host, $this->own_hosts, true ) ) {
			return true;
		}

		foreach ( $this->whitelist as $allowed ) {
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Turn a raw attribute/URL value into a clean absolute http(s) URL, or ''.
	 *
	 * @param string $raw Raw value.
	 * @return string
	 */
	public function normalize_url( $raw ) {
		$raw = trim( html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		if ( '' === $raw || 0 === stripos( $raw, 'data:' ) ) {
			return '';
		}

		if ( 0 === strpos( $raw, '//' ) ) {
			$raw = 'https:' . $raw;
		} elseif ( 0 === strpos( $raw, '/' ) && '' !== $this->origin ) {
			$raw = $this->origin . $raw;
		}

		if ( ! preg_match( '#^https?://#i', $raw ) ) {
			return '';
		}

		$raw = preg_replace( '/#.*$/', '', $raw );

		return esc_url_raw( $raw, array( 'http', 'https' ) );
	}

	/**
	 * Does this URL match what the user is looking for?
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public function matches( $url ) {
		if ( 'external' === $this->mode ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			return '' !== $host && ! $this->is_allowed_host( $host );
		}

		if ( empty( $this->keywords ) ) {
			return true;
		}

		if ( 'host' === $this->match_mode ) {
			$subject = (string) wp_parse_url( $url, PHP_URL_HOST );
		} else {
			$subject = $url;
		}

		$subject = strtolower( $subject );

		foreach ( $this->keywords as $keyword ) {
			if ( false !== strpos( $subject, $keyword ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extract matching image URLs from a blob of HTML, JSON, CSS or serialized data.
	 *
	 * @param mixed  $text  Content to scan.
	 * @param string $label Where the content came from (shown in the results).
	 * @param string $kind  Category of the content (content, meta, builder, css, ...).
	 * @return array url => array( 'source' => string, 'kinds' => string[] ).
	 */
	public function extract( $text, $label, $kind = 'content' ) {
		$found = array();

		if ( ! is_string( $text ) || '' === $text ) {
			return $found;
		}

		$add = function ( $raw, $detail, $kind_override = null ) use ( &$found, $label, $kind ) {
			$url = $this->normalize_url( $raw );
			if ( '' === $url || ! $this->matches( $url ) ) {
				return;
			}
			$use_kind = $kind_override ? $kind_override : $kind;
			if ( ! isset( $found[ $url ] ) ) {
				$found[ $url ] = array(
					'source' => $label . ' (' . $detail . ')',
					'kinds'  => array( $use_kind ),
				);
			} elseif ( ! in_array( $use_kind, $found[ $url ]['kinds'], true ) ) {
				$found[ $url ]['kinds'][] = $use_kind;
			}
		};

		// Undo JSON escaping (page builders store "https:\/\/example.com\/a.jpg").
		$text = str_replace( array( '\\/', '\\u002F', '\\u002f' ), '/', $text );

		// 1. Structured pass: real HTML attributes.
		if ( false !== strpos( $text, '<' ) && class_exists( 'DOMDocument' ) ) {
			$previous = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $text, LIBXML_NOWARNING | LIBXML_NOERROR );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );

			if ( $loaded ) {
				$xpath = new DOMXPath( $dom );
				$nodes = $xpath->query( '//img | //source | //video | //meta[@property="og:image"] | //*[@style]' );
				if ( $nodes ) {
					foreach ( $nodes as $node ) {
						$this->extract_from_node( $node, $add );
					}
				}
			}
		}

		// 2. CSS pass: url(...) in stylesheets, <style> blocks and block attributes.
		if ( false !== stripos( $text, 'url(' ) ) {
			if ( preg_match_all( '/url\(\s*([\'"]?)(.*?)\1\s*\)/i', str_replace( array( '&quot;', '&#039;' ), array( '"', "'" ), $text ), $css_matches ) ) {
				foreach ( $css_matches[2] as $css_url ) {
					$add( $css_url, 'CSS', 'css' );
				}
			}
		}

		// 3. Catch-all pass: any URL ending in an image extension (block JSON, shortcodes...).
		$flat    = str_replace( array( '\\u0026', '&#038;', '&amp;' ), '&', $text );
		$pattern = '~https?://[^\s"\'<>()\\\\,]+?\.(?:' . self::IMAGE_EXTENSIONS . ')(?![\w/-]|\.\w)(?:\?[^\s"\'<>()\\\\,]*)?~i';
		$matched = preg_match_all( $pattern, $flat, $matches );
		if ( $matched && ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $candidate ) {
				$add( $candidate, 'URL' );
			}
		}

		return $found;
	}

	/**
	 * Pull image URLs out of one DOM element.
	 *
	 * @param DOMElement $node Element.
	 * @param callable   $add  Collector( $raw, $detail, $kind_override ).
	 */
	private function extract_from_node( $node, $add ) {
		$tag = strtolower( $node->nodeName );

		if ( 'img' === $tag ) {
			$sources = array(
				'src'           => 'img src',
				'data-src'      => 'lazy-load',
				'data-lazy-src' => 'lazy-load',
				'data-original' => 'lazy-load',
			);
			foreach ( $sources as $attr => $detail ) {
				if ( $node->hasAttribute( $attr ) ) {
					$add( $node->getAttribute( $attr ), $detail );
				}
			}
		}

		if ( 'img' === $tag || 'source' === $tag ) {
			foreach ( array( 'srcset', 'data-srcset', 'data-lazy-srcset' ) as $attr ) {
				if ( ! $node->hasAttribute( $attr ) ) {
					continue;
				}
				foreach ( preg_split( '/\s*,\s*/', $node->getAttribute( $attr ) ) as $candidate ) {
					$parts = preg_split( '/\s+/', trim( $candidate ) );
					$add( $parts[0], 'srcset' );
				}
			}
		}

		if ( 'video' === $tag && $node->hasAttribute( 'poster' ) ) {
			$add( $node->getAttribute( 'poster' ), 'video poster' );
		}

		if ( 'meta' === $tag ) {
			$add( $node->getAttribute( 'content' ), 'og:image' );
		}

		if ( $node->hasAttribute( 'style' ) ) {
			if ( preg_match_all( '/url\(\s*([\'"]?)(.*?)\1\s*\)/i', $node->getAttribute( 'style' ), $m ) ) {
				foreach ( $m[2] as $css_url ) {
					$add( $css_url, 'inline CSS', 'css' );
				}
			}
		}
	}

	/**
	 * Check a single known image URL (e.g. a featured image) against the rules.
	 *
	 * @param string $raw   URL.
	 * @param string $label Source label.
	 * @param string $kind  Category.
	 * @return array Same shape as extract() (empty if no match).
	 */
	private function candidate( $raw, $label, $kind ) {
		$url = $this->normalize_url( $raw );
		if ( '' !== $url && $this->matches( $url ) ) {
			return array(
				$url => array(
					'source' => $label,
					'kinds'  => array( $kind ),
				),
			);
		}
		return array();
	}

	/**
	 * Custom-field keys that never contain useful image URLs.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function skip_meta_key( $key ) {
		$skip = array(
			'_edit_lock',
			'_edit_last',
			'_thumbnail_id',
			'_wp_page_template',
			'_wp_old_slug',
			'_wp_old_date',
			'_encloseme',
			'_pingme',
			'_wp_trash_meta_status',
			'_wp_trash_meta_time',
		);
		return in_array( $key, $skip, true );
	}

	/**
	 * Is this custom field written by a page builder?
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function is_builder_key( $key ) {
		$prefixes = array(
			'_elementor_',      // Elementor.
			'_fl_builder',      // Beaver Builder.
			'_et_pb_',          // Divi.
			'_bricks_',         // Bricks.
			'_wpb_',            // WPBakery.
			'panels_data',      // SiteOrigin.
			'ct_builder_',      // Oxygen.
			'_oxygen_',         // Oxygen.
			'_themify_',        // Themify.
			'_uag_',            // Spectra.
			'_kadence_',        // Kadence.
			'_brizy',           // Brizy.
		);
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Merge extract() results into an accumulator (first source wins, kinds are combined).
	 *
	 * @param array $target Accumulator.
	 * @param array $new    New results.
	 */
	private function merge( array &$target, array $new ) {
		foreach ( $new as $url => $data ) {
			if ( ! isset( $target[ $url ] ) ) {
				$target[ $url ] = $data;
				continue;
			}
			foreach ( $data['kinds'] as $kind ) {
				if ( ! in_array( $kind, $target[ $url ]['kinds'], true ) ) {
					$target[ $url ]['kinds'][] = $kind;
				}
			}
		}
	}

	/**
	 * Scan one post/page.
	 *
	 * @param WP_Post $post Post object.
	 * @return array { items: array<{url, source, kinds}>, error: string }
	 */
	public function scan_post( $post ) {
		$urls  = array();
		$error = '';

		$this->merge( $urls, $this->extract( $post->post_content, __( 'Content', 'prm-image-detector' ), 'content' ) );
		$this->merge( $urls, $this->extract( $post->post_excerpt, __( 'Excerpt', 'prm-image-detector' ), 'content' ) );

		$thumb_id = get_post_thumbnail_id( $post );
		if ( $thumb_id ) {
			$thumb_url = wp_get_attachment_url( $thumb_id );
			if ( $thumb_url ) {
				$this->merge( $urls, $this->candidate( $thumb_url, __( 'Featured image', 'prm-image-detector' ), 'featured' ) );
			}
		}

		if ( $this->include_meta ) {
			$all_meta = get_post_meta( $post->ID );
			if ( is_array( $all_meta ) ) {
				foreach ( $all_meta as $key => $values ) {
					if ( $this->skip_meta_key( $key ) ) {
						continue;
					}
					$kind = $this->is_builder_key( $key ) ? 'builder' : 'meta';
					foreach ( (array) $values as $value ) {
						if ( ! is_string( $value ) || strlen( $value ) < 12 || strlen( $value ) > 2000000 ) {
							continue;
						}
						/* translators: %s: custom field name */
						$label = sprintf( __( 'Custom field: %s', 'prm-image-detector' ), $key );
						$this->merge( $urls, $this->extract( $value, $label, $kind ) );
					}
				}
			}
		}

		if ( $this->deep && 'publish' === $post->post_status && '' === $post->post_password ) {
			$html = $this->fetch_rendered( $post, $error );
			if ( '' !== $html ) {
				$this->merge( $urls, $this->extract( $html, __( 'Rendered page', 'prm-image-detector' ), 'rendered' ) );
			}
		}

		return array(
			'items' => $this->to_items( $urls ),
			'error' => $error,
		);
	}

	/**
	 * Download the front-end HTML of a published post.
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $error Filled with a message on failure.
	 * @return string HTML or ''.
	 */
	private function fetch_rendered( $post, &$error ) {
		$url  = get_permalink( $post );
		$args = array(
			'timeout'             => 20,
			'redirection'         => 3,
			'sslverify'           => (bool) apply_filters( 'prm_imgdet_sslverify', true ),
			'user-agent'          => 'PRM-Image-Detector/' . PRM_IMGDET_VERSION,
			'limit_response_size' => 3 * MB_IN_BYTES,
		);

		/**
		 * Filter the request used for deep scans of THIS site's pages (for example to
		 * add HTTP basic auth headers when the staging site is password protected).
		 *
		 * @param array  $args Arguments for wp_remote_get().
		 * @param string $url  The URL being fetched.
		 */
		$args = apply_filters( 'prm_imgdet_request_args', $args, $url );

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();
			return '';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			$error = sprintf( __( 'Rendered page returned HTTP %d', 'prm-image-detector' ), $code );
			return '';
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Scan site-wide settings that are not tied to a post: logo, icon, header and
	 * background images, customizer CSS and text/HTML/block widgets.
	 *
	 * @return array List of findings { loc: array, items: array }.
	 */
	public function scan_site() {
		$findings = array();

		// Theme / identity images.
		$urls = array();

		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id ) {
			$logo_url = wp_get_attachment_url( $logo_id );
			if ( $logo_url ) {
				$this->merge( $urls, $this->candidate( $logo_url, __( 'Site logo', 'prm-image-detector' ), 'site' ) );
			}
		}

		$icon_url = get_site_icon_url();
		if ( $icon_url ) {
			$this->merge( $urls, $this->candidate( $icon_url, __( 'Site icon', 'prm-image-detector' ), 'site' ) );
		}

		$header_image = get_header_image();
		if ( $header_image ) {
			$this->merge( $urls, $this->candidate( $header_image, __( 'Header image', 'prm-image-detector' ), 'site' ) );
		}

		$background_image = get_background_image();
		if ( $background_image ) {
			$this->merge( $urls, $this->candidate( $background_image, __( 'Background image', 'prm-image-detector' ), 'site' ) );
		}

		if ( ! empty( $urls ) ) {
			$findings[] = array(
				'loc'   => $this->site_loc( 'site-settings', __( 'Site settings (logo, icon, header, background)', 'prm-image-detector' ), admin_url( 'customize.php' ) ),
				'items' => $this->to_items( $urls ),
			);
		}

		// Customizer "Additional CSS".
		if ( function_exists( 'wp_get_custom_css' ) ) {
			$css_urls = $this->extract( wp_get_custom_css(), __( 'Customizer CSS', 'prm-image-detector' ), 'css' );
			if ( ! empty( $css_urls ) ) {
				$findings[] = array(
					'loc'   => $this->site_loc( 'customizer-css', __( 'Customizer: Additional CSS', 'prm-image-detector' ), admin_url( 'customize.php?autofocus[section]=custom_css' ) ),
					'items' => $this->to_items( $css_urls ),
				);
			}
		}

		// Widgets.
		$widget_urls = array();
		foreach ( array( 'widget_text', 'widget_custom_html', 'widget_block' ) as $option ) {
			$value = get_option( $option );
			if ( ! empty( $value ) ) {
				$this->merge( $widget_urls, $this->extract( maybe_serialize( $value ), __( 'Widget', 'prm-image-detector' ), 'widget' ) );
			}
		}

		if ( ! empty( $widget_urls ) ) {
			$findings[] = array(
				'loc'   => $this->site_loc( 'widgets', __( 'Widgets', 'prm-image-detector' ), admin_url( 'widgets.php' ) ),
				'items' => $this->to_items( $widget_urls ),
			);
		}

		return $findings;
	}

	/**
	 * Location descriptor for a site-wide (non-post) finding.
	 *
	 * @param string $id    Identifier.
	 * @param string $title Title.
	 * @param string $edit  Admin URL.
	 * @return array
	 */
	private function site_loc( $id, $title, $edit ) {
		return array(
			'id'      => $id,
			'title'   => $title,
			'type'    => __( 'Site settings', 'prm-image-detector' ),
			'status'  => '',
			'edit'    => $edit,
			'view'    => home_url( '/' ),
			'builder' => null,
		);
	}

	/**
	 * Convert url => data into a list for JSON output.
	 *
	 * @param array $urls url => array( source, kinds ).
	 * @return array
	 */
	private function to_items( array $urls ) {
		$items = array();
		foreach ( $urls as $url => $data ) {
			$items[] = array(
				'url'    => $url,
				'source' => $data['source'],
				'kinds'  => array_values( $data['kinds'] ),
			);
		}
		return $items;
	}
}
