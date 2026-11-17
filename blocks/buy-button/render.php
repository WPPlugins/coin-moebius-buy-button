<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$coin_moebius_markup = Coin_Moebius_Render::buy_markup(
	isset( $attributes['product'] ) ? (string) $attributes['product'] : '',
	isset( $attributes['label'] ) ? (string) $attributes['label'] : ''
);

if ( '' !== $coin_moebius_markup ) {
	printf(
		'<div %1$s>%2$s</div>',
		wp_kses_data( get_block_wrapper_attributes() ),
		wp_kses( $coin_moebius_markup, Coin_Moebius_Render::allowed_html() )
	);
}
