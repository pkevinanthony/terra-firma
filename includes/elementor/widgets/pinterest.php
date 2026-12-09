<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Pinterest extends TF_El_Widget {

	const ID = 'pinterest';

	public function get_icon() {
		return 'eicon-gallery-masonry';
	}

	public function get_keywords() {
		return array( 'pinterest', 'pins', 'board', 'feed', 'social', 'gallery' );
	}

	protected function register_controls() {
		$this->section( 'c_pin', __( 'Pinterest', 'terra-firma' ) );
		$this->text( 'source', __( 'Profile or board', 'terra-firma' ), '', array( 'placeholder' => 'https://www.pinterest.com/yourname/your-board/', 'description' => __( 'A profile or a public board. Pins are read from Pinterest’s public RSS feed and checked every few hours.', 'terra-firma' ) ) );
		$this->number( 'count', __( 'How many pins', 'terra-firma' ), 12, array( 'min' => 1, 'max' => 25 ) );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 6, 'default' => 4, 'tablet_default' => 3, 'mobile_default' => 2, 'selectors' => array( '{{WRAPPER}} .tf-pin' => '--tf-pin-cols: {{VALUE}};' ) ) );
		$this->toggle( 'captions', __( 'Show pin titles', 'terra-firma' ), '' );
		$this->toggle( 'follow', __( '“Follow on Pinterest” button', 'terra-firma' ) );
		$this->end();
		$this->section( 's_pin', __( 'Pins', 'terra-firma' ), 'style' );
		$this->slider( 'gap', __( 'Space between pins', 'terra-firma' ), '{{WRAPPER}} .tf-pin', '--tf-pin-gap', 12, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-pin', '--tf-pin-r', 12, array( 'px' => array( 'min' => 0, 'max' => 30 ) ) );
		$this->end();
	}

	/** Profile or board path ("name" or "name/board") from what was typed, or ''. */
	public static function path( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '#^https?://([a-z]{2,3}\.)?pinterest\.[a-z.]+/([^?\#]+)#i', $raw, $m ) ) {
			$raw = $m[2];
		}
		$parts = array_values( array_filter( explode( '/', trim( $raw, '/ ' ) ) ) );
		$parts = array_slice( array_map( 'sanitize_title', $parts ), 0, 2 );
		return $parts && '' !== $parts[0] ? implode( '/', $parts ) : '';
	}

	/** Pins as [title, link, image], cached for six hours. */
	public static function pins( $path ) {
		$key  = 'tf_pin2_' . md5( $path );
		$pins = get_transient( $key );
		if ( is_array( $pins ) ) {
			return $pins;
		}
		$url  = 'https://www.pinterest.com/' . ( false === strpos( $path, '/' ) ? $path . '/feed.rss' : $path . '.rss' );
		$res  = wp_safe_remote_get( $url, array( 'timeout' => 8, 'user-agent' => 'Mozilla/5.0 (compatible; TerraFirma/' . TF_VERSION . ')' ) );
		$pins = array();
		if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
			$prev = libxml_use_internal_errors( true );
			$xml  = simplexml_load_string( wp_remote_retrieve_body( $res ), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
			libxml_use_internal_errors( $prev );
			if ( $xml && isset( $xml->channel->item ) ) {
				foreach ( $xml->channel->item as $it ) {
					if ( preg_match( '/<img[^>]+src="([^"]+)"/i', (string) $it->description, $m ) ) {
						$img    = preg_replace( '#/(236x|474x|564x)/#', '/736x/', html_entity_decode( $m[1] ) );
						$pins[] = array( wp_html_excerpt( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $it->title ) ) ), 110, '…' ), esc_url_raw( (string) $it->link ), esc_url_raw( $img ) );
					}
				}
			}
		}
		set_transient( $key, $pins, $pins ? 6 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
		return $pins;
	}

	protected function render() {
		$s    = $this->s();
		$path = self::path( $s['source'] );
		$pins = $path ? self::pins( $path ) : array();
		if ( ! $pins ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html( $path ? __( 'No pins found. Check that the profile or board is public.', 'terra-firma' ) : __( 'Paste a Pinterest profile or board address.', 'terra-firma' ) ) . '</p>';
			}
			return;
		}
		echo '<div class="tf-pin"><ul class="tf-pin-grid">';
		foreach ( array_slice( $pins, 0, max( 1, (int) $s['count'] ) ) as $p ) {
			echo '<li><a href="' . esc_url( $p[1] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $p[2] ) . '" alt="' . esc_attr( $p[0] ) . '" loading="lazy" decoding="async" referrerpolicy="no-referrer" />';
			if ( self::on( $s, 'captions' ) && '' !== $p[0] ) {
				echo '<span class="tf-pin-cap">' . esc_html( $p[0] ) . '</span>';
			}
			echo '<span class="screen-reader-text"> ' . esc_html__( '(opens Pinterest in a new tab)', 'terra-firma' ) . '</span></a></li>';
		}
		echo '</ul>';
		if ( self::on( $s, 'follow' ) ) {
			echo '<a class="tf-pin-follow" href="' . esc_url( 'https://www.pinterest.com/' . strtok( $path, '/' ) . '/' ) . '" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-3.6 19.3c-.1-.8-.2-2 0-2.9l1.2-5s-.3-.6-.3-1.5c0-1.4.8-2.5 1.8-2.5.9 0 1.3.7 1.3 1.5 0 .9-.6 2.2-.9 3.5-.2 1 .5 1.9 1.6 1.9 1.9 0 3.3-2 3.3-4.9 0-2.6-1.8-4.4-4.5-4.4-3 0-4.8 2.3-4.8 4.6 0 .9.4 1.9.8 2.4l.1.4-.3 1.2c0 .2-.2.3-.4.2-1.4-.6-2.2-2.6-2.2-4.2 0-3.4 2.5-6.6 7.2-6.6 3.8 0 6.7 2.7 6.7 6.3 0 3.8-2.4 6.8-5.7 6.8-1.1 0-2.2-.6-2.5-1.3l-.7 2.6c-.2 1-.9 2.2-1.4 2.9A10 10 0 1 0 12 2z"/></svg>' . esc_html__( 'Follow on Pinterest', 'terra-firma' ) . '</a>';
		}
		echo '</div>';
	}
}
