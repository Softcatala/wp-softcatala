<?php
/**
 * @package Sotcatalà
 */

/**
 * Simple REST client
 *
 * Stops calling an API for a while after repeated failures, so a slow or dead
 * API cannot hold every php-fpm worker waiting on it.
 */
class SC_RestClient {

	const DEFAULT_TIMEOUT = 2;

	const FAILURE_THRESHOLD = 5;

	const FAILURE_WINDOW = 10;

	const OPEN_SECONDS = 60;

	public function get( $url, $use_api_key = false, $timeout = self::DEFAULT_TIMEOUT ) {

		$api     = self::api_name( $url );
		$circuit = md5( $api );

		if ( self::is_open( $circuit ) ) {
			return array(
				'result' => '',
				'code'   => 0,
				'error'  => true,
			);
		}

		$args = array(
			'method' => 'GET',
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type' => 'application/json',
			),
		);

		if ( $use_api_key && defined( 'SC_API_KEY' ) ) {
			$args['headers']['X-SC-Api-Key'] = SC_API_KEY;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$args['headers']['accept-encoding'] = 'identity';
		}

		if (isset($_SERVER['HTTP_USER_AGENT'])){
			$args['user-agent'] = $_SERVER['HTTP_USER_AGENT'];
		}

		$response = wp_remote_get( $url, $args );

		$code = wp_remote_retrieve_response_code( $response );
		$result = wp_remote_retrieve_body( $response );
		$error = is_wp_error( $response );

		if ( $error || (int) $code >= 500 ) {
			self::record_failure( $circuit, $api );
		}

		return array(
			'result' => $result,
			'code' => $code,
			'error' => $error,
		);
	}

	/**
	 * One circuit per API: host plus first path segment (api.softcatala.org/conjugador).
	 *
	 * @param string $url Request URL.
	 */
	private static function api_name( $url ) {
		$parts   = wp_parse_url( $url );
		$host    = isset( $parts['host'] ) ? $parts['host'] : '';
		$path    = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		$segment = explode( '/', $path )[0];

		return $host . '/' . $segment;
	}

	private static function is_open( $circuit ) {
		return false !== get_transient( 'sc_api_open_' . $circuit );
	}

	private static function record_failure( $circuit, $api ) {
		$now      = time();
		$failures = get_transient( 'sc_api_fail_' . $circuit );

		if ( ! is_array( $failures ) || $now - $failures['start'] >= self::FAILURE_WINDOW ) {
			$failures = array(
				'start' => $now,
				'count' => 0,
			);
		}

		++$failures['count'];

		if ( $failures['count'] >= self::FAILURE_THRESHOLD ) {
			set_transient( 'sc_api_open_' . $circuit, 1, self::OPEN_SECONDS );
			delete_transient( 'sc_api_fail_' . $circuit );
			error_log( sprintf( 'SC_RestClient: %d failures in %ds, skipping %s for %ds', $failures['count'], self::FAILURE_WINDOW, $api, self::OPEN_SECONDS ) );
			return;
		}

		set_transient( 'sc_api_fail_' . $circuit, $failures, self::FAILURE_WINDOW );
	}
}
