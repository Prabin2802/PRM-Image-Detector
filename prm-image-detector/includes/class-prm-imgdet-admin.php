<?php
/**
 * Admin page and AJAX endpoints.
 *
 * @package PRM_Image_Detector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Tools > PRM Image Detector screen and the batch-scan endpoints.
 */
class PRM_Imgdet_Admin {

	const SLUG   = 'prm-image-detector';
	const NONCE  = 'prm_imgdet';
	const AUTHOR = 'https://prabinm.ai.studio/';

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_prm_imgdet_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_prm_imgdet_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_prm_imgdet_check', array( $this, 'ajax_check' ) );
		add_filter( 'plugin_action_links_' . PRM_IMGDET_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add the page under Tools.
	 */
	public function register_menu() {
		$this->hook = add_management_page(
			__( 'PRM Image Detector', 'prm-image-detector' ),
			__( 'PRM Image Detector', 'prm-image-detector' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * "Open scanner" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'tools.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open scanner', 'prm-image-detector' ) . '</a>' );
		return $links;
	}

	/**
	 * Load CSS/JS on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'prm-imgdet-admin', PRM_IMGDET_URL . 'assets/css/admin.css', array(), PRM_IMGDET_VERSION );
		wp_enqueue_script( 'prm-imgdet-admin', PRM_IMGDET_URL . 'assets/js/admin.js', array(), PRM_IMGDET_VERSION, true );

		wp_localize_script(
			'prm-imgdet-admin',
			'PRMImgDet',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'siteHosts' => PRM_Imgdet_Scanner::own_hosts(),
				'i18n'      => array(
					'starting'      => __( 'Preparing scan…', 'prm-image-detector' ),
					/* translators: 1: items scanned, 2: total items */
					'scanning'      => __( 'Scanning… %1$s of %2$s items', 'prm-image-detector' ),
					/* translators: 1: items scanned, 2: total items */
					'done'          => __( 'Scan complete. %1$s of %2$s items checked.', 'prm-image-detector' ),
					/* translators: 1: items scanned, 2: total items */
					'stopped'       => __( 'Scan stopped. %1$s of %2$s items checked.', 'prm-image-detector' ),
					/* translators: 1: images checked, 2: total images */
					'checking'      => __( 'Checking images… %1$s of %2$s', 'prm-image-detector' ),
					'checkDone'     => __( 'Status check complete.', 'prm-image-detector' ),
					/* translators: 1: images checked, 2: total images */
					'checkStopped'  => __( 'Status check stopped. %1$s of %2$s images checked.', 'prm-image-detector' ),
					'checkNothing'  => __( 'Every image has already been checked.', 'prm-image-detector' ),
					'failed'        => __( 'The scan was interrupted: ', 'prm-image-detector' ),
					'noTypes'       => __( 'Select at least one type of content to scan.', 'prm-image-detector' ),
					'noResults'     => __( 'No matching images were found.', 'prm-image-detector' ),
					'noFilterMatch' => __( 'Nothing matches your filter.', 'prm-image-detector' ),
					'requestFailed' => __( 'The request failed.', 'prm-image-detector' ),
					'badResponse'   => __( 'The server sent an unexpected response. Your session may have expired; reload the page and try again.', 'prm-image-detector' ),
					'copied'        => __( 'Copied to the clipboard.', 'prm-image-detector' ),
					'copyFailed'    => __( 'Could not copy to the clipboard.', 'prm-image-detector' ),
					'showMore'      => __( 'Show more', 'prm-image-detector' ),
					'view'          => __( 'View', 'prm-image-detector' ),
					'edit'          => __( 'Edit', 'prm-image-detector' ),
					/* translators: %s: builder name */
					'editWith'      => __( 'Edit with %s', 'prm-image-detector' ),
					/* translators: %s: number of pages/posts */
					'foundOn'       => __( 'Used in %s place(s)', 'prm-image-detector' ),
					/* translators: %s: number of images */
					'imagesCount'   => __( '%s image(s)', 'prm-image-detector' ),
					/* translators: 1: number of images, 2: number of pages/posts */
					'summary'       => __( '%1$s image(s) found in %2$s page/post/place(s)', 'prm-image-detector' ),
					/* translators: %s: number of errors */
					'errors'        => __( '%s item(s) could not be fully scanned', 'prm-image-detector' ),
					'noKeyword'     => __( 'No keyword entered: every image on the site will be listed.', 'prm-image-detector' ),
					'thisSite'      => __( 'This site', 'prm-image-detector' ),
					'external'      => __( 'External', 'prm-image-detector' ),
					'notChecked'    => __( 'Run "Check status" to enable this filter.', 'prm-image-detector' ),
					'notAnImage'    => __( 'Not an image', 'prm-image-detector' ),
					'localCopy'     => __( 'Local copy exists', 'prm-image-detector' ),
					'localMissing'  => __( 'In media library (file missing)', 'prm-image-detector' ),
					'ok'            => __( 'OK', 'prm-image-detector' ),
					'notFound'      => __( 'Not found', 'prm-image-detector' ),
					'pillAll'       => __( 'All', 'prm-image-detector' ),
					'pillBuilder'   => __( 'Page builder / meta', 'prm-image-detector' ),
					'pillActive'    => __( 'Active external (200)', 'prm-image-detector' ),
					'pillBroken'    => __( 'Broken (404)', 'prm-image-detector' ),
					'pillError'     => __( 'Other errors', 'prm-image-detector' ),
					'pillLocal'     => __( 'Has local copy', 'prm-image-detector' ),
				),
			)
		);
	}

	/**
	 * Content types that can be scanned.
	 *
	 * @return array name => label.
	 */
	private function scannable_post_types() {
		$result = array();
		$types  = get_post_types( array( 'public' => true ), 'objects' );

		foreach ( $types as $name => $object ) {
			if ( 'attachment' === $name ) {
				continue;
			}
			$result[ $name ] = $object->labels->name;
		}

		if ( post_type_exists( 'wp_block' ) ) {
			$result['wp_block'] = __( 'Reusable blocks', 'prm-image-detector' );
		}
		if ( post_type_exists( 'wp_template' ) ) {
			$result['wp_template'] = __( 'Block templates', 'prm-image-detector' );
		}
		if ( post_type_exists( 'wp_template_part' ) ) {
			$result['wp_template_part'] = __( 'Template parts', 'prm-image-detector' );
		}

		return $result;
	}

	/**
	 * Render the admin screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'prm-image-detector' ) );
		}

		$types      = $this->scannable_post_types();
		$chips      = array( 'cloudwaysapps.com', 'staging', 'dev', 'test', 'localhost' );
		$cdn_chips  = array( 'gravatar.com', 's.w.org', 'wp.com' );
		$site_hosts = implode( ', ', PRM_Imgdet_Scanner::own_hosts() );
		?>
		<div class="wrap prm-wrap" id="prm-imgdet">
			<header class="prm-head">
				<div>
					<h1><?php esc_html_e( 'PRM Image Detector', 'prm-image-detector' ); ?></h1>
					<p class="prm-sub"><?php esc_html_e( 'Find every image on your site that is served from a staging, test or other environment host, and see exactly which page or post uses it.', 'prm-image-detector' ); ?></p>
				</div>

				<button type="button" id="prm-theme" class="prm-switch" role="switch" aria-checked="false"
					aria-label="<?php esc_attr_e( 'Dark theme', 'prm-image-detector' ); ?>"
					title="<?php esc_attr_e( 'Switch theme', 'prm-image-detector' ); ?>">
					<svg class="prm-icon prm-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>
					<svg class="prm-icon prm-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"></path></svg>
					<span class="prm-knob" aria-hidden="true"></span>
				</button>
			</header>
			<hr class="wp-header-end">

			<form id="prm-form" class="prm-card" autocomplete="off">
				<fieldset id="prm-fields" class="prm-fields">

					<div class="prm-field">
						<span class="prm-label"><?php esc_html_e( 'What to find', 'prm-image-detector' ); ?></span>
						<div class="prm-checks prm-checks-col">
							<label><input type="radio" name="prm_mode" value="external" checked> <?php esc_html_e( 'Auto-detect: every image NOT hosted on this site (recommended)', 'prm-image-detector' ); ?></label>
							<label><input type="radio" name="prm_mode" value="keyword"> <?php esc_html_e( 'Keyword: only hosts containing the words I type', 'prm-image-detector' ); ?></label>
						</div>
					</div>

					<div class="prm-field" id="prm-external-group">
						<label for="prm-whitelist"><?php esc_html_e( 'Allowed hosts (your CDNs)', 'prm-image-detector' ); ?></label>
						<input type="text" id="prm-whitelist" class="prm-input" spellcheck="false"
							placeholder="<?php esc_attr_e( 'e.g. cdn.example.com, cloudfront.net', 'prm-image-detector' ); ?>">
						<p class="prm-help">
							<?php
							printf(
								/* translators: %s: list of this site's host names */
								esc_html__( 'Images on these hosts are ignored, along with this site (%s). A host such as cloudfront.net also covers its subdomains. Staging subdomains of your own domain are still reported.', 'prm-image-detector' ),
								esc_html( $site_hosts )
							);
							?>
						</p>
						<div class="prm-chips" id="prm-cdn-chips" role="group" aria-label="<?php esc_attr_e( 'Common hosts to allow', 'prm-image-detector' ); ?>">
							<?php foreach ( $cdn_chips as $chip ) : ?>
								<button type="button" class="prm-chip" data-kw="<?php echo esc_attr( $chip ); ?>"><?php echo esc_html( $chip ); ?></button>
							<?php endforeach; ?>
						</div>
					</div>

					<div id="prm-keyword-group" hidden>
						<div class="prm-field">
							<label for="prm-keywords"><?php esc_html_e( 'Host contains', 'prm-image-detector' ); ?></label>
							<input type="text" id="prm-keywords" class="prm-input" spellcheck="false"
								placeholder="<?php esc_attr_e( 'e.g. cloudwaysapps.com, staging', 'prm-image-detector' ); ?>">
							<p class="prm-help"><?php esc_html_e( 'Separate several keywords with commas. Leave empty to list every image.', 'prm-image-detector' ); ?></p>
							<div class="prm-chips" id="prm-chips" role="group" aria-label="<?php esc_attr_e( 'Quick keywords', 'prm-image-detector' ); ?>">
								<?php foreach ( $chips as $chip ) : ?>
									<button type="button" class="prm-chip" data-kw="<?php echo esc_attr( $chip ); ?>"><?php echo esc_html( $chip ); ?></button>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="prm-field">
							<span class="prm-label"><?php esc_html_e( 'Match against', 'prm-image-detector' ); ?></span>
							<div class="prm-checks">
								<label><input type="radio" name="prm_match" value="host" checked> <?php esc_html_e( 'Host name only (recommended)', 'prm-image-detector' ); ?></label>
								<label><input type="radio" name="prm_match" value="url"> <?php esc_html_e( 'Full URL (includes the path)', 'prm-image-detector' ); ?></label>
							</div>
						</div>
					</div>

					<div class="prm-field">
						<span class="prm-label"><?php esc_html_e( 'Content to scan', 'prm-image-detector' ); ?></span>
						<div class="prm-checks">
							<?php foreach ( $types as $name => $label ) : ?>
								<label><input type="checkbox" class="prm-type" value="<?php echo esc_attr( $name ); ?>" checked> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="prm-field">
						<span class="prm-label"><?php esc_html_e( 'Options', 'prm-image-detector' ); ?></span>
						<div class="prm-checks prm-checks-col">
							<label><input type="checkbox" id="prm-meta" checked> <?php esc_html_e( 'Include custom fields and page-builder data (Elementor, Beaver Builder, Divi, ACF, etc.)', 'prm-image-detector' ); ?></label>
							<label><input type="checkbox" id="prm-drafts"> <?php esc_html_e( 'Include drafts, pending, scheduled and private items', 'prm-image-detector' ); ?></label>
							<label><input type="checkbox" id="prm-deep"> <?php esc_html_e( 'Deep scan: also load each published page to catch theme, widget and plugin images (slower)', 'prm-image-detector' ); ?></label>
						</div>
					</div>
				</fieldset>

				<div class="prm-actions">
					<button type="submit" id="prm-start" class="prm-btn prm-btn-primary"><?php esc_html_e( 'Start scan', 'prm-image-detector' ); ?></button>
					<button type="button" id="prm-stop" class="prm-btn" hidden><?php esc_html_e( 'Stop', 'prm-image-detector' ); ?></button>
				</div>
			</form>

			<section id="prm-results" class="prm-card" hidden>
				<div class="prm-progress" id="prm-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="prm-bar"></span></div>
				<p id="prm-status" class="prm-status" role="status" aria-live="polite"></p>
				<h2 id="prm-summary" class="prm-summary"></h2>

				<details id="prm-errors" class="prm-errors" hidden>
					<summary id="prm-errors-title"></summary>
					<ul id="prm-errors-list"></ul>
				</details>

				<div class="prm-toolbar" id="prm-toolbar" hidden>
					<div class="prm-seg" role="group" aria-label="<?php esc_attr_e( 'Group results', 'prm-image-detector' ); ?>">
						<button type="button" class="prm-seg-btn is-active" data-view="image" aria-pressed="true"><?php esc_html_e( 'By image', 'prm-image-detector' ); ?></button>
						<button type="button" class="prm-seg-btn" data-view="domain" aria-pressed="false"><?php esc_html_e( 'By domain', 'prm-image-detector' ); ?></button>
						<button type="button" class="prm-seg-btn" data-view="page" aria-pressed="false"><?php esc_html_e( 'By page', 'prm-image-detector' ); ?></button>
					</div>
					<input type="search" id="prm-filter" class="prm-input prm-filter" placeholder="<?php esc_attr_e( 'Filter results…', 'prm-image-detector' ); ?>">
					<button type="button" class="prm-btn prm-btn-small" id="prm-check"><?php esc_html_e( 'Check status', 'prm-image-detector' ); ?></button>
					<button type="button" class="prm-btn prm-btn-small" id="prm-copy"><?php esc_html_e( 'Copy URLs', 'prm-image-detector' ); ?></button>
					<button type="button" class="prm-btn prm-btn-small" id="prm-csv"><?php esc_html_e( 'Export CSV', 'prm-image-detector' ); ?></button>
				</div>

				<div class="prm-pills" id="prm-pills" role="group" aria-label="<?php esc_attr_e( 'Filter by type', 'prm-image-detector' ); ?>" hidden></div>

				<div id="prm-list" class="prm-list"></div>
				<button type="button" id="prm-more" class="prm-btn prm-btn-small" hidden></button>
			</section>

			<footer class="prm-foot">
				<?php
				printf(
					/* translators: %s: author link */
					esc_html__( 'PRM Image Detector, built by %s.', 'prm-image-detector' ),
					'<a href="' . esc_url( self::AUTHOR ) . '" target="_blank" rel="noopener noreferrer">PRABIN M</a>'
				);
				?>
			</footer>
		</div>
		<?php
	}

	/**
	 * Shared permission + nonce check for all endpoints.
	 */
	private function authorize() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page and try again.', 'prm-image-detector' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'prm-image-detector' ) ), 403 );
		}
	}

	/**
	 * Read and validate the scan options sent by the browser.
	 *
	 * @return array
	 */
	private function read_params() {
		// Nonce is verified in authorize(), which runs before this method.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$mode = ( isset( $_POST['mode'] ) && 'keyword' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ) ? 'keyword' : 'external';

		$raw_keywords = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '';
		$keywords     = array_filter( array_map( 'trim', explode( ',', $raw_keywords ) ) );
		$keywords     = array_slice( array_values( array_unique( array_map( 'strtolower', $keywords ) ) ), 0, 10 );

		$raw_whitelist = isset( $_POST['whitelist'] ) ? sanitize_text_field( wp_unslash( $_POST['whitelist'] ) ) : '';
		$whitelist     = array_filter( array_map( 'trim', explode( ',', $raw_whitelist ) ) );
		$whitelist     = array_slice( array_values( array_unique( array_map( 'strtolower', $whitelist ) ) ), 0, 30 );

		$match_mode = ( isset( $_POST['match_mode'] ) && 'url' === sanitize_key( wp_unslash( $_POST['match_mode'] ) ) ) ? 'url' : 'host';

		$requested = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
		$types     = array_values( array_intersect( $requested, array_keys( $this->scannable_post_types() ) ) );

		$include_all  = ! empty( $_POST['include_all'] ) && '1' === $_POST['include_all'];
		$include_meta = ! empty( $_POST['include_meta'] ) && '1' === $_POST['include_meta'];
		$deep         = ! empty( $_POST['deep'] ) && '1' === $_POST['deep'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array(
			'mode'         => $mode,
			'keywords'     => $keywords,
			'whitelist'    => $whitelist,
			'match_mode'   => $match_mode,
			'post_types'   => $types,
			'statuses'     => $include_all ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : array( 'publish' ),
			'include_meta' => $include_meta,
			'deep'         => $deep,
		);
	}

	/**
	 * Build a scanner from validated params.
	 *
	 * @param array $params From read_params().
	 * @return PRM_Imgdet_Scanner
	 */
	private function make_scanner( array $params ) {
		return new PRM_Imgdet_Scanner(
			array(
				'mode'         => $params['mode'],
				'keywords'     => $params['keywords'],
				'whitelist'    => $params['whitelist'],
				'match_mode'   => $params['match_mode'],
				'include_meta' => $params['include_meta'],
				'deep'         => $params['deep'],
			)
		);
	}

	/**
	 * Step 1: count what will be scanned and check site-wide settings.
	 */
	public function ajax_start() {
		$this->authorize();
		wp_raise_memory_limit( 'admin' );

		$params = $this->read_params();
		if ( empty( $params['post_types'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one type of content to scan.', 'prm-image-detector' ) ) );
		}

		$query = new WP_Query(
			array(
				'post_type'              => $params['post_types'],
				'post_status'            => $params['statuses'],
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'ignore_sticky_posts'    => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$scanner = $this->make_scanner( $params );

		wp_send_json_success(
			array(
				'total'    => (int) $query->found_posts,
				'findings' => $scanner->scan_site(),
			)
		);
	}

	/**
	 * Step 2 (repeated): scan one batch of posts.
	 */
	public function ajax_scan() {
		$this->authorize();
		wp_raise_memory_limit( 'admin' );

		$params = $this->read_params();
		if ( empty( $params['post_types'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one type of content to scan.', 'prm-image-detector' ) ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$batch  = isset( $_POST['batch'] ) ? absint( $_POST['batch'] ) : 20;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$batch = max( 1, min( 50, $batch ) );

		$query = new WP_Query(
			array(
				'post_type'              => $params['post_types'],
				'post_status'            => $params['statuses'],
				'posts_per_page'         => $batch,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'suppress_filters'       => true,
				'update_post_term_cache' => false,
			)
		);

		$scanner  = $this->make_scanner( $params );
		$findings = array();
		$errors   = array();

		foreach ( $query->posts as $post ) {
			$result = $scanner->scan_post( $post );
			$loc    = $this->describe_post( $post );

			if ( ! empty( $result['items'] ) ) {
				$findings[] = array(
					'loc'   => $loc,
					'items' => $result['items'],
				);
			}

			if ( '' !== $result['error'] ) {
				$errors[] = array(
					'title'   => $loc['title'],
					'message' => $result['error'],
				);
			}
		}

		$processed = count( $query->posts );

		wp_send_json_success(
			array(
				'processed'   => $processed,
				'next_offset' => $offset + $processed,
				'findings'    => $findings,
				'errors'      => $errors,
			)
		);
	}

	/**
	 * Step 3 (optional, repeated): check HTTP status and local media match for a few URLs.
	 */
	public function ajax_check() {
		$this->authorize();

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@set_time_limit( 90 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$raw = isset( $_POST['urls'] ) ? (array) wp_unslash( $_POST['urls'] ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$results = array();
		foreach ( array_slice( $raw, 0, 8 ) as $candidate ) {
			$url = esc_url_raw( (string) $candidate, array( 'http', 'https' ) );
			if ( '' === $url ) {
				continue;
			}
			$results[] = array_merge( array( 'url' => $url ), PRM_Imgdet_Checker::check( $url ) );
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Link that opens a post in its page builder, if it was built with one.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null label, url.
	 */
	private function builder_link( $post ) {
		$id = $post->ID;

		if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return array(
				'label' => 'Elementor',
				'url'   => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			);
		}

		if ( get_post_meta( $id, '_fl_builder_enabled', true ) ) {
			return array(
				'label' => 'Beaver Builder',
				'url'   => add_query_arg( 'fl_builder', '', get_permalink( $post ) ),
			);
		}

		if ( 'on' === get_post_meta( $id, '_et_pb_use_builder', true ) ) {
			return array(
				'label' => 'Divi',
				'url'   => add_query_arg( 'et_fb', '1', get_permalink( $post ) ),
			);
		}

		if ( 'bricks' === get_post_meta( $id, '_bricks_editor_mode', true ) ) {
			return array(
				'label' => 'Bricks',
				'url'   => add_query_arg( 'bricks', 'run', get_permalink( $post ) ),
			);
		}

		return null;
	}

	/**
	 * Describe a post for the results table.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private function describe_post( $post ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		if ( '' === trim( $title ) ) {
			/* translators: %d: post ID */
			$title = sprintf( __( '(no title) #%d', 'prm-image-detector' ), $post->ID );
		}

		$type_object = get_post_type_object( $post->post_type );
		$type_label  = $type_object ? $type_object->labels->singular_name : $post->post_type;

		$view = ( 'publish' === $post->post_status ) ? get_permalink( $post ) : get_preview_post_link( $post );

		return array(
			'id'      => (int) $post->ID,
			'title'   => $title,
			'type'    => $type_label,
			'status'  => $post->post_status,
			'edit'    => (string) get_edit_post_link( $post->ID, 'raw' ),
			'view'    => $view ? (string) $view : '',
			'builder' => $this->builder_link( $post ),
		);
	}
}
