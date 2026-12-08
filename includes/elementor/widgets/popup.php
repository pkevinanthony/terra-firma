<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Popup extends TF_El_Widget {

	const ID = 'popup';

	protected $scripts = array( 'tf-el-dialog' );

	public function get_icon() {
		return 'eicon-lightbox';
	}

	public function get_keywords() {
		return array( 'lightbox', 'popup', 'modal', 'dialog', 'video', 'exit intent' );
	}

	protected function register_controls() {
		$this->section( 'c_trigger', __( 'Opens when', 'terra-firma' ) );
		$this->select( 'trigger', __( 'Trigger', 'terra-firma' ), array( 'button' => __( 'A button is clicked', 'terra-firma' ), 'image' => __( 'An image is clicked', 'terra-firma' ), 'text' => __( 'A text link is clicked', 'terra-firma' ), 'load' => __( 'The page has been open a while', 'terra-firma' ), 'scroll' => __( 'Visitor scrolls down the page', 'terra-firma' ), 'exit' => __( 'Visitor is about to leave (desktop)', 'terra-firma' ) ), 'button' );
		$this->text( 'trigger_text', __( 'Button or link text', 'terra-firma' ), __( 'Watch the video', 'terra-firma' ), array( 'condition' => array( 'trigger' => array( 'button', 'text' ) ) ) );
		$this->icon_ctl( 'trigger_icon', __( 'Icon', 'terra-firma' ), 'fas fa-play', array( 'condition' => array( 'trigger' => array( 'button', 'text' ) ) ) );
		$this->media( 'trigger_image', __( 'Image', 'terra-firma' ), array( 'condition' => array( 'trigger' => 'image' ) ) );
		$this->number( 'delay', __( 'After (seconds)', 'terra-firma' ), 5, array( 'min' => 0, 'condition' => array( 'trigger' => 'load' ) ) );
		$this->number( 'percent', __( 'After scrolling (% of the page)', 'terra-firma' ), 50, array( 'min' => 1, 'max' => 100, 'condition' => array( 'trigger' => 'scroll' ) ) );
		$this->number( 'days', __( 'Don’t show again to the same visitor for (days, 0 = every visit)', 'terra-firma' ), 7, array( 'min' => 0, 'condition' => array( 'trigger' => array( 'load', 'scroll', 'exit' ) ) ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-pop-trigger-wrap', 'left' );
		$this->end();

		$this->section( 'c_content', __( 'Shows', 'terra-firma' ) );
		$this->select( 'type', __( 'Content', 'terra-firma' ), array( 'video' => __( 'A video', 'terra-firma' ), 'image' => __( 'An image', 'terra-firma' ), 'text' => __( 'Text', 'terra-firma' ), 'template' => __( 'A saved template (e.g. a form)', 'terra-firma' ) ), 'video' );
		$this->text( 'video', __( 'Video URL (YouTube, Vimeo or .mp4)', 'terra-firma' ), 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', array( 'condition' => array( 'type' => 'video' ) ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ), array( 'condition' => array( 'type' => 'image' ) ) );
		$this->text( 'title', __( 'Title (also read out by screen readers)', 'terra-firma' ), __( 'Popup', 'terra-firma' ) );
		$this->toggle( 'show_title', __( 'Show the title', 'terra-firma' ), '' );
		$this->editor( 'text', __( 'Text', 'terra-firma' ), __( 'Your message here.', 'terra-firma' ), array( 'condition' => array( 'type' => 'text' ) ) );
		$this->add_control( 'template', array( 'label' => __( 'Template', 'terra-firma' ), 'type' => CM::SELECT, 'options' => self::templates(), 'default' => '', 'condition' => array( 'type' => 'template' ) ) );
		$this->toggle( 'close_outside', __( 'Close when clicking outside', 'terra-firma' ) );
		$this->end();

		$this->section( 's_trigger', __( 'Button', 'terra-firma' ), 'style', array( 'trigger' => 'button' ) );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-pop-btn' );
		$this->end();
		$this->section( 's_box', __( 'Popup', 'terra-firma' ), 'style' );
		$this->slider( 'width', __( 'Width', 'terra-firma' ), '{{WRAPPER}} .tf-pop', '--tf-pop-w', 720, array( 'px' => array( 'min' => 240, 'max' => 1600 ) ) );
		$this->color( 'overlay', __( 'Overlay', 'terra-firma' ), '{{WRAPPER}} .tf-pop', '--tf-pop-overlay' );
		$this->box( 'box', '{{WRAPPER}} .tf-pop-box' );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$id   = 'tf-pop-' . $this->get_id();
		$auto = in_array( $s['trigger'], array( 'load', 'scroll', 'exit' ), true );
		$cfg  = array( 'auto' => $auto ? $s['trigger'] : '', 'delay' => max( 0, (float) $s['delay'] ), 'percent' => max( 1, min( 100, (int) $s['percent'] ) ), 'days' => max( 0, (int) $s['days'] ), 'key' => 'tfpop_' . $this->get_id(), 'outside' => self::on( $s, 'close_outside' ), 'edit' => \Elementor\Plugin::$instance->editor->is_edit_mode() );
		echo '<div class="tf-pop-root" data-tf-dialog="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		if ( ! $auto ) {
			echo '<div class="tf-pop-trigger-wrap">';
			$attrs = 'data-tf-open aria-haspopup="dialog" aria-controls="' . esc_attr( $id ) . '"';
			if ( 'image' === $s['trigger'] ) {
				$img = self::image( $s['trigger_image'], 'large' );
				echo '<button type="button" class="tf-pop-imgbtn" ' . $attrs . ' aria-label="' . esc_attr( $s['title'] ) . '">' . ( $img ? $img : esc_html( $s['title'] ) ) . '<span class="tf-pop-play" aria-hidden="true"></span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<button type="button" class="' . ( 'text' === $s['trigger'] ? 'tf-pop-link' : 'tf-pop-btn' ) . '" ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				self::icon( $s['trigger_icon'] );
				echo '<span>' . esc_html( $s['trigger_text'] ) . '</span></button>';
			}
			echo '</div>';
		} elseif ( $cfg['edit'] ) {
			echo '<p class="tf-pop-note">' . esc_html__( 'Popup: opens automatically for visitors. Shown here so you can design it.', 'terra-firma' ) . ' <button type="button" data-tf-open>' . esc_html__( 'Preview', 'terra-firma' ) . '</button></p>';
		}
		echo '<dialog class="tf-pop tf-pop-' . esc_attr( $s['type'] ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-t' ) . '"><div class="tf-pop-box">';
		echo '<h2 class="tf-pop-title' . ( self::on( $s, 'show_title' ) ? '' : ' screen-reader-text' ) . '" id="' . esc_attr( $id . '-t' ) . '">' . esc_html( $s['title'] ) . '</h2>';
		if ( 'video' === $s['type'] ) {
			$v = self::video_embed( $s['video'], true );
			if ( $v && 'iframe' === $v['type'] ) {
				// The address is only filled in when the popup opens, so nothing loads (or plays) before then.
				echo '<div class="tf-pop-media"><iframe data-src="' . esc_url( $v['src'] ) . '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="' . esc_attr( $s['title'] ) . '"></iframe></div>';
			} elseif ( $v ) {
				echo '<div class="tf-pop-media"><video data-src="' . esc_url( $v['src'] ) . '" controls playsinline preload="none"></video></div>';
			}
		} elseif ( 'image' === $s['type'] ) {
			echo self::image( $s['image'], 'full', 'tf-pop-img' ); // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'template' === $s['type'] ) {
			echo '<div class="tf-pop-content">' . self::panel_content( 'template', '', $s['template'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo '<div class="tf-pop-content">' . self::panel_content( 'text', $s['text'], '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><button type="button" class="tf-pop-close" data-tf-close aria-label="' . esc_attr__( 'Close', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z"/></svg></button></dialog></div>';
	}
}
