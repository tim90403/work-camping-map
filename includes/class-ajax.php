<?php
/**
 * AJAX endpoints for coordinate cache and popup rendering.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Ajax
 */
class Ajax {

	/**
	 * Singleton.
	 *
	 * @var Ajax|null
	 */
	private static $instance = null;

	/**
	 * @return Ajax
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
		add_action( 'wp_ajax_wcm_save_coordinates', array( $this, 'save_coordinates' ) );
		add_action( 'wp_ajax_nopriv_wcm_save_coordinates', array( $this, 'save_coordinates' ) );
		add_action( 'wp_ajax_wcm_geocode_address', array( $this, 'geocode_address' ) );
		add_action( 'wp_ajax_nopriv_wcm_geocode_address', array( $this, 'geocode_address' ) );
		add_action( 'wp_ajax_wcm_render_popup_items', array( $this, 'render_popup_items' ) );
		add_action( 'wp_ajax_nopriv_wcm_render_popup_items', array( $this, 'render_popup_items' ) );
	}

	/**
	 * Save client-side geocoded coordinates.
	 */
	public function save_coordinates() {
		check_ajax_referer( 'wcm_geocode', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$lat     = isset( $_POST['lat'] ) ? (float) wp_unslash( $_POST['lat'] ) : 0;
		$lng     = isset( $_POST['lng'] ) ? (float) wp_unslash( $_POST['lng'] ) : 0;

		if ( ! $post_id || ! get_post( $post_id ) ) {
			wp_send_json_error( array( 'message' => 'invalid_post' ), 400 );
		}

		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			wp_send_json_error( array( 'message' => 'invalid_coords' ), 400 );
		}

		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			wp_send_json_error( array( 'message' => 'out_of_range' ), 400 );
		}

		$address = Locations::get_address( $post_id );
		if ( '' === $address ) {
			wp_send_json_error( array( 'message' => 'missing_address' ), 400 );
		}

		update_post_meta( $post_id, Geocoder::META_LAT, $lat );
		update_post_meta( $post_id, Geocoder::META_LNG, $lng );
		update_post_meta( $post_id, Geocoder::META_HASH, md5( $address ) );

		wp_send_json_success(
			array(
				'post_id' => $post_id,
				'lat'     => $lat,
				'lng'     => $lng,
			)
		);
	}

	/**
	 * Server-side geocode fallback (returns Google status/error_message).
	 */
	public function geocode_address() {
		check_ajax_referer( 'wcm_geocode', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$address = isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '';

		if ( $post_id && '' === $address ) {
			$address = Locations::get_address( $post_id );
		}

		if ( '' === $address ) {
			wp_send_json_error(
				array(
					'message' => 'missing_address',
					'status'  => 'NO_ADDRESS',
				),
				400
			);
		}

		$result = Geocoder::instance()->geocode_address_detailed( $address );

		if ( ! empty( $result['ok'] ) && $post_id ) {
			update_post_meta( $post_id, Geocoder::META_LAT, $result['lat'] );
			update_post_meta( $post_id, Geocoder::META_LNG, $result['lng'] );
			update_post_meta( $post_id, Geocoder::META_HASH, md5( Locations::get_address( $post_id ) ?: $address ) );
		}

		if ( ! empty( $result['ok'] ) ) {
			wp_send_json_success( $result );
		}

		wp_send_json_error( $result, 400 );
	}

	/**
	 * Render Loop Item HTML for popup items (on demand).
	 */
	public function render_popup_items() {
		check_ajax_referer( 'wcm_geocode', 'nonce' );

		$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		$raw_ids     = isset( $_POST['post_ids'] ) ? wp_unslash( $_POST['post_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( is_string( $raw_ids ) ) {
			$decoded = json_decode( $raw_ids, true );
			$raw_ids = is_array( $decoded ) ? $decoded : explode( ',', $raw_ids );
		}

		if ( ! is_array( $raw_ids ) ) {
			$raw_ids = array();
		}

		$post_ids = array();
		foreach ( $raw_ids as $id ) {
			$id = absint( $id );
			if ( $id ) {
				$post_ids[] = $id;
			}
		}
		$post_ids = array_values( array_unique( $post_ids ) );
		$post_ids = array_slice( $post_ids, 0, 40 );

		if ( ! $template_id || empty( $post_ids ) ) {
			wp_send_json_error( array( 'message' => 'invalid_params' ), 400 );
		}

		$items = array();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			$items[] = array(
				'id'   => $post_id,
				'html' => Loop_Renderer::render_html( $template_id, $post_id, true ),
			);
		}

		wp_send_json_success(
			array(
				'items' => $items,
			)
		);
	}
}
