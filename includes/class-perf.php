<?php
/**
 * Lightweight performance timing (debug mode only).
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Perf
 */
class Perf {

	/**
	 * Timing rows.
	 *
	 * @var array<int,array>
	 */
	private static $marks = array();

	/**
	 * Request start (microtime).
	 *
	 * @var float|null
	 */
	private static $boot = null;

	/**
	 * Whether timing is active.
	 *
	 * @return bool
	 */
	public static function enabled() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['wcm_debug'] );
	}

	/**
	 * Ensure boot timestamp.
	 */
	private static function boot() {
		if ( null === self::$boot ) {
			self::$boot = isset( $_SERVER['REQUEST_TIME_FLOAT'] )
				? (float) $_SERVER['REQUEST_TIME_FLOAT']
				: microtime( true );
		}
	}

	/**
	 * Record a named duration.
	 *
	 * @param string $label Label.
	 * @param float  $started Microtime when section started.
	 * @param array  $meta Extra meta.
	 */
	public static function mark( $label, $started, $meta = array() ) {
		if ( ! self::enabled() ) {
			return;
		}

		self::boot();
		$ended = microtime( true );

		self::$marks[] = array(
			'label'   => (string) $label,
			'ms'      => round( ( $ended - (float) $started ) * 1000, 2 ),
			'at_ms'   => round( ( $ended - self::$boot ) * 1000, 2 ),
			'meta'    => $meta,
		);
	}

	/**
	 * Time a callable and return its result.
	 *
	 * @param string   $label Label.
	 * @param callable $fn Callable.
	 * @param array    $meta Extra meta.
	 * @return mixed
	 */
	public static function time( $label, $fn, $meta = array() ) {
		if ( ! self::enabled() ) {
			return $fn();
		}

		$started = microtime( true );
		$result  = $fn();
		self::mark( $label, $started, $meta );
		return $result;
	}

	/**
	 * All marks.
	 *
	 * @return array
	 */
	public static function all() {
		return self::$marks;
	}

	/**
	 * Summary totals.
	 *
	 * @return array
	 */
	public static function summary() {
		self::boot();
		$total = 0.0;
		foreach ( self::$marks as $row ) {
			$total += (float) $row['ms'];
		}

		return array(
			'marks'           => self::$marks,
			'marked_total_ms' => round( $total, 2 ),
			'request_ms'      => round( ( microtime( true ) - self::$boot ) * 1000, 2 ),
			'memory_peak_mb'  => round( memory_get_peak_usage( true ) / 1048576, 2 ),
		);
	}
}
