<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Table extends TF_El_Widget {

	const ID = 'table';

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_keywords() {
		return array( 'table', 'data', 'rows', 'columns', 'grid' );
	}

	protected function register_controls() {
		$this->section( 'c_data', __( 'Table', 'terra-firma' ) );
		$this->textarea(
			'data',
			__( 'Rows', 'terra-firma' ),
			"Plan | Storage | Support\nStarter | 10 GB | Email\nTeam | 100 GB | Email and chat\nBusiness | 1 TB | Phone, 24/7",
			array(
				'rows'        => 10,
				'description' => __( 'One row per line. Separate cells with a | bar. Simple links and bold text are allowed.', 'terra-firma' ),
			)
		);
		$this->toggle( 'head', __( 'First row is the header', 'terra-firma' ) );
		$this->toggle( 'row_head', __( 'First column labels each row', 'terra-firma' ), '' );
		$this->text( 'caption', __( 'Caption (read by screen readers, optional on screen)', 'terra-firma' ), '' );
		$this->toggle( 'show_caption', __( 'Show the caption', 'terra-firma' ), '' );
		$this->toggle( 'striped', __( 'Striped rows', 'terra-firma' ) );
		$this->toggle( 'stack', __( 'Stack into cards on phones', 'terra-firma' ) );
		$this->end();
		$this->style_controls();
	}

	protected function style_controls() {
		$this->section( 's_table', __( 'Table', 'terra-firma' ), 'style' );
		$this->color( 'head_bg', __( 'Header background', 'terra-firma' ), '{{WRAPPER}} .tf-tb', '--tf-tb-head' );
		$this->color( 'head_color', __( 'Header text', 'terra-firma' ), '{{WRAPPER}} .tf-tb thead th', 'color' );
		$this->color( 'stripe', __( 'Stripe color', 'terra-firma' ), '{{WRAPPER}} .tf-tb', '--tf-tb-stripe' );
		$this->color( 'border_color', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-tb', '--tf-tb-line' );
		$this->typo( 'head_typo', '{{WRAPPER}} .tf-tb thead th', __( 'Header typography', 'terra-firma' ) );
		$this->typo( 'cell_typo', '{{WRAPPER}} .tf-tb td, {{WRAPPER}} .tf-tb tbody th', __( 'Cell typography', 'terra-firma' ) );
		$this->spacing( 'cell_pad', __( 'Cell padding', 'terra-firma' ), '{{WRAPPER}} .tf-tb th, {{WRAPPER}} .tf-tb td' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tb th, {{WRAPPER}} .tf-tb td' );
		$this->end();
	}

	/** Rows from "a | b | c" lines. */
	public static function parse_bars( $text ) {
		$rows = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$rows[] = array_map( 'trim', explode( '|', $line ) );
		}
		return $rows;
	}

	/** Rows from CSV text (quoted cells may hold commas and line breaks). */
	public static function parse_csv( $text, $sep = ',' ) {
		$rows = array();
		$fh   = fopen( 'php://memory', 'r+' );
		fwrite( $fh, (string) $text );
		rewind( $fh );
		while ( false !== ( $r = fgetcsv( $fh, 0, $sep, '"', '' ) ) ) {
			if ( array( null ) === $r ) {
				continue;
			}
			$rows[] = array_map( 'trim', $r );
		}
		fclose( $fh );
		return $rows;
	}

	public static function cell( $text ) {
		return wp_kses( $text, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'br' => array(), 'code' => array(), 'span' => array( 'class' => true ) ) );
	}

	/** The table markup shared by the data table and the advanced table. */
	public static function table_html( $rows, $s, $class = '' ) {
		if ( ! $rows ) {
			return '';
		}
		$head  = self::on( $s, 'head' ) ? array_shift( $rows ) : array();
		$cols  = max( array_map( 'count', array_merge( array( $head ), $rows ) ) );
		$rhead = self::on( $s, 'row_head' );
		$cls   = 'tf-tb' . ( self::on( $s, 'striped' ) ? ' tf-tb-striped' : '' ) . ( self::on( $s, 'stack' ) && $head ? ' tf-tb-stack' : '' ) . ( $class ? ' ' . $class : '' );
		$h     = '<div class="tf-tb-wrap" tabindex="0" role="region" aria-label="' . esc_attr( '' !== (string) ( $s['caption'] ?? '' ) ? $s['caption'] : __( 'Table', 'terra-firma' ) ) . '"><table class="' . esc_attr( $cls ) . '">';
		if ( '' !== (string) ( $s['caption'] ?? '' ) ) {
			$h .= '<caption class="' . ( self::on( $s, 'show_caption' ) ? 'tf-tb-cap' : 'screen-reader-text' ) . '">' . esc_html( $s['caption'] ) . '</caption>';
		}
		if ( $head ) {
			$h .= '<thead><tr>';
			for ( $c = 0; $c < $cols; $c++ ) {
				$h .= '<th scope="col">' . self::cell( $head[ $c ] ?? '' ) . '</th>';
			}
			$h .= '</tr></thead>';
		}
		$h .= '<tbody>';
		foreach ( $rows as $r ) {
			$h .= '<tr>';
			for ( $c = 0; $c < $cols; $c++ ) {
				$label = $head ? ' data-label="' . esc_attr( wp_strip_all_tags( $head[ $c ] ?? '' ) ) . '"' : '';
				$v     = self::cell( $r[ $c ] ?? '' );
				$h    .= ( 0 === $c && $rhead ) ? '<th scope="row"' . $label . '>' . $v . '</th>' : '<td' . $label . '>' . $v . '</td>';
			}
			$h .= '</tr>';
		}
		return $h . '</tbody></table></div>';
	}

	protected function render() {
		$s = $this->s();
		echo self::table_html( self::parse_bars( $s['data'] ), $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
