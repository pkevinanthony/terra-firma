<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Filter_Gallery extends TF_El_Widget {

	const ID = 'filter-gallery';

	protected $scripts = array( 'tf-el-gallery', 'tf-el-lightbox' );
	protected $styles  = array( 'tf-el-lightbox' );

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_keywords() {
		return array( 'gallery', 'filter', 'portfolio', 'masonry', 'grid', 'lightbox' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'cats', array( 'label' => __( 'Filters (comma separated)', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Design', 'terra-firma' ) ) );
		$r->add_control( 'video', array( 'label' => __( 'Video URL (YouTube, Vimeo or .mp4) – opens instead of the image', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link (instead of the lightbox)', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title || cats }}}',
				'default'     => array(
					array( 'title' => __( 'Project one', 'terra-firma' ), 'cats' => __( 'Design', 'terra-firma' ) ),
					array( 'title' => __( 'Project two', 'terra-firma' ), 'cats' => __( 'Branding', 'terra-firma' ) ),
					array( 'title' => __( 'Project three', 'terra-firma' ), 'cats' => __( 'Design, Web', 'terra-firma' ) ),
					array( 'title' => __( 'Project four', 'terra-firma' ), 'cats' => __( 'Web', 'terra-firma' ) ),
					array( 'title' => __( 'Project five', 'terra-firma' ), 'cats' => __( 'Branding', 'terra-firma' ) ),
					array( 'title' => __( 'Project six', 'terra-firma' ), 'cats' => __( 'Design', 'terra-firma' ) ),
				),
			)
		);
		$this->toggle( 'filters', __( 'Show filter buttons', 'terra-firma' ) );
		$this->text( 'all_label', __( '“All” label', 'terra-firma' ), __( 'All', 'terra-firma' ), array( 'condition' => array( 'filters' => 'yes' ) ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'grid' => __( 'Even grid', 'terra-firma' ), 'masonry' => __( 'Masonry', 'terra-firma' ) ), 'grid' );
		$this->add_responsive_control( 'cols', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 8, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-gal' => '--tf-gal-cols: {{VALUE}};' ) ) );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-gal', '--tf-gal-gap', 16, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->add_control( 'ratio', array( 'label' => __( 'Image shape (grid)', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '1/1' => __( 'Square', 'terra-firma' ), '4/3' => '4:3', '3/2' => '3:2', '16/9' => '16:9', '3/4' => '3:4' ), 'default' => '4/3', 'condition' => array( 'layout' => 'grid' ), 'selectors' => array( '{{WRAPPER}} .tf-gal-grid .tf-gal-img' => 'aspect-ratio: {{VALUE}};' ) ) );
		$this->select( 'caption', __( 'Title', 'terra-firma' ), array( 'hover' => __( 'Over the image on hover', 'terra-firma' ), 'below' => __( 'Under the image', 'terra-firma' ), 'none' => __( 'Hidden', 'terra-firma' ) ), 'hover' );
		$this->number( 'per_page', __( 'Show at first (0 = all, then “Load more”)', 'terra-firma' ), 0, array( 'min' => 0 ) );
		$this->text( 'more_label', __( '“Load more” label', 'terra-firma' ), __( 'Load more', 'terra-firma' ) );
		$this->end();

		$this->section( 's_filters', __( 'Filter buttons', 'terra-firma' ), 'style' );
		$this->button_style( 'flt', '{{WRAPPER}} .tf-gal-filter' );
		$this->color( 'flt_active', __( 'Active color', 'terra-firma' ), '{{WRAPPER}} .tf-gal-filter[aria-pressed="true"]', 'background-color' );
		$this->color( 'flt_active_text', __( 'Active text color', 'terra-firma' ), '{{WRAPPER}} .tf-gal-filter[aria-pressed="true"]' );
		$this->end();
		$this->section( 's_items', __( 'Images', 'terra-firma' ), 'style' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-gal-media', 'border-radius', 8, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->color( 'overlay', __( 'Hover overlay', 'terra-firma' ), '{{WRAPPER}} .tf-gal-media', '--tf-gal-overlay' );
		$this->select( 'hover', __( 'Hover effect', 'terra-firma' ), array( 'zoom' => __( 'Zoom', 'terra-firma' ), 'lift' => __( 'Lift', 'terra-firma' ), 'none' => __( 'None', 'terra-firma' ) ), 'zoom', array( 'prefix_class' => 'tf-gal-hover-' ) );
		$this->end();
	}

	/** One item; shared with the post gallery. */
	public static function item( $w, $i, $img, $full, $title, $cats, $link, $video, $group, $caption_mode ) {
		$slugs = array_map( 'sanitize_title', $cats );
		$open  = '';
		if ( ! empty( $link['url'] ) ) {
			$w->add_link_attributes( 'gl' . $i, $link );
			$open = '<a class="tf-gal-media" ' . $w->get_render_attribute_string( 'gl' . $i ) . '>';
		} elseif ( $video ) {
			$open = '<a class="tf-gal-media is-video" href="' . esc_url( $video ) . '"' . self::lightbox_attrs( $group, $title, 'video' ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: title */ __( 'Play video: %s', 'terra-firma' ), $title ) ) . '">';
		} elseif ( $full ) {
			$open = '<a class="tf-gal-media" href="' . esc_url( $full ) . '"' . self::lightbox_attrs( $group, $title ) . '>';
		} else {
			$open = '<span class="tf-gal-media">';
		}
		$close = '<span' === substr( $open, 0, 5 ) ? '</span>' : '</a>';
		$cap   = '' !== (string) $title && 'none' !== $caption_mode ? '<span class="tf-gal-cap">' . esc_html( $title ) . '</span>' : '';
		return '<div class="tf-gal-item" data-cats="' . esc_attr( implode( ' ', $slugs ) ) . '">' . $open . ( $img ? $img : '<span class="tf-gal-img tf-gal-empty"></span>' ) . ( $video ? '<span class="tf-gal-play" aria-hidden="true"></span>' : '' ) . ( 'hover' === $caption_mode ? $cap : '' ) . $close . ( 'below' === $caption_mode ? $cap : '' ) . '</div>';
	}

	public static function filter_bar( $cats, $all ) {
		if ( ! $cats ) {
			return '';
		}
		$o = '<div class="tf-gal-filters" role="group" aria-label="' . esc_attr__( 'Filter', 'terra-firma' ) . '"><button type="button" class="tf-gal-filter" data-filter="*" aria-pressed="true">' . esc_html( $all ) . '</button>';
		foreach ( $cats as $slug => $label ) {
			$o .= '<button type="button" class="tf-gal-filter" data-filter="' . esc_attr( $slug ) . '" aria-pressed="false">' . esc_html( $label ) . '</button>';
		}
		return $o . '</div>';
	}

	protected function render() {
		$s     = $this->s();
		$group = 'gal-' . $this->get_id();
		$cats  = array();
		$html  = '';
		foreach ( array_values( (array) $s['items'] ) as $i => $it ) {
			$list = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $it['cats'] ?? '' ) ) ), 'strlen' ) );
			foreach ( $list as $c ) {
				$cats[ sanitize_title( $c ) ] = $c;
			}
			$video = ! empty( $it['video'] ) && self::video_embed( $it['video'] ) ? $it['video'] : '';
			$html .= self::item( $this, $i, self::image( $it['image'] ?? array(), 'large', 'tf-gal-img' ), self::image_url( $it['image'] ?? array() ), (string) ( $it['title'] ?? '' ), $list, $it['link'] ?? array(), $video, $group, $s['caption'] );
		}
		$cfg = array( 'per' => max( 0, (int) $s['per_page'] ) );
		echo '<div class="tf-gal tf-gal-' . esc_attr( 'masonry' === $s['layout'] ? 'masonry' : 'grid' ) . ' tf-gal-cap-' . esc_attr( $s['caption'] ) . '" data-tf-gallery="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		if ( self::on( $s, 'filters' ) ) {
			echo self::filter_bar( $cats, $s['all_label'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="tf-gal-items" aria-live="polite">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-gal-more-wrap" hidden><button type="button" class="tf-gal-more">' . esc_html( $s['more_label'] ) . '</button></div></div>';
	}
}
