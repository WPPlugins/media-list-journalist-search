<?php
/**
 * Thin, read-only client for the Media List API v1.
 *
 * @package MediaListJournalistSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media List API client.
 */
class MLJS_API {

	const BASE    = 'https://medialist.com/api/v1';
	const OPTION  = 'mljs_api_key';
	const TIMEOUT = 15;

	/**
	 * Saved API key, or an empty string.
	 *
	 * @return string
	 */
	public static function key() {
		return (string) get_option( self::OPTION, '' );
	}

	/**
	 * Whether a key looks like a Media List API key.
	 *
	 * @param string $key Key to check.
	 * @return bool
	 */
	public static function looks_valid( $key ) {
		return (bool) preg_match( '/^ml_live_[A-Za-z0-9]{8}_[A-Za-z0-9]{40}$/', (string) $key );
	}

	/**
	 * GET an API path. Returns the decoded "data" (and "meta") or a WP_Error.
	 *
	 * @param string $path  Path such as "/contacts".
	 * @param array  $query Query arguments.
	 * @param string $key   Optional key (defaults to the saved one).
	 * @return array|WP_Error
	 */
	public static function get( $path, $query = array(), $key = null ) {
		$key = null === $key ? self::key() : $key;
		if ( '' === $key ) {
			return new WP_Error( 'mljs_no_key', __( 'Add your Media List API key under Media List > Settings.', 'media-list-journalist-search' ) );
		}

		$query = array_filter(
			$query,
			static function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		$url   = self::BASE . $path . ( $query ? '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : '' );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
					'User-Agent'    => 'MediaList-WordPress/' . MLJS_VERSION . '; ' . home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'mljs_http', __( 'Could not reach Media List. Please try again shortly.', 'media-list-journalist-search' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$messages = array(
				401 => __( 'Media List did not accept this API key. Check it under Media List > Settings.', 'media-list-journalist-search' ),
				403 => __( 'API access is not enabled for this Media List account. API keys come with paid plans; request one at medialist.com/developers.', 'media-list-journalist-search' ),
				404 => __( 'Not found in your Media List account.', 'media-list-journalist-search' ),
				429 => __( 'Media List rate limit reached. Try again in a minute.', 'media-list-journalist-search' ),
			);
			$message  = isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Media List request failed. Please try again shortly.', 'media-list-journalist-search' );
			return new WP_Error( 'mljs_api_' . $code, $message );
		}

		if ( ! is_array( $body ) || ! array_key_exists( 'data', $body ) ) {
			return new WP_Error( 'mljs_bad_response', __( 'Media List sent an unexpected response.', 'media-list-journalist-search' ) );
		}

		return array(
			'data' => $body['data'],
			'meta' => isset( $body['meta'] ) && is_array( $body['meta'] ) ? $body['meta'] : array(),
		);
	}

	/**
	 * Filter values (cached for 12 hours).
	 *
	 * @return array
	 */
	public static function facets() {
		$cached = get_transient( 'mljs_facets' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = self::get( '/facets' );
		if ( is_wp_error( $result ) || ! is_array( $result['data'] ) ) {
			return array();
		}
		set_transient( 'mljs_facets', $result['data'], 12 * HOUR_IN_SECONDS );
		return $result['data'];
	}
}
