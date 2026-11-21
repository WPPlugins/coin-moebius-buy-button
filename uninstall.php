<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'COIN_MOEBIUS_API_URL' ) ) {
	define( 'COIN_MOEBIUS_API_URL', 'https://api.coinmoebius.com' );
}

require_once __DIR__ . '/includes/class-coin-moebius-connection.php';

Coin_Moebius_Connection::disconnect( true );
delete_option( 'coin_moebius_style' );
delete_option( 'coin_moebius_cart_menu' );
