<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'coin-moebius/v1',
			'/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'products' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	public static function products() {
		$connected = Coin_Moebius_Connection::is_connected();
		$catalog   = $connected ? Coin_Moebius_Connection::catalog() : null;
		$products  = array();
		if ( is_array( $catalog ) ) {
			foreach ( $catalog['products'] as $product ) {
				$products[] = array(
					'ref'   => $product['ref'],
					'label' => self::label( $product ),
				);
			}
		}
		return rest_ensure_response(
			array(
				'connected'   => $connected,
				'cartEnabled' => is_array( $catalog ) && $catalog['cart_enabled'],
				'products'    => $products,
				'error'       => is_wp_error( $catalog ) ? $catalog->get_error_message() : '',
				'settingsUrl' => current_user_can( 'manage_options' ) ? Coin_Moebius_Connection::admin_page_url() : '',
			)
		);
	}

	public static function label( array $product ) {
		if ( $product['variable'] ) {
			$price = __( 'pay what you want', 'coin-moebius-buy-button' );
		} else {
			$price = number_format_i18n( $product['amountCents'] / 100, 2 ) . ' ' . $product['currency'];
			if ( 'month' === $product['recurring'] ) {
				$price .= ', ' . __( 'every month', 'coin-moebius-buy-button' );
			} elseif ( 'year' === $product['recurring'] ) {
				$price .= ', ' . __( 'every year', 'coin-moebius-buy-button' );
			}
		}
		if ( $product['testMode'] ) {
			$price .= ', ' . __( 'test mode', 'coin-moebius-buy-button' );
		}
		return $product['name'] . ' (' . $price . ')';
	}
}
