<?php
/**
 * Map list Loop widget (Elementor Pro Loop Item template).
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Work_Camping_Map\Locations;
use Work_Camping_Map\Loop_Renderer;
use Work_Camping_Map\Perf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Loop_Widget
 */
class Loop_Widget extends Widget_Base {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'wcm-map-loop';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Work Camping 地圖列表', 'work-camping-map' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-post-list';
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
		return array( 'loop', 'list', '地圖', 'camping', 'listing' );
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
		return array( 'work-camping-map' );
	}

	/**
	 * Register controls.
	 */
	protected function register_controls() {
		$templates = Locations::get_loop_templates();
		$options   = array( '' => __( '— 選擇 Loop Item 版型 —', 'work-camping-map' ) );

		foreach ( $templates as $id => $title ) {
			$options[ (string) $id ] = $title;
		}

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( '列表設定', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'instance_id',
			array(
				'label'              => __( '連動 ID', 'work-camping-map' ),
				'type'               => Controls_Manager::TEXT,
				'default'            => 'default',
				'description'        => __( '請與「Work Camping 地圖」使用相同的連動 ID。列表會依地圖視野自動顯示畫面內物件。', 'work-camping-map' ),
				'frontend_available' => true,
			)
		);

		$this->add_control(
			'template_id',
			array(
				'label'       => __( 'Loop Item 版型', 'work-camping-map' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $options,
				'default'     => '',
				'description' => __( '使用 Elementor Pro「Loop Item」模板來呈現每個項目內容。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => __( '顯示筆數', 'work-camping-map' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 20,
				'min'     => 1,
				'max'     => 200,
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( '欄數', 'work-camping-map' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '1',
				'tablet_default' => '1',
				'mobile_default' => '1',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'selectors'      => array(
					'{{WRAPPER}} .wcm-map-loop-list' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( '間距', 'work-camping-map' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array(
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wcm-map-loop-list' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'nothing_found',
			array(
				'label'   => __( '無結果訊息', 'work-camping-map' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( '目前沒有符合的項目。', 'work-camping-map' ),
			)
		);

		$this->add_control(
			'out_of_view_message',
			array(
				'label'   => __( '視野內無物件訊息', 'work-camping-map' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( '目前地圖視野內沒有項目。', 'work-camping-map' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Frontend render.
	 */
	protected function render() {
		$settings    = $this->get_settings_for_display();
		$instance    = ! empty( $settings['instance_id'] ) ? $settings['instance_id'] : 'default';
		$template_id = ! empty( $settings['template_id'] ) ? (int) $settings['template_id'] : 0;
		$per_page    = ! empty( $settings['posts_per_page'] ) ? (int) $settings['posts_per_page'] : 20;

		$query = Locations::query_locations(
			array(
				'posts_per_page' => $per_page,
			)
		);

		$items = array();
		$t_all = microtime( true );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'               => 'wcm-map-loop-widget',
				'data-wcm-role'       => 'loop',
				'data-wcm-instance'   => $instance,
				'data-wcm-version'    => WCM_VERSION,
				'data-wcm-template-id' => (string) $template_id,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( ! $template_id ) : ?>
				<div class="wcm-map-notice">
					<?php echo esc_html__( '請選擇 Elementor Pro 的 Loop Item 版型。', 'work-camping-map' ); ?>
				</div>
			<?php elseif ( ! $query->have_posts() ) : ?>
				<div class="wcm-map-notice">
					<?php echo esc_html( $settings['nothing_found'] ); ?>
				</div>
			<?php else : ?>
				<div class="wcm-map-loop-empty wcm-map-notice is-hidden" hidden>
					<?php echo esc_html( $settings['out_of_view_message'] ); ?>
				</div>
				<div class="wcm-map-loop-list" role="list">
					<?php
					$loop_items_rendered = 0;
					$t_loop_items        = microtime( true );
					while ( $query->have_posts() ) {
						$query->the_post();
						$post_id   = get_the_ID();
						$placement = Locations::get_placement( $post_id, false );

						// Skip posts that cannot be placed on the map (saves Elementor Loop renders).
						if ( ! $placement ) {
							continue;
						}

						$marker = Locations::get_marker_data( $post_id, false );
						if ( $marker ) {
							$items[] = $marker;
						}

						$item_attrs = array(
							'class'                 => 'wcm-map-loop-item e-loop-item e-loop-item-' . $post_id,
							'role'                  => 'listitem',
							'data-wcm-post-id'      => (string) $post_id,
							'data-wcm-address'      => $placement['address'],
							'data-wcm-cluster-key'  => $placement['key'],
							'tabindex'              => '0',
						);

if ( null !== $placement['lat'] && null !== $placement['lng'] ) {
							$item_attrs['data-wcm-lat'] = (string) $placement['lat'];
							$item_attrs['data-wcm-lng'] = (string) $placement['lng'];
						}

						$this->add_render_attribute( 'item_' . $post_id, $item_attrs );
						?>
						<div <?php $this->print_render_attribute_string( 'item_' . $post_id ); ?>>
							<?php
							$t_item = microtime( true );
							Loop_Renderer::print_item( $template_id, $post_id );
							if ( Perf::enabled() && $loop_items_rendered < 3 ) {
								Perf::mark( 'loop.item_render_sample', $t_item, array( 'post_id' => $post_id ) );
							}
							++$loop_items_rendered;
							?>
						</div>
						<?php
					}
					Perf::mark(
						'loop.items_render',
						$t_loop_items,
						array(
							'count'       => $loop_items_rendered,
							'template_id' => $template_id,
						)
					);
					wp_reset_postdata();
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php

		Perf::mark(
			'loop.render_total',
			$t_all,
			array(
				'posts_per_page' => $per_page,
				'items'          => count( $items ),
				'template_id'    => $template_id,
			)
		);

		if ( ! empty( $items ) ) {
			printf(
				'<script type="application/json" class="wcm-loop-markers" data-wcm-instance="%1$s">%2$s</script>',
				esc_attr( $instance ),
				wp_json_encode( $items ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
	}
}
