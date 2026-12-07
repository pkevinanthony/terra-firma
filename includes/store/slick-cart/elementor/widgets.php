<?php
defined( 'ABSPATH' ) || exit;

class Slick_Widget_Product_Page extends Slick_Widget_Base {
	public function get_name(): string { return 'slick-product-page'; }
	public function get_title(): string { return __( 'Slick Product Page (all-in-one)', 'terra-firma' ); }
	public function get_icon(): string { return 'eicon-single-product'; }

	protected function register_controls(): void {
		$this->product_source_controls();
		$this->gallery_controls();
		$this->buybox_controls();
		$this->details_controls();
		$this->pairs_controls( true );
		$this->style_controls();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->with_product( $this->current_product(), function ( $p ) use ( $s ) {
			return Slick_Product::page( $p, array(
				'gallery'    => $this->gallery_args( $s ),
				'buybox'     => $this->buybox_args( $s ),
				'details'    => $this->details_args( $s ),
				'pairs'      => $this->pairs_args( $s ),
				'show_pairs' => $this->yes( $s, 'p_show' ),
			) );
		} );
	}
}

class Slick_Widget_Gallery extends Slick_Widget_Base {
	public function get_name(): string { return 'slick-product-gallery'; }
	public function get_title(): string { return __( 'Slick Product Gallery', 'terra-firma' ); }
	public function get_icon(): string { return 'eicon-product-images'; }

	protected function register_controls(): void {
		$this->product_source_controls();
		$this->gallery_controls();
		$this->style_controls( false );
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->with_product( $this->current_product(), function ( $p ) use ( $s ) {
			return Slick_Product::gallery( $p, $this->gallery_args( $s ) );
		} );
	}
}

class Slick_Widget_Buybox extends Slick_Widget_Base {
	public function get_name(): string { return 'slick-product-buybox'; }
	public function get_title(): string { return __( 'Slick Buy Box', 'terra-firma' ); }
	public function get_icon(): string { return 'eicon-product-add-to-cart'; }

	protected function register_controls(): void {
		$this->product_source_controls();
		$this->buybox_controls();
		$this->style_controls();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->with_product( $this->current_product(), function ( $p ) use ( $s ) {
			return Slick_Product::buybox( $p, $this->buybox_args( $s ) );
		} );
	}
}

class Slick_Widget_Details extends Slick_Widget_Base {
	public function get_name(): string { return 'slick-product-details'; }
	public function get_title(): string { return __( 'Slick Product Details', 'terra-firma' ); }
	public function get_icon(): string { return 'eicon-accordion'; }

	protected function register_controls(): void {
		$this->product_source_controls();
		$this->details_controls();
		$this->style_controls( false );
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->with_product( $this->current_product(), function ( $p ) use ( $s ) {
			return Slick_Product::details( $p, $this->details_args( $s ) );
		} );
	}
}

class Slick_Widget_Pairs extends Slick_Widget_Base {
	public function get_name(): string { return 'slick-product-pairs'; }
	public function get_title(): string { return __( 'Slick Pairs Well With', 'terra-firma' ); }
	public function get_icon(): string { return 'eicon-products'; }

	protected function register_controls(): void {
		$this->product_source_controls();
		$this->pairs_controls();
		$this->style_controls();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->with_product( $this->current_product(), function ( $p ) use ( $s ) {
			return Slick_Product::pairs( $p, $this->pairs_args( $s ) );
		} );
	}
}
