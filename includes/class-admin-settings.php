<?php
/**
 * Admin settings page.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Settings
 */
class Admin_Settings {

	const OPTION_KEY = 'wcm_settings';
	const PAGE_SLUG  = 'work-camping-map';

	/**
	 * Singleton.
	 *
	 * @var Admin_Settings|null
	 */
	private static $instance = null;

	/**
	 * @return Admin_Settings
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Post types that should not appear in the settings checklist.
	 *
	 * @return string[]
	 */
	public static function get_excluded_post_types() {
		return array(
			'attachment',
			'revision',
			'nav_menu_item',
			'custom_css',
			'customize_changeset',
			'oembed_cache',
			'user_request',
			'wp_block',
			'wp_template',
			'wp_template_part',
			'wp_global_styles',
			'wp_navigation',
			'wp_font_family',
			'wp_font_face',
			'elementor_library',
			'e-landing-page',
			'e-floating-buttons',
			'elementor_snippet',
		);
	}

	/**
	 * Selectable post types for settings UI (includes CPT UI custom types).
	 *
	 * Uses show_ui so CPT UI types appear even when not fully "public".
	 * Also merges public types. Re-read on every settings page load so newly
	 * registered CPTs show up without reactivating this plugin.
	 *
	 * @return \WP_Post_Type[]
	 */
	public static function get_selectable_post_types() {
		$by_name = array();
		$exclude = array_fill_keys( self::get_excluded_post_types(), true );

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $name => $obj ) {
			if ( isset( $exclude[ $name ] ) ) {
				continue;
			}
			$by_name[ $name ] = $obj;
		}

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $obj ) {
			if ( isset( $exclude[ $name ] ) ) {
				continue;
			}
			$by_name[ $name ] = $obj;
		}

		ksort( $by_name, SORT_STRING );

		return $by_name;
	}

	/**
	 * Get all settings with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'google_maps_api_key' => '',
			'post_types'          => array( 'post' ),
			'address_field'       => '地址',
		);

		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings = wp_parse_args( $settings, $defaults );

		if ( ! is_array( $settings['post_types'] ) ) {
			$settings['post_types'] = array_filter( array_map( 'sanitize_key', (array) $settings['post_types'] ) );
		}

		// Drop types that no longer exist (e.g. removed CPT UI type).
		$settings['post_types'] = array_values(
			array_filter(
				$settings['post_types'],
				static function ( $pt ) {
					return post_type_exists( $pt );
				}
			)
		);

		$settings['google_maps_api_key'] = sanitize_text_field( $settings['google_maps_api_key'] );
		$settings['address_field']       = sanitize_text_field( $settings['address_field'] );

		return $settings;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$settings = self::get_settings();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Register submenu under Settings.
	 */
	public function register_menu() {
		add_options_page(
			__( 'Work Camping 網站地圖', 'work-camping-map' ),
			__( 'Work Camping Map', 'work-camping-map' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register setting.
	 */
	public function register_settings() {
		register_setting(
			'wcm_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize settings payload.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$output = self::get_settings();

		if ( ! is_array( $input ) ) {
			return $output;
		}

		$output['google_maps_api_key'] = isset( $input['google_maps_api_key'] )
			? sanitize_text_field( $input['google_maps_api_key'] )
			: '';

		$output['address_field'] = isset( $input['address_field'] ) && '' !== trim( $input['address_field'] )
			? sanitize_text_field( $input['address_field'] )
			: '地址';

		$post_types = array();
		$allowed    = self::get_selectable_post_types();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $pt ) {
				$pt = sanitize_key( $pt );
				if ( isset( $allowed[ $pt ] ) && post_type_exists( $pt ) ) {
					$post_types[] = $pt;
				}
			}
		}

		$output['post_types'] = array_values( array_unique( $post_types ) );

		return $output;
	}

	/**
	 * Render settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = self::get_settings();
		$post_types = self::get_selectable_post_types();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Work Camping 網站地圖', 'work-camping-map' ); ?></h1>
			<p><?php echo esc_html__( '設定 Google Maps API Key、要讀取的文章類型（含 CPT UI 自訂類型），以及 SCF／ACF 地址欄位的 Field Name。', 'work-camping-map' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'wcm_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="wcm_google_maps_api_key"><?php echo esc_html__( 'Google Maps API Key', 'work-camping-map' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="wcm_google_maps_api_key"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[google_maps_api_key]"
								value="<?php echo esc_attr( $settings['google_maps_api_key'] ); ?>"
								autocomplete="off"
							/>
							<p class="description">
								<?php echo esc_html__( '請啟用 Maps JavaScript API 與 Geocoding API，並確認專案已綁定有效的 Billing（計費帳戶）。若 Geocoding 回傳 REQUEST_DENIED，地圖能顯示但不會有標記。', 'work-camping-map' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( '文章類型（Post Types）', 'work-camping-map' ); ?></th>
						<td>
							<fieldset>
								<?php if ( empty( $post_types ) ) : ?>
									<p><?php echo esc_html__( '目前沒有可選的文章類型。', 'work-camping-map' ); ?></p>
								<?php else : ?>
									<?php foreach ( $post_types as $post_type ) : ?>
										<label style="display:block;margin-bottom:4px;">
											<input
												type="checkbox"
												name="<?php echo esc_attr( self::OPTION_KEY ); ?>[post_types][]"
												value="<?php echo esc_attr( $post_type->name ); ?>"
												<?php checked( in_array( $post_type->name, $settings['post_types'], true ) ); ?>
											/>
											<?php
											echo esc_html(
												$post_type->labels->singular_name . ' (' . $post_type->name . ')'
											);
											?>
										</label>
									<?php endforeach; ?>
								<?php endif; ?>
							</fieldset>
							<p class="description">
								<?php echo esc_html__( '可複選。清單會自動包含站上現有的公開／後台可見類型，以及之後用 CPT UI 新增的自訂文章類型（重新整理此設定頁即可看到）。', 'work-camping-map' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wcm_address_field"><?php echo esc_html__( 'SCF／ACF 地址 Field Name', 'work-camping-map' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="wcm_address_field"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[address_field]"
								value="<?php echo esc_attr( $settings['address_field'] ); ?>"
							/>
							<p class="description">
								<?php echo esc_html__( '預設為「地址」。請填寫欄位的 Field Name（不是標籤）。每篇文章依此地址在地圖上顯示一個標記。', 'work-camping-map' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
