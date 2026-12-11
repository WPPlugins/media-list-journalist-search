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
		return self::request( 'GET', $path, $query, $key );
	}

	/**
	 * POST an API path (email unlock). Returns the decoded "data" (and "meta") or a WP_Error.
	 *
	 * @param string $path Path such as "/contacts/12/unlock".
	 * @return array|WP_Error
	 */
	public static function post( $path ) {
		return self::request( 'POST', $path, array(), null );
	}

	/**
	 * The /me response for this page load (plan, exports left, unlock availability), or null.
	 *
	 * @return array|null
	 */
	public static function me() {
		static $me = false;
		if ( false === $me ) {
			$r  = self::get( '/me' );
			$me = is_wp_error( $r ) || ! is_array( $r['data'] ) ? null : $r['data'];
		}
		return $me;
	}

	/**
	 * Send a request to the Media List API.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path.
	 * @param array  $query  Query arguments.
	 * @param string $key    Optional key (defaults to the saved one).
	 * @return array|WP_Error
	 */
	private static function request( $method, $path, $query, $key ) {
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

		$response = wp_remote_request(
			$url,
			array(
				'method'      => $method,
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
				403 => __( 'API access needs an active paid Media List plan. Create a key under API keys in your Media List dashboard.', 'media-list-journalist-search' ),
				402 => __( 'No exports left on your Media List plan right now.', 'media-list-journalist-search' ),
				404 => __( 'Not found in your Media List account.', 'media-list-journalist-search' ),
				429 => __( 'Media List rate limit reached. Try again in a minute.', 'media-list-journalist-search' ),
			);
			$message = isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Media List request failed. Please try again shortly.', 'media-list-journalist-search' );
			// Validation and unlock errors say what to do; show Media List's message instead of the generic one.
			$api_code = is_array( $body ) && isset( $body['error']['code'] ) ? (string) $body['error']['code'] : '';
			$api_msg  = is_array( $body ) && isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ? $body['error']['message'] : '';
			if ( 'filter_required' === $api_code ) {
				$message = __( 'Add a keyword, title, outlet, city, US state or topic to narrow the search.', 'media-list-journalist-search' );
			} elseif ( '' !== $api_msg && ( in_array( $code, array( 400, 402, 422 ), true ) || 0 === strpos( $api_code, 'unlock_' ) || 'contact_not_found' === $api_code ) ) {
				$message = $api_msg;
			}
			return new WP_Error( 'mljs_api_' . $code, $message, array( 'code' => $api_code, 'api_message' => $api_msg ) );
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
