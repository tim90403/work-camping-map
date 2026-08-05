<?php
/**
 * Plugin Name:       Work Camping 網站地圖
 * Plugin URI:        https://github.com/tim90403/work-camping-map
 * Description:       Work Camping Map — Elementor 地圖搜尋：左側 Loop 列表與右側 Google Maps 標記同步，整合 Secure Custom Fields 地址欄位。
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Work Camping
 * License:           GPL-2.0-or-later
 * Text Domain:       work-camping-map
 * Domain Path:       /languages
 *
 * Requires Plugins:  elementor, secure-custom-fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WCM_VERSION', '1.0.0' );
define( 'WCM_FILE', __FILE__ );
define( 'WCM_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCM_URL', plugin_dir_url( __FILE__ ) );
define( 'WCM_BASENAME', plugin_basename( __FILE__ ) );

require_once WCM_PATH . 'includes/class-plugin.php';

/**
 * Bootstrap the plugin.
 *
 * @return Work_Camping_Map\Plugin
 */
function wcm() {
	return Work_Camping_Map\Plugin::instance();
}

wcm();
