<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Sticky_Video extends TF_El_Widget {

	const ID = 'sticky-video';

	protected $scripts = array( 'tf-el-video' );

	public function get_icon() {
		return 'eicon-youtube';
	}

	public function get_keywords() {
		return array( 'video', 'sticky', 'youtube', 'vimeo', 'floating' );
	}

	protected function register_controls() {
		$this->section( 'c_video', __( 'Video', 'terra-firma' ) );
		$this->text( 'url', __( 'Video URL (YouTube, Vimeo or .mp4)', 'terra-firma' ), 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' );
		$this->text( 'title', __( 'Title (for screen readers)', 'terra-firma' ), __( 'Video', 'terra-firma' ) );
		$this->media( 'cover', __( 'Cover image (optional; YouTube has its own)', 'terra-firma' ) );
		$this->toggle( 'sticky', __( 'Keep playing in a corner when scrolled away', 'terra-firma' ) );
		$this->select( 'corner', __( 'Corner', 'terra-firma' ), array( 'br' => __( 'Bottom right', 'terra-firma' ), 'bl' => __( 'Bottom left', 'terra-firma' ), 'tr' => __( 'Top right', 'terra-firma' ), 'tl' => __( 'Top left', 'terra-firma' ) ), 'br', array( 'condition' => array( 'sticky' => 'yes' ) ) );
		$this->slider( 'float_w', __( 'Corner video width', 'terra-firma' ), '{{WRAPPER}} .tf-sv', '--tf-sv-w', 320, array( 'px' => array( 'min' => 200, 'max' => 640 ) ) );
		$this->add_control( 'ratio', array( 'label' => __( 'Shape', 'terra-firma' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( '16/9' => '16:9', '4/3' => '4:3', '1/1' => __( 'Square', 'terra-firma' ), '9/16' => __( 'Vertical 9:16', 'terra-firma' ) ), 'default' => '16/9', 'selectors' => array( '{{WRAPPER}} .tf-sv' => '--tf-sv-ratio: {{VALUE}};' ) ) );
		$this->end();
		$this->section( 's_video', __( 'Video', 'terra-firma' ), 'style' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-sv-frame', 'border-radius', 10, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->color( 'play_bg', __( 'Play button color', 'terra-firma' ), '{{WRAPPER}} .tf-sv', '--tf-sv-play' );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		$v = self::video_embed( $s['url'], true );
		if ( ! $v ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p>' . esc_html__( 'Add a YouTube, Vimeo or .mp4 address.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$cover = self::image_url( $s['cover'], 'large' );
		$cover = $cover ? $cover : $v['thumb'];
		$cfg   = array( 'type' => $v['type'], 'src' => $v['src'], 'sticky' => self::on( $s, 'sticky' ), 'title' => $s['title'] );
		echo '<div class="tf-sv tf-sv-' . esc_attr( $s['corner'] ) . '" data-tf-video="' . esc_attr( wp_json_encode( $cfg ) ) . '"><div class="tf-sv-frame">';
		// Nothing from YouTube or Vimeo loads until the visitor presses play: faster pages, no tracking before consent.
		echo '<button type="button" class="tf-sv-play"' . ( $cover ? ' style="background-image:url(' . esc_url( $cover ) . ')"' : '' ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: title */ __( 'Play video: %s', 'terra-firma' ), $s['title'] ) ) . '"><span aria-hidden="true"></span></button>';
		echo '<button type="button" class="tf-sv-unfloat" hidden aria-label="' . esc_attr__( 'Close the corner video', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z"/></svg></button>';
		echo '</div></div>';
	}
}
