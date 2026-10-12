<?php
/**
 * Admin screens: Search, Saved lists, Account and Settings.
 *
 * @package MediaListJournalistSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class MLJS_Admin {

	const CAP_USE      = 'edit_posts';
	const CAP_SETTINGS = 'manage_options';
	const NONCE        = 'mljs_search';

	/**
	 * Singleton instance.
	 *
	 * @var MLJS_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return MLJS_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Menu pages.
	 */
	public function menu() {
		add_menu_page(
			__( 'Media List', 'media-list-journalist-search' ),
			__( 'Media List', 'media-list-journalist-search' ),
			self::CAP_USE,
			'mljs-search',
			array( $this, 'page_search' ),
			'dashicons-id',
			58
		);
		add_submenu_page( 'mljs-search', __( 'Search contacts', 'media-list-journalist-search' ), __( 'Search contacts', 'media-list-journalist-search' ), self::CAP_USE, 'mljs-search', array( $this, 'page_search' ) );
		add_submenu_page( 'mljs-search', __( 'Saved lists', 'media-list-journalist-search' ), __( 'Saved lists', 'media-list-journalist-search' ), self::CAP_USE, 'mljs-lists', array( $this, 'page_lists' ) );
		add_submenu_page( 'mljs-search', __( 'Account', 'media-list-journalist-search' ), __( 'Account', 'media-list-journalist-search' ), self::CAP_USE, 'mljs-account', array( $this, 'page_account' ) );
		add_submenu_page( 'mljs-search', __( 'Settings', 'media-list-journalist-search' ), __( 'Settings', 'media-list-journalist-search' ), self::CAP_SETTINGS, 'mljs-settings', array( $this, 'page_settings' ) );
	}

	/**
	 * Stylesheet on our pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'mljs-' ) ) {
			return;
		}
		wp_enqueue_style( 'mljs-admin', MLJS_URL . 'assets/admin.css', array(), MLJS_VERSION );
	}

	// ----------------------------------------------------------------------------------------------- settings

	/**
	 * Settings API registration.
	 */
	public function register_settings() {
		register_setting(
			'mljs_settings',
			MLJS_API::OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_key' ),
				'show_in_rest'      => false,
				'default'           => '',
			)
		);
	}

	/**
	 * Keep the saved key when the field is left blank; validate the format otherwise.
	 *
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function sanitize_key( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $value ) {
			return MLJS_API::key();
		}
		if ( 'remove' === strtolower( $value ) ) {
			delete_transient( 'mljs_facets' );
			return '';
		}
		if ( ! MLJS_API::looks_valid( $value ) ) {
			add_settings_error( MLJS_API::OPTION, 'mljs_bad_key', __( 'That does not look like a Media List API key. Keys start with ml_live_.', 'media-list-journalist-search' ) );
			return MLJS_API::key();
		}
		$check = MLJS_API::get( '/me', array(), $value );
		if ( is_wp_error( $check ) ) {
			add_settings_error( MLJS_API::OPTION, 'mljs_key_rejected', $check->get_error_message() );
			return MLJS_API::key();
		}
		delete_transient( 'mljs_facets' );
		add_settings_error( MLJS_API::OPTION, 'mljs_key_ok', __( 'API key saved and verified.', 'media-list-journalist-search' ), 'success' );
		return $value;
	}

	/**
	 * Settings page.
	 */
	public function page_settings() {
		if ( ! current_user_can( self::CAP_SETTINGS ) ) {
			return;
		}
		$key = MLJS_API::key();
		?>
		<div class="wrap mljs">
			<h1><?php esc_html_e( 'Media List settings', 'media-list-journalist-search' ); ?></h1>
			<?php settings_errors( MLJS_API::OPTION ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'mljs_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mljs_api_key"><?php esc_html_e( 'API key', 'media-list-journalist-search' ); ?></label></th>
						<td>
							<input type="password" id="mljs_api_key" name="<?php echo esc_attr( MLJS_API::OPTION ); ?>" value="" class="regular-text" autocomplete="off" placeholder="<?php echo $key ? esc_attr( substr( $key, 0, 16 ) . '…' ) : 'ml_live_…'; ?>">
							<p class="description">
								<?php
								if ( $key ) {
									esc_html_e( 'A key is saved. Leave this blank to keep it, paste a new key to replace it, or type "remove" to delete it.', 'media-list-journalist-search' );
								} else {
									printf(
										/* translators: %s: link to the Media List developers page. */
										esc_html__( 'API keys come with paid Media List plans. Request one at %s.', 'media-list-journalist-search' ),
										'<a href="https://medialist.com/developers" target="_blank" rel="noopener">medialist.com/developers</a>'
									);
								}
								?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save key', 'media-list-journalist-search' ) ); ?>
			</form>
		</div>
		<?php
	}

	// ----------------------------------------------------------------------------------------------- shared

	/**
	 * Notice shown when no key is saved.
	 *
	 * @return bool True when a key is missing.
	 */
	private function missing_key_notice() {
		if ( '' !== MLJS_API::key() ) {
			return false;
		}
		echo '<div class="notice notice-info"><p>';
		if ( current_user_can( self::CAP_SETTINGS ) ) {
			printf(
				/* translators: %s: settings page link. */
				esc_html__( 'Connect your Media List account first: add your API key under %s.', 'media-list-journalist-search' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=mljs-settings' ) ) . '">' . esc_html__( 'Media List > Settings', 'media-list-journalist-search' ) . '</a>'
			);
		} else {
			esc_html_e( 'Ask a site administrator to connect a Media List API key.', 'media-list-journalist-search' );
		}
		echo '</p></div>';
		return true;
	}

	/**
	 * Error notice.
	 *
	 * @param WP_Error $error Error.
	 */
	private function error_notice( $error ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $error->get_error_message() ) . '</p></div>';
	}

	/**
	 * Contacts table.
	 *
	 * @param array $rows Contact rows.
	 */
	private function contacts_table( $rows ) {
		?>
		<table class="widefat striped mljs-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'media-list-journalist-search' ); ?></th>
					<th><?php esc_html_e( 'Title', 'media-list-journalist-search' ); ?></th>
					<th><?php esc_html_e( 'Outlet', 'media-list-journalist-search' ); ?></th>
					<th><?php esc_html_e( 'Location', 'media-list-journalist-search' ); ?></th>
					<th><?php esc_html_e( 'Topics', 'media-list-journalist-search' ); ?></th>
					<th><?php esc_html_e( 'Email', 'media-list-journalist-search' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $rows as $c ) : ?>
				<?php
				$c      = is_array( $c ) ? $c : array();
				$topics = isset( $c['topics'] ) && is_array( $c['topics'] ) ? implode( ', ', array_map( 'strval', $c['topics'] ) ) : '';
				$email  = ! empty( $c['email'] ) ? (string) $c['email'] : ( isset( $c['email_preview'] ) ? (string) $c['email_preview'] : '' );
				?>
				<tr>
					<td><strong><?php echo esc_html( isset( $c['name'] ) ? (string) $c['name'] : '' ); ?></strong></td>
					<td><?php echo esc_html( isset( $c['title'] ) ? (string) $c['title'] : '' ); ?></td>
					<td><?php echo esc_html( isset( $c['outlet'] ) ? (string) $c['outlet'] : '' ); ?></td>
					<td><?php echo esc_html( isset( $c['location'] ) ? (string) $c['location'] : '' ); ?></td>
					<td><?php echo esc_html( $topics ); ?></td>
					<td>
						<?php
						if ( ! empty( $c['email'] ) ) {
							echo '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
						} elseif ( '' !== $email ) {
							echo '<span class="mljs-locked">' . esc_html( $email ) . '</span>';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Emails show only when they are already unlocked in your Media List account. Unlock more in the Media List app.', 'media-list-journalist-search' ); ?></p>
		<?php
	}

	/**
	 * Select box from facet values.
	 *
	 * @param string $name     Field name.
	 * @param array  $options  Facet options (value, label, n).
	 * @param string $selected Selected value.
	 * @param string $any      Label for the empty option.
	 */
	private function select( $name, $options, $selected, $any ) {
		echo '<select name="' . esc_attr( $name ) . '" id="mljs-' . esc_attr( $name ) . '">';
		echo '<option value="">' . esc_html( $any ) . '</option>';
		foreach ( (array) $options as $o ) {
			if ( ! is_array( $o ) || ! isset( $o['value'], $o['label'] ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( (string) $o['value'] ) . '"' . selected( $selected, (string) $o['value'], false ) . '>' . esc_html( (string) $o['label'] ) . '</option>';
		}
		echo '</select>';
	}

	// ----------------------------------------------------------------------------------------------- search

	/**
	 * Search page.
	 */
	public function page_search() {
		if ( ! current_user_can( self::CAP_USE ) ) {
			return;
		}
		echo '<div class="wrap mljs"><h1>' . esc_html__( 'Search journalists and creators', 'media-list-journalist-search' ) . '</h1>';
		if ( $this->missing_key_notice() ) {
			echo '</div>';
			return;
		}

		$submitted = isset( $_GET['mljs_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mljs_nonce'] ) ), self::NONCE );
		$args      = array(
			'q'     => '',
			'title' => '',
			'outlet' => '',
			'location' => '',
			'state' => '',
			'media' => '',
			'topic' => '',
		);
		$page      = 1;
		if ( $submitted ) {
			foreach ( array_keys( $args ) as $k ) {
				$args[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
			}
			$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		}
		$facets = MLJS_API::facets();
		?>
		<form method="get" class="mljs-search">
			<input type="hidden" name="page" value="mljs-search">
			<?php wp_nonce_field( self::NONCE, 'mljs_nonce', false ); ?>
			<p>
				<label for="mljs-q" class="screen-reader-text"><?php esc_html_e( 'Keywords', 'media-list-journalist-search' ); ?></label>
				<input type="search" id="mljs-q" name="q" value="<?php echo esc_attr( $args['q'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Keywords, e.g. health tech', 'media-list-journalist-search' ); ?>">
				<input type="text" name="title" value="<?php echo esc_attr( $args['title'] ); ?>" placeholder="<?php esc_attr_e( 'Title, e.g. editor', 'media-list-journalist-search' ); ?>">
				<input type="text" name="outlet" value="<?php echo esc_attr( $args['outlet'] ); ?>" placeholder="<?php esc_attr_e( 'Outlet', 'media-list-journalist-search' ); ?>">
				<input type="text" name="location" value="<?php echo esc_attr( $args['location'] ); ?>" placeholder="<?php esc_attr_e( 'City', 'media-list-journalist-search' ); ?>">
			</p>
			<p>
				<?php
				$this->select( 'state', isset( $facets['state'] ) ? $facets['state'] : array(), $args['state'], __( 'Any US state', 'media-list-journalist-search' ) );
				$this->select( 'media', isset( $facets['media'] ) ? $facets['media'] : array(), $args['media'], __( 'Any media type', 'media-list-journalist-search' ) );
				$this->select( 'topic', isset( $facets['topic'] ) ? $facets['topic'] : array(), $args['topic'], __( 'Any topic', 'media-list-journalist-search' ) );
				submit_button( __( 'Search', 'media-list-journalist-search' ), 'primary', '', false );
				?>
			</p>
		</form>
		<?php
		if ( ! $submitted ) {
			echo '</div>';
			return;
		}
		$result = MLJS_API::get( '/contacts', array_merge( $args, array( 'page' => $page, 'per_page' => 25 ) ) );
		if ( is_wp_error( $result ) ) {
			$this->error_notice( $result );
			echo '</div>';
			return;
		}
		$rows  = is_array( $result['data'] ) ? $result['data'] : array();
		$total = isset( $result['meta']['total'] ) ? (int) $result['meta']['total'] : count( $rows );
		echo '<p class="mljs-count">' . esc_html(
			sprintf(
				/* translators: %s: number of matching contacts. */
				_n( '%s matching contact', '%s matching contacts', $total, 'media-list-journalist-search' ),
				number_format_i18n( $total )
			)
		) . '</p>';
		if ( $rows ) {
			$this->contacts_table( $rows );
			$this->pager( $page, ! empty( $result['meta']['has_more'] ), $args );
		} else {
			echo '<p>' . esc_html__( 'No contacts match. Try fewer filters.', 'media-list-journalist-search' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Previous / next links for the search page.
	 *
	 * @param int   $page     Current page.
	 * @param bool  $has_more Whether there is another page.
	 * @param array $args     Current search arguments.
	 */
	private function pager( $page, $has_more, $args ) {
		$base = array_merge(
			array_filter( $args ),
			array(
				'page'       => 'mljs-search',
				'mljs_nonce' => wp_create_nonce( self::NONCE ),
			)
		);
		echo '<p class="mljs-pager">';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( array_merge( $base, array( 'paged' => $page - 1 ) ), admin_url( 'admin.php' ) ) ) . '">&larr; ' . esc_html__( 'Previous', 'media-list-journalist-search' ) . '</a> ';
		}
		if ( $has_more ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( array_merge( $base, array( 'paged' => $page + 1 ) ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Next', 'media-list-journalist-search' ) . ' &rarr;</a>';
		}
		echo '</p>';
	}

	// ----------------------------------------------------------------------------------------------- lists

	/**
	 * Saved lists page (and one list's contacts).
	 */
	public function page_lists() {
		if ( ! current_user_can( self::CAP_USE ) ) {
			return;
		}
		echo '<div class="wrap mljs"><h1>' . esc_html__( 'Saved lists', 'media-list-journalist-search' ) . '</h1>';
		if ( $this->missing_key_notice() ) {
			echo '</div>';
			return;
		}
		$list_id = isset( $_GET['list'] ) ? absint( $_GET['list'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view of the user's own data.

		if ( $list_id ) {
			$list     = MLJS_API::get( '/lists/' . $list_id );
			$contacts = MLJS_API::get( '/lists/' . $list_id . '/contacts', array( 'per_page' => 50 ) );
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=mljs-lists' ) ) . '">&larr; ' . esc_html__( 'All lists', 'media-list-journalist-search' ) . '</a></p>';
			if ( is_wp_error( $list ) ) {
				$this->error_notice( $list );
			} elseif ( is_wp_error( $contacts ) ) {
				$this->error_notice( $contacts );
			} else {
				echo '<h2>' . esc_html( isset( $list['data']['name'] ) ? (string) $list['data']['name'] : '' ) . '</h2>';
				$this->contacts_table( is_array( $contacts['data'] ) ? $contacts['data'] : array() );
			}
			echo '</div>';
			return;
		}

		$lists = MLJS_API::get( '/lists' );
		if ( is_wp_error( $lists ) ) {
			$this->error_notice( $lists );
			echo '</div>';
			return;
		}
		$rows = is_array( $lists['data'] ) ? $lists['data'] : array();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'You have no saved lists yet. Build lists in the Media List app.', 'media-list-journalist-search' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped mljs-table"><thead><tr><th>' . esc_html__( 'List', 'media-list-journalist-search' ) . '</th><th>' . esc_html__( 'Contacts', 'media-list-journalist-search' ) . '</th><th>' . esc_html__( 'Updated', 'media-list-journalist-search' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $l ) {
			if ( ! is_array( $l ) || empty( $l['id'] ) ) {
				continue;
			}
			$url     = admin_url( 'admin.php?page=mljs-lists&list=' . absint( $l['id'] ) );
			$updated = ! empty( $l['updated_at'] ) ? mysql2date( get_option( 'date_format' ), (string) $l['updated_at'] ) : '';
			echo '<tr><td><a href="' . esc_url( $url ) . '"><strong>' . esc_html( isset( $l['name'] ) ? (string) $l['name'] : '' ) . '</strong></a></td><td>' . esc_html( number_format_i18n( isset( $l['size'] ) ? (int) $l['size'] : 0 ) ) . '</td><td>' . esc_html( $updated ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	// ----------------------------------------------------------------------------------------------- account

	/**
	 * Account page.
	 */
	public function page_account() {
		if ( ! current_user_can( self::CAP_USE ) ) {
			return;
		}
		echo '<div class="wrap mljs"><h1>' . esc_html__( 'Media List account', 'media-list-journalist-search' ) . '</h1>';
		if ( $this->missing_key_notice() ) {
			echo '</div>';
			return;
		}
		$me = MLJS_API::get( '/me' );
		if ( is_wp_error( $me ) ) {
			$this->error_notice( $me );
			echo '</div>';
			return;
		}
		$d    = is_array( $me['data'] ) ? $me['data'] : array();
		$plan = isset( $d['plan']['name'] ) ? (string) $d['plan']['name'] : '';
		$exp  = isset( $d['exports'] ) && is_array( $d['exports'] ) ? $d['exports'] : array();
		$api  = isset( $d['api'] ) && is_array( $d['api'] ) ? $d['api'] : array();
		$rows = array(
			__( 'Plan', 'media-list-journalist-search' )                  => $plan,
			__( 'Exports left today', 'media-list-journalist-search' )    => isset( $exp['remaining'] ) ? number_format_i18n( (int) $exp['remaining'] ) : '',
			__( 'API reads per minute', 'media-list-journalist-search' )  => isset( $api['reads_per_minute'] ) ? number_format_i18n( (int) $api['reads_per_minute'] ) : '',
			__( 'Contact rows used today', 'media-list-journalist-search' ) => ( isset( $api['rows_used_today'], $api['rows_per_day'] ) ) ? number_format_i18n( (int) $api['rows_used_today'] ) . ' / ' . number_format_i18n( (int) $api['rows_per_day'] ) : '',
		);
		echo '<table class="widefat striped mljs-table mljs-account"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><a class="button" href="https://medialist.com/dashboard" target="_blank" rel="noopener">' . esc_html__( 'Open Media List', 'media-list-journalist-search' ) . '</a></p></div>';
	}
}
