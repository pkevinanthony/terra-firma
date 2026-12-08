<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Pricing_Compare extends TF_El_Widget {

	const ID = 'pricing-compare';

	public function get_icon() {
		return 'eicon-price-table';
	}

	public function get_keywords() {
		return array( 'pricing', 'compare', 'plans', 'features', 'table', 'comparison' );
	}

	protected function register_controls() {
		$this->section( 'c_plans', __( 'Plans', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'name', array( 'label' => __( 'Name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Plan', 'terra-firma' ) ) );
		$r->add_control( 'price', array( 'label' => __( 'Price', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '$19' ) );
		$r->add_control( 'period', array( 'label' => __( 'Period', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( '/month', 'terra-firma' ) ) );
		$r->add_control( 'note', array( 'label' => __( 'Short note', 'terra-firma' ), 'type' => CM::TEXT ) );
		$r->add_control( 'button', array( 'label' => __( 'Button text', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Choose', 'terra-firma' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Button link', 'terra-firma' ), 'type' => CM::URL, 'default' => array( 'url' => '#' ) ) );
		$r->add_control( 'featured', array( 'label' => __( 'Highlight this plan', 'terra-firma' ), 'type' => CM::SWITCHER ) );
		$r->add_control( 'ribbon', array( 'label' => __( 'Highlight label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Most popular', 'terra-firma' ), 'condition' => array( 'featured' => 'yes' ) ) );
		$this->add_control(
			'plans',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ name }}}',
				'default'     => array(
					array( 'name' => __( 'Starter', 'terra-firma' ), 'price' => '$0', 'note' => __( 'For trying it out', 'terra-firma' ) ),
					array( 'name' => __( 'Team', 'terra-firma' ), 'price' => '$29', 'note' => __( 'For small teams', 'terra-firma' ), 'featured' => 'yes', 'ribbon' => __( 'Most popular', 'terra-firma' ) ),
					array( 'name' => __( 'Business', 'terra-firma' ), 'price' => '$99', 'note' => __( 'For growing companies', 'terra-firma' ) ),
				),
			)
		);
		$this->end();
		$this->section( 'c_features', __( 'Features', 'terra-firma' ) );
		$this->textarea(
			'features',
			__( 'Feature rows', 'terra-firma' ),
			"## Basics\nProjects | 3 | Unlimited | Unlimited\nStorage | 1 GB | 100 GB | 1 TB\nEmail support | yes | yes | yes\n## Advanced\nSingle sign-on | no | no | yes\nAudit log | no | yes | yes\nUptime promise | – | 99.9% | 99.99%",
			array(
				'rows'        => 12,
				'description' => __( 'One feature per line: the name, then one value per plan, separated by | bars. "yes" shows a check mark and "no" a dash. A line starting with ## starts a group.', 'terra-firma' ),
			)
		);
		$this->text( 'yes_label', __( 'Screen reader text for a check mark', 'terra-firma' ), __( 'Included', 'terra-firma' ) );
		$this->text( 'no_label', __( 'Screen reader text for a dash', 'terra-firma' ), __( 'Not included', 'terra-firma' ) );
		$this->toggle( 'sticky', __( 'Keep plan names in view while scrolling', 'terra-firma' ) );
		$this->end();
		$this->section( 's_pc', __( 'Table', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Highlight color', 'terra-firma' ), '{{WRAPPER}} .tf-pcmp', '--tf-pcmp-accent' );
		$this->color( 'check', __( 'Check mark color', 'terra-firma' ), '{{WRAPPER}} .tf-pcmp', '--tf-pcmp-check' );
		$this->color( 'line', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-pcmp', '--tf-pcmp-line' );
		$this->typo( 'price_typo', '{{WRAPPER}} .tf-pcmp-price', __( 'Price typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Buttons', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-pcmp-btn' );
		$this->end();
	}

	private static function value( $v, $s ) {
		$l = strtolower( trim( $v ) );
		if ( in_array( $l, array( 'yes', 'y', '✓', 'true', 'x' ), true ) ) {
			return '<span class="tf-pcmp-yes" role="img" aria-label="' . esc_attr( $s['yes_label'] ) . '"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
		}
		if ( in_array( $l, array( 'no', 'n', '-', '–', '', 'false' ), true ) ) {
			return '<span class="tf-pcmp-no" role="img" aria-label="' . esc_attr( $s['no_label'] ) . '">–</span>';
		}
		return esc_html( $v );
	}

	protected function render() {
		$s     = $this->s();
		$plans = array_values( (array) $s['plans'] );
		$n     = count( $plans );
		if ( ! $n ) {
			return;
		}
		echo '<div class="tf-pcmp-box"><div class="tf-tb-wrap tf-pcmp-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Plan comparison', 'terra-firma' ) . '"><table class="tf-pcmp' . ( self::on( $s, 'sticky' ) ? ' tf-pcmp-sticky' : '' ) . '" style="--tf-pcmp-n:' . (int) $n . '"><thead><tr><td class="tf-pcmp-corner"></td>';
		foreach ( $plans as $i => $p ) {
			$f = self::on( $p, 'featured' );
			echo '<th scope="col" class="tf-pcmp-plan' . ( $f ? ' is-featured' : '' ) . '">';
			if ( $f && ! empty( $p['ribbon'] ) ) {
				echo '<span class="tf-pcmp-ribbon">' . esc_html( $p['ribbon'] ) . '</span>';
			}
			echo '<span class="tf-pcmp-name">' . esc_html( $p['name'] ) . '</span><span class="tf-pcmp-price">' . esc_html( $p['price'] ) . '<small>' . esc_html( $p['period'] ) . '</small></span>';
			if ( ! empty( $p['note'] ) ) {
				echo '<span class="tf-pcmp-note">' . esc_html( $p['note'] ) . '</span>';
			}
			$a = $this->a_open( 'b' . $i, $p['link'] ?? array(), 'tf-pcmp-btn' );
			if ( $a && '' !== (string) $p['button'] ) {
				echo $a . esc_html( $p['button'] ) . '<span class="screen-reader-text"> ' . esc_html( $p['name'] ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['features'] ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			if ( 0 === strpos( ltrim( $line ), '##' ) ) {
				echo '<tr class="tf-pcmp-group"><th scope="rowgroup" colspan="' . (int) ( $n + 1 ) . '">' . esc_html( trim( ltrim( trim( $line ), '#' ) ) ) . '</th></tr>';
				continue;
			}
			$c = array_map( 'trim', explode( '|', $line ) );
			echo '<tr><th scope="row">' . esc_html( $c[0] ) . '</th>';
			for ( $i = 0; $i < $n; $i++ ) {
				echo '<td' . ( self::on( $plans[ $i ], 'featured' ) ? ' class="is-featured"' : '' ) . '>' . self::value( $c[ $i + 1 ] ?? '', $s ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';
	}
}
