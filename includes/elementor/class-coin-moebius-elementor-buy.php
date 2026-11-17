<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Coin_Moebius_Elementor_Buy extends \Elementor\Widget_Base {

	public function get_name() {
		return 'coin-moebius-buy';
	}

	public function get_title() {
		return __( 'Coin Moebius Buy Button', 'coin-moebius-buy-button' );
	}

	public function get_icon() {
		return 'eicon-cart-medium';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'buy', 'payment', 'checkout', 'coin moebius' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'button', array( 'label' => __( 'Button', 'coin-moebius-buy-button' ) ) );
		$this->add_control(
			'product',
			array(
				'label'   => __( 'Product', 'coin-moebius-buy-button' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => Coin_Moebius_Elementor::product_options(),
				'default' => '',
			)
		);
		$this->add_control(
			'label',
			array(
				'label'       => __( 'Button text', 'coin-moebius-buy-button' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Leave this empty to show the word Buy.', 'coin-moebius-buy-button' ),
				'default'     => '',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$markup   = Coin_Moebius_Render::buy_markup(
			isset( $settings['product'] ) ? (string) $settings['product'] : '',
			isset( $settings['label'] ) ? (string) $settings['label'] : ''
		);
		if ( '' === $markup && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo esc_html__( 'Choose a product for this buy button.', 'coin-moebius-buy-button' );
			return;
		}
		echo wp_kses( $markup, Coin_Moebius_Render::allowed_html() );
	}
}
