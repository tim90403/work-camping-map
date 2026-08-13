<?php
/**
 * Google Maps Elementor widget.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Work_Camping_Map\Admin_Settings;
use Work_Camping_Map\Locations;
use Work_Camping_Map\Perf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Map_Widget
 */
class Map_Widget extends Widget_Base {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'wcm-map';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Work Camping 地圖', 'work-camping-map' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-google-maps';
	}

	/**
	 * @return array
	 */
	public function get_categories() {
		return array( 'work-camping-map' );
	}

	/**
	 * @return array
	 */
	public function get_keywords() {
		return array( 'map', 'google', '地圖', 'camping', 'location', 'work camping' );
	}

	/**
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'work-camping-map' );
	}

	/**
	 * @return array
	 */
	public function get_script_depends() {
		$deps = array( 'work-camping-map' );
		if ( wp_script_is( 'wcm-google-maps', 'registered' ) ) {
			$deps[] = 'wcm-google-maps';
		}
		return $deps;
	}

	/**
	 * Loop Item template options.
	 *
	 * @return array<string,string>
	 */
	private function get_template_options() {
		$templates = Locations::get_loop_templates();
		$options   = array( '' => __( '— 選擇 Loop Item 版型 —', 'work-camping-map' ) );

		foreach ( $templates as $id => $title ) {
			$options[ (string) $id ] = $title;
		}

		return $options;
	}

	/**
	 * Register controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( '地圖設定', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'instance_id',
			array(
				'label'              => __( '連動 ID', 'work-camping-map' ),
				'type'               => Controls_Manager::TEXT,
				'default'            => 'default',
				'description'        => __( '請與「Work Camping 地圖列表」使用相同的連動 ID，即可雙向同步。', 'work-camping-map' ),
				'frontend_available' => true,
			)
		);

		$this->add_control(
			'popup_template_id',
			array(
				'label'       => __( '標記懸浮視窗 Loop Item', 'work-camping-map' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $this->get_template_options(),
				'default'     => '',
				'description' => __( '點開地圖標記後，懸浮視窗會以此 Loop Item 版型顯示該筆內容。可與左側列表使用相同或不同版型。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => __( '讀取筆數', 'work-camping-map' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 50,
				'min'     => 1,
				'max'     => 200,
			)
		);

		$this->add_control(
			'default_zoom',
			array(
				'label'   => __( '預設縮放', 'work-camping-map' ),
				'type'    => Controls_Manager::SLIDER,
				'range'   => array(
					'px' => array(
						'min' => 3,
						'max' => 18,
					),
				),
				'default' => array(
					'size' => 12,
				),
			)
		);

		$this->add_control(
			'map_height',
			array(
				'label'       => __( '地圖高度', 'work-camping-map' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'vh', 'custom' ),
				'range'       => array(
					'px' => array(
						'min' => 200,
						'max' => 1200,
					),
					'vh' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'     => array(
					'unit' => 'px',
					'size' => 600,
				),
				'selectors'   => array(
					'{{WRAPPER}} .wcm-map-canvas' => 'height: {{SIZE}}{{UNIT}};',
				),
				'description' => __( '選擇「自訂」可輸入如 calc(100vh - 80px) 的 CSS 數值。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'fit_bounds',
			array(
				'label'        => __( '自動符合所有標記', 'work-camping-map' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( '是', 'work-camping-map' ),
				'label_off'    => __( '否', 'work-camping-map' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'map_styles',
			array(
				'label'       => __( '地圖樣式 JSON', 'work-camping-map' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 12,
				'default'     => '',
				'description' => __( '貼上 Google Maps Styled Maps 的 JSON 陣列（來自 Snazzy Maps 等）。留空則使用預設樣式。', 'work-camping-map' ),
				'placeholder' => '[{"featureType":"all","elementType":"labels.text","stylers":[{"color":"#878787"}]}]',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_loop_sync',
			array(
				'label' => __( '列表連動', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'loop_interaction_zoom',
			array(
				'label'       => __( '列表互動時縮放', 'work-camping-map' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'click',
				'options'     => array(
					'none'  => __( '不縮放（僅移動地圖）', 'work-camping-map' ),
					'click' => __( '僅點擊時縮放', 'work-camping-map' ),
					'hover' => __( '僅滑鼠經過時縮放', 'work-camping-map' ),
					'both'  => __( '點擊與滑鼠經過時縮放', 'work-camping-map' ),
				),
				'description' => __( '控制左側列表與地圖連動時，是否調整地圖縮放等級。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'loop_interaction_zoom_level',
			array(
				'label'     => __( '列表互動縮放等級', 'work-camping-map' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 3,
						'max' => 18,
					),
				),
				'default'   => array(
					'size' => 14,
				),
				'condition' => array(
					'loop_interaction_zoom!' => 'none',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_marker_style',
			array(
				'label' => __( '標記顏色', 'work-camping-map' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'marker_color_few',
			array(
				'label'       => __( '1～9 個項目', 'work-camping-map' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#A280F1',
				'description' => __( '數字圓點與名稱氣泡共用。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'marker_color_many',
			array(
				'label'       => __( '10 個項目以上', 'work-camping-map' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#6B33EC',
				'description' => __( '數字圓點與名稱氣泡共用。', 'work-camping-map' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Parse map styles JSON from widget setting.
	 *
	 * @param mixed $raw Raw textarea value.
	 * @return array
	 */
	private function parse_map_styles( $raw ) {
		if ( ! is_string( $raw ) ) {
			return array();
		}

		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		// Accept a single style object by wrapping it.
		if ( isset( $decoded['featureType'] ) || isset( $decoded['elementType'] ) || isset( $decoded['stylers'] ) ) {
			return array( $decoded );
		}

		// Ensure list of style rules.
		$styles = array();
		foreach ( $decoded as $rule ) {
			if ( is_array( $rule ) ) {
				$styles[] = $rule;
			}
		}

		return $styles;
	}

	/**
	 * Frontend render.
	 */
	protected function render() {
		$settings    = $this->get_settings_for_display();
		$api_key     = Admin_Settings::get( 'google_maps_api_key', '' );
		$instance    = ! empty( $settings['instance_id'] ) ? $settings['instance_id'] : 'default';
		$zoom        = isset( $settings['default_zoom']['size'] ) ? (int) $settings['default_zoom']['size'] : 12;
		$per_page    = ! empty( $settings['posts_per_page'] ) ? (int) $settings['posts_per_page'] : 50;
		$template_id = ! empty( $settings['popup_template_id'] ) ? (int) $settings['popup_template_id'] : 0;
		$marker_color_few  = ! empty( $settings['marker_color_few'] ) ? $settings['marker_color_few'] : '#A280F1';
		$marker_color_many = ! empty( $settings['marker_color_many'] ) ? $settings['marker_color_many'] : '#6B33EC';
		$loop_zoom_mode    = ! empty( $settings['loop_interaction_zoom'] ) ? $settings['loop_interaction_zoom'] : 'click';
		$allowed_zoom_modes = array( 'none', 'click', 'hover', 'both' );
		if ( ! in_array( $loop_zoom_mode, $allowed_zoom_modes, true ) ) {
			$loop_zoom_mode = 'click';
		}
		$loop_zoom_level   = isset( $settings['loop_interaction_zoom_level']['size'] ) ? (int) $settings['loop_interaction_zoom_level']['size'] : 14;
		$loop_zoom_level   = max( 3, min( 18, $loop_zoom_level ) );
		$styles            = $this->parse_map_styles( isset( $settings['map_styles'] ) ? $settings['map_styles'] : '' );

		$t_all = microtime( true );

		$t_query = microtime( true );
		$query   = Locations::query_locations(
			array(
				'posts_per_page' => $per_page,
			)
		);
		Perf::mark(
			'map.query_locations',
			$t_query,
			array(
				'posts_per_page' => $per_page,
				'posts'          => is_array( $query->posts ) ? count( $query->posts ) : 0,
			)
		);

		$t_clusters = microtime( true );
		$clusters   = Locations::clusters_from_query(
			$query,
			array(
				'geocode_if_missing' => false,
			)
		);
		Perf::mark(
			'map.clusters_from_query',
			$t_clusters,
			array(
				'posts'    => is_array( $query->posts ) ? count( $query->posts ) : 0,
				'clusters' => count( $clusters ),
			)
		);
		wp_reset_postdata();
		Perf::mark(
			'map.render_total',
			$t_all,
			array(
				'posts_per_page' => $per_page,
				'clusters'       => count( $clusters ),
				'popup_template' => $template_id,
			)
		);

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'                 => 'wcm-map-widget',
				'data-wcm-role'         => 'map',
				'data-wcm-instance'     => $instance,
				'data-wcm-zoom'         => (string) $zoom,
				'data-wcm-fit'          => ( 'yes' === $settings['fit_bounds'] ) ? '1' : '0',
				'data-wcm-version'           => WCM_VERSION,
				'data-wcm-marker-color-few'  => $marker_color_few,
				'data-wcm-marker-color-many' => $marker_color_many,
				'data-wcm-popup-template'    => (string) $template_id,
				'data-wcm-loop-zoom-mode'    => $loop_zoom_mode,
				'data-wcm-loop-zoom-level'   => (string) $loop_zoom_level,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( ! $api_key ) : ?>
				<div class="wcm-map-notice"><?php echo esc_html__( '請先到「設定 → Work Camping Map」填寫 Google Maps API Key。', 'work-camping-map' ); ?></div>
			<?php else : ?>
				<?php if ( ! $template_id ) : ?>
					<div class="wcm-map-notice"><?php echo esc_html__( '請在地圖 Widget 選擇「標記懸浮視窗 Loop Item」版型，點開標記後才能顯示內容。', 'work-camping-map' ); ?></div>
				<?php endif; ?>
				<script type="application/json" class="wcm-map-clusters"><?php echo wp_json_encode( $clusters ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
				<?php if ( ! empty( $styles ) ) : ?>
					<script type="application/json" class="wcm-map-styles"><?php echo wp_json_encode( $styles ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
				<?php endif; ?>
				<div class="wcm-map-canvas" role="region" aria-label="<?php echo esc_attr__( '地圖', 'work-camping-map' ); ?>"></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
