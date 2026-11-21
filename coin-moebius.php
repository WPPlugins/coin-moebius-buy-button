<?php
/**
 * Plugin Name:       Coin Moebius Buy Button
 * Plugin URI:        https://www.coinmoebius.com/with/wordpress
 * Description:       Sell from any page with the Coin Moebius buy button and cart. Take cards, crypto, and gold with one button.
 * Version:           1.0.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Coin Moebius
 * Author URI:        https://www.coinmoebius.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       coin-moebius-buy-button
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'COIN_MOEBIUS_VERSION', '1.0.2' );
define( 'COIN_MOEBIUS_FILE', __FILE__ );
define( 'COIN_MOEBIUS_DIR', plugin_dir_path( __FILE__ ) );
define( 'COIN_MOEBIUS_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'COIN_MOEBIUS_API_URL' ) ) {
	define( 'COIN_MOEBIUS_API_URL', 'https://api.coinmoebius.com' );
}
if ( ! defined( 'COIN_MOEBIUS_APP_URL' ) ) {
	define( 'COIN_MOEBIUS_APP_URL', 'https://app.coinmoebius.com' );
}
if ( ! defined( 'COIN_MOEBIUS_SDK_URL' ) ) {
	define( 'COIN_MOEBIUS_SDK_URL', 'https://sdk.coinmoebius.com/v3.3.7/sdk.global.js' );
	define( 'COIN_MOEBIUS_SDK_INTEGRITY', 'sha384-cojsaUZyZ/LprY5umW55XCXezNxmxlP57mt+OtLHwuWiEtpNoGvPuiV2xCWWTOek' );
}
if ( ! defined( 'COIN_MOEBIUS_SDK_INTEGRITY' ) ) {
	define( 'COIN_MOEBIUS_SDK_INTEGRITY', '' );
}

require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-connection.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-style.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-render.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-rest.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-admin.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-blocks.php';
require_once COIN_MOEBIUS_DIR . 'includes/class-coin-moebius-elementor.php';

Coin_Moebius_Render::init();
Coin_Moebius_Rest::init();
Coin_Moebius_Admin::init();
Coin_Moebius_Blocks::init();
Coin_Moebius_Elementor::init();
