<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Elementor {

	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
	}

	public static function register( $widgets_manager ) {
		require_once COIN_MOEBIUS_DIR . 'includes/elementor/class-coin-moebius-elementor-buy.php';
		require_once COIN_MOEBIUS_DIR . 'includes/elementor/class-coin-moebius-elementor-cart.php';
		$widgets_manager->register( new Coin_Moebius_Elementor_Buy() );
		$widgets_manager->register( new Coin_Moebius_Elementor_Cart() );
	}

	public static function product_options() {
		$options = array( '' => __( 'Choose a product', 'coin-moebius-buy-button' ) );
		foreach ( Coin_Moebius_Connection::products() as $product ) {
			$options[ $product['ref'] ] = Coin_Moebius_Rest::label( $product );
		}
		return $options;
	}
}
