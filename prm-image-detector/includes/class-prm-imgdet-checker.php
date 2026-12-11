<?php
/**
 * Live HTTP status check and local media-library match.
 *
 * @package PRM_Image_Detector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks whether an image URL still works and whether the same file already exists
 * in this site's media library.
 */
class PRM_Imgdet_Checker {

	/**
	 * Run both checks for one URL.
	 *
	 * @param string $url Absolute http(s) image URL.
	 * @return array state, code, message, ctype, notimage, local.
	 */
	public static function check( $url ) {
		$result          = self::check_http( $url );
		$result['local'] = self::find_local( $url );
		return $result;
	}

	/**
	 * Request the URL and classify the response.
	 *
	 * state: ok (2xx), broken (404/410), error (anything else, including network failures).
	 *
	 * @param string $url URL.
	 * @return array
	 */
	public static function check_http( $url ) {
		/**
		 * Use WordPress "safe" requests, which refuse localhost and private network
		 * addresses. Return false only if you need to check images on a local or
		 * private staging host.
		 *
		 * @param bool $safe Default true.
		 */
		$safe = (bool) apply_filters( 'prm_imgdet_safe_requests', true );
		$head = $safe ? 'wp_safe_remote_head' : 'wp_remote_head';
		$get  = $safe ? 'wp_safe_remote_get' : 'wp_remote_get';

		$args = array(
			'timeout'             => 6,
			'redirection'         => 3,
			'sslverify'           => (bool) apply_filters( 'prm_imgdet_sslverify', true ),
			'user-agent'          => 'PRM-Image-Detector/' . PRM_IMGDET_VERSION,
			'limit_response_size' => 2048,
		);

		/**
		 * Filter the request arguments used for image status checks. These requests go
		 * to whatever host the image is on, so never add credentials here without
		 * checking the URL.
		 *
		 * @param array  $args Arguments.
		 * @param string $url  Image URL.
		 */
		$args = apply_filters( 'prm_imgdet_check_args', $args, $url );

		$response = $head( $url, $args );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		// Some servers refuse HEAD requests; retry with a tiny ranged GET.
		if ( 0 === $code || in_array( $code, array( 400, 403, 405, 501 ), true ) ) {
			$args['headers'] = array( 'Range' => 'bytes=0-1023' );
			$retry           = $get( $url, $args );
			if ( ! is_wp_error( $retry ) ) {
				$response = $retry;
				$code     = (int) wp_remote_retrieve_response_code( $response );
			} elseif ( is_wp_error( $response ) ) {
				$response = $retry;
			}
		}

		if ( is_wp_error( $response ) ) {
			return array(
				'state'    => 'error',
				'code'     => 0,
				'message'  => $response->get_error_message(),
				'ctype'    => '',
				'notimage' => false,
			);
		}

		$ctype = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$ctype = trim( strtok( $ctype, ';' ) );

		if ( $code >= 200 && $code < 300 ) {
			$not_image = ( '' !== $ctype && 0 !== strpos( $ctype, 'image/' ) && 'application/octet-stream' !== $ctype && 'binary/octet-stream' !== $ctype );
			return array(
				'state'    => 'ok',
				'code'     => $code,
				'message'  => '',
				'ctype'    => $ctype,
				'notimage' => $not_image,
			);
		}

		return array(
			'state'    => ( 404 === $code || 410 === $code ) ? 'broken' : 'error',
			'code'     => $code,
			'message'  => '',
			'ctype'    => $ctype,
			'notimage' => false,
		);
	}

	/**
	 * Look for the same file name in this site's media library.
	 *
	 * Matches the exact file name first, then the name with WordPress's "-300x200"
	 * size suffix removed, so resized copies find their original.
	 *
	 * @param string $url Image URL.
	 * @return array|null id, url, edit, file_exists, same_site.
	 */
	public static function find_local( $url ) {
		global $wpdb;

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name = rawurldecode( wp_basename( $path ) );
		if ( '' === $name ) {
			return null;
		}

		$candidates = array( $name );
		$stripped   = preg_replace( '/-\d+x\d+(\.[A-Za-z0-9]+)$/', '$1', $name );
		if ( $stripped && $stripped !== $name ) {
			$candidates[] = $stripped;
		}

		foreach ( $candidates as $candidate ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value = %s OR meta_value LIKE %s ) LIMIT 1",
					$candidate,
					'%' . $wpdb->esc_like( '/' . $candidate )
				)
			);

			if ( $row ) {
				$attachment_id = (int) $row->post_id;
				$upload        = wp_get_upload_dir();
				$host          = self::host_of( $url );

				return array(
					'id'          => $attachment_id,
					'url'         => (string) wp_get_attachment_url( $attachment_id ),
					'edit'        => (string) get_edit_post_link( $attachment_id, 'raw' ),
					'file_exists' => ! empty( $upload['basedir'] ) && file_exists( trailingslashit( $upload['basedir'] ) . $row->meta_value ),
					'same_site'   => in_array( $host, PRM_Imgdet_Scanner::own_hosts(), true ),
				);
			}
		}

		return null;
	}

	/**
	 * Host of a URL without "www.", lower-case.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function host_of( $url ) {
		return PRM_Imgdet_Scanner::strip_www( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}
}
