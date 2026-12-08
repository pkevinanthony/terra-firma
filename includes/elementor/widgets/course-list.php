<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Course_List extends TF_El_Widget {

	const ID = 'course-list';

	protected $styles = array( 'tf-el-cards' );

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	public function get_keywords() {
		return array( 'learndash', 'courses', 'lms', 'course list', 'lessons', 'progress' );
	}

	protected function register_controls() {
		$cats = array();
		foreach ( array( 'ld_course_category', 'ld_course_tag' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 200 ) ) as $t ) {
					if ( is_object( $t ) ) {
						$cats[ $tax . ':' . $t->slug ] = $t->name;
					}
				}
			}
		}
		$this->section( 'c_courses', __( 'Courses', 'terra-firma' ) );
		$this->add_control( 'cats', array( 'label' => __( 'Only these categories', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $cats, 'default' => array() ) );
		$this->select( 'show', __( 'Which', 'terra-firma' ), array( 'all' => __( 'All courses', 'terra-firma' ), 'mine' => __( 'Courses the visitor is enrolled in', 'terra-firma' ), 'not_mine' => __( 'Courses the visitor hasn’t started', 'terra-firma' ) ), 'all' );
		$this->number( 'count', __( 'How many', 'terra-firma' ), 6, array( 'min' => 1, 'max' => 60 ) );
		$this->select( 'orderby', __( 'Order', 'terra-firma' ), array( 'menu_order' => __( 'Course order', 'terra-firma' ), 'date' => __( 'Newest first', 'terra-firma' ), 'title' => __( 'Title A–Z', 'terra-firma' ) ), 'menu_order' );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 5, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-cl' => '--tf-cl-cols: {{VALUE}};' ) ) );
		$this->toggle( 'show_excerpt', __( 'Short description', 'terra-firma' ) );
		$this->toggle( 'show_price', __( 'Price or “Free”', 'terra-firma' ) );
		$this->toggle( 'show_progress', __( 'Progress bar for enrolled visitors', 'terra-firma' ) );
		$this->text( 'start', __( 'Button for a new course', 'terra-firma' ), __( 'View course', 'terra-firma' ) );
		$this->text( 'continue', __( 'Button for an enrolled course', 'terra-firma' ), __( 'Continue', 'terra-firma' ) );
		$this->text( 'empty', __( 'Text when there are none', 'terra-firma' ), __( 'No courses to show yet.', 'terra-firma' ) );
		$this->end();
		$this->section( 's_cl', __( 'Cards', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-pc' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-cl', '--tf-pc-accent' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-pc-title', __( 'Title typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$uid  = get_current_user_id();
		$args = array( 'post_type' => 'sfwd-courses', 'post_status' => 'publish', 'posts_per_page' => max( 1, min( 60, (int) $s['count'] ) ), 'orderby' => in_array( $s['orderby'], array( 'menu_order', 'date', 'title' ), true ) ? $s['orderby'] : 'menu_order', 'no_found_rows' => true );
		$args['order'] = 'date' === $args['orderby'] ? 'DESC' : 'ASC';
		$taxq          = array();
		foreach ( (array) $s['cats'] as $c ) {
			list( $tax, $slug ) = array_pad( explode( ':', (string) $c, 2 ), 2, '' );
			if ( taxonomy_exists( $tax ) && '' !== $slug ) {
				$taxq[] = array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => array( sanitize_title( $slug ) ) );
			}
		}
		if ( $taxq ) {
			$args['tax_query'] = array_merge( array( 'relation' => 'OR' ), $taxq ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$mine = $uid && function_exists( 'learndash_user_get_enrolled_courses' ) ? array_map( 'intval', (array) learndash_user_get_enrolled_courses( $uid ) ) : array();
		if ( 'mine' === $s['show'] ) {
			if ( ! $mine ) {
				echo '<p class="tf-cl-empty">' . esc_html( $s['empty'] ) . '</p>';
				return;
			}
			$args['post__in'] = $mine;
		} elseif ( 'not_mine' === $s['show'] && $mine ) {
			$args['post__not_in'] = $mine;
		}
		$courses = get_posts( $args );
		if ( ! $courses ) {
			echo '<p class="tf-cl-empty">' . esc_html( $s['empty'] ) . '</p>';
			return;
		}
		echo '<ul class="tf-cl">';
		foreach ( $courses as $c ) {
			$enrolled = in_array( (int) $c->ID, $mine, true );
			$url      = get_permalink( $c );
			echo '<li><article class="tf-pc tf-cl-card">';
			if ( has_post_thumbnail( $c ) ) {
				echo '<a class="tf-pc-img" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . get_the_post_thumbnail( $c, 'medium_large' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<div class="tf-pc-body">';
			if ( self::on( $s, 'show_price' ) && function_exists( 'learndash_get_course_price' ) ) {
				$pr = learndash_get_course_price( $c->ID );
				$lb = in_array( $pr['type'] ?? '', array( 'open', 'free' ), true ) || empty( $pr['price'] ) ? __( 'Free', 'terra-firma' ) : (string) $pr['price'];
				echo '<span class="tf-cl-price">' . esc_html( $enrolled ? __( 'Enrolled', 'terra-firma' ) : $lb ) . '</span>';
			}
			echo '<h3 class="tf-pc-title"><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $c ) ) . '</a></h3>';
			if ( self::on( $s, 'show_excerpt' ) ) {
				$ex = has_excerpt( $c ) ? $c->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $c->post_content ) ), 20 );
				if ( '' !== trim( $ex ) ) {
					echo '<p class="tf-pc-excerpt">' . esc_html( $ex ) . '</p>';
				}
			}
			if ( $enrolled && self::on( $s, 'show_progress' ) && function_exists( 'learndash_course_progress' ) ) {
				$pg  = learndash_course_progress( array( 'course_id' => $c->ID, 'user_id' => $uid, 'array' => true ) );
				$pct = max( 0, min( 100, (int) ( $pg['percentage'] ?? 0 ) ) );
				/* translators: %d: percent complete */
				echo '<div class="tf-cl-progress"><span class="tf-cl-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $pct . '" aria-label="' . esc_attr__( 'Course progress', 'terra-firma' ) . '"><span style="width:' . (int) $pct . '%"></span></span><span class="tf-cl-pct">' . esc_html( sprintf( __( '%d%% complete', 'terra-firma' ), $pct ) ) . '</span></div>';
			}
			echo '<a class="tf-cl-btn" href="' . esc_url( $url ) . '">' . esc_html( $enrolled ? $s['continue'] : $s['start'] ) . '<span class="screen-reader-text">: ' . esc_html( get_the_title( $c ) ) . '</span></a>';
			echo '</div></article></li>';
		}
		echo '</ul>';
	}
}
