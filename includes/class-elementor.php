<?php
/**
 * Elementor integration.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Elementor_Integration
 */
class Elementor_Integration {

	/**
	 * Singleton.
	 *
	 * @var Elementor_Integration|null
	 */
	private static $instance = null;

	/**
	 * @return Elementor_Integration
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
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
	}

	/**
	 * Register widget category.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elements manager.
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'work-camping-map',
			array(
				'title' => __( 'Work Camping 網站地圖', 'work-camping-map' ),
				'icon'  => 'eicon-google-maps',
			)
		);
	}

	/**
	 * Register widgets.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 */
	public function register_widgets( $widgets_manager ) {
		require_once WCM_PATH . 'includes/widgets/class-widget-map.php';
		require_once WCM_PATH . 'includes/widgets/class-widget-loop.php';

		$widgets_manager->register( new Widgets\Map_Widget() );
		$widgets_manager->register( new Widgets\Loop_Widget() );
	}
}
