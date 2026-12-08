<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Breadcrumbs extends TF_El_Widget {

	const ID = 'breadcrumbs';

	public function get_icon() {
		return 'eicon-product-breadcrumbs';
	}

	public function get_keywords() {
		return array( 'breadcrumbs', 'breadcrumb', 'navigation', 'path', 'trail' );
	}

	protected function register_controls() {
		$this->section( 'c_bc', __( 'Breadcrumbs', 'terra-firma' ) );
		$this->text( 'home', __( 'Home label', 'terra-firma' ), __( 'Home', 'terra-firma' ) );
		$this->icon_ctl( 'home_icon', __( 'Home icon', 'terra-firma' ), '' );
		$this->select( 'sep', __( 'Separator', 'terra-firma' ), array( '›' => '›', '/' => '/', '»' => '»', '→' => '→', '·' => '·', '|' => '|' ), '›' );
		$this->toggle( 'current', __( 'Show the current page', 'terra-firma' ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-bc ol', 'left', 'justify-content' );
		$this->end();

		$this->section( 's_bc', __( 'Breadcrumbs', 'terra-firma' ), 'style' );
		$this->typo( 'typo', '{{WRAPPER}} .tf-bc' );
		$this->color( 'link_color', __( 'Link color', 'terra-firma' ), '{{WRAPPER}} .tf-bc a' );
		$this->color( 'link_hcolor', __( 'Link hover color', 'terra-firma' ), '{{WRAPPER}} .tf-bc a:hover, {{WRAPPER}} .tf-bc a:focus-visible' );
		$this->color( 'cur_color', __( 'Current page color', 'terra-firma' ), '{{WRAPPER}} .tf-bc [aria-current]' );
		$this->color( 'sep_color', __( 'Separator color', 'terra-firma' ), '{{WRAPPER}} .tf-bc-sep' );
		$this->end();
	}

	/** The trail for the page being viewed: [ [label, url], … ]; the last has no url. */
	public static function trail( $home ) {
		$t = array( array( $home, home_url( '/' ) ) );
		if ( is_front_page() ) {
			return $t;
		}
		if ( is_home() ) {
			$t[] = array( get_the_title( (int) get_option( 'page_for_posts' ) ), '' );
		} elseif ( is_singular() ) {
			$p = get_queried_object();
			if ( 'post' === $p->post_type ) {
				$cats = get_the_category( $p->ID );
				if ( $cats ) {
					$c = $cats[0];
					foreach ( array_reverse( get_ancestors( $c->term_id, 'category' ) ) as $a ) {
						$t[] = array( get_cat_name( $a ), get_category_link( $a ) );
					}
					$t[] = array( $c->name, get_category_link( $c->term_id ) );
				}
			} elseif ( 'page' !== $p->post_type ) {
				$obj = get_post_type_object( $p->post_type );
				if ( $obj && $obj->has_archive ) {
					$t[] = array( $obj->labels->name, get_post_type_archive_link( $p->post_type ) );
				}
			}
			foreach ( array_reverse( get_post_ancestors( $p ) ) as $a ) {
				$t[] = array( get_the_title( $a ), get_permalink( $a ) );
			}
			$t[] = array( get_the_title( $p ), '' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy ) ) as $a ) {
				$at  = get_term( $a, $term->taxonomy );
				$t[] = array( $at->name, get_term_link( $at ) );
			}
			$t[] = array( $term->name, '' );
		} elseif ( is_post_type_archive() ) {
			$t[] = array( post_type_archive_title( '', false ), '' );
		} elseif ( is_search() ) {
			/* translators: %s: search terms */
			$t[] = array( sprintf( __( 'Search: %s', 'terra-firma' ), get_search_query() ), '' );
		} elseif ( is_404() ) {
			$t[] = array( __( 'Page not found', 'terra-firma' ), '' );
		} elseif ( is_author() ) {
			$t[] = array( get_the_author_meta( 'display_name', (int) get_query_var( 'author' ) ), '' );
		} elseif ( is_date() ) {
			$t[] = array( get_the_archive_title(), '' );
		}
		return $t;
	}

	protected function render() {
		$s     = $this->s();
		$trail = self::trail( (string) $s['home'] );
		if ( ! self::on( $s, 'current' ) && count( $trail ) > 1 ) {
			array_pop( $trail );
		}
		$n = count( $trail );
		echo '<nav class="tf-bc" aria-label="' . esc_attr__( 'Breadcrumb', 'terra-firma' ) . '"><ol>';
		foreach ( $trail as $i => $c ) {
			echo '<li>';
			$label = esc_html( $c[0] );
			if ( 0 === $i && ! empty( $s['home_icon']['value'] ) ) {
				ob_start();
				self::icon( $s['home_icon'] );
				$label = '<span class="tf-bc-home">' . ob_get_clean() . '</span>' . ( '' !== (string) $c[0] ? $label : '<span class="screen-reader-text">' . esc_html__( 'Home', 'terra-firma' ) . '</span>' );
			}
			if ( $i === $n - 1 && self::on( $s, 'current' ) && $n > 1 ) {
				echo '<span aria-current="page">' . $label . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<a href="' . esc_url( $c[1] ? $c[1] : home_url( '/' ) ) . '">' . $label . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $i < $n - 1 ) {
				echo '<span class="tf-bc-sep" aria-hidden="true">' . esc_html( $s['sep'] ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ol></nav>';
	}
}
