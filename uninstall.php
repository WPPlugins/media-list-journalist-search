<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package MediaListJournalistSearch
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mljs_api_key' );
delete_transient( 'mljs_facets' );
delete_option( 'mljs_unlock_cap' );
