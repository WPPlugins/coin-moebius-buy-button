<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Connection {

	const OPTION          = 'coin_moebius_connection';
	const PRODUCTS_CACHE  = 'coin_moebius_products';
	const FAILURE_CACHE   = 'coin_moebius_products_failure';
	const FAILURE_TTL     = 120;
	const PENDING_PREFIX  = 'coin_moebius_connect_';
	const PENDING_TTL     = 600;
	const PRODUCTS_TTL    = 600;
	const CODE_PATTERN    = '/^[A-Za-z0-9_-]{43}$/';
	const PROJECT_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';
	const PRODUCT_PATTERN = '/^[A-Za-z0-9-]{1,80}$/';

	public static function is_connected() {
		return null !== self::project_id() && null !== self::api_key();
	}

	public static function project_id() {
		$connection = get_option( self::OPTION );
		if ( ! is_array( $connection ) || empty( $connection['project_id'] ) ) {
			return null;
		}
		$project_id = (string) $connection['project_id'];
		return preg_match( self::PROJECT_PATTERN, $project_id ) ? $project_id : null;
	}

	public static function store_name() {
		$connection = get_option( self::OPTION );
		return is_array( $connection ) && isset( $connection['store_name'] ) ? (string) $connection['store_name'] : '';
	}

	public static function admin_page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'coin-moebius' ), $args ), admin_url( 'admin.php' ) );
	}

	public static function start_url( $manual ) {
		$verifier  = self::base64url( random_bytes( 32 ) );
		$state     = self::base64url( random_bytes( 24 ) );
		$challenge = self::base64url( hash( 'sha256', $verifier, true ) );

		set_transient(
			self::pending_key(),
			array(
				'verifier' => $verifier,
				'state'    => $state,
			),
			self::PENDING_TTL
		);

		$args = array(
			'platform'       => 'wordpress',
			'return_url'     => self::admin_page_url(),
			'code_challenge' => $challenge,
			'state'          => $state,
		);
		if ( $manual ) {
			$args['mode'] = 'code';
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), trailingslashit( COIN_MOEBIUS_APP_URL ) . 'connect' );
	}

	public static function finish_redirect( $code, $state, $store_name ) {
		$pending = get_transient( self::pending_key() );
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! is_string( $state ) || ! hash_equals( $pending['state'], $state ) ) {
			return new WP_Error( 'coin_moebius_state', __( 'This connection request expired. Please connect again.', 'coin-moebius-buy-button' ) );
		}
		delete_transient( self::pending_key() );
		return self::exchange( $code, $pending['verifier'], $store_name );
	}

	public static function finish_manual( $pasted ) {
		$pending = get_transient( self::pending_key() );
		if ( ! is_array( $pending ) || empty( $pending['verifier'] ) ) {
			return new WP_Error( 'coin_moebius_state', __( 'This connection request expired. Please open the connect page again.', 'coin-moebius-buy-button' ) );
		}
		if ( ! is_string( $pasted ) || ! preg_match( '/^([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{0,700})$/', trim( $pasted ), $parts ) ) {
			return new WP_Error( 'coin_moebius_code', __( 'That code does not look right. Please copy it again.', 'coin-moebius-buy-button' ) );
		}
		$store_name = self::base64url_decode( $parts[2] );
		delete_transient( self::pending_key() );
		return self::exchange( $parts[1], $pending['verifier'], is_string( $store_name ) ? $store_name : '' );
	}

	const DISCONNECT_CANCELLED       = 'cancelled';
	const DISCONNECT_KEY_LEFT        = 'key_left';
	const DISCONNECT_STILL_CONNECTED = 'still_connected';

	public static function disconnect( $force = false ) {
		$had_connection = is_array( get_option( self::OPTION ) );
		$project_id     = self::project_id();
		$api_key        = self::api_key();
		$key_readable   = null !== $project_id && null !== $api_key;
		$revoked        = ! $had_connection || ( $key_readable && self::revoke( $project_id, $api_key ) );
		if ( ! $revoked && $key_readable && ! $force ) {
			return self::DISCONNECT_STILL_CONNECTED;
		}
		delete_option( self::OPTION );
		delete_transient( self::PRODUCTS_CACHE );
		delete_transient( self::FAILURE_CACHE );
		delete_transient( self::pending_key() );
		return $revoked ? self::DISCONNECT_CANCELLED : self::DISCONNECT_KEY_LEFT;
	}

	public static function catalog( $refresh = false ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'coin_moebius_not_connected', __( 'Connect your store first.', 'coin-moebius-buy-button' ) );
		}
		$cached = get_transient( self::PRODUCTS_CACHE );
		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}
		$failure = get_transient( self::FAILURE_CACHE );
		if ( ! $refresh && is_string( $failure ) ) {
			return self::catalog_error( $failure );
		}

		$response = wp_remote_get(
			self::api_url( '/api/plugin/stores/' . rawurlencode( self::project_id() ) . '/products' ),
			array(
				'timeout'     => is_admin() ? 15 : 4,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => 'Bearer ' . self::api_key() ),
			)
		);
		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body   = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) || ! isset( $body['products'] ) || ! is_array( $body['products'] ) ) {
			$failure = 401 === $status ? 'revoked' : 'unreachable';
			set_transient( self::FAILURE_CACHE, $failure, self::FAILURE_TTL );
			return self::catalog_error( $failure );
		}
		delete_transient( self::FAILURE_CACHE );

		$catalog = array(
			'cart_enabled' => ! empty( $body['cartEnabled'] ),
			'products'     => array(),
		);
		foreach ( $body['products'] as $product ) {
			$clean = self::clean_product( $product );
			if ( null !== $clean ) {
				$catalog['products'][] = $clean;
			}
		}
		set_transient( self::PRODUCTS_CACHE, $catalog, self::PRODUCTS_TTL );
		return $catalog;
	}

	private static function catalog_error( $failure ) {
		if ( 'revoked' === $failure ) {
			return new WP_Error( 'coin_moebius_revoked', __( 'This site is no longer connected to your store. Please connect again.', 'coin-moebius-buy-button' ) );
		}
		return new WP_Error( 'coin_moebius_unreachable', __( 'Coin Moebius could not be reached. Please try again in a moment.', 'coin-moebius-buy-button' ) );
	}

	public static function products() {
		$catalog = self::catalog();
		return is_wp_error( $catalog ) ? array() : $catalog['products'];
	}

	public static function cart_enabled() {
		$catalog = self::catalog();
		return ! is_wp_error( $catalog ) && $catalog['cart_enabled'];
	}

	public static function is_valid_product_ref( $ref ) {
		return is_string( $ref ) && 1 === preg_match( self::PRODUCT_PATTERN, $ref );
	}

	public static function api_url( $path ) {
		return untrailingslashit( COIN_MOEBIUS_API_URL ) . $path;
	}

	private static function exchange( $code, $verifier, $store_name ) {
		if ( ! is_string( $code ) || ! preg_match( self::CODE_PATTERN, $code ) ) {
			return new WP_Error( 'coin_moebius_code', __( 'That code does not look right. Please copy it again.', 'coin-moebius-buy-button' ) );
		}
		$response = wp_remote_post(
			self::api_url( '/api/plugin/connect/token' ),
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode(
					array(
						'code'         => $code,
						'codeVerifier' => $verifier,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'coin_moebius_unreachable', __( 'Coin Moebius could not be reached. Please try again in a moment.', 'coin-moebius-buy-button' ) );
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if (
			200 !== (int) wp_remote_retrieve_response_code( $response ) ||
			! is_array( $body ) ||
			! isset( $body['apiKey'], $body['projectId'] ) ||
			! is_string( $body['apiKey'] ) ||
			! is_string( $body['projectId'] ) ||
			0 !== strpos( $body['apiKey'], 'cmk_' ) ||
			! preg_match( self::PROJECT_PATTERN, $body['projectId'] )
		) {
			return new WP_Error( 'coin_moebius_rejected', __( 'That code was already used or has expired. Please connect again.', 'coin-moebius-buy-button' ) );
		}

		$sealed = self::seal( $body['apiKey'] );
		if ( null === $sealed ) {
			return new WP_Error( 'coin_moebius_crypto', __( 'This site cannot store the connection safely.', 'coin-moebius-buy-button' ) );
		}
		$previous_project = self::project_id();
		$previous_key     = self::api_key();
		update_option(
			self::OPTION,
			array(
				'project_id' => $body['projectId'],
				'store_name' => self::clean_store_name( $store_name ),
				'key'        => $sealed,
			),
			false
		);
		delete_transient( self::PRODUCTS_CACHE );
		delete_transient( self::FAILURE_CACHE );
		self::revoke( $previous_project, $previous_key );
		return true;
	}

	private static function revoke( $project_id, $api_key ) {
		if ( null === $project_id || null === $api_key ) {
			return false;
		}
		$response = wp_remote_request(
			self::api_url( '/api/plugin/stores/' . rawurlencode( $project_id ) . '/key' ),
			array(
				'method'      => 'DELETE',
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => 'Bearer ' . $api_key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		return in_array( (int) wp_remote_retrieve_response_code( $response ), array( 200, 401, 404 ), true );
	}

	private static function api_key() {
		$connection = get_option( self::OPTION );
		if ( ! is_array( $connection ) || empty( $connection['key'] ) || ! is_string( $connection['key'] ) ) {
			return null;
		}
		return self::open( $connection['key'] );
	}

	private static function clean_product( $product ) {
		if ( ! is_array( $product ) || ! isset( $product['ref'], $product['name'] ) || ! self::is_valid_product_ref( $product['ref'] ) ) {
			return null;
		}
		return array(
			'ref'         => $product['ref'],
			'name'        => sanitize_text_field( (string) $product['name'] ),
			'amountCents' => isset( $product['amountCents'] ) ? (int) $product['amountCents'] : 0,
			'currency'    => isset( $product['currency'] ) && preg_match( '/^[A-Za-z]{3,5}$/', (string) $product['currency'] ) ? strtoupper( $product['currency'] ) : '',
			'variable'    => isset( $product['pricingMode'] ) && 'variable' === $product['pricingMode'],
			'recurring'   => isset( $product['recurringInterval'] ) && in_array( $product['recurringInterval'], array( 'month', 'year' ), true ) ? $product['recurringInterval'] : '',
			'testMode'    => ! empty( $product['testMode'] ),
		);
	}

	private static function clean_store_name( $name ) {
		$name = sanitize_text_field( is_string( $name ) ? $name : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
	}

	private static function pending_key() {
		return self::PENDING_PREFIX . get_current_user_id();
	}

	private static function secret() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|coin-moebius-connection', true );
	}

	private static function seal( $plaintext ) {
		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, self::secret() );
			return self::base64url( $nonce . $cipher );
		} catch ( Exception $e ) {
			return null;
		}
	}

	private static function open( $sealed ) {
		$raw = self::base64url_decode( $sealed );
		if ( ! is_string( $raw ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		try {
			$plain = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				self::secret()
			);
		} catch ( Exception $e ) {
			return null;
		}
		return is_string( $plain ) && 0 === strpos( $plain, 'cmk_' ) ? $plain : null;
	}

	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	private static function base64url_decode( $text ) {
		$padded  = strtr( $text, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 );
		$decoded = base64_decode( $padded, true );
		return false === $decoded ? null : $decoded;
	}
}
