<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Elementor_Cart extends \Elementor\Widget_Base {

	public function get_name() {
		return 'coin-moebius-cart';
	}

	public function get_title() {
		return __( 'Coin Moebius Cart', 'coin-moebius-buy-button' );
	}

	public function get_icon() {
		return 'eicon-cart';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'cart', 'basket', 'coin moebius' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'cart', array( 'label' => __( 'Cart', 'coin-moebius-buy-button' ) ) );
		$this->add_control(
			'label',
			array(
				'label'       => __( 'Cart text', 'coin-moebius-buy-button' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Leave this empty to use the cart text from your store settings.', 'coin-moebius-buy-button' ),
				'default'     => '',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo wp_kses(
			Coin_Moebius_Render::cart_markup( isset( $settings['label'] ) ? (string) $settings['label'] : '' ),
			Coin_Moebius_Render::allowed_html()
		);
	}
}
