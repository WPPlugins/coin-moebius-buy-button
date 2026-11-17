<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Blocks {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		foreach ( array( 'buy-button', 'cart' ) as $block ) {
			$type = register_block_type( COIN_MOEBIUS_DIR . 'blocks/' . $block );
			if ( $type && ! empty( $type->editor_script_handles ) ) {
				foreach ( $type->editor_script_handles as $handle ) {
					wp_set_script_translations( $handle, 'coin-moebius-buy-button' );
				}
			}
		}
	}
}
