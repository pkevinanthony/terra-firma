<?php
/**
 * A small, dependency-free PDF writer: pages, Helvetica text (regular and
 * bold, WinAnsi / Western European characters), lines, filled rectangles
 * and JPEG images. Enough for invoices and packing slips.
 *
 * Coordinates are in points from the TOP-LEFT corner of the page.
 */

defined( 'ABSPATH' ) || exit;

class TF_PDF {

	private $w;
	private $h;
	private $pages  = array();
	private $cur    = -1;
	private $images = array();
	private static $widths;

	public function __construct( $size = 'A4' ) {
		if ( 'letter' === strtolower( (string) $size ) ) {
			$this->w = 612;
			$this->h = 792;
		} else {
			$this->w = 595.28;
			$this->h = 841.89;
		}
		if ( null === self::$widths ) {
			self::$widths = require __DIR__ . '/helvetica-widths.php';
		}
	}

	public function width() {
		return $this->w;
	}

	public function height() {
		return $this->h;
	}

	public function add_page() {
		$this->pages[] = '';
		$this->cur     = count( $this->pages ) - 1;
	}

	/** Switch to an earlier page (for footers once the page count is known). */
	public function set_page( $i ) {
		if ( isset( $this->pages[ $i ] ) ) {
			$this->cur = $i;
		}
	}

	public function page_count() {
		return count( $this->pages );
	}

	/* ---------------- Text ---------------- */

	/** UTF-8 to Windows-1252 bytes (characters outside it become "?"). */
	public static function ansi( $s ) {
		$s = (string) $s;
		$s = str_replace( array( "\xC2\xA0", "\xE2\x80\xAF", "\xE2\x80\x89" ), ' ', $s ); // Non-breaking and thin spaces.
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$prev = function_exists( 'mb_substitute_character' ) ? mb_substitute_character() : null;
			if ( null !== $prev ) {
				mb_substitute_character( 0x3F );
			}
			$out = mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
			if ( null !== $prev ) {
				mb_substitute_character( $prev );
			}
			return (string) $out;
		}
		$out = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false === $out ? preg_replace( '/[^\x20-\x7E]/', '?', $s ) : $out;
	}

	private static function esc( $ansi ) {
		return str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', '', '' ), $ansi );
	}

	/** Width in points of a UTF-8 string. */
	public function text_width( $s, $size = 10, $bold = false ) {
		$tbl = self::$widths[ $bold ? 'Helvetica-Bold' : 'Helvetica' ];
		$a   = self::ansi( $s );
		$sum = 0;
		$len = strlen( $a );
		for ( $i = 0; $i < $len; $i++ ) {
			$sum += $tbl[ ord( $a[ $i ] ) ];
		}
		return $sum * $size / 1000;
	}

	private static function rgb( $color ) {
		if ( is_string( $color ) ) {
			$hex = ltrim( $color, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$color = 6 === strlen( $hex ) ? array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ) : array( 0, 0, 0 );
		}
		return sprintf( '%.3F %.3F %.3F', $color[0] / 255, $color[1] / 255, $color[2] / 255 );
	}

	private function out( $s ) {
		if ( $this->cur < 0 ) {
			$this->add_page();
		}
		$this->pages[ $this->cur ] .= $s . "\n";
	}

	/**
	 * Write one line of text. $y is the baseline, measured from the top.
	 *
	 * @param string $align left|right|center — right/center align against $x.
	 */
	public function text( $x, $y, $s, $size = 10, $bold = false, $color = '#000000', $align = 'left' ) {
		$s = (string) $s;
		if ( '' === $s ) {
			return;
		}
		if ( 'right' === $align ) {
			$x -= $this->text_width( $s, $size, $bold );
		} elseif ( 'center' === $align ) {
			$x -= $this->text_width( $s, $size, $bold ) / 2;
		}
		$this->out( sprintf( 'BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, self::rgb( $color ), $x, $this->h - $y, self::esc( self::ansi( $s ) ) ) );
	}

	/** Split text into lines no wider than $width. */
	public function wrap( $s, $width, $size = 10, $bold = false ) {
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $s ) as $para ) {
			$line = '';
			foreach ( preg_split( '/ +/', trim( $para ) ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->text_width( $try, $size, $bold ) <= $width ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$lines[] = $line;
				}
				// Break words longer than a whole line.
				while ( $this->text_width( $word, $size, $bold ) > $width && mb_strlen( $word ) > 1 ) {
					$n = mb_strlen( $word );
					while ( $n > 1 && $this->text_width( mb_substr( $word, 0, $n ), $size, $bold ) > $width ) {
						--$n;
					}
					$lines[] = mb_substr( $word, 0, $n );
					$word    = mb_substr( $word, $n );
				}
				$line = $word;
			}
			$lines[] = $line;
		}
		return $lines;
	}

	/** Write wrapped text from $y (first baseline); returns the y after the last line. */
	public function paragraph( $x, $y, $s, $width, $size = 10, $bold = false, $color = '#000000', $leading = 1.35, $align = 'left' ) {
		foreach ( $this->wrap( $s, $width, $size, $bold ) as $line ) {
			$this->text( 'right' === $align ? $x + $width : $x, $y, $line, $size, $bold, $color, $align );
			$y += $size * $leading;
		}
		return $y;
	}

	/* ---------------- Shapes ---------------- */

	public function line( $x1, $y1, $x2, $y2, $width = 0.5, $color = '#cccccc' ) {
		$this->out( sprintf( '%.2F w %s RG %.2F %.2F m %.2F %.2F l S', $width, self::rgb( $color ), $x1, $this->h - $y1, $x2, $this->h - $y2 ) );
	}

	public function rect( $x, $y, $w, $h, $fill = '#f2f2f2' ) {
		$this->out( sprintf( '%s rg %.2F %.2F %.2F %.2F re f', self::rgb( $fill ), $x, $this->h - $y - $h, $w, $h ) );
	}

	/* ---------------- Images ---------------- */

	/**
	 * Add a JPEG (bytes). Other formats are converted with GD when available.
	 * Draws it inside the box keeping its proportions; returns the drawn height, or 0.
	 */
	public function image( $bytes, $x, $y, $max_w, $max_h ) {
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info ) {
			return 0;
		}
		if ( IMAGETYPE_JPEG !== $info[2] ) {
			$bytes = self::to_jpeg( $bytes );
			$info  = $bytes ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! $info ) {
				return 0;
			}
		}
		$channels = isset( $info['channels'] ) ? (int) $info['channels'] : 3;
		$key      = md5( $bytes );
		if ( ! isset( $this->images[ $key ] ) ) {
			$this->images[ $key ] = array(
				'n'     => count( $this->images ) + 1,
				'data'  => $bytes,
				'w'     => $info[0],
				'h'     => $info[1],
				'space' => 1 === $channels ? 'DeviceGray' : ( 4 === $channels ? 'DeviceCMYK' : 'DeviceRGB' ),
			);
		}
		$img   = $this->images[ $key ];
		$scale = min( $max_w / $img['w'], $max_h / $img['h'] );
		$w     = $img['w'] * $scale;
		$h     = $img['h'] * $scale;
		$this->out( sprintf( 'q %.2F 0 0 %.2F %.2F %.2F cm /I%d Do Q', $w, $h, $x, $this->h - $y - $h, $img['n'] ) );
		return $h;
	}

	/** Convert PNG/GIF/WebP bytes to JPEG on a white background using GD. */
	private static function to_jpeg( $bytes ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		$src = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $src ) {
			return '';
		}
		$w   = imagesx( $src );
		$h   = imagesy( $src );
		$dst = imagecreatetruecolor( $w, $h );
		imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopy( $dst, $src, 0, 0, 0, 0, $w, $h );
		ob_start();
		imagejpeg( $dst, null, 90 );
		$out = ob_get_clean();
		imagedestroy( $src );
		imagedestroy( $dst );
		return (string) $out;
	}

	/* ---------------- Output ---------------- */

	/** The finished document as a string. */
	public function output( $title = '' ) {
		if ( ! $this->pages ) {
			$this->add_page();
		}
		$objs  = array();
		$n     = 0;
		$alloc = function () use ( &$n ) {
			return ++$n;
		};

		$catalog = $alloc();
		$pages   = $alloc();
		$f1      = $alloc();
		$f2      = $alloc();
		$info    = $alloc();

		$objs[ $f1 ] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[ $f2 ] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

		$xobjects = '';
		foreach ( $this->images as $img ) {
			$id                 = $alloc();
			$decode             = 'DeviceCMYK' === $img['space'] ? ' /Decode [1 0 1 0 1 0 1 0]' : '';
			$objs[ $id ]        = array(
				'dict'   => sprintf( '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /DCTDecode%s /Length %d >>', $img['w'], $img['h'], $img['space'], $decode, strlen( $img['data'] ) ),
				'stream' => $img['data'],
			);
			$xobjects          .= sprintf( ' /I%d %d 0 R', $img['n'], $id );
		}
		$resources = sprintf( '<< /Font << /F1 %d 0 R /F2 %d 0 R >>%s >>', $f1, $f2, $xobjects ? ' /XObject <<' . $xobjects . ' >>' : '' );

		$kids = array();
		foreach ( $this->pages as $content ) {
			$page_id    = $alloc();
			$content_id = $alloc();
			$kids[]     = $page_id . ' 0 R';
			$data       = $content;
			$filter     = '';
			if ( function_exists( 'gzcompress' ) ) {
				$data   = gzcompress( $content );
				$filter = ' /Filter /FlateDecode';
			}
			$objs[ $page_id ]    = sprintf( '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $pages, $this->w, $this->h, $resources, $content_id );
			$objs[ $content_id ] = array(
				'dict'   => sprintf( '<< /Length %d%s >>', strlen( $data ), $filter ),
				'stream' => $data,
			);
		}
		$objs[ $pages ]   = sprintf( '<< /Type /Pages /Kids [%s] /Count %d >>', implode( ' ', $kids ), count( $kids ) );
		$objs[ $catalog ] = sprintf( '<< /Type /Catalog /Pages %d 0 R >>', $pages );
		$objs[ $info ]    = sprintf( '<< /Producer (Terra Firma) /Title (%s) /CreationDate (D:%s) >>', self::esc( self::ansi( $title ) ), gmdate( 'YmdHis' ) . 'Z' );

		ksort( $objs );
		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objs as $id => $obj ) {
			$offsets[ $id ] = strlen( $pdf );
			if ( is_array( $obj ) ) {
				$pdf .= $id . " 0 obj\n" . $obj['dict'] . "\nstream\n" . $obj['stream'] . "\nendstream\nendobj\n";
			} else {
				$pdf .= $id . " 0 obj\n" . $obj . "\nendobj\n";
			}
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( $n + 1 ) . "\n0000000000 65535 f \n";
		for ( $i = 1; $i <= $n; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}
		$pdf .= sprintf( "trailer\n<< /Size %d /Root %d 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF\n", $n + 1, $catalog, $info, $xref );
		return $pdf;
	}
}
