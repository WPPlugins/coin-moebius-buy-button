<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Admin {

	const PAGE          = 'coin-moebius';
	const GROUP         = 'coin_moebius_settings';
	const NOTICE_PREFIX = 'coin_moebius_notice_';
	const MANUAL_PREFIX = 'coin_moebius_manual_';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_coin_moebius_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_coin_moebius_manual', array( __CLASS__, 'manual' ) );
		add_action( 'admin_post_coin_moebius_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_coin_moebius_refresh', array( __CLASS__, 'refresh' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COIN_MOEBIUS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Coin Moebius', 'coin-moebius-buy-button' ),
			__( 'Coin Moebius', 'coin-moebius-buy-button' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' ),
			'dashicons-cart',
			58
		);
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( Coin_Moebius_Connection::admin_page_url() ) . '">' . esc_html__( 'Settings', 'coin-moebius-buy-button' ) . '</a>'
		);
		return $links;
	}

	public static function register_settings() {
		register_setting(
			self::GROUP,
			Coin_Moebius_Style::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Coin_Moebius_Style', 'sanitize' ),
				'default'           => Coin_Moebius_Style::defaults(),
			)
		);
		register_setting(
			self::GROUP,
			Coin_Moebius_Render::CART_MENU,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_menu_location' ),
				'default'           => '',
			)
		);
	}

	public static function sanitize_menu_location( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return array_key_exists( $value, get_registered_nav_menus() ) ? $value : '';
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".coin-moebius-color").wpColorPicker();});' );
		wp_enqueue_style( 'coin-moebius-admin', COIN_MOEBIUS_URL . 'assets/admin.css', array(), COIN_MOEBIUS_VERSION );
	}

	public static function connect() {
		self::require_admin();
		check_admin_referer( 'coin_moebius_connect' );
		$manual = ! empty( $_POST['manual'] );
		$url    = Coin_Moebius_Connection::start_url( $manual );
		if ( $manual ) {
			set_transient( self::MANUAL_PREFIX . get_current_user_id(), $url, Coin_Moebius_Connection::PENDING_TTL );
			wp_safe_redirect( Coin_Moebius_Connection::admin_page_url() );
			exit;
		}
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_app_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function allow_app_host( $hosts ) {
		$host = wp_parse_url( COIN_MOEBIUS_APP_URL, PHP_URL_HOST );
		if ( is_string( $host ) ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	public static function manual() {
		self::require_admin();
		check_admin_referer( 'coin_moebius_manual' );
		$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$result = Coin_Moebius_Connection::finish_manual( $code );
		delete_transient( self::MANUAL_PREFIX . get_current_user_id() );
		self::finish( $result );
	}

	public static function disconnect() {
		self::require_admin();
		check_admin_referer( 'coin_moebius_disconnect' );
		$outcome = Coin_Moebius_Connection::disconnect();
		if ( Coin_Moebius_Connection::DISCONNECT_CANCELLED === $outcome ) {
			self::notice( 'success', __( 'This site is disconnected and its key is cancelled.', 'coin-moebius-buy-button' ) );
		} elseif ( Coin_Moebius_Connection::DISCONNECT_STILL_CONNECTED === $outcome ) {
			self::notice( 'error', __( 'This site is still connected, because we could not reach Coin Moebius to cancel its key. Please try again.', 'coin-moebius-buy-button' ) );
		} else {
			self::notice( 'warning', __( 'This site is disconnected, but its key could not be cancelled. Please delete it in your Coin Moebius dashboard under API keys.', 'coin-moebius-buy-button' ) );
		}
		wp_safe_redirect( Coin_Moebius_Connection::admin_page_url() );
		exit;
	}

	public static function refresh() {
		self::require_admin();
		check_admin_referer( 'coin_moebius_refresh' );
		$catalog = Coin_Moebius_Connection::catalog( true );
		if ( is_wp_error( $catalog ) ) {
			self::notice( 'error', $catalog->get_error_message() );
		} else {
			self::notice( 'success', __( 'Your products are up to date.', 'coin-moebius-buy-button' ) );
		}
		wp_safe_redirect( Coin_Moebius_Connection::admin_page_url() );
		exit;
	}

	public static function handle_return() {
		$page  = self::query_value( 'page' );
		$state = self::query_value( 'cm_state' );
		if ( self::PAGE !== sanitize_key( $page ) || '' === $state ) {
			return;
		}
		self::require_admin();
		if ( '' !== self::query_value( 'cm_error' ) ) {
			self::notice( 'warning', __( 'The connection was cancelled.', 'coin-moebius-buy-button' ) );
			wp_safe_redirect( Coin_Moebius_Connection::admin_page_url() );
			exit;
		}
		self::finish(
			Coin_Moebius_Connection::finish_redirect(
				self::query_value( 'cm_code' ),
				$state,
				self::query_value( 'cm_store' )
			)
		);
	}

	private static function query_value( $name ) {
		$value = filter_input( INPUT_GET, $name, FILTER_UNSAFE_RAW );
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$connected = Coin_Moebius_Connection::is_connected();
		$catalog   = $connected ? Coin_Moebius_Connection::catalog() : null;
		$notice    = get_transient( self::NOTICE_PREFIX . get_current_user_id() );
		delete_transient( self::NOTICE_PREFIX . get_current_user_id() );
		?>
		<div class="wrap coin-moebius-admin">
			<h1><?php esc_html_e( 'Coin Moebius', 'coin-moebius-buy-button' ); ?></h1>
			<?php if ( is_array( $notice ) && isset( $notice['type'], $notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<?php self::connection_section( $connected ); ?>

			<?php if ( $connected ) : ?>
				<?php self::products_section( $catalog ); ?>
				<form action="options.php" method="post">
					<?php settings_fields( self::GROUP ); ?>
					<?php self::style_section(); ?>
					<?php self::cart_section( $catalog ); ?>
					<?php submit_button( __( 'Save settings', 'coin-moebius-buy-button' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function connection_section( $connected ) {
		?>
		<div class="coin-moebius-card">
			<h2><?php esc_html_e( 'Your store', 'coin-moebius-buy-button' ); ?></h2>
			<?php if ( $connected ) : ?>
				<p>
					<?php
					$store = Coin_Moebius_Connection::store_name();
					if ( '' !== $store ) {
						echo esc_html__( 'Connected store:', 'coin-moebius-buy-button' ) . ' <strong>' . esc_html( $store ) . '</strong>';
					} else {
						esc_html_e( 'This site is connected to your store.', 'coin-moebius-buy-button' );
					}
					?>
				</p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="coin-moebius-inline">
					<input type="hidden" name="action" value="coin_moebius_connect" />
					<?php wp_nonce_field( 'coin_moebius_connect' ); ?>
					<?php submit_button( __( 'Change store', 'coin-moebius-buy-button' ), 'secondary', 'submit', false ); ?>
				</form>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="coin-moebius-inline">
					<input type="hidden" name="action" value="coin_moebius_disconnect" />
					<?php wp_nonce_field( 'coin_moebius_disconnect' ); ?>
					<?php submit_button( __( 'Disconnect', 'coin-moebius-buy-button' ), 'delete', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Connect this site to your Coin Moebius store. You will sign in to Coin Moebius, pick a store, and come right back here.', 'coin-moebius-buy-button' ); ?></p>
				<p><?php esc_html_e( 'The connection can only read your products. It cannot take payments, see your sales, or change anything in your store.', 'coin-moebius-buy-button' ); ?></p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="coin_moebius_connect" />
					<?php wp_nonce_field( 'coin_moebius_connect' ); ?>
					<?php submit_button( __( 'Connect to Coin Moebius', 'coin-moebius-buy-button' ), 'primary', 'submit', false ); ?>
				</form>
				<p>
					<?php esc_html_e( 'New to Coin Moebius?', 'coin-moebius-buy-button' ); ?>
					<a href="<?php echo esc_url( trailingslashit( COIN_MOEBIUS_APP_URL ) . 'signup' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create your account', 'coin-moebius-buy-button' ); ?></a><?php esc_html_e( ', then come back here to connect.', 'coin-moebius-buy-button' ); ?>
				</p>
				<?php self::manual_section(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function manual_section() {
		$url = get_transient( self::MANUAL_PREFIX . get_current_user_id() );
		?>
		<details class="coin-moebius-manual" <?php echo is_string( $url ) ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Connect with a code instead', 'coin-moebius-buy-button' ); ?></summary>
			<?php if ( is_string( $url ) ) : ?>
				<p>
					<?php esc_html_e( 'Open the connect page, pick your store, then paste the code it gives you here.', 'coin-moebius-buy-button' ); ?>
				</p>
				<p><a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the connect page', 'coin-moebius-buy-button' ); ?></a></p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="coin_moebius_manual" />
					<?php wp_nonce_field( 'coin_moebius_manual' ); ?>
					<label for="coin-moebius-code"><?php esc_html_e( 'Connect code', 'coin-moebius-buy-button' ); ?></label>
					<input id="coin-moebius-code" name="code" type="text" class="regular-text code" autocomplete="off" spellcheck="false" required />
					<?php submit_button( __( 'Connect', 'coin-moebius-buy-button' ), 'primary', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Use this if your browser cannot come back to this page on its own.', 'coin-moebius-buy-button' ); ?></p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="coin_moebius_connect" />
					<input type="hidden" name="manual" value="1" />
					<?php wp_nonce_field( 'coin_moebius_connect' ); ?>
					<?php submit_button( __( 'Get a connect code', 'coin-moebius-buy-button' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}

	private static function products_section( $catalog ) {
		?>
		<div class="coin-moebius-card">
			<h2><?php esc_html_e( 'Your products', 'coin-moebius-buy-button' ); ?></h2>
			<?php if ( is_wp_error( $catalog ) ) : ?>
				<p class="coin-moebius-error"><?php echo esc_html( $catalog->get_error_message() ); ?></p>
			<?php elseif ( empty( $catalog['products'] ) ) : ?>
				<p><?php esc_html_e( 'Your store has no products yet. Add one in your Coin Moebius dashboard, then refresh this list.', 'coin-moebius-buy-button' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Add a button with the Coin Moebius Buy Button block, the Elementor widget, or the shortcode beside each product.', 'coin-moebius-buy-button' ); ?></p>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Product', 'coin-moebius-buy-button' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Shortcode', 'coin-moebius-buy-button' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $catalog['products'] as $product ) : ?>
							<tr>
								<td><?php echo esc_html( Coin_Moebius_Rest::label( $product ) ); ?></td>
								<td><code>[coin_moebius_buy product="<?php echo esc_html( $product['ref'] ); ?>"]</code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="coin_moebius_refresh" />
				<?php wp_nonce_field( 'coin_moebius_refresh' ); ?>
				<?php submit_button( __( 'Refresh products', 'coin-moebius-buy-button' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	private static function style_section() {
		$settings    = Coin_Moebius_Style::settings();
		$name        = Coin_Moebius_Style::OPTION;
		$block_theme = wp_is_block_theme();
		?>
		<div class="coin-moebius-card">
			<h2><?php esc_html_e( 'How the button looks', 'coin-moebius-buy-button' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Match my theme', 'coin-moebius-buy-button' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[match_theme]" value="1" <?php checked( $settings['match_theme'] ); ?> />
							<?php esc_html_e( 'Use the colors, corners, and font of my theme’s buttons', 'coin-moebius-buy-button' ); ?>
						</label>
						<?php if ( ! $block_theme ) : ?>
							<p class="description"><?php esc_html_e( 'Your theme does not share its button style, so the colors below are used instead.', 'coin-moebius-buy-button' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Payment window', 'coin-moebius-buy-button' ); ?></th>
					<td>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[theme]" value="dark" <?php checked( 'dark', $settings['theme'] ); ?> /> <?php esc_html_e( 'Dark', 'coin-moebius-buy-button' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[theme]" value="light" <?php checked( 'light', $settings['theme'] ); ?> /> <?php esc_html_e( 'Light', 'coin-moebius-buy-button' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="coin-moebius-bg"><?php esc_html_e( 'Button color', 'coin-moebius-buy-button' ); ?></label></th>
					<td><input id="coin-moebius-bg" class="coin-moebius-color" type="text" name="<?php echo esc_attr( $name ); ?>[button_bg]" value="<?php echo esc_attr( $settings['button_bg'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="coin-moebius-text"><?php esc_html_e( 'Text color', 'coin-moebius-buy-button' ); ?></label></th>
					<td><input id="coin-moebius-text" class="coin-moebius-color" type="text" name="<?php echo esc_attr( $name ); ?>[button_color]" value="<?php echo esc_attr( $settings['button_color'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="coin-moebius-radius"><?php esc_html_e( 'Corner roundness', 'coin-moebius-buy-button' ); ?></label></th>
					<td>
						<input id="coin-moebius-radius" type="number" min="0" max="60" step="1" class="small-text" name="<?php echo esc_attr( $name ); ?>[radius]" value="<?php echo esc_attr( $settings['radius'] ); ?>" />
						<?php esc_html_e( 'pixels', 'coin-moebius-buy-button' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Font', 'coin-moebius-buy-button' ); ?></th>
					<td>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[font]" value="site" <?php checked( 'site', $settings['font'] ); ?> /> <?php esc_html_e( 'My site’s font', 'coin-moebius-buy-button' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[font]" value="system" <?php checked( 'system', $settings['font'] ); ?> /> <?php esc_html_e( 'The device’s standard font', 'coin-moebius-buy-button' ); ?></label>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	private static function cart_section( $catalog ) {
		$cart_on   = is_array( $catalog ) && $catalog['cart_enabled'];
		$locations = get_registered_nav_menus();
		$current   = get_option( Coin_Moebius_Render::CART_MENU, '' );
		$settings  = trailingslashit( COIN_MOEBIUS_APP_URL ) . 'dashboard/stores/' . rawurlencode( (string) Coin_Moebius_Connection::project_id() ) . '/settings';
		?>
		<div class="coin-moebius-card">
			<h2><?php esc_html_e( 'Cart', 'coin-moebius-buy-button' ); ?></h2>
			<?php if ( $cart_on ) : ?>
				<p><?php esc_html_e( 'The cart is on. Buy buttons on a page with a cart become Add to cart buttons.', 'coin-moebius-buy-button' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'The cart is off, so each buy button goes straight to checkout.', 'coin-moebius-buy-button' ); ?></p>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $settings ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Turn the cart on or off in your Coin Moebius dashboard', 'coin-moebius-buy-button' ); ?></a></p>
			<?php if ( wp_is_block_theme() ) : ?>
				<p><?php esc_html_e( 'To show the cart in your header, open the Site Editor and add the Coin Moebius Cart block next to your menu.', 'coin-moebius-buy-button' ); ?></p>
			<?php elseif ( ! empty( $locations ) ) : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="coin-moebius-menu"><?php esc_html_e( 'Show the cart in', 'coin-moebius-buy-button' ); ?></label></th>
						<td>
							<select id="coin-moebius-menu" name="<?php echo esc_attr( Coin_Moebius_Render::CART_MENU ); ?>">
								<option value=""><?php esc_html_e( 'No menu', 'coin-moebius-buy-button' ); ?></option>
								<?php foreach ( $locations as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current, $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function finish( $result ) {
		if ( is_wp_error( $result ) ) {
			self::notice( 'error', $result->get_error_message() );
		} else {
			self::notice( 'success', __( 'Your store is connected.', 'coin-moebius-buy-button' ) );
		}
		wp_safe_redirect( Coin_Moebius_Connection::admin_page_url() );
		exit;
	}

	private static function require_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'coin-moebius-buy-button' ), 403 );
		}
	}

	private static function notice( $type, $message ) {
		set_transient(
			self::NOTICE_PREFIX . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}
}
