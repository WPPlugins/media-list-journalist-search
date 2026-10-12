<?php
/**
 * Plugin Name:       Media List Journalist Search
 * Plugin URI:        https://medialist.com/developers
 * Description:       Search journalists, editors, producers, podcast hosts and creators from your Media List account, and browse your saved lists, right inside WordPress.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Media List
 * Author URI:        https://medialist.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       media-list-journalist-search
 *
 * @package MediaListJournalistSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MLJS_VERSION', '1.0.0' );
define( 'MLJS_FILE', __FILE__ );
define( 'MLJS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MLJS_URL', plugin_dir_url( __FILE__ ) );

require_once MLJS_DIR . 'includes/class-mljs-api.php';
require_once MLJS_DIR . 'includes/class-mljs-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		MLJS_Admin::instance();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=mljs-settings' ) ) . '">' . esc_html__( 'Settings', 'media-list-journalist-search' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}
);
