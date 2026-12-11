<?php
/**
 * Plugin Name:       PRM Image Detector
 * Description:       Scan your whole site in one search and see which images are served from a host you choose (staging, test, Cloudways or any other environment), and exactly which page or post uses each one.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            PRABIN M
 * Author URI:        https://prabinm.ai.studio/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       prm-image-detector
 *
 * @package PRM_Image_Detector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PRM_IMGDET_VERSION', '1.1.0' );
define( 'PRM_IMGDET_FILE', __FILE__ );
define( 'PRM_IMGDET_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRM_IMGDET_URL', plugin_dir_url( __FILE__ ) );
define( 'PRM_IMGDET_BASENAME', plugin_basename( __FILE__ ) );

require_once PRM_IMGDET_DIR . 'includes/class-prm-imgdet-scanner.php';
require_once PRM_IMGDET_DIR . 'includes/class-prm-imgdet-checker.php';
require_once PRM_IMGDET_DIR . 'includes/class-prm-imgdet-admin.php';

/**
 * Boot the plugin. The scanner only runs in the admin (including admin-ajax requests).
 */
function prm_imgdet_init() {
	if ( is_admin() ) {
		new PRM_Imgdet_Admin();
	}
}
add_action( 'plugins_loaded', 'prm_imgdet_init' );
