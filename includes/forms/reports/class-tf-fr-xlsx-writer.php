<?php
defined( 'ABSPATH' ) || exit;

/**
 * Minimal streaming .xlsx writer. No dependencies beyond ZipArchive.
 *
 * Rows are appended to a temp file as they arrive, so memory stays flat
 * for large exports. Strings are written inline (no shared-string table),
 * which Excel, Numbers, LibreOffice and Google Sheets all read.
 *
 *   $x = new TF_FR_XLSX_Writer( 'Entries' );
 *   $x->set_columns( array( array( 'label' => 'Name', 'kind' => 'text' ), ... ) );
 *   $x->add_row( array( 'Kevin', ... ) );
 *   $x->save( '/tmp/out.xlsx' );
 */
class TF_FR_XLSX_Writer {

	const STYLE_DEFAULT  = 0;
	const STYLE_HEADER   = 1;
	const STYLE_DATETIME = 2;
	const STYLE_DATE     = 3;
	const STYLE_NUMBER   = 4;

	protected $sheet_name;
	protected $columns = array();
	protected $widths  = array();
	protected $body;
	protected $body_path;
	protected $row_num = 0;

	public function __construct( $sheet_name = 'Sheet1' ) {
		$name             = preg_replace( '/[\\\\\/\?\*\[\]:]/', ' ', (string) $sheet_name );
		$this->sheet_name = function_exists( 'mb_substr' ) ? mb_substr( trim( $name ), 0, 31 ) : substr( trim( $name ), 0, 31 );
		if ( '' === $this->sheet_name ) {
			$this->sheet_name = 'Sheet1';
		}
		$this->body_path = tempnam( self::tmp_dir(), 'tf_fr' );
		$this->body      = fopen( $this->body_path, 'w+b' );
	}

	public static function supported() {
		return class_exists( 'ZipArchive' );
	}

	protected static function tmp_dir() {
		return function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
	}

	/**
	 * @param array[] $columns each: label, kind (text|number|datetime|date|bool|url|email|choice)
	 */
	public function set_columns( $columns ) {
		$this->columns = array_values( $columns );
		$header        = array();
		foreach ( $this->columns as $i => $col ) {
			$header[]           = $col['label'];
			$this->widths[ $i ] = max( 8, min( 60, self::text_width( $col['label'] ) + 4 ) );
		}
		$this->write_row( $header, true );
	}

	public function add_row( $values ) {
		$this->write_row( array_values( $values ), false );
	}

	protected function write_row( $values, $is_header ) {
		$this->row_num++;
		$r   = $this->row_num;
		$xml = '<row r="' . $r . '">';

		foreach ( $values as $i => $value ) {
			$ref  = self::col_letter( $i ) . $r;
			$kind = $is_header ? 'header' : ( isset( $this->columns[ $i ]['kind'] ) ? $this->columns[ $i ]['kind'] : 'text' );

			if ( null === $value || '' === $value ) {
				continue;
			}

			if ( 'header' === $kind ) {
				$xml .= '<c r="' . $ref . '" t="inlineStr" s="' . self::STYLE_HEADER . '"><is><t>' . self::esc( $value ) . '</t></is></c>';
				continue;
			}

			if ( 'bool' === $kind ) {
				$value = $value ? 'Yes' : 'No';
			}

			if ( ( 'datetime' === $kind || 'date' === $kind ) && is_string( $value ) ) {
				$serial = self::excel_date( $value );
				if ( null !== $serial ) {
					$style = ( 'date' === $kind || strlen( $value ) <= 10 ) ? self::STYLE_DATE : self::STYLE_DATETIME;
					$xml  .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $serial . '</v></c>';
					$this->track_width( $i, 'datetime' === $kind ? 17 : 11 );
					continue;
				}
			}

			if ( 'number' === $kind && is_numeric( $value ) ) {
				$xml .= '<c r="' . $ref . '" s="' . self::STYLE_NUMBER . '"><v>' . ( 0 + $value ) . '</v></c>';
				$this->track_width( $i, strlen( (string) $value ) + 2 );
				continue;
			}

			$text = (string) $value;
			$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc( $text ) . '</t></is></c>';
			$this->track_width( $i, self::text_width( $text ) + 2 );
		}

		$xml .= '</row>';
		fwrite( $this->body, $xml );
	}

	protected function track_width( $i, $w ) {
		$this->widths[ $i ] = max( isset( $this->widths[ $i ] ) ? $this->widths[ $i ] : 8, min( 60, $w ) );
	}

	protected static function text_width( $text ) {
		$first = strtok( (string) $text, "\n" );
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $first, 'UTF-8' ) : strlen( (string) $first );
	}

	public function save( $path ) {
		if ( ! self::supported() ) {
			return false;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return false;
		}

		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
			. '</Types>' );

		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
			. '</Relationships>' );

		$zip->addFromString( 'docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
			. '<dc:title>' . self::esc( $this->sheet_name ) . '</dc:title><dc:creator>Form Reports</dc:creator>'
			. '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate( 'Y-m-d\TH:i:s\Z' ) . '</dcterms:created>'
			. '</cp:coreProperties>' );

		$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . self::esc( $this->sheet_name ) . '" sheetId="1" r:id="rId1"/></sheets>'
			. ( $this->row_num > 1 ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . str_replace( "'", "''", self::esc( $this->sheet_name ) ) . '\'!$A$1:$' . self::col_letter( max( 0, count( $this->columns ) - 1 ) ) . '$' . $this->row_num . '</definedName></definedNames>' : '' )
			. '</workbook>' );

		$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>' );

		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="2"><numFmt numFmtId="164" formatCode="yyyy-mm-dd hh:mm"/><numFmt numFmtId="165" formatCode="yyyy-mm-dd"/></numFmts>'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF26304A"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="5">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
			. '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>' );

		// Assemble the sheet from header + streamed body + footer.
		$sheet_path = tempnam( self::tmp_dir(), 'tf_fr' );
		$out        = fopen( $sheet_path, 'wb' );
		$cols_xml   = '';
		foreach ( $this->widths as $i => $w ) {
			$n         = $i + 1;
			$cols_xml .= '<col min="' . $n . '" max="' . $n . '" width="' . $w . '" customWidth="1"/>';
		}
		$last_col = self::col_letter( max( 0, count( $this->columns ) - 1 ) );
		fwrite( $out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
			. '<sheetFormatPr defaultRowHeight="15"/>'
			. ( $cols_xml ? '<cols>' . $cols_xml . '</cols>' : '' )
			. '<sheetData>' );
		rewind( $this->body );
		stream_copy_to_stream( $this->body, $out );
		fwrite( $out, '</sheetData>'
			. ( $this->row_num > 1 ? '<autoFilter ref="A1:' . $last_col . $this->row_num . '"/>' : '' )
			. '</worksheet>' );
		fclose( $out );

		$zip->addFile( $sheet_path, 'xl/worksheets/sheet1.xml' );
		$ok = $zip->close();

		@unlink( $sheet_path ); // phpcs:ignore
		$this->cleanup();
		return $ok;
	}

	public function cleanup() {
		if ( is_resource( $this->body ) ) {
			fclose( $this->body );
		}
		if ( $this->body_path && file_exists( $this->body_path ) ) {
			@unlink( $this->body_path ); // phpcs:ignore
		}
	}

	public static function col_letter( $index ) {
		$index  = (int) $index;
		$letter = '';
		do {
			$letter = chr( 65 + ( $index % 26 ) ) . $letter;
			$index  = intdiv( $index, 26 ) - 1;
		} while ( $index >= 0 );
		return $letter;
	}

	/**
	 * "Y-m-d" or "Y-m-d H:i:s" to an Excel serial number (1900 date system).
	 */
	public static function excel_date( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m ) ) {
			return null;
		}
		// Seconds since 1899-12-30 (Excel's day zero), computed in UTC so no time zone shifts.
		$ts = gmmktime(
			isset( $m[4] ) ? (int) $m[4] : 0,
			isset( $m[5] ) ? (int) $m[5] : 0,
			isset( $m[6] ) ? (int) $m[6] : 0,
			(int) $m[2],
			(int) $m[3],
			(int) $m[1]
		);
		return round( ( $ts + 2209161600 ) / 86400, 8 );
	}

	protected static function esc( $value ) {
		$value = preg_replace( '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value );
		return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
