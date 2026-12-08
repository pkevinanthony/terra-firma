<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Docs_Categories extends TF_El_Widget {

	const ID = 'docs-categories';

	public function get_icon() {
		return 'eicon-folder-o';
	}

	public function get_keywords() {
		return array( 'docs', 'betterdocs', 'knowledge base', 'categories', 'help', 'faq' );
	}

	protected function register_controls() {
		$this->section( 'c_docs', __( 'Categories', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'grid' => __( 'Grid: each category lists its articles', 'terra-firma' ), 'box' => __( 'Boxes: icon, name and count', 'terra-firma' ) ), 'grid' );
		$this->toggle( 'top_only', __( 'Top-level categories only', 'terra-firma' ) );
		$this->number( 'count', __( 'How many categories', 'terra-firma' ), 9, array( 'min' => 1, 'max' => 60 ) );
		$this->number( 'per_cat', __( 'Articles under each', 'terra-firma' ), 5, array( 'min' => 1, 'max' => 30, 'condition' => array( 'layout' => 'grid' ) ) );
		$this->toggle( 'show_count', __( 'Article count', 'terra-firma' ) );
		$this->text( 'more', __( '“See all” text', 'terra-firma' ), __( 'See all', 'terra-firma' ), array( 'condition' => array( 'layout' => 'grid' ) ) );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 5, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-dc' => '--tf-dc-cols: {{VALUE}};' ) ) );
		$this->end();
		$this->section( 's_docs', __( 'Boxes', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-dc-item' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-dc', '--tf-dc-accent' );
		$this->typo( 'name_typo', '{{WRAPPER}} .tf-dc-name', __( 'Name typography', 'terra-firma' ) );
		$this->end();
	}

	private static function icon_for( $term ) {
		$id = (int) get_term_meta( $term->term_id, 'doc_category_image-id', true );
		if ( $id ) {
			return wp_get_attachment_image( $id, 'thumbnail', false, array( 'class' => 'tf-dc-icon', 'alt' => '' ) );
		}
		return '<svg class="tf-dc-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H10l2 2h7.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z" fill="none" stroke="currentColor" stroke-width="1.7"/></svg>';
	}

	protected function render() {
		$s    = $this->s();
		$args = array( 'taxonomy' => 'doc_category', 'hide_empty' => true, 'number' => max( 1, (int) $s['count'] ), 'orderby' => 'meta_value_num', 'meta_key' => 'doc_category_order', 'order' => 'ASC' ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( self::on( $s, 'top_only' ) ) {
			$args['parent'] = 0;
		}
		$terms = get_terms( $args );
		if ( ! $terms || is_wp_error( $terms ) ) {
			unset( $args['orderby'], $args['meta_key'], $args['order'] );
			$terms = get_terms( $args );
		}
		if ( ! $terms || is_wp_error( $terms ) ) {
			return;
		}
		$grid = 'box' !== $s['layout'];
		echo '<ul class="tf-dc tf-dc-' . ( $grid ? 'grid' : 'box' ) . '">';
		foreach ( $terms as $t ) {
			$url = get_term_link( $t );
			/* translators: %s: number of articles */
			$cnt = sprintf( _n( '%s article', '%s articles', (int) $t->count, 'terra-firma' ), number_format_i18n( (int) $t->count ) );
			if ( ! $grid ) {
				echo '<li class="tf-dc-item"><a href="' . esc_url( $url ) . '">' . self::icon_for( $t ) . '<span class="tf-dc-name">' . esc_html( $t->name ) . '</span>' . ( self::on( $s, 'show_count' ) ? '<span class="tf-dc-count">' . esc_html( $cnt ) . '</span>' : '' ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				continue;
			}
			$docs = get_posts( array( 'post_type' => 'docs', 'post_status' => 'publish', 'posts_per_page' => max( 1, (int) $s['per_cat'] ), 'orderby' => 'menu_order title', 'order' => 'ASC', 'no_found_rows' => true, 'tax_query' => array( array( 'taxonomy' => 'doc_category', 'field' => 'term_id', 'terms' => $t->term_id, 'include_children' => false ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			echo '<li class="tf-dc-item"><div class="tf-dc-head">' . self::icon_for( $t ) . '<h3 class="tf-dc-name"><a href="' . esc_url( $url ) . '">' . esc_html( $t->name ) . '</a></h3>' . ( self::on( $s, 'show_count' ) ? '<span class="tf-dc-count">' . esc_html( $cnt ) . '</span>' : '' ) . '</div><ul class="tf-dc-docs">'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $docs as $d ) {
				echo '<li><a href="' . esc_url( get_permalink( $d ) ) . '">' . esc_html( get_the_title( $d ) ) . '</a></li>';
			}
			echo '</ul>';
			if ( '' !== (string) $s['more'] && (int) $t->count > count( $docs ) ) {
				echo '<a class="tf-dc-more" href="' . esc_url( $url ) . '">' . esc_html( $s['more'] ) . '<span class="screen-reader-text"> ' . esc_html( $t->name ) . '</span> →</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}
}
