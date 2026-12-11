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
	const UNLOCK_CAP   = 'mljs_unlock_cap';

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
		add_action( 'wp_ajax_mljs_unlock', array( $this, 'ajax_unlock' ) );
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
			self::menu_icon(),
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
		wp_enqueue_script( 'mljs-admin', MLJS_URL . 'assets/admin.js', array(), MLJS_VERSION, true );
		wp_localize_script(
			'mljs-admin',
			'mljsUnlock',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mljs_unlock' ),
				/* translators: %d: number of exports left on the Media List plan. */
				'confirm' => __( 'Unlock this email? It uses 1 of your %d exports left on your Media List plan. Contacts you already unlocked are free.', 'media-list-journalist-search' ),
				'busy'    => __( 'Unlocking…', 'media-list-journalist-search' ),
				'failed'  => __( 'Could not unlock this email. Please try again.', 'media-list-journalist-search' ),
				'none'    => __( 'No exports left on your Media List plan right now.', 'media-list-journalist-search' ),
				'billing' => __( 'Open billing', 'media-list-journalist-search' ),
			)
		);
	}

	/**
	 * Menu icon: the Media List signal mark in the admin menu gray, with the green dot.
	 *
	 * @return string Data URI.
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="8 13 48 36"><path d="M27 42A8 8 0 0 1 35 34H49M19.75 42A15.25 15.25 0 0 1 35 26.75H46M12.5 42A22.5 22.5 0 0 1 35 19.5H51.5" fill="none" stroke="#a7aaad" stroke-width="4.6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="35" cy="42" r="4.6" fill="#34D399"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, the format add_menu_page() expects.
	}

	/**
	 * Page start: Media List brand bar, then the page title.
	 *
	 * @param string $title Page title.
	 */
	private function open( $title ) {
		echo '<div class="wrap mljs">';
		echo '<div class="mljs-head"><img class="mljs-icon" src="' . esc_url( MLJS_URL . 'assets/icon.svg' ) . '" alt="" width="40" height="40">';
		echo '<div class="mljs-head-t"><span class="mljs-eyebrow">' . esc_html__( 'Media List', 'media-list-journalist-search' ) . '</span>';
		echo '<h1>' . esc_html( $title ) . '</h1></div>';
		echo '<a class="button mljs-open" href="https://medialist.com/dashboard" target="_blank" rel="noopener">' . esc_html__( 'Open Media List', 'media-list-journalist-search' ) . ' <span aria-hidden="true">&#8599;</span></a></div>';
		echo '<hr class="wp-header-end">';
	}

	/**
	 * Page end.
	 */
	private function close() {
		echo '<p class="mljs-foot">' . esc_html__( 'Data from Media List. Searching only reads your account; unlocking an email uses your plan\'s exports.', 'media-list-journalist-search' ) . '</p></div>';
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
		register_setting(
			'mljs_settings',
			self::UNLOCK_CAP,
			array(
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					return 'edit_others_posts' === $value ? 'edit_others_posts' : 'manage_options';
				},
				'show_in_rest'      => false,
				'default'           => 'manage_options',
			)
		);
	}

	/**
	 * Whether the current user may unlock emails here: the site setting allows their role, Media List offers unlocking
	 * to this account, and the saved key is allowed to unlock.
	 *
	 * @return bool
	 */
	private function can_unlock() {
		if ( ! current_user_can( 'edit_others_posts' === get_option( self::UNLOCK_CAP ) ? 'edit_others_posts' : 'manage_options' ) ) {
			return false;
		}
		$me = MLJS_API::me();
		return is_array( $me ) && ! empty( $me['unlock']['available'] ) && ! empty( $me['unlock']['key_allowed'] );
	}

	/**
	 * AJAX: unlock one email (uses one export from the Media List plan unless it was unlocked before).
	 */
	public function ajax_unlock() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Unlocking needs a POST request.', 'media-list-journalist-search' ) ), 405 );
		}
		check_ajax_referer( 'mljs_unlock' );
		if ( ! current_user_can( 'edit_others_posts' === get_option( self::UNLOCK_CAP ) ? 'edit_others_posts' : 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to unlock emails on this site.', 'media-list-journalist-search' ) ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Missing contact.', 'media-list-journalist-search' ) ), 400 );
		}
		$r = MLJS_API::post( '/contacts/' . $id . '/unlock' );
		if ( is_wp_error( $r ) ) {
			// Unlock errors are specific (key not allowed, no exports left, daily limit): show Media List's own message.
			$data = (array) $r->get_error_data();
			$code = isset( $data['code'] ) ? (string) $data['code'] : '';
			$msg  = ! empty( $data['api_message'] ) ? (string) $data['api_message'] : $r->get_error_message();
			wp_send_json_error(
				array(
					'message' => $msg,
					'billing' => 'no_exports_left' === $code ? 'https://medialist.com/dashboard/billing' : '',
				),
				200
			);
		}
		$email = isset( $r['data']['email'] ) ? sanitize_email( (string) $r['data']['email'] ) : '';
		wp_send_json_success(
			array(
				'email'       => $email,
				'exportsLeft' => isset( $r['meta']['exports_left'] ) ? (int) $r['meta']['exports_left'] : null,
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
		<?php $this->open( __( 'Media List settings', 'media-list-journalist-search' ) ); ?>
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
										/* translators: %s: link to the API keys page in the Media List dashboard. */
										esc_html__( 'API keys come with paid Media List plans. Create one under %s in your Media List dashboard.', 'media-list-journalist-search' ),
										'<a href="https://medialist.com/dashboard/api" target="_blank" rel="noopener">' . esc_html__( 'API keys', 'media-list-journalist-search' ) . '</a>'
									);
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Who can unlock emails', 'media-list-journalist-search' ); ?></th>
						<td>
							<?php $cap = get_option( self::UNLOCK_CAP, 'manage_options' ); ?>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( self::UNLOCK_CAP ); ?>" value="manage_options" <?php checked( 'edit_others_posts' !== $cap ); ?>> <?php esc_html_e( 'Administrators', 'media-list-journalist-search' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( self::UNLOCK_CAP ); ?>" value="edit_others_posts" <?php checked( 'edit_others_posts' === $cap ); ?>> <?php esc_html_e( 'Administrators and Editors', 'media-list-journalist-search' ); ?></label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Each new unlock uses 1 export from your Media List plan. The API key must also be allowed to unlock, under API keys in your Media List dashboard.', 'media-list-journalist-search' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'media-list-journalist-search' ) ); ?>
			</form>
		<?php $this->close(); ?>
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
		$can_unlock = $this->can_unlock();
		$me         = MLJS_API::me();
		$left       = is_array( $me ) && isset( $me['exports']['remaining'] ) ? (int) $me['exports']['remaining'] : 0;
		?>
		<div class="mljs-card" data-exports-left="<?php echo esc_attr( (string) $left ); ?>">
		<table class="widefat mljs-table mljs-contacts">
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
				$name   = isset( $c['name'] ) ? trim( (string) $c['name'] ) : '';
				$topics = isset( $c['topics'] ) && is_array( $c['topics'] ) ? array_slice( array_map( 'strval', $c['topics'] ), 0, 3 ) : array();
				$email  = ! empty( $c['email'] ) ? (string) $c['email'] : ( isset( $c['email_preview'] ) ? (string) $c['email_preview'] : '' );
				?>
				<tr>
					<td><strong class="mljs-name"><?php echo esc_html( $name ); ?></strong></td>
					<td><?php echo esc_html( isset( $c['title'] ) ? (string) $c['title'] : '' ); ?></td>
					<td class="mljs-outlet"><?php echo esc_html( isset( $c['outlet'] ) ? (string) $c['outlet'] : '' ); ?></td>
					<td class="mljs-muted"><?php echo esc_html( isset( $c['location'] ) ? (string) $c['location'] : '' ); ?></td>
					<td><?php foreach ( $topics as $t ) : ?><span class="mljs-tag"><?php echo esc_html( $t ); ?></span><?php endforeach; ?></td>
					<td>
						<?php
						if ( ! empty( $c['email'] ) ) {
							echo '<a class="mljs-mail" href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
						} elseif ( '' !== $email ) {
							echo '<span class="mljs-locked"><span class="dashicons dashicons-lock" aria-hidden="true"></span>' . esc_html( $email ) . '</span>';
							if ( $can_unlock && ! empty( $c['id'] ) ) {
								echo ' <button type="button" class="button mljs-unlock" data-id="' . esc_attr( (string) absint( $c['id'] ) ) . '">' . esc_html__( 'Unlock', 'media-list-journalist-search' ) . '</button>';
							}
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<p class="description">
			<?php
			if ( $can_unlock ) {
				/* translators: %s: number of exports left. */
				echo esc_html( sprintf( __( 'Unlocking a new email uses 1 export from your Media List plan (%s left). Emails you already unlocked are free.', 'media-list-journalist-search' ), number_format_i18n( $left ) ) );
			} else {
				esc_html_e( 'Emails show when they are unlocked in your Media List account.', 'media-list-journalist-search' );
			}
			?>
		</p>
		<?php
	}

	/**
	 * Labeled text field.
	 *
	 * @param string $name        Field name.
	 * @param string $label       Visible label.
	 * @param string $value       Current value.
	 * @param string $placeholder Placeholder.
	 * @param string $type        Input type.
	 */
	private function text_field( $name, $label, $value, $placeholder, $type = 'text' ) {
		echo '<div class="mljs-field"><label for="mljs-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="' . esc_attr( $type ) . '" id="mljs-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '"></div>';
	}

	/**
	 * Labeled select box from facet values.
	 *
	 * @param string $name     Field name.
	 * @param string $label    Visible label.
	 * @param array  $options  Facet options (value, label, n).
	 * @param string $selected Selected value.
	 * @param string $any      Label for the empty option.
	 */
	private function select( $name, $label, $options, $selected, $any ) {
		echo '<div class="mljs-field"><label for="mljs-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="mljs-' . esc_attr( $name ) . '">';
		echo '<option value="">' . esc_html( $any ) . '</option>';
		foreach ( (array) $options as $o ) {
			if ( ! is_array( $o ) || ! isset( $o['value'], $o['label'] ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( (string) $o['value'] ) . '"' . selected( $selected, (string) $o['value'], false ) . '>' . esc_html( (string) $o['label'] ) . '</option>';
		}
		echo '</select></div>';
	}

	/**
	 * "Ask Media List AI": a link into AI search in the Media List dashboard. The plugin itself never calls AI; the
	 * typed text goes only into the dashboard address the user opens.
	 */
	private function ai_card() {
		?>
		<form class="mljs-ai" method="get" action="https://medialist.com/dashboard" target="_blank" rel="noopener">
			<input type="hidden" name="ai" value="1">
			<div class="mljs-ai-h">
				<span class="mljs-ai-badge" aria-hidden="true">&#10022;</span>
				<div>
					<p class="mljs-ai-t"><?php esc_html_e( 'Ask Media List AI', 'media-list-journalist-search' ); ?></p>
					<p class="mljs-ai-s"><?php esc_html_e( 'Describe who you want to reach in plain words. AI search opens in your Media List dashboard.', 'media-list-journalist-search' ); ?></p>
				</div>
			</div>
			<div class="mljs-ai-row">
				<label for="mljs-ai-q" class="screen-reader-text"><?php esc_html_e( 'Describe who you want to reach', 'media-list-journalist-search' ); ?></label>
				<input type="text" id="mljs-ai-q" name="ai_q" maxlength="300" placeholder="<?php esc_attr_e( 'e.g. food bloggers in Texas who review restaurants', 'media-list-journalist-search' ); ?>">
				<button type="submit" class="button mljs-ai-go"><?php esc_html_e( 'Ask in Media List', 'media-list-journalist-search' ); ?> <span aria-hidden="true">&#8599;</span></button>
			</div>
			<p class="mljs-ai-note"><?php esc_html_e( 'Opens medialist.com in a new tab with your text in the address. You may be asked to sign in. AI search is part of paid Professional plans and up.', 'media-list-journalist-search' ); ?></p>
		</form>
		<?php
	}

	/**
	 * Example searches shown before the first search.
	 */
	private function examples() {
		$examples = array(
			__( 'Health reporters in California', 'media-list-journalist-search' ) => array( 'title' => 'reporter', 'topic' => 'health', 'state' => 'CA' ),
			__( 'Technology podcast hosts', 'media-list-journalist-search' ) => array( 'type' => 'podcasts', 'topic' => 'technology' ),
			__( 'Business editors in New York', 'media-list-journalist-search' ) => array( 'title' => 'editor', 'topic' => 'business', 'state' => 'NY' ),
			__( 'YouTube creators who cover food', 'media-list-journalist-search' ) => array( 'type' => 'youtube', 'q' => 'food' ),
		);
		echo '<div class="mljs-empty"><p class="mljs-empty-h">' . esc_html__( 'Try a search', 'media-list-journalist-search' ) . '</p><div class="mljs-chips">';
		foreach ( $examples as $label => $query ) {
			$url = add_query_arg( array_merge( $query, array( 'page' => 'mljs-search', 'mljs_nonce' => wp_create_nonce( self::NONCE ) ) ), admin_url( 'admin.php' ) );
			echo '<a class="mljs-chip" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div><p class="mljs-empty-note">' . esc_html__( 'Combine a title or keyword with a topic, state or contact type for the most relevant results.', 'media-list-journalist-search' ) . '</p></div>';
	}

	// ----------------------------------------------------------------------------------------------- search

	/**
	 * Search page.
	 */
	public function page_search() {
		if ( ! current_user_can( self::CAP_USE ) ) {
			return;
		}
		$this->open( __( 'Search journalists and creators', 'media-list-journalist-search' ) );
		if ( $this->missing_key_notice() ) {
			$this->close();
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
			'type'  => '',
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
			<div class="mljs-grid">
				<?php
				$this->text_field( 'q', __( 'Keywords', 'media-list-journalist-search' ), $args['q'], __( 'e.g. health tech', 'media-list-journalist-search' ), 'search' );
				$this->text_field( 'title', __( 'Title', 'media-list-journalist-search' ), $args['title'], __( 'e.g. editor, host', 'media-list-journalist-search' ) );
				$this->text_field( 'outlet', __( 'Outlet', 'media-list-journalist-search' ), $args['outlet'], __( 'e.g. Bloomberg', 'media-list-journalist-search' ) );
				$this->text_field( 'location', __( 'City', 'media-list-journalist-search' ), $args['location'], __( 'e.g. Chicago', 'media-list-journalist-search' ) );
				$this->select(
					'type',
					__( 'Contact type', 'media-list-journalist-search' ),
					array(
						array( 'value' => 'journalists', 'label' => __( 'Journalists', 'media-list-journalist-search' ) ),
						array( 'value' => 'podcasts', 'label' => __( 'Podcasts', 'media-list-journalist-search' ) ),
						array( 'value' => 'youtube', 'label' => __( 'YouTube', 'media-list-journalist-search' ) ),
						array( 'value' => 'newsletters', 'label' => __( 'Newsletters', 'media-list-journalist-search' ) ),
						array( 'value' => 'blogs', 'label' => __( 'Blogs', 'media-list-journalist-search' ) ),
					),
					$args['type'],
					__( 'All types', 'media-list-journalist-search' )
				);
				$this->select( 'state', __( 'US state', 'media-list-journalist-search' ), isset( $facets['state'] ) ? $facets['state'] : array(), $args['state'], __( 'Any state', 'media-list-journalist-search' ) );
				$this->select( 'media', __( 'Media type', 'media-list-journalist-search' ), isset( $facets['media'] ) ? $facets['media'] : array(), $args['media'], __( 'Any media type', 'media-list-journalist-search' ) );
				$this->select( 'topic', __( 'Topic', 'media-list-journalist-search' ), isset( $facets['topic'] ) ? $facets['topic'] : array(), $args['topic'], __( 'Any topic', 'media-list-journalist-search' ) );
				?>
			</div>
			<div class="mljs-actions">
				<?php submit_button( __( 'Search', 'media-list-journalist-search' ), 'primary', '', false ); ?>
				<?php if ( $submitted ) : ?>
					<a class="mljs-clear" href="<?php echo esc_url( admin_url( 'admin.php?page=mljs-search' ) ); ?>"><?php esc_html_e( 'Clear', 'media-list-journalist-search' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
		<?php
		$this->ai_card();
		if ( ! $submitted ) {
			$this->examples();
			$this->close();
			return;
		}
		$result = MLJS_API::get( '/contacts', array_merge( $args, array( 'page' => $page, 'per_page' => 25 ) ) );
		if ( is_wp_error( $result ) ) {
			$this->error_notice( $result );
			$this->close();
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
		$this->close();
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
		$this->open( __( 'Saved lists', 'media-list-journalist-search' ) );
		if ( $this->missing_key_notice() ) {
			$this->close();
			return;
		}
		$list_id = isset( $_GET['list'] ) ? absint( $_GET['list'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view of the user's own data.

		if ( $list_id ) {
			$list     = MLJS_API::get( '/lists/' . $list_id );
			$contacts = MLJS_API::get( '/lists/' . $list_id . '/contacts', array( 'per_page' => 50 ) );
			echo '<p><a class="mljs-back" href="' . esc_url( admin_url( 'admin.php?page=mljs-lists' ) ) . '">&larr; ' . esc_html__( 'All lists', 'media-list-journalist-search' ) . '</a></p>';
			if ( is_wp_error( $list ) ) {
				$this->error_notice( $list );
			} elseif ( is_wp_error( $contacts ) ) {
				$this->error_notice( $contacts );
			} else {
				echo '<h2>' . esc_html( isset( $list['data']['name'] ) ? (string) $list['data']['name'] : '' ) . '</h2>';
				$this->contacts_table( is_array( $contacts['data'] ) ? $contacts['data'] : array() );
			}
			$this->close();
			return;
		}

		$lists = MLJS_API::get( '/lists' );
		if ( is_wp_error( $lists ) ) {
			$this->error_notice( $lists );
			$this->close();
			return;
		}
		$rows = is_array( $lists['data'] ) ? $lists['data'] : array();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'You have no saved lists yet. Build lists in the Media List app.', 'media-list-journalist-search' ) . '</p>';
			$this->close();
			return;
		}
		echo '<div class="mljs-card"><table class="widefat mljs-table mljs-lists"><thead><tr><th>' . esc_html__( 'List', 'media-list-journalist-search' ) . '</th><th>' . esc_html__( 'Contacts', 'media-list-journalist-search' ) . '</th><th>' . esc_html__( 'Updated', 'media-list-journalist-search' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $l ) {
			if ( ! is_array( $l ) || empty( $l['id'] ) ) {
				continue;
			}
			$url     = admin_url( 'admin.php?page=mljs-lists&list=' . absint( $l['id'] ) );
			$updated = ! empty( $l['updated_at'] ) ? mysql2date( get_option( 'date_format' ), (string) $l['updated_at'] ) : '';
			echo '<tr><td><a href="' . esc_url( $url ) . '"><strong>' . esc_html( isset( $l['name'] ) ? (string) $l['name'] : '' ) . '</strong></a></td><td>' . esc_html( number_format_i18n( isset( $l['size'] ) ? (int) $l['size'] : 0 ) ) . '</td><td>' . esc_html( $updated ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->close();
	}

	// ----------------------------------------------------------------------------------------------- account

	/**
	 * Account page.
	 */
	public function page_account() {
		if ( ! current_user_can( self::CAP_USE ) ) {
			return;
		}
		$this->open( __( 'Media List account', 'media-list-journalist-search' ) );
		if ( $this->missing_key_notice() ) {
			$this->close();
			return;
		}
		$me = MLJS_API::get( '/me' );
		if ( is_wp_error( $me ) ) {
			$this->error_notice( $me );
			$this->close();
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
		echo '<div class="mljs-card mljs-account"><table class="widefat mljs-table"><tbody>';
		$first = true;
		foreach ( $rows as $label => $value ) {
			// The plan shows as a badge; the other rows are plain values.
			$cell  = $first && '' !== $value ? '<span class="mljs-plan">' . esc_html( $value ) . '</span>' : esc_html( $value );
			$first = false;
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . $cell . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cell is escaped above.
		}
		echo '</tbody></table></div>';
		$this->close();
	}
}
