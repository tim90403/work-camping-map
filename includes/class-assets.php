<?php
/**
 * Frontend / editor assets.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Assets
 */
class Assets {

	/**
	 * Singleton.
	 *
	 * @var Assets|null
	 */
	private static $instance = null;

	/**
	 * Whether Google Maps script was registered.
	 *
	 * @var bool
	 */
	private $maps_registered = false;

	/**
	 * Whether localize was attached.
	 *
	 * @var bool
	 */
	private $localized = false;

	/**
	 * @return Assets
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
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_assets' ) );
		add_action( 'elementor/frontend/after_register_styles', array( $this, 'register_styles' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register styles.
	 */
	public function register_styles() {
		wp_register_style(
			'work-camping-map',
			WCM_URL . 'assets/css/frontend.css',
			array(),
			WCM_VERSION
		);
	}

	/**
	 * Register scripts and styles.
	 *
	 * Google Maps is a separate handle so list-only pages do not load Maps JS.
	 */
	public function register_assets() {
		$this->register_styles();

		$api_key = Admin_Settings::get( 'google_maps_api_key', '' );

		if ( $api_key && ! $this->maps_registered ) {
			wp_register_script(
				'wcm-google-maps',
				'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $api_key ) . '&language=zh-TW',
				array(),
				null,
				true
			);
			$this->maps_registered = true;
		}

		$deps = array( 'jquery' );
		if ( wp_script_is( 'elementor-frontend', 'registered' ) ) {
			$deps[] = 'elementor-frontend';
		}

		wp_register_script(
			'work-camping-map',
			WCM_URL . 'assets/js/frontend.js',
			$deps,
			WCM_VERSION,
			true
		);

		if ( ! $this->localized ) {
			wp_localize_script(
				'work-camping-map',
				'wcmMap',
				array(
					'hasApiKey' => (bool) $api_key,
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'wcm_geocode' ),
					'version'   => WCM_VERSION,
					'debug'     => isset( $_GET['wcm_debug'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'i18n'      => array(
						'missingApiKey' => __( '尚未設定 Google Maps API Key。', 'work-camping-map' ),
						'noMarkers'     => __( '目前沒有可顯示的地圖標記。', 'work-camping-map' ),
						'loading'       => __( '載入中…', 'work-camping-map' ),
						'close'         => __( '關閉', 'work-camping-map' ),
					),
				)
			);
			$this->localized = true;
		}
	}
}
