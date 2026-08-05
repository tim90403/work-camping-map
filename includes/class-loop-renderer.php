<?php
/**
 * Elementor Loop Item renderer helper.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

use Elementor\Plugin as ElementorPlugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Loop_Renderer
 */
class Loop_Renderer {

	/**
	 * In-request memo for rendered HTML.
	 *
	 * @var array<string,string>
	 */
	private static $memory = array();

	/**
	 * Render a Loop Item template for a post and return HTML.
	 *
	 * Uses request memory + transient cache to avoid repeated Elementor renders.
	 *
	 * @param int  $template_id Loop item template ID.
	 * @param int  $post_id Post ID.
	 * @param bool $use_cache Whether to use transient cache.
	 * @return string
	 */
	public static function render_html( $template_id, $post_id, $use_cache = true ) {
		$template_id = (int) $template_id;
		$post_id     = (int) $post_id;

		if ( ! $template_id || ! $post_id || ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		$modified = (string) get_post_modified_time( 'U', true, $post );
		$mem_key  = $template_id . ':' . $post_id . ':' . $modified;

		if ( isset( self::$memory[ $mem_key ] ) ) {
			return self::$memory[ $mem_key ];
		}

		$transient_key = 'wcm_li_' . md5( $mem_key );
		if ( $use_cache ) {
			$cached = get_transient( $transient_key );
			if ( is_string( $cached ) ) {
				self::$memory[ $mem_key ] = $cached;
				return $cached;
			}
		}

		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		ob_start();
		$current = ElementorPlugin::$instance->documents->get_current();
		$document = ElementorPlugin::$instance->documents->get( $template_id );

		if ( ! $document ) {
			ob_end_clean();
			wp_reset_postdata();
			self::$memory[ $mem_key ] = '';
			return '';
		}

		ElementorPlugin::$instance->documents->switch_to_document( $document );
		$document->print_content();

		if ( $current ) {
			ElementorPlugin::$instance->documents->switch_to_document( $current );
		} else {
			ElementorPlugin::$instance->documents->restore_document();
		}

		$html = ob_get_clean();
		wp_reset_postdata();
		$html = is_string( $html ) ? $html : '';

		self::$memory[ $mem_key ] = $html;

		if ( $use_cache && '' !== $html ) {
			set_transient( $transient_key, $html, DAY_IN_SECONDS );
		}

		return $html;
	}

	/**
	 * Echo Loop Item content for current global post context.
	 *
	 * @param int $template_id Loop item template ID.
	 * @param int $post_id Post ID (unused; kept for call-site clarity).
	 */
	public static function print_item( $template_id, $post_id = 0 ) {
		$template_id = (int) $template_id;

		if ( ! $template_id || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}

		$document = ElementorPlugin::$instance->documents->get( $template_id );
		if ( ! $document ) {
			echo esc_html__( '找不到指定的 Loop Item 版型。', 'work-camping-map' );
			return;
		}

		$current = ElementorPlugin::$instance->documents->get_current();
		ElementorPlugin::$instance->documents->switch_to_document( $document );
		$document->print_content();

		if ( $current ) {
			ElementorPlugin::$instance->documents->switch_to_document( $current );
		} else {
			ElementorPlugin::$instance->documents->restore_document();
		}
	}
}
