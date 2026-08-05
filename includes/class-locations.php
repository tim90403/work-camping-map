<?php
/**
 * Location query helpers.
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Locations
 */
class Locations {

	/**
	 * Singleton.
	 *
	 * @var Locations|null
	 */
	private static $instance = null;

	/**
	 * Request-level caches.
	 *
	 * @var array
	 */
	private static $address_cache = array();

	/**
	 * @var array
	 */
	private static $placement_cache = array();

	/**
	 * @var array
	 */
	private static $query_cache = array();

	/**
	 * @return Locations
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
		// Intentionally empty — helpers are static.
	}

	/**
	 * Read address from SCF / post meta.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $field Optional field name override.
	 * @return string
	 */
	public static function get_address( $post_id, $field = null ) {
		$post_id = (int) $post_id;
		if ( null === $field ) {
			$field = Admin_Settings::get( 'address_field', '地址' );
		}

		$cache_key = $post_id . '|' . $field;
		if ( isset( self::$address_cache[ $cache_key ] ) ) {
			return self::$address_cache[ $cache_key ];
		}

		$value = '';

		if ( function_exists( 'get_field' ) ) {
			$raw = get_field( $field, $post_id, false );
			if ( is_string( $raw ) || is_numeric( $raw ) ) {
				$value = (string) $raw;
			} elseif ( is_array( $raw ) && isset( $raw['address'] ) ) {
				$value = (string) $raw['address'];
			}
		}

		if ( '' === $value ) {
			$value = (string) get_post_meta( $post_id, $field, true );
		}

		$value = trim( wp_strip_all_tags( $value ) );
		self::$address_cache[ $cache_key ] = $value;

		return $value;
	}

	/**
	 * Resolve map placement for a listing (one post = one marker).
	 *
	 * @param int  $post_id Listing post ID.
	 * @param bool $geocode_if_missing Attempt server geocode when cache missing.
	 * @return array|null
	 */
	public static function get_placement( $post_id, $geocode_if_missing = false ) {
		$post_id   = (int) $post_id;
		$cache_key = $post_id . '|' . ( $geocode_if_missing ? '1' : '0' );
		if ( isset( self::$placement_cache[ $cache_key ] ) ) {
			return self::$placement_cache[ $cache_key ];
		}

		$address = self::get_address( $post_id );

		if ( '' === $address ) {
			self::$placement_cache[ $cache_key ] = null;
			return null;
		}

		$coords = Geocoder::instance()->get_cached_coordinates( $post_id );
		if ( ! $coords && $geocode_if_missing ) {
			$coords = Geocoder::instance()->ensure_coordinates( $post_id );
		}

		$placement = array(
			'key'        => 'post:' . $post_id,
			'geocode_id' => $post_id,
			'address'    => $address,
			'lat'        => $coords ? $coords['lat'] : null,
			'lng'        => $coords ? $coords['lng'] : null,
		);

		self::$placement_cache[ $cache_key ] = $placement;
		return $placement;
	}

	/**
	 * Request-level pool of placeable listing posts (shared by map + loop).
	 *
	 * @var \WP_Post[]|null
	 */
	private static $placeable_posts = null;

	/**
	 * Listing post types from settings (only types that still exist).
	 *
	 * @return string[]
	 */
	public static function get_listing_post_types() {
		$settings   = Admin_Settings::get_settings();
		$post_types = ! empty( $settings['post_types'] ) ? (array) $settings['post_types'] : array( 'post' );
		$post_types = array_values(
			array_filter(
				$post_types,
				static function ( $pt ) {
					return post_type_exists( $pt );
				}
			)
		);

		return $post_types ? $post_types : array( 'post' );
	}

	/**
	 * Load placeable listings once per request (no expensive meta_query).
	 *
	 * @param int $limit Max posts to keep after placement filter.
	 * @return \WP_Post[]
	 */
	public static function get_placeable_posts( $limit = 50 ) {
		$limit = max( 1, min( 200, (int) $limit ) );

		if ( null === self::$placeable_posts ) {
			$t_query = microtime( true );

			$raw = new \WP_Query(
				array(
					'post_type'              => self::get_listing_post_types(),
					'post_status'            => 'publish',
					'posts_per_page'         => 100,
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
					'orderby'                => 'date',
					'order'                  => 'DESC',
				)
			);

			$placeable = array();
			foreach ( $raw->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}
				if ( self::get_placement( $post->ID, false ) ) {
					$placeable[] = $post;
				}
			}
			self::$placeable_posts = $placeable;

			if ( class_exists( __NAMESPACE__ . '\\Perf' ) ) {
				Perf::mark(
					'locations.placeable_pool',
					$t_query,
					array(
						'raw'       => count( $raw->posts ),
						'placeable' => count( $placeable ),
					)
				);
			}
		}

		return array_slice( self::$placeable_posts, 0, $limit );
	}

	/**
	 * Build WP_Query for map/list items (placeable posts only).
	 *
	 * @param array $args Optional overrides (posts_per_page).
	 * @return \WP_Query
	 */
	public static function query_locations( $args = array() ) {
		$per_page  = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 50;
		$per_page  = max( 1, min( 200, $per_page ) );
		$cache_key = 'placeable:' . $per_page;

		if ( isset( self::$query_cache[ $cache_key ] ) ) {
			self::$query_cache[ $cache_key ]->rewind_posts();
			return self::$query_cache[ $cache_key ];
		}

		$posts = self::get_placeable_posts( $per_page );
		$ids   = array();
		foreach ( $posts as $post ) {
			$ids[] = (int) $post->ID;
		}

		if ( empty( $ids ) ) {
			$query = new \WP_Query(
				array(
					'post__in'       => array( 0 ),
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
		} else {
			$query = new \WP_Query(
				array(
					'post_type'              => self::get_listing_post_types(),
					'post__in'               => $ids,
					'orderby'                => 'post__in',
					'posts_per_page'         => count( $ids ),
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			);
			if ( count( $query->posts ) === count( $posts ) ) {
				$query->posts      = $posts;
				$query->post_count = count( $posts );
			}
		}

		self::$query_cache[ $cache_key ] = $query;
		return $query;
	}

	/**
	 * Build marker payload for a post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $geocode_if_missing Attempt server-side geocode when cache missing.
	 * @return array|null
	 */
	public static function get_marker_data( $post_id, $geocode_if_missing = true ) {
		$placement = self::get_placement( $post_id, $geocode_if_missing );
		if ( ! $placement ) {
			return null;
		}

		return array(
			'id'          => (int) $post_id,
			'title'       => get_the_title( $post_id ),
			'permalink'   => get_permalink( $post_id ),
			'address'     => $placement['address'],
			'lat'         => $placement['lat'],
			'lng'         => $placement['lng'],
			'thumbnail'   => get_the_post_thumbnail_url( $post_id, 'medium' ) ?: '',
			'cluster_key' => $placement['key'],
			'geocode_id'  => $placement['geocode_id'],
		);
	}

	/**
	 * Collect item payload for popup / list (lightweight — no Loop HTML).
	 *
	 * @param int $post_id Post ID.
	 * @param int $template_id Unused (kept for backward compatibility).
	 * @return array
	 */
	public static function get_item_payload( $post_id, $template_id = 0 ) {
		unset( $template_id );

		return array(
			'id'        => (int) $post_id,
			'title'     => get_the_title( $post_id ),
			'permalink' => get_permalink( $post_id ),
			'thumbnail' => get_the_post_thumbnail_url( $post_id, 'medium' ) ?: '',
		);
	}

	/**
	 * Group listings into per-post clusters for map markers.
	 *
	 * @param \WP_Query $query Query.
	 * @param array     $args {
	 *     @type bool $geocode_if_missing Geocode missing coords.
	 * }
	 * @return array
	 */
	public static function clusters_from_query( \WP_Query $query, $args = array() ) {
		$geocode  = ! empty( $args['geocode_if_missing'] );
		$clusters = array();

		if ( empty( $query->posts ) ) {
			return array();
		}

		foreach ( $query->posts as $post ) {
			$placement = self::get_placement( $post->ID, $geocode );
			if ( ! $placement ) {
				continue;
			}

			$key = $placement['key'];
			if ( ! isset( $clusters[ $key ] ) ) {
				$clusters[ $key ] = array(
					'key'        => $key,
					'geocode_id' => $placement['geocode_id'],
					'address'    => $placement['address'],
					'label'      => get_the_title( $post->ID ),
					'lat'        => $placement['lat'],
					'lng'        => $placement['lng'],
					'count'      => 0,
					'items'      => array(),
				);
			}

			$clusters[ $key ]['items'][] = self::get_item_payload( $post->ID );
			$clusters[ $key ]['count']   = count( $clusters[ $key ]['items'] );

			if ( null === $clusters[ $key ]['lat'] && null !== $placement['lat'] ) {
				$clusters[ $key ]['lat'] = $placement['lat'];
				$clusters[ $key ]['lng'] = $placement['lng'];
			}
		}

		return array_values( $clusters );
	}

	/**
	 * Collect markers for a query (legacy per-post).
	 *
	 * @param \WP_Query $query Query.
	 * @return array
	 */
	public static function markers_from_query( \WP_Query $query ) {
		$markers = array();

		if ( ! $query->have_posts() ) {
			return $markers;
		}

		foreach ( $query->posts as $post ) {
			$marker = self::get_marker_data( $post->ID );
			if ( $marker ) {
				$markers[] = $marker;
			}
		}

		return $markers;
	}

	/**
	 * Get published Elementor Loop Item templates.
	 *
	 * @return array<int,string> template_id => title
	 */
	public static function get_loop_templates() {
		$cached = get_transient( 'wcm_loop_templates' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$templates = array();

		if ( ! post_type_exists( 'elementor_library' ) ) {
			return $templates;
		}

		$query = new \WP_Query(
			array(
				'post_type'              => 'elementor_library',
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'meta_query'             => array(
					array(
						'key'   => '_elementor_template_type',
						'value' => 'loop-item',
					),
				),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $post ) {
			$templates[ $post->ID ] = $post->post_title;
		}

		set_transient( 'wcm_loop_templates', $templates, HOUR_IN_SECONDS );

		return $templates;
	}
}
