<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Ticker extends TF_El_Widget {

	const ID = 'ticker';

	protected $scripts = array( 'tf-el-ticker' );

	public function get_icon() {
		return 'eicon-posts-ticker';
	}

	public function get_keywords() {
		return array( 'ticker', 'news', 'headlines', 'marquee', 'breaking' );
	}

	protected function register_controls() {
		$this->section( 'c_src', __( 'Headlines', 'terra-firma' ) );
		$this->select( 'source', __( 'From', 'terra-firma' ), array( 'posts' => __( 'Latest posts', 'terra-firma' ), 'custom' => __( 'My own list', 'terra-firma' ) ), 'posts' );
		$this->number( 'count', __( 'How many posts', 'terra-firma' ), 6, array( 'min' => 1, 'max' => 30, 'condition' => array( 'source' => 'posts' ) ) );
		$r = new Repeater();
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Headline', 'terra-firma' ), 'label_block' => true ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control( 'items', array( 'type' => CM::REPEATER, 'fields' => $r->get_controls(), 'title_field' => '{{{ text }}}', 'default' => array( array( 'text' => __( 'Free shipping this week', 'terra-firma' ) ), array( 'text' => __( 'New: online booking', 'terra-firma' ) ) ), 'condition' => array( 'source' => 'custom' ) ) );
		$this->text( 'label', __( 'Label', 'terra-firma' ), __( 'Latest', 'terra-firma' ) );
		$this->select( 'motion', __( 'Movement', 'terra-firma' ), array( 'scroll' => __( 'Scroll continuously', 'terra-firma' ), 'fade' => __( 'One at a time, fading', 'terra-firma' ), 'slide' => __( 'One at a time, sliding up', 'terra-firma' ) ), 'scroll' );
		$this->number( 'speed', __( 'Seconds (per headline, or for one full scroll)', 'terra-firma' ), 4, array( 'min' => 1, 'max' => 120 ) );
		$this->end();
		$this->section( 's_ticker', __( 'Ticker', 'terra-firma' ), 'style' );
		$this->color( 'label_bg', __( 'Label background', 'terra-firma' ), '{{WRAPPER}} .tf-tk-label', 'background-color' );
		$this->color( 'label_color', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-tk-label' );
		$this->color( 'bar_bg', __( 'Bar background', 'terra-firma' ), '{{WRAPPER}} .tf-tk', 'background-color' );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-tk-item, {{WRAPPER}} .tf-tk-item a' );
		$this->typo( 'typo', '{{WRAPPER}} .tf-tk' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$items = array();
		if ( 'custom' === $s['source'] ) {
			foreach ( (array) $s['items'] as $it ) {
				$items[] = array( $it['text'] ?? '', $it['link']['url'] ?? '' );
			}
		} else {
			foreach ( get_posts( array( 'numberposts' => max( 1, (int) $s['count'] ), 'post_status' => 'publish', 'suppress_filters' => false ) ) as $p ) {
				$items[] = array( get_the_title( $p ), get_permalink( $p ) );
			}
		}
		if ( ! $items ) {
			return;
		}
		$motion = in_array( $s['motion'], array( 'scroll', 'fade', 'slide' ), true ) ? $s['motion'] : 'scroll';
		$list   = '';
		foreach ( $items as $it ) {
			$list .= '<li class="tf-tk-item">' . ( $it[1] ? '<a href="' . esc_url( $it[1] ) . '">' . esc_html( $it[0] ) . '</a>' : esc_html( $it[0] ) ) . '</li>';
		}
		echo '<div class="tf-tk tf-tk-' . esc_attr( $motion ) . '" data-tf-ticker="' . esc_attr( wp_json_encode( array( 'motion' => $motion, 'ms' => max( 1, (float) $s['speed'] ) * 1000 ) ) ) . '" style="--tf-tk-speed:' . esc_attr( max( 1, (float) $s['speed'] ) ) . 's">';
		if ( '' !== (string) $s['label'] ) {
			echo '<span class="tf-tk-label">' . esc_html( $s['label'] ) . '</span>';
		}
		echo '<div class="tf-tk-view"><ul class="tf-tk-list">' . $list . '</ul>' . ( 'scroll' === $motion ? '<ul class="tf-tk-list" aria-hidden="true">' . preg_replace( '/<a /', '<a tabindex="-1" ', $list ) . '</ul>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="button" class="tf-tk-pause" aria-label="' . esc_attr__( 'Pause', 'terra-firma' ) . '" data-play="' . esc_attr__( 'Play', 'terra-firma' ) . '" data-pause="' . esc_attr__( 'Pause', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M7 5h4v14H7zm6 0h4v14h-4z"/><path class="i-play" d="M8 5v14l11-7z"/></svg></button></div>';
	}
}
