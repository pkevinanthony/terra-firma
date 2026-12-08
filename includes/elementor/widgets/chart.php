<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Chart extends TF_El_Widget {

	const ID = 'chart';

	protected $scripts = array( 'tf-el-chart' );

	const PALETTE = array( '#5b7f6a', '#c8a96a', '#4f7ca8', '#b8655a', '#8a6fb0', '#4aa39a', '#d08a3c', '#7a8a3a' );

	public function get_icon() {
		return 'eicon-skill-bar';
	}

	public function get_keywords() {
		return array( 'chart', 'graph', 'bar', 'pie', 'doughnut', 'line', 'data' );
	}

	protected function register_controls() {
		$this->section( 'c_data', __( 'Data', 'terra-firma' ) );
		$this->text( 'title', __( 'Chart title', 'terra-firma' ), __( 'Visitors by month', 'terra-firma' ) );
		$this->select( 'type', __( 'Chart', 'terra-firma' ), array( 'bar' => __( 'Bars', 'terra-firma' ), 'hbar' => __( 'Bars lying down', 'terra-firma' ), 'line' => __( 'Line', 'terra-firma' ), 'pie' => __( 'Pie', 'terra-firma' ), 'doughnut' => __( 'Doughnut', 'terra-firma' ) ), 'bar' );
		$r = new Repeater();
		$r->add_control( 'label', array( 'label' => __( 'Label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Item', 'terra-firma' ) ) );
		$r->add_control( 'value', array( 'label' => __( 'Value', 'terra-firma' ), 'type' => CM::NUMBER, 'default' => 10 ) );
		$r->add_control( 'color', array( 'label' => __( 'Color (optional)', 'terra-firma' ), 'type' => CM::COLOR, 'default' => '' ) );
		$this->add_control(
			'rows',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ label }}}: {{{ value }}}',
				'default'     => array(
					array( 'label' => 'Jan', 'value' => 1200 ),
					array( 'label' => 'Feb', 'value' => 1850 ),
					array( 'label' => 'Mar', 'value' => 1600 ),
					array( 'label' => 'Apr', 'value' => 2400 ),
					array( 'label' => 'May', 'value' => 2900 ),
				),
			)
		);
		$this->text( 'prefix', __( 'Before each value', 'terra-firma' ), '' );
		$this->text( 'suffix', __( 'After each value', 'terra-firma' ), '' );
		$this->toggle( 'show_values', __( 'Show values', 'terra-firma' ) );
		$this->toggle( 'animate', __( 'Animate when scrolled into view', 'terra-firma' ) );
		$this->end();
		$this->section( 's_chart', __( 'Chart', 'terra-firma' ), 'style' );
		$this->color( 'main', __( 'Main color (bars, line)', 'terra-firma' ), '{{WRAPPER}} .tf-chart', '--tf-chart-c' );
		$this->color( 'text_color', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-chart', 'color' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-chart-title', __( 'Title typography', 'terra-firma' ) );
		$this->slider( 'max_w', __( 'Maximum width', 'terra-firma' ), '{{WRAPPER}} .tf-chart', 'max-width', null, array( 'px' => array( 'min' => 200, 'max' => 1400 ) ) );
		$this->end();
	}

	private static function nice_max( $v ) {
		if ( $v <= 0 ) {
			return 1;
		}
		$p = pow( 10, floor( log10( $v ) ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
			if ( $m * $p >= $v ) {
				return $m * $p;
			}
		}
		return 10 * $p;
	}

	private static function fmt( $n, $s ) {
		$d = floor( $n ) == $n ? 0 : 1; // phpcs:ignore Universal.Operators.StrictComparisons
		return $s['prefix'] . number_format_i18n( $n, $d ) . $s['suffix'];
	}

	protected function render() {
		$s    = $this->s();
		$rows = array();
		foreach ( (array) $s['rows'] as $i => $r ) {
			$rows[] = array( 'label' => (string) ( $r['label'] ?? '' ), 'value' => max( 0, (float) ( $r['value'] ?? 0 ) ), 'color' => sanitize_hex_color( (string) ( $r['color'] ?? '' ) ) ? $r['color'] : self::PALETTE[ $i % count( self::PALETTE ) ] );
		}
		if ( ! $rows ) {
			return;
		}
		$type = in_array( $s['type'], array( 'bar', 'hbar', 'line', 'pie', 'doughnut' ), true ) ? $s['type'] : 'bar';
		$vals = self::on( $s, 'show_values' );
		$desc = array();
		foreach ( $rows as $r ) {
			$desc[] = $r['label'] . ' ' . self::fmt( $r['value'], $s );
		}
		echo '<figure class="tf-chart tf-chart-' . esc_attr( $type ) . ( self::on( $s, 'animate' ) ? ' tf-chart-anim' : '' ) . '" data-tf-chart>';
		if ( '' !== (string) $s['title'] ) {
			echo '<figcaption class="tf-chart-title">' . esc_html( $s['title'] ) . '</figcaption>';
		}
		$label = ( '' !== (string) $s['title'] ? $s['title'] . ': ' : '' ) . implode( ', ', $desc );
		echo '<svg viewBox="0 0 600 ' . ( in_array( $type, array( 'pie', 'doughnut' ), true ) ? '300' : '340' ) . '" role="img" aria-label="' . esc_attr( $label ) . '">';
		if ( in_array( $type, array( 'pie', 'doughnut' ), true ) ) {
			$total = array_sum( wp_list_pluck( $rows, 'value' ) );
			$a0    = -M_PI / 2;
			$cx    = 150;
			$cy    = 150;
			$r     = 130;
			$ri    = 'doughnut' === $type ? 78 : 0;
			foreach ( $rows as $i => $row ) {
				$frac = $total > 0 ? $row['value'] / $total : 0;
				if ( $frac <= 0 ) {
					continue;
				}
				$a1 = $a0 + $frac * 2 * M_PI;
				if ( $frac >= 0.9999 ) {
					$a1 -= 0.0001;
				}
				$large = $frac > 0.5 ? 1 : 0;
				$p     = sprintf( 'M%.2f %.2fA%d %d 0 %d 1 %.2f %.2f', $cx + $r * cos( $a0 ), $cy + $r * sin( $a0 ), $r, $r, $large, $cx + $r * cos( $a1 ), $cy + $r * sin( $a1 ) );
				$p    .= $ri ? sprintf( 'L%.2f %.2fA%d %d 0 %d 0 %.2f %.2fZ', $cx + $ri * cos( $a1 ), $cy + $ri * sin( $a1 ), $ri, $ri, $large, $cx + $ri * cos( $a0 ), $cy + $ri * sin( $a0 ) ) : sprintf( 'L%d %dZ', $cx, $cy );
				echo '<path class="tf-chart-slice" style="--d:' . ( $i * 80 ) . 'ms" fill="' . esc_attr( $row['color'] ) . '" d="' . esc_attr( $p ) . '"><title>' . esc_html( $row['label'] . ': ' . self::fmt( $row['value'], $s ) ) . '</title></path>';
				$a0 = $a1;
			}
			if ( $ri ) {
				echo '<text x="150" y="158" text-anchor="middle" class="tf-chart-total">' . esc_html( self::fmt( $total, $s ) ) . '</text>';
			}
			// Legend, beside the pie.
			foreach ( $rows as $i => $row ) {
				$y   = 40 + $i * 30;
				$pct = $total > 0 ? round( $row['value'] / $total * 100 ) : 0;
				echo '<rect x="320" y="' . ( $y - 11 ) . '" width="14" height="14" rx="3" fill="' . esc_attr( $row['color'] ) . '"/><text x="342" y="' . $y . '" class="tf-chart-lbl">' . esc_html( $row['label'] ) . ( $vals ? ' · ' . esc_html( self::fmt( $row['value'], $s ) ) . ' (' . $pct . '%)' : '' ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		} else {
			$max  = self::nice_max( max( wp_list_pluck( $rows, 'value' ) ) );
			$n    = count( $rows );
			$horz = 'hbar' === $type;
			$x0   = $horz ? 110 : 56;
			$y0   = 20;
			$w    = 600 - $x0 - 20;
			$h    = 340 - $y0 - 40;
			for ( $t = 0; $t <= 4; $t++ ) {
				$v = $max * $t / 4;
				if ( $horz ) {
					$x = $x0 + $w * $t / 4;
					echo '<line class="tf-chart-grid" x1="' . $x . '" x2="' . $x . '" y1="' . $y0 . '" y2="' . ( $y0 + $h ) . '"/><text class="tf-chart-tick" x="' . $x . '" y="' . ( $y0 + $h + 22 ) . '" text-anchor="middle">' . esc_html( self::fmt( $v, $s ) ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
				} else {
					$y = $y0 + $h - $h * $t / 4;
					echo '<line class="tf-chart-grid" x1="' . $x0 . '" x2="' . ( $x0 + $w ) . '" y1="' . $y . '" y2="' . $y . '"/><text class="tf-chart-tick" x="' . ( $x0 - 8 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end">' . esc_html( self::fmt( $v, $s ) ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
			}
			$band = ( $horz ? $h : $w ) / $n;
			$pts  = array();
			foreach ( $rows as $i => $row ) {
				$len = ( $horz ? $w : $h ) * $row['value'] / $max;
				$mid = $band * $i + $band / 2;
				if ( 'line' === $type ) {
					$pts[] = array( $x0 + $mid, $y0 + $h - $len, $row );
					echo '<text class="tf-chart-lbl" x="' . round( $x0 + $mid, 1 ) . '" y="' . ( $y0 + $h + 22 ) . '" text-anchor="middle">' . esc_html( $row['label'] ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					continue;
				}
				$th = min( 56, $band * 0.62 );
				if ( $horz ) {
					$y = $y0 + $mid - $th / 2;
					echo '<rect class="tf-chart-bar" style="--d:' . ( $i * 70 ) . 'ms" x="' . $x0 . '" y="' . round( $y, 1 ) . '" width="' . round( max( 0.5, $len ), 1 ) . '" height="' . round( $th, 1 ) . '" rx="4" fill="' . esc_attr( '' !== (string) ( $s['rows'][ $i ]['color'] ?? '' ) ? $row['color'] : 'var(--tf-chart-c)' ) . '"><title>' . esc_html( $row['label'] . ': ' . self::fmt( $row['value'], $s ) ) . '</title></rect>'; // phpcs:ignore WordPress.Security.EscapeOutput
					echo '<text class="tf-chart-lbl" x="' . ( $x0 - 10 ) . '" y="' . round( $y + $th / 2 + 4, 1 ) . '" text-anchor="end">' . esc_html( $row['label'] ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					if ( $vals ) {
						echo '<text class="tf-chart-val" x="' . round( $x0 + $len + 6, 1 ) . '" y="' . round( $y + $th / 2 + 4, 1 ) . '">' . esc_html( self::fmt( $row['value'], $s ) ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
				} else {
					$x = $x0 + $mid - $th / 2;
					echo '<rect class="tf-chart-bar" style="--d:' . ( $i * 70 ) . 'ms" x="' . round( $x, 1 ) . '" y="' . round( $y0 + $h - $len, 1 ) . '" width="' . round( $th, 1 ) . '" height="' . round( max( 0.5, $len ), 1 ) . '" rx="4" fill="' . esc_attr( '' !== (string) ( $s['rows'][ $i ]['color'] ?? '' ) ? $row['color'] : 'var(--tf-chart-c)' ) . '"><title>' . esc_html( $row['label'] . ': ' . self::fmt( $row['value'], $s ) ) . '</title></rect>'; // phpcs:ignore WordPress.Security.EscapeOutput
					echo '<text class="tf-chart-lbl" x="' . round( $x0 + $mid, 1 ) . '" y="' . ( $y0 + $h + 22 ) . '" text-anchor="middle">' . esc_html( $row['label'] ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					if ( $vals ) {
						echo '<text class="tf-chart-val" x="' . round( $x0 + $mid, 1 ) . '" y="' . round( $y0 + $h - $len - 8, 1 ) . '" text-anchor="middle">' . esc_html( self::fmt( $row['value'], $s ) ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
				}
			}
			if ( $pts ) {
				$d = '';
				foreach ( $pts as $k => $p ) {
					$d .= ( $k ? 'L' : 'M' ) . round( $p[0], 1 ) . ' ' . round( $p[1], 1 );
				}
				echo '<path class="tf-chart-line" pathLength="1" d="' . esc_attr( $d ) . '"/>';
				foreach ( $pts as $k => $p ) {
					echo '<circle class="tf-chart-dot" style="--d:' . ( $k * 80 ) . 'ms" cx="' . round( $p[0], 1 ) . '" cy="' . round( $p[1], 1 ) . '" r="5"><title>' . esc_html( $p[2]['label'] . ': ' . self::fmt( $p[2]['value'], $s ) ) . '</title></circle>'; // phpcs:ignore WordPress.Security.EscapeOutput
					if ( $vals ) {
						echo '<text class="tf-chart-val" x="' . round( $p[0], 1 ) . '" y="' . round( $p[1] - 12, 1 ) . '" text-anchor="middle">' . esc_html( self::fmt( $p[2]['value'], $s ) ) . '</text>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
				}
			}
		}
		echo '</svg></figure>';
	}
}
