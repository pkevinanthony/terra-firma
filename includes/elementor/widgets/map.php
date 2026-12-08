<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Map extends TF_El_Widget {

	const ID = 'map';

	protected $scripts = array( 'tf-el-map' );

	public function get_icon() {
		return 'eicon-google-maps';
	}

	public function get_keywords() {
		return array( 'map', 'google maps', 'location', 'address', 'directions', 'locations' );
	}

	protected function register_controls() {
		$this->section( 'c_map', __( 'Locations', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'title', array( 'label' => __( 'Name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Head office', 'terra-firma' ) ) );
		$r->add_control( 'address', array( 'label' => __( 'Address or place', 'terra-firma' ), 'type' => CM::TEXT, 'default' => 'Austin, TX', 'description' => __( 'Anything Google Maps understands: an address, a business name or "lat,lng".', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Details (hours, phone…)', 'terra-firma' ), 'type' => CM::TEXTAREA, 'rows' => 3 ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array( array( 'title' => __( 'Head office', 'terra-firma' ), 'address' => 'Austin, TX' ) ),
			)
		);
		$this->number( 'zoom', __( 'Zoom (1 world – 20 building)', 'terra-firma' ), 14, array( 'min' => 1, 'max' => 20 ) );
		$this->select( 'type', __( 'Map type', 'terra-firma' ), array( 'm' => __( 'Road map', 'terra-firma' ), 'k' => __( 'Satellite', 'terra-firma' ), 'h' => __( 'Satellite with labels', 'terra-firma' ) ), 'm' );
		$this->toggle( 'directions', __( '“Get directions” link', 'terra-firma' ) );
		$this->toggle( 'consent', __( 'Load the map only after a click (no Google cookies before that)', 'terra-firma' ), '' );
		$this->text( 'consent_text', __( 'Text on the load button', 'terra-firma' ), __( 'Show the map (loads from Google)', 'terra-firma' ), array( 'condition' => array( 'consent' => 'yes' ) ) );
		$this->select( 'list', __( 'Several locations', 'terra-firma' ), array( 'side' => __( 'List beside the map', 'terra-firma' ), 'tabs' => __( 'Tabs above the map', 'terra-firma' ) ), 'side' );
		$this->end();
		$this->section( 's_map', __( 'Map', 'terra-firma' ), 'style' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-map', '--tf-map-h', array( 'size' => 420, 'unit' => 'px' ), array( 'px' => array( 'min' => 160, 'max' => 1000 ), 'vh' => array( 'min' => 10, 'max' => 100 ) ), array( 'px', 'vh' ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-map', '--tf-map-r', array( 'size' => 12, 'unit' => 'px' ), array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->toggle( 'gray', __( 'Grayscale', 'terra-firma' ), '' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-map', '--tf-map-accent' );
		$this->end();
	}

	public static function embed_url( $address, $zoom, $type ) {
		return 'https://maps.google.com/maps?q=' . rawurlencode( $address ) . '&z=' . (int) $zoom . '&t=' . rawurlencode( $type ) . '&output=embed';
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( array_filter( (array) $s['items'], function ( $i ) {
			return '' !== trim( (string) ( $i['address'] ?? '' ) );
		} ) );
		if ( ! $items ) {
			return;
		}
		$zoom    = max( 1, min( 20, (int) $s['zoom'] ) );
		$type    = in_array( $s['type'], array( 'm', 'k', 'h' ), true ) ? $s['type'] : 'm';
		$consent = self::on( $s, 'consent' ) && ! \Elementor\Plugin::$instance->editor->is_edit_mode();
		$multi   = count( $items ) > 1;
		$uid     = 'tf-map-' . $this->get_id();
		$first   = self::embed_url( $items[0]['address'], $zoom, $type );
		echo '<div class="tf-map' . ( $multi ? ' tf-map-multi tf-map-' . esc_attr( 'tabs' === $s['list'] ? 'tabs' : 'side' ) : '' ) . ( self::on( $s, 'gray' ) ? ' tf-map-gray' : '' ) . '" data-tf-map>';
		if ( $multi ) {
			echo '<div class="tf-map-list" role="tablist" aria-label="' . esc_attr__( 'Locations', 'terra-firma' ) . '">';
			foreach ( $items as $i => $it ) {
				echo '<button type="button" role="tab" class="tf-map-loc" id="' . esc_attr( $uid . '-t' . $i ) . '" aria-controls="' . esc_attr( $uid . '-f' ) . '" aria-selected="' . ( 0 === $i ? 'true' : 'false' ) . '" tabindex="' . ( 0 === $i ? '0' : '-1' ) . '" data-src="' . esc_attr( self::embed_url( $it['address'], $zoom, $type ) ) . '" data-title="' . esc_attr( $it['title'] ) . '" data-addr="' . esc_attr( $it['address'] ) . '"><strong>' . esc_html( $it['title'] ) . '</strong>';
				if ( 'tabs' !== $s['list'] ) {
					echo '<span class="tf-map-addr">' . esc_html( $it['address'] ) . '</span>';
					if ( ! empty( $it['text'] ) ) {
						echo '<span class="tf-map-text">' . nl2br( esc_html( $it['text'] ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
				}
				echo '</button>';
			}
			echo '</div>';
		}
		echo '<div class="tf-map-frame" id="' . esc_attr( $uid . '-f' ) . '"' . ( $multi ? ' role="tabpanel" aria-labelledby="' . esc_attr( $uid . '-t0' ) . '"' : '' ) . '>';
		$title = sprintf( /* translators: %s: place name */ __( 'Map: %s', 'terra-firma' ), $items[0]['title'] ? $items[0]['title'] : $items[0]['address'] );
		if ( $consent ) {
			echo '<button type="button" class="tf-map-consent" data-src="' . esc_attr( $first ) . '" data-title="' . esc_attr( $title ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="9.5" r="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg><span>' . esc_html( $s['consent_text'] ) . '</span></button>';
		} else {
			echo '<iframe src="' . esc_url( $first ) . '" title="' . esc_attr( $title ) . '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>';
		}
		echo '</div>';
		if ( self::on( $s, 'directions' ) ) {
			echo '<a class="tf-map-dir" target="_blank" rel="noopener" href="' . esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $items[0]['address'] ) ) . '" data-base="https://www.google.com/maps/dir/?api=1&amp;destination=">' . esc_html__( 'Get directions', 'terra-firma' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'terra-firma' ) . '</span></a>';
		}
		echo '</div>';
	}
}
