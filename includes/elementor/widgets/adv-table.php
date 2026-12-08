<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/table.php';

class TF_El_Adv_Table extends TF_El_Table {

	const ID = 'adv-table';

	protected $styles  = array( 'tf-el-table' );
	protected $scripts = array( 'tf-el-table' );

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_keywords() {
		return array( 'table', 'csv', 'sort', 'search', 'pagination', 'spreadsheet', 'advanced' );
	}

	protected function register_controls() {
		$this->section( 'c_data', __( 'Data', 'terra-firma' ) );
		$this->textarea(
			'data',
			__( 'Paste CSV', 'terra-firma' ),
			"Name,Role,City,Joined\nAva Patel,Designer,Austin,2021\nBen Ortiz,Engineer,Denver,2019\nCara Lee,Support,Boston,2023\nDan Kim,Sales,Seattle,2020\nEli Moss,Engineer,Austin,2022\nFay Chen,Marketing,Chicago,2018",
			array(
				'rows'        => 12,
				'description' => __( 'Copy cells from a spreadsheet and export or paste as CSV. The first row is the header.', 'terra-firma' ),
			)
		);
		$this->select( 'sep', __( 'Separator', 'terra-firma' ), array( ',' => __( 'Comma', 'terra-firma' ), ';' => __( 'Semicolon', 'terra-firma' ), 'tab' => __( 'Tab (pasted from a spreadsheet)', 'terra-firma' ), '|' => __( 'Bar |', 'terra-firma' ) ), ',' );
		$this->text( 'caption', __( 'Caption', 'terra-firma' ), '' );
		$this->toggle( 'show_caption', __( 'Show the caption', 'terra-firma' ), '' );
		$this->toggle( 'row_head', __( 'First column labels each row', 'terra-firma' ), '' );
		$this->end();
		$this->section( 'c_tools', __( 'Sorting, search and pages', 'terra-firma' ) );
		$this->toggle( 'sort', __( 'Sort by clicking a column heading', 'terra-firma' ) );
		$this->toggle( 'search', __( 'Search box', 'terra-firma' ) );
		$this->text( 'search_label', __( 'Search placeholder', 'terra-firma' ), __( 'Search the table…', 'terra-firma' ), array( 'condition' => array( 'search' => 'yes' ) ) );
		$this->number( 'per_page', __( 'Rows per page (0 shows all)', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 500 ) );
		$this->toggle( 'striped', __( 'Striped rows', 'terra-firma' ) );
		$this->toggle( 'stack', __( 'Stack into cards on phones', 'terra-firma' ) );
		$this->end();
		$this->style_controls();
	}

	protected function render() {
		$s       = $this->s();
		$sep     = 'tab' === $s['sep'] ? "\t" : ( in_array( $s['sep'], array( ',', ';', '|' ), true ) ? $s['sep'] : ',' );
		$s['head'] = 'yes';
		$rows    = self::parse_csv( $s['data'], $sep );
		if ( count( $rows ) < 2 ) {
			echo self::table_html( $rows, $s ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$cfg = array(
			'sort' => self::on( $s, 'sort' ),
			'per'  => max( 0, (int) $s['per_page'] ),
			'txt'  => array(
				/* translators: 1: first row shown, 2: last row shown, 3: total rows */
				'range' => __( 'Showing %1$s–%2$s of %3$s', 'terra-firma' ),
				'none'  => __( 'No matching rows', 'terra-firma' ),
				'prev'  => __( 'Previous page', 'terra-firma' ),
				'next'  => __( 'Next page', 'terra-firma' ),
				'sorted' => __( 'Sorted by %1$s, %2$s', 'terra-firma' ),
				'asc'   => __( 'ascending', 'terra-firma' ),
				'desc'  => __( 'descending', 'terra-firma' ),
			),
		);
		echo '<div class="tf-at" data-tf-table="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		if ( self::on( $s, 'search' ) ) {
			echo '<div class="tf-at-bar"><input type="search" class="tf-at-search" placeholder="' . esc_attr( $s['search_label'] ) . '" aria-label="' . esc_attr( $s['search_label'] ) . '" /></div>';
		}
		echo self::table_html( $rows, $s, 'tf-at-table' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-at-foot"><p class="tf-at-status" aria-live="polite"></p><div class="tf-at-pages"></div></div></div>';
	}
}
