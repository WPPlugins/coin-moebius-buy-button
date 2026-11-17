<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Style {

	const OPTION     = 'coin_moebius_style';
	const HEX        = '/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';
	const PRESET_VAR = '/^var\(--wp--preset--[a-z0-9-]+--[a-z0-9-]+\)$/';
	const PRESET_REF = '/^var:preset\|([a-z0-9-]+)\|([a-z0-9-]+)$/';
	const LENGTH     = '/^(?:0|\d{1,3}(?:\.\d{1,3})?(?:px|rem|em|%))$/';

	public static function defaults() {
		return array(
			'match_theme'  => true,
			'theme'        => 'dark',
			'button_bg'    => '',
			'button_color' => '',
			'radius'       => '',
			'font'         => 'site',
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) ? self::sanitize( $saved ) : self::defaults();
	}

	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();

		$clean['match_theme'] = ! empty( $input['match_theme'] );
		$clean['theme']       = isset( $input['theme'] ) && 'light' === $input['theme'] ? 'light' : 'dark';
		$clean['font']        = isset( $input['font'] ) && 'system' === $input['font'] ? 'system' : 'site';

		foreach ( array( 'button_bg', 'button_color' ) as $field ) {
			$value           = isset( $input[ $field ] ) ? trim( (string) $input[ $field ] ) : '';
			$clean[ $field ] = preg_match( self::HEX, $value ) ? strtolower( $value ) : '';
		}

		$radius          = isset( $input['radius'] ) ? trim( (string) $input['radius'] ) : '';
		$clean['radius'] = ( '' !== $radius && ctype_digit( $radius ) && (int) $radius <= 60 ) ? (string) (int) $radius : '';

		return $clean;
	}

	public static function theme_attribute() {
		return 'light' === self::settings()['theme'] ? 'light' : '';
	}

	public static function css() {
		$settings     = self::settings();
		$declarations = array();

		if ( $settings['match_theme'] ) {
			$theme = self::theme_button_style();
			$bg    = $theme['background'];
			$text  = $theme['text'];
			$round = $theme['radius'];
			$font  = $theme['font'];
		} else {
			$bg    = $settings['button_bg'];
			$text  = $settings['button_color'];
			$round = '' === $settings['radius'] ? '' : $settings['radius'] . 'px';
			$font  = '';
		}

		if ( '' !== $bg ) {
			$declarations['--cm-button-bg'] = $bg;
			$declarations['--cm-accent']    = $bg;
		}
		if ( '' !== $text ) {
			$declarations['--cm-button-color']        = $text;
			$declarations['--cm-cart-checkout-color'] = $text;
			$declarations['--cm-cart-count-color']    = $text;
		}
		if ( '' !== $round ) {
			$declarations['--cm-button-radius'] = $round;
		}
		if ( '' === $font && 'site' === $settings['font'] ) {
			$font = self::theme_body_font();
		}
		if ( '' !== $font ) {
			$declarations['--cm-font'] = $font;
		}

		if ( empty( $declarations ) ) {
			return '';
		}
		$body = '';
		foreach ( $declarations as $property => $value ) {
			$body .= $property . ':' . $value . ';';
		}
		return 'coin-moebius-buy,coin-moebius-cart{' . $body . '}';
	}

	public static function needs_page_font() {
		$settings = self::settings();
		if ( 'site' !== $settings['font'] ) {
			return false;
		}
		$theme_font = $settings['match_theme'] ? self::theme_button_style()['font'] : '';
		return '' === $theme_font && '' === self::theme_body_font();
	}

	public static function page_font_script() {
		return 'document.documentElement.style.setProperty("--cm-font",getComputedStyle(document.body||document.documentElement).fontFamily);';
	}

	public static function theme_body_font() {
		if ( ! function_exists( 'wp_get_global_styles' ) || ! wp_is_block_theme() ) {
			return '';
		}
		return self::preset_value( wp_get_global_styles( array( 'typography', 'fontFamily' ) ), 'font-family' );
	}

	public static function theme_button_style() {
		$style = array(
			'background' => '',
			'text'       => '',
			'radius'     => '',
			'font'       => '',
		);
		if ( ! function_exists( 'wp_get_global_styles' ) || ! wp_is_block_theme() ) {
			return $style;
		}
		$button = wp_get_global_styles( array( 'elements', 'button' ) );
		if ( ! is_array( $button ) ) {
			return $style;
		}
		$style['background'] = self::color_value( $button['color']['background'] ?? '' );
		$style['text']       = self::color_value( $button['color']['text'] ?? '' );
		$style['radius']     = self::length_value( $button['border']['radius'] ?? '' );
		$style['font']       = self::preset_value( $button['typography']['fontFamily'] ?? '', 'font-family' );
		return $style;
	}

	private static function color_value( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( self::HEX, $value ) ) {
			return strtolower( $value );
		}
		return self::preset_value( $value, 'color' );
	}

	private static function length_value( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( self::LENGTH, $value ) ) {
			return $value;
		}
		return self::preset_value( $value, 'spacing' );
	}

	private static function preset_value( $value, $kind ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( self::PRESET_REF, $value, $match ) && $match[1] === $kind ) {
			return 'var(--wp--preset--' . $match[1] . '--' . $match[2] . ')';
		}
		if ( preg_match( self::PRESET_VAR, $value ) && 0 === strpos( $value, 'var(--wp--preset--' . $kind . '--' ) ) {
			return $value;
		}
		return '';
	}
}
