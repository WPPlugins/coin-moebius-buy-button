<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Render {

	const SCRIPT_HANDLE  = 'coin-moebius-sdk';
	const STYLE_HANDLE   = 'coin-moebius';
	const CART_MENU      = 'coin_moebius_cart_menu';
	const PRODUCTION_API = 'https://api.coinmoebius.com';
	const MAX_LABEL      = 60;

	private static $styled = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'register_assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'menu_cart' ), 10, 2 );
		add_shortcode( 'coin_moebius_buy', array( __CLASS__, 'buy_shortcode' ) );
		add_shortcode( 'coin_moebius_cart', array( __CLASS__, 'cart_shortcode' ) );
		self::exclude_from_optimizers();
	}

	public static function register_assets() {
		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				COIN_MOEBIUS_SDK_URL,
				array(),
				COIN_MOEBIUS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, false, array(), COIN_MOEBIUS_VERSION );
		}
		if ( ! self::$styled && Coin_Moebius_Connection::is_connected() ) {
			self::$styled = true;
			wp_enqueue_style( self::STYLE_HANDLE );
			$css = Coin_Moebius_Style::css();
			if ( '' !== $css ) {
				wp_add_inline_style( self::STYLE_HANDLE, $css );
			}
		}
	}

	public static function buy_markup( $product_ref, $label = '' ) {
		$project_id = Coin_Moebius_Connection::project_id();
		if ( null === $project_id || ! Coin_Moebius_Connection::is_valid_product_ref( $product_ref ) ) {
			return '';
		}
		$attributes = array(
			'project-id' => $project_id,
			'product-id' => $product_ref,
		);
		return self::element( 'coin-moebius-buy', $attributes, $label );
	}

	public static function cart_markup( $label = '' ) {
		$project_id = Coin_Moebius_Connection::project_id();
		if ( null === $project_id ) {
			return '';
		}
		return self::element( 'coin-moebius-cart', array( 'project-id' => $project_id ), $label );
	}

	public static function buy_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product' => '',
				'label'   => '',
			),
			$atts,
			'coin_moebius_buy'
		);
		return self::buy_markup( (string) $atts['product'], (string) $atts['label'] );
	}

	public static function cart_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => '' ), $atts, 'coin_moebius_cart' );
		return self::cart_markup( (string) $atts['label'] );
	}

	public static function script_tag( $tag, $handle ) {
		if ( self::SCRIPT_HANDLE !== $handle ) {
			return $tag;
		}
		$extra = ' crossorigin="anonymous" data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false"';
		if ( '' !== COIN_MOEBIUS_SDK_INTEGRITY ) {
			$extra .= ' integrity="' . esc_attr( COIN_MOEBIUS_SDK_INTEGRITY ) . '"';
		}
		return preg_replace( '/<script\b/', '<script' . $extra, $tag, 1 );
	}

	public static function menu_cart( $items, $args ) {
		$location = get_option( self::CART_MENU, '' );
		if (
			'' === $location ||
			! is_object( $args ) ||
			! isset( $args->theme_location ) ||
			$args->theme_location !== $location ||
			! Coin_Moebius_Connection::cart_enabled()
		) {
			return $items;
		}
		$cart = self::cart_markup();
		return '' === $cart ? $items : $items . '<li class="menu-item coin-moebius-cart-item">' . $cart . '</li>';
	}

	public static function allowed_html() {
		$attributes = array(
			'project-id' => true,
			'product-id' => true,
			'label'      => true,
			'theme'      => true,
			'endpoint'   => true,
		);
		return array(
			'coin-moebius-buy'  => $attributes,
			'coin-moebius-cart' => $attributes,
		);
	}

	public static function sdk_host() {
		$host = wp_parse_url( COIN_MOEBIUS_SDK_URL, PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	private static function element( $tag, array $attributes, $label ) {
		$label = sanitize_text_field( (string) $label );
		$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, self::MAX_LABEL ) : substr( $label, 0, self::MAX_LABEL );
		if ( '' !== $label ) {
			$attributes['label'] = $label;
		}
		$theme = Coin_Moebius_Style::theme_attribute();
		if ( '' !== $theme ) {
			$attributes['theme'] = $theme;
		}
		if ( untrailingslashit( COIN_MOEBIUS_API_URL ) !== self::PRODUCTION_API ) {
			$attributes['endpoint'] = untrailingslashit( COIN_MOEBIUS_API_URL );
		}

		self::register_assets();
		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) && Coin_Moebius_Style::needs_page_font() ) {
			wp_add_inline_script( self::SCRIPT_HANDLE, Coin_Moebius_Style::page_font_script(), 'before' );
		}
		wp_enqueue_script( self::SCRIPT_HANDLE );

		$html = '<' . $tag;
		foreach ( $attributes as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html . '></' . $tag . '>';
	}

	private static function exclude_from_optimizers() {
		$add_host = static function ( $list ) {
			$list   = is_array( $list ) ? $list : array();
			$list[] = self::sdk_host();
			return $list;
		};
		$add_handle = static function ( $list ) {
			$list   = is_array( $list ) ? $list : array();
			$list[] = self::SCRIPT_HANDLE;
			return $list;
		};

		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_js', 'rocket_exclude_defer_js', 'rocket_minify_excluded_external_js', 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc' ) as $filter ) {
			add_filter( $filter, $add_host );
		}
		foreach ( array( 'sgo_javascript_combine_exclude', 'sgo_js_minify_exclude', 'sgo_js_async_exclude' ) as $filter ) {
			add_filter( $filter, $add_handle );
		}
		add_filter(
			'autoptimize_filter_js_exclude',
			static function ( $exclude ) {
				return trim( (string) $exclude . ', ' . self::sdk_host(), ', ' );
			}
		);
	}
}
