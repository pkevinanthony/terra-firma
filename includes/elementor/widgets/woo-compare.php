<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Woo_Compare extends TF_El_Widget {

	const ID = 'woo-compare';

	protected $styles  = array( 'tf-el-wc' );
	protected $scripts = array( 'tf-el-wcompare' );

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'compare', 'comparison', 'products', 'table' );
	}

	protected function register_controls() {
		$this->product_query_controls( 3 );
		$this->section( 'c_rows', __( 'Rows', 'terra-firma' ) );
		$rows = array( 'image' => __( 'Image', 'terra-firma' ), 'price' => __( 'Price', 'terra-firma' ), 'rating' => __( 'Rating', 'terra-firma' ), 'stock' => __( 'Availability', 'terra-firma' ), 'description' => __( 'Short description', 'terra-firma' ), 'sku' => __( 'SKU', 'terra-firma' ), 'weight' => __( 'Weight', 'terra-firma' ), 'dimensions' => __( 'Dimensions', 'terra-firma' ), 'attributes' => __( 'Attributes (size, color…)', 'terra-firma' ), 'button' => __( 'Add to cart', 'terra-firma' ) );
		$this->add_control( 'rows', array( 'label' => __( 'Show', 'terra-firma' ), 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'options' => $rows, 'default' => array( 'image', 'price', 'rating', 'stock', 'attributes', 'button' ) ) );
		$this->toggle( 'diff', __( '“Show only differences” switch', 'terra-firma' ) );
		$this->text( 'diff_label', __( 'Switch text', 'terra-firma' ), __( 'Show only differences', 'terra-firma' ), array( 'condition' => array( 'diff' => 'yes' ) ) );
		$this->end();
		$this->section( 's_cmp', __( 'Table', 'terra-firma' ), 'style' );
		$this->color( 'line', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-wcx', '--tf-wcx-line' );
		$this->color( 'label_bg', __( 'Label column background', 'terra-firma' ), '{{WRAPPER}} .tf-wcx', '--tf-wcx-label' );
		$this->typo( 'name_typo', '{{WRAPPER}} .tf-wcx-name', __( 'Name typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'wcbtn', '{{WRAPPER}} .tf-wc-btn' );
		$this->end();
	}

	protected function render() {
		$s  = $this->s();
		$ps = self::products_query( $s );
		if ( ! $ps ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-wc-empty">' . esc_html__( 'Choose the products to compare.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$show  = array_flip( (array) $s['rows'] );
		$attrs = array();
		if ( isset( $show['attributes'] ) ) {
			foreach ( $ps as $p ) {
				foreach ( $p->get_attributes() as $key => $a ) {
					if ( is_object( $a ) && $a->get_visible() ) {
						$attrs[ $key ] = wc_attribute_label( $a->get_name(), $p );
					}
				}
			}
		}
		$row = function ( $label, $cells, $key ) {
			$same = count( array_unique( array_map( 'wp_strip_all_tags', $cells ) ) ) < 2;
			$h    = '<tr class="tf-wcx-' . esc_attr( $key ) . ( $same ? ' is-same' : '' ) . '"><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( $cells as $c ) {
				$h .= '<td>' . $c . '</td>';
			}
			return $h . '</tr>';
		};
		echo '<div class="tf-wcx" data-tf-wcompare>';
		if ( self::on( $s, 'diff' ) && count( $ps ) > 1 ) {
			echo '<label class="tf-wcx-diff"><input type="checkbox" /> <span>' . esc_html( $s['diff_label'] ) . '</span></label>';
		}
		echo '<div class="tf-wcx-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Product comparison', 'terra-firma' ) . '"><table style="--tf-wcx-n:' . count( $ps ) . '"><thead><tr><td class="tf-wcx-corner"></td>';
		foreach ( $ps as $p ) {
			echo '<th scope="col">';
			if ( isset( $show['image'] ) ) {
				echo '<a class="tf-wcx-img" href="' . esc_url( $p->get_permalink() ) . '" tabindex="-1" aria-hidden="true">' . $p->get_image( 'woocommerce_thumbnail' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<a class="tf-wcx-name" href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $p->get_name() ) . '</a></th>';
		}
		echo '</tr></thead><tbody>';
		$out = '';
		if ( isset( $show['price'] ) ) {
			$out .= $row( __( 'Price', 'terra-firma' ), array_map( function ( $p ) { return '<span class="tf-wc-price">' . wp_kses_post( $p->get_price_html() ) . '</span>'; }, $ps ), 'price' );
		}
		if ( isset( $show['rating'] ) ) {
			$out .= $row( __( 'Rating', 'terra-firma' ), array_map( function ( $p ) { return $p->get_average_rating() > 0 ? self::stars( $p->get_average_rating() ) . ' <span class="tf-wcx-n">(' . (int) $p->get_review_count() . ')</span>' : '–'; }, $ps ), 'rating' );
		}
		if ( isset( $show['stock'] ) ) {
			$out .= $row( __( 'Availability', 'terra-firma' ), array_map( function ( $p ) { return $p->is_in_stock() ? '<span class="tf-wcx-in">' . esc_html__( 'In stock', 'terra-firma' ) . '</span>' : '<span class="tf-wcx-out">' . esc_html__( 'Out of stock', 'terra-firma' ) . '</span>'; }, $ps ), 'stock' );
		}
		if ( isset( $show['description'] ) ) {
			$out .= $row( __( 'Description', 'terra-firma' ), array_map( function ( $p ) { return esc_html( wp_trim_words( wp_strip_all_tags( $p->get_short_description() ), 25 ) ); }, $ps ), 'description' );
		}
		if ( isset( $show['sku'] ) ) {
			$out .= $row( __( 'SKU', 'terra-firma' ), array_map( function ( $p ) { return esc_html( $p->get_sku() ? $p->get_sku() : '–' ); }, $ps ), 'sku' );
		}
		if ( isset( $show['weight'] ) ) {
			$out .= $row( __( 'Weight', 'terra-firma' ), array_map( function ( $p ) { return esc_html( $p->has_weight() ? wc_format_weight( $p->get_weight() ) : '–' ); }, $ps ), 'weight' );
		}
		if ( isset( $show['dimensions'] ) ) {
			$out .= $row( __( 'Dimensions', 'terra-firma' ), array_map( function ( $p ) { return esc_html( $p->has_dimensions() ? wc_format_dimensions( $p->get_dimensions( false ) ) : '–' ); }, $ps ), 'dimensions' );
		}
		foreach ( $attrs as $key => $label ) {
			$out .= $row( $label, array_map( function ( $p ) use ( $key ) { $v = $p->get_attribute( $key ); return '' !== $v ? esc_html( $v ) : '–'; }, $ps ), 'attr' );
		}
		if ( isset( $show['button'] ) ) {
			$cells = array_map( function ( $p ) { return self::add_to_cart( $p ); }, $ps );
			$out  .= '<tr class="tf-wcx-buy"><th scope="row"><span class="screen-reader-text">' . esc_html__( 'Buy', 'terra-firma' ) . '</span></th><td>' . implode( '</td><td>', $cells ) . '</td></tr>';
		}
		echo $out . '</tbody></table></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
