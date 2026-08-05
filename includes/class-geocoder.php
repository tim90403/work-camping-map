<?php
/**
 * Address geocoding and coordinate cache.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Geocoder
 */
class Geocoder {

	const META_LAT  = '_wcm_lat';
	const META_LNG  = '_wcm_lng';
	const META_HASH = '_wcm_address_hash';

	/**
	 * Singleton.
	 *
	 * @var Geocoder|null
	 */
	private static $instance = null;

	/**
	 * @return Geocoder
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
		add_action( 'save_post', array( $this, 'maybe_geocode_on_save' ), 20, 2 );
		add_action( 'save_post_elementor_library', array( $this, 'clear_template_cache' ) );
	}

	/**
	 * Clear cached Loop Item template list when templates change.
	 */
	public function clear_template_cache() {
		delete_transient( 'wcm_loop_templates' );
	}

	/**
	 * Geocode when a configured post type is saved.
	 *
	 * Avoids blocking the save request with Google API calls when coordinates
	 * already match the address hash; otherwise schedules a lightweight refresh.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post Post object.
	 */
	public function maybe_geocode_on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}

		$post_types = Admin_Settings::get( 'post_types', array() );
		$is_listing = in_array( $post->post_type, (array) $post_types, true );

		if ( ! $is_listing ) {
			return;
		}

		$address = Locations::get_address( $post_id );

		if ( '' === $address ) {
			return;
		}

		$hash   = md5( $address );
		$cached = $this->get_cached_coordinates( $post_id );
		$stored = get_post_meta( $post_id, self::META_HASH, true );

		// Already cached for this address — skip remote geocode during save.
		if ( $cached && $stored === $hash ) {
			return;
		}

		// Non-blocking: let the frontend geocoder fill coords on next map view.
		// Only attempt server geocode if an API key exists and this is a real admin save.
		if ( ! is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$this->ensure_coordinates( $post_id, true );
	}

	/**
	 * Ensure coordinates exist for a post (geocode when needed).
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $force Force refresh.
	 * @return array{lat:float,lng:float}|null
	 */
	public function ensure_coordinates( $post_id, $force = false ) {
		$address = Locations::get_address( $post_id );

		if ( '' === $address ) {
			$this->clear_coordinates( $post_id );
			return null;
		}

		$hash   = md5( $address );
		$cached = $this->get_cached_coordinates( $post_id );
		$stored = get_post_meta( $post_id, self::META_HASH, true );

		if ( ! $force && $cached && $stored === $hash ) {
			return $cached;
		}

		$result = $this->geocode_address_detailed( $address );
		if ( empty( $result['ok'] ) || empty( $result['lat'] ) || empty( $result['lng'] ) ) {
			return $cached ? $cached : null;
		}

		update_post_meta( $post_id, self::META_LAT, $result['lat'] );
		update_post_meta( $post_id, self::META_LNG, $result['lng'] );
		update_post_meta( $post_id, self::META_HASH, $hash );

		return array(
			'lat' => (float) $result['lat'],
			'lng' => (float) $result['lng'],
		);
	}

	/**
	 * Get cached coordinates.
	 *
	 * @param int $post_id Post ID.
	 * @return array{lat:float,lng:float}|null
	 */
	public function get_cached_coordinates( $post_id ) {
		$lat = get_post_meta( $post_id, self::META_LAT, true );
		$lng = get_post_meta( $post_id, self::META_LNG, true );

		if ( '' === $lat || '' === $lng || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}

		return array(
			'lat' => (float) $lat,
			'lng' => (float) $lng,
		);
	}

	/**
	 * Clear cached coordinates.
	 *
	 * @param int $post_id Post ID.
	 */
	public function clear_coordinates( $post_id ) {
		delete_post_meta( $post_id, self::META_LAT );
		delete_post_meta( $post_id, self::META_LNG );
		delete_post_meta( $post_id, self::META_HASH );
	}

	/**
	 * Call Google Geocoding API (simple).
	 *
	 * @param string $address Address text.
	 * @return array{lat:float,lng:float}|null
	 */
	public function geocode_address( $address ) {
		$result = $this->geocode_address_detailed( $address );
		if ( empty( $result['ok'] ) ) {
			return null;
		}

		return array(
			'lat' => (float) $result['lat'],
			'lng' => (float) $result['lng'],
		);
	}

	/**
	 * Call Google Geocoding API and return detailed status for debugging.
	 *
	 * @param string $address Address text.
	 * @return array
	 */
	public function geocode_address_detailed( $address ) {
		$api_key = Admin_Settings::get( 'google_maps_api_key', '' );
		if ( '' === $api_key ) {
			return array(
				'ok'            => false,
				'status'        => 'NO_API_KEY',
				'error_message' => 'Google Maps API Key is empty',
			);
		}

		$queries = array(
			$address,
			$address . ', 台灣',
			$address . ', Taiwan',
		);

		$last = array(
			'ok'            => false,
			'status'        => 'UNKNOWN',
			'error_message' => '',
			'address_tried' => '',
		);

		foreach ( $queries as $query ) {
			$url = add_query_arg(
				array(
					'address'  => $query,
					'key'      => $api_key,
					'language' => 'zh-TW',
					'region'   => 'tw',
				),
				'https://maps.googleapis.com/maps/api/geocode/json'
			);

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 15,
				)
			);

			if ( is_wp_error( $response ) ) {
				$last = array(
					'ok'            => false,
					'status'        => 'WP_ERROR',
					'error_message' => $response->get_error_message(),
					'address_tried' => $query,
				);
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 200 !== $code || ! is_array( $body ) ) {
				$last = array(
					'ok'            => false,
					'status'        => 'HTTP_' . $code,
					'error_message' => 'Unexpected HTTP response',
					'address_tried' => $query,
				);
				continue;
			}

			$status  = isset( $body['status'] ) ? (string) $body['status'] : 'NO_STATUS';
			$message = isset( $body['error_message'] ) ? (string) $body['error_message'] : '';

			if ( 'OK' === $status && ! empty( $body['results'][0]['geometry']['location']['lat'] ) && ! empty( $body['results'][0]['geometry']['location']['lng'] ) ) {
				return array(
					'ok'            => true,
					'status'        => $status,
					'error_message' => '',
					'address_tried' => $query,
					'lat'           => (float) $body['results'][0]['geometry']['location']['lat'],
					'lng'           => (float) $body['results'][0]['geometry']['location']['lng'],
					'formatted'     => isset( $body['results'][0]['formatted_address'] ) ? (string) $body['results'][0]['formatted_address'] : '',
				);
			}

			$last = array(
				'ok'            => false,
				'status'        => $status,
				'error_message' => $message,
				'address_tried' => $query,
				'raw'           => $body,
			);

			// No point retrying variants if key/billing is denied.
			if ( in_array( $status, array( 'REQUEST_DENIED', 'OVER_QUERY_LIMIT' ), true ) ) {
				break;
			}
		}

		return $last;
	}
}
