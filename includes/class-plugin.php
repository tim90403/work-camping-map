<?php
/**
 * Main plugin bootstrap.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();
		$this->hooks();
	}

	/**
	 * Load includes.
	 */
	private function includes() {
		require_once WCM_PATH . 'includes/class-admin-settings.php';
		require_once WCM_PATH . 'includes/class-geocoder.php';
		require_once WCM_PATH . 'includes/class-loop-renderer.php';
		require_once WCM_PATH . 'includes/class-locations.php';
		require_once WCM_PATH . 'includes/class-ajax.php';
		require_once WCM_PATH . 'includes/class-assets.php';
		require_once WCM_PATH . 'includes/class-perf.php';
		require_once WCM_PATH . 'includes/class-debug-panel.php';
		require_once WCM_PATH . 'includes/class-elementor.php';
	}

	/**
	 * Register hooks.
	 */
	private function hooks() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_dependency_notice' ) );
		register_activation_hook( WCM_FILE, array( $this, 'activate' ) );
	}

	/**
	 * Initialize components when dependencies are available.
	 */
	public function init() {
		load_plugin_textdomain( 'work-camping-map', false, dirname( WCM_BASENAME ) . '/languages' );

		Admin_Settings::instance();
		Geocoder::instance();
		Locations::instance();
		Ajax::instance();
		Assets::instance();
		Debug_Panel::instance();

		if ( $this->dependencies_met() ) {
			Elementor_Integration::instance();
		}
	}

	/**
	 * Activation defaults.
	 */
	public function activate() {
		$defaults = array(
			'google_maps_api_key' => '',
			'post_types'          => array( 'post' ),
			'address_field'       => '地址',
		);

		if ( false === get_option( Admin_Settings::OPTION_KEY ) ) {
			add_option( Admin_Settings::OPTION_KEY, $defaults );
		}
	}

	/**
	 * Whether required plugins are available.
	 *
	 * @return bool
	 */
	public function dependencies_met() {
		$elementor = did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
		$scf       = function_exists( 'get_field' ) || class_exists( 'ACF' );
		$pro       = defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' );

		return $elementor && $scf && $pro;
	}

	/**
	 * Admin notice when dependencies are missing.
	 */
	public function maybe_show_dependency_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || $this->dependencies_met() ) {
			return;
		}

		$missing = array();

		if ( ! did_action( 'elementor/loaded' ) && ! class_exists( '\Elementor\Plugin' ) ) {
			$missing[] = 'Elementor';
		}

		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) && ! class_exists( '\ElementorPro\Plugin' ) ) {
			$missing[] = 'Elementor Pro';
		}

		if ( ! function_exists( 'get_field' ) && ! class_exists( 'ACF' ) ) {
			$missing[] = 'Secure Custom Fields';
		}

		if ( empty( $missing ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: comma-separated plugin names */
				__( 'Work Camping 網站地圖需要啟用以下外掛：%s', 'work-camping-map' ),
				implode( '、', $missing )
			)
		);
		echo '</p></div>';
	}
}
