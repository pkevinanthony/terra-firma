<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Post_List extends TF_El_Widget {

	const ID = 'post-list';

	protected $styles  = array( 'tf-el-cards' );
	protected $scripts = array( 'tf-el-posts' );

	public function get_icon() {
		return 'eicon-post-list';
	}

	public function get_keywords() {
		return array( 'posts', 'list', 'smart', 'tabs', 'categories', 'news' );
	}

	protected function register_controls() {
		$this->posts_query_controls( 8 );
		$this->section( 'c_layout', __( 'List', 'terra-firma' ) );
		$this->text( 'heading', __( 'Heading', 'terra-firma' ), __( 'Latest posts', 'terra-firma' ) );
		$this->toggle( 'tabs', __( 'Category tabs to filter the list', 'terra-firma' ) );
		$this->text( 'all_label', __( '“All” label', 'terra-firma' ), __( 'All', 'terra-firma' ), array( 'condition' => array( 'tabs' => 'yes' ) ) );
		$this->toggle( 'feature_first', __( 'Show the first post bigger', 'terra-firma' ) );
		$this->toggle( 'numbers', __( 'Number the list', 'terra-firma' ), '' );
		$this->end();
		$this->posts_card_controls( array( 'excerpt' => '', 'more' => '' ) );
	}

	protected function render() {
		$s     = $this->s();
		$posts = self::posts_query( $s );
		if ( ! $posts ) {
			self::nothing_found();
			return;
		}
		$cats  = array();
		$items = '';
		foreach ( $posts as $i => $p ) {
			$t = self::post_term( $p );
			if ( $t ) {
				$cats[ $t[1] ] = $t[0];
			}
			$big    = 0 === $i && self::on( $s, 'feature_first' );
			$items .= '<li class="tf-pl-item' . ( $big ? ' tf-pl-big' : '' ) . '" data-cats="' . esc_attr( $t ? $t[1] : '' ) . '">' . self::post_card( $p, $big ? array_merge( $s, array( 'show_excerpt' => 'yes', 'show_image' => 'yes' ) ) : $s, $big ? 'medium_large' : 'thumbnail', $big ? '' : 'tf-pc-side tf-pc-small' ) . '</li>';
		}
		echo '<div class="tf-pl" data-tf-posts="' . esc_attr( wp_json_encode( array( 'per' => 0 ) ) ) . '">';
		if ( '' !== (string) $s['heading'] || ( self::on( $s, 'tabs' ) && count( $cats ) > 1 ) ) {
			echo '<div class="tf-pl-head">';
			if ( '' !== (string) $s['heading'] ) {
				echo '<h2 class="tf-pl-heading">' . esc_html( $s['heading'] ) . '</h2>';
			}
			if ( self::on( $s, 'tabs' ) && count( $cats ) > 1 ) {
				echo '<div class="tf-pl-tabs" role="group" aria-label="' . esc_attr__( 'Filter by category', 'terra-firma' ) . '"><button type="button" class="tf-pl-tab" data-filter="*" aria-pressed="true">' . esc_html( $s['all_label'] ) . '</button>';
				foreach ( $cats as $slug => $name ) {
					echo '<button type="button" class="tf-pl-tab" data-filter="' . esc_attr( $slug ) . '" aria-pressed="false">' . esc_html( $name ) . '</button>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
		echo '<' . ( self::on( $s, 'numbers' ) ? 'ol class="tf-pl-list tf-pl-num"' : 'ul class="tf-pl-list"' ) . ' aria-live="polite">' . $items . '</' . ( self::on( $s, 'numbers' ) ? 'ol' : 'ul' ) . '></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
