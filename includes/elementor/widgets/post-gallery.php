<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

require_once __DIR__ . '/filter-gallery.php';

class TF_El_Post_Gallery extends TF_El_Widget {

	const ID = 'post-gallery';

	protected $scripts = array( 'tf-el-gallery' );

	public function get_icon() {
		return 'eicon-posts-masonry';
	}

	public function get_keywords() {
		return array( 'post', 'gallery', 'portfolio', 'dynamic', 'filter', 'grid' );
	}

	public function get_style_depends() {
		return array( 'tf-el-filter-gallery', 'tf-el-post-gallery' );
	}

	protected function register_controls() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $t ) {
			if ( 'attachment' !== $t->name && 'elementor_library' !== $t->name ) {
				$types[ $t->name ] = $t->labels->name;
			}
		}
		$taxes = array( '' => __( 'None', 'terra-firma' ) );
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $t ) {
			$taxes[ $t->name ] = $t->labels->name . ' (' . $t->name . ')';
		}
		$this->section( 'c_query', __( 'Posts', 'terra-firma' ) );
		$this->select( 'post_type', __( 'Show', 'terra-firma' ), $types ? $types : array( 'post' => __( 'Posts', 'terra-firma' ) ), 'post' );
		$this->select( 'tax', __( 'Filter buttons from', 'terra-firma' ), $taxes, 'category' );
		$this->text( 'terms', __( 'Only these terms (slugs, comma separated; blank = all)', 'terra-firma' ), '' );
		$this->number( 'count', __( 'How many', 'terra-firma' ), 12, array( 'min' => 1, 'max' => 100 ) );
		$this->select( 'orderby', __( 'Order', 'terra-firma' ), array( 'date' => __( 'Newest first', 'terra-firma' ), 'title' => __( 'Title A–Z', 'terra-firma' ), 'menu_order' => __( 'Page order', 'terra-firma' ), 'rand' => __( 'Random', 'terra-firma' ) ), 'date' );
		$this->toggle( 'only_images', __( 'Only posts with a featured image', 'terra-firma' ) );
		$this->toggle( 'exclude_current', __( 'Leave out the page being viewed', 'terra-firma' ) );
		$this->end();

		$this->section( 'c_layout', __( 'Layout', 'terra-firma' ) );
		$this->toggle( 'filters', __( 'Show filter buttons', 'terra-firma' ) );
		$this->text( 'all_label', __( '“All” label', 'terra-firma' ), __( 'All', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'grid' => __( 'Even grid', 'terra-firma' ), 'masonry' => __( 'Masonry', 'terra-firma' ) ), 'grid' );
		$this->add_responsive_control( 'cols', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 8, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-gal' => '--tf-gal-cols: {{VALUE}};' ) ) );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-gal', '--tf-gal-gap', 16, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->select( 'caption', __( 'Title', 'terra-firma' ), array( 'hover' => __( 'Over the image on hover', 'terra-firma' ), 'below' => __( 'Under the image', 'terra-firma' ), 'none' => __( 'Hidden', 'terra-firma' ) ), 'below' );
		$this->number( 'per_page', __( 'Show at first (0 = all, then “Load more”)', 'terra-firma' ), 0, array( 'min' => 0 ) );
		$this->text( 'more_label', __( '“Load more” label', 'terra-firma' ), __( 'Load more', 'terra-firma' ) );
		$this->end();

		$this->section( 's_items', __( 'Images', 'terra-firma' ), 'style' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-gal-media', 'border-radius', 8, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->color( 'cap_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-gal-cap' );
		$this->typo( 'cap_typo', '{{WRAPPER}} .tf-gal-cap', __( 'Title typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$tax  = sanitize_key( (string) $s['tax'] );
		$args = array(
			'post_type'           => sanitize_key( (string) $s['post_type'] ),
			'posts_per_page'      => max( 1, min( 100, (int) $s['count'] ) ),
			'orderby'             => in_array( $s['orderby'], array( 'date', 'title', 'menu_order', 'rand' ), true ) ? $s['orderby'] : 'date',
			'order'               => 'date' === $s['orderby'] ? 'DESC' : 'ASC',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		$terms = array_filter( array_map( 'sanitize_title', explode( ',', (string) $s['terms'] ) ) );
		if ( $tax && $terms && taxonomy_exists( $tax ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => $terms ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( self::on( $s, 'only_images' ) ) {
			$args['meta_query'] = array( array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( self::on( $s, 'exclude_current' ) && is_singular() ) {
			$args['post__not_in'] = array( get_queried_object_id() );
		}
		$q    = new WP_Query( $args );
		$cats = array();
		$html = '';
		foreach ( $q->posts as $i => $p ) {
			$list = array();
			if ( $tax && taxonomy_exists( $tax ) ) {
				foreach ( (array) get_the_terms( $p, $tax ) as $t ) {
					if ( $t && ! is_wp_error( $t ) ) {
						$list[]               = $t->name;
						$cats[ $t->slug ] = $t->name;
					}
				}
			}
			$img   = get_the_post_thumbnail( $p, 'large', array( 'class' => 'tf-gal-img', 'alt' => 'none' === $s['caption'] ? get_the_title( $p ) : '' ) );
			$html .= TF_El_Filter_Gallery::item( $this, $i, $img, '', get_the_title( $p ), $list, array( 'url' => get_permalink( $p ) ), '', '', $s['caption'] );
		}
		if ( ! $q->posts ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-gal-none">' . esc_html__( 'No posts match these settings yet.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		echo '<div class="tf-gal tf-gal-' . esc_attr( 'masonry' === $s['layout'] ? 'masonry' : 'grid' ) . ' tf-gal-cap-' . esc_attr( $s['caption'] ) . '" data-tf-gallery="' . esc_attr( wp_json_encode( array( 'per' => max( 0, (int) $s['per_page'] ) ) ) ) . '">';
		if ( self::on( $s, 'filters' ) ) {
			echo TF_El_Filter_Gallery::filter_bar( $cats, $s['all_label'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="tf-gal-items" aria-live="polite">' . $html . '</div><div class="tf-gal-more-wrap" hidden><button type="button" class="tf-gal-more">' . esc_html( $s['more_label'] ) . '</button></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
