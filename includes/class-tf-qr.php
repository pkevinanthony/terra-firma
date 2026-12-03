<?php
/**
 * Minimal QR code generator (byte mode, error correction level M, versions 1–15).
 * Enough for otpauth:// URIs. Outputs an SVG string, so no image libraries are needed.
 *
 * Algorithm follows the public QR specification (ISO/IEC 18004).
 */

defined( 'ABSPATH' ) || exit;

class TF_QR {

	// Level M tables, indexed by version (index 0 unused).
	private static $ecc_per_block = array( -1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24 );
	private static $num_blocks    = array( -1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10 );

	private $size;
	private $modules  = array();
	private $function = array();

	/**
	 * @param string $text Bytes to encode.
	 * @return bool[][]|null Matrix of dark (true) modules, or null if too long.
	 */
	public static function matrix( $text ) {
		$qr = new self();
		return $qr->encode( (string) $text );
	}

	/**
	 * @param string $text   Text to encode.
	 * @param int    $scale  Pixel size per module.
	 * @param string $label  Accessible label.
	 * @return string SVG markup ('' if the text is too long).
	 */
	public static function svg( $text, $scale = 5, $label = '' ) {
		$m = self::matrix( $text );
		if ( ! $m ) {
			return '';
		}
		$quiet = 4;
		$n     = count( $m );
		$dim   = ( $n + 2 * $quiet );
		$path  = '';
		foreach ( $m as $y => $row ) {
			foreach ( $row as $x => $dark ) {
				if ( $dark ) {
					$path .= 'M' . ( $x + $quiet ) . ',' . ( $y + $quiet ) . 'h1v1h-1z';
				}
			}
		}
		$px = $dim * (int) $scale;
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges" role="img" aria-label="' . esc_attr( $label ) . '">'
			. '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
	}

	private function encode( $text ) {
		$bytes = array_values( unpack( 'C*', $text ) ? unpack( 'C*', $text ) : array() );

		// Pick the smallest version that fits.
		$version = 0;
		for ( $v = 1; $v <= 15; $v++ ) {
			$cap_bits = self::num_data_codewords( $v ) * 8;
			$need     = 4 + ( $v < 10 ? 8 : 16 ) + 8 * count( $bytes );
			if ( $need <= $cap_bits ) {
				$version = $v;
				break;
			}
		}
		if ( ! $version ) {
			return null;
		}

		// Bit stream.
		$bits = array();
		$push = function ( $val, $len ) use ( &$bits ) {
			for ( $i = $len - 1; $i >= 0; $i-- ) {
				$bits[] = ( $val >> $i ) & 1;
			}
		};
		$push( 4, 4 ); // Byte mode.
		$push( count( $bytes ), $version < 10 ? 8 : 16 );
		foreach ( $bytes as $b ) {
			$push( $b, 8 );
		}
		$cap = self::num_data_codewords( $version ) * 8;
		$push( 0, min( 4, $cap - count( $bits ) ) );
		$push( 0, ( 8 - count( $bits ) % 8 ) % 8 );
		for ( $pad = 0xEC; count( $bits ) < $cap; $pad ^= 0xEC ^ 0x11 ) {
			$push( $pad, 8 );
		}
		$data = array();
		for ( $i = 0; $i < count( $bits ); $i += 8 ) {
			$byte = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$byte = ( $byte << 1 ) | $bits[ $i + $j ];
			}
			$data[] = $byte;
		}

		$this->size = $version * 4 + 17;
		$codewords  = $this->add_ecc_and_interleave( $data, $version );

		// Try every mask, keep the lowest penalty.
		$best = null;
		$best_penalty = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$this->modules  = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
			$this->function = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
			$this->draw_function_patterns( $version );
			$this->draw_codewords( $codewords );
			$this->apply_mask( $mask );
			$this->draw_format_bits( $mask );
			$p = $this->penalty();
			if ( $p < $best_penalty ) {
				$best_penalty = $p;
				$best         = $this->modules;
			}
		}
		return $best;
	}

	private static function num_raw_data_modules( $ver ) {
		$result = ( 16 * $ver + 128 ) * $ver + 64;
		if ( $ver >= 2 ) {
			$num_align = intdiv( $ver, 7 ) + 2;
			$result   -= ( 25 * $num_align - 10 ) * $num_align - 55;
			if ( $ver >= 7 ) {
				$result -= 36;
			}
		}
		return $result;
	}

	private static function num_data_codewords( $ver ) {
		return intdiv( self::num_raw_data_modules( $ver ), 8 ) - self::$ecc_per_block[ $ver ] * self::$num_blocks[ $ver ];
	}

	private static function gf_mul( $x, $y ) {
		$z = 0;
		for ( $i = 7; $i >= 0; $i-- ) {
			$z  = ( ( $z << 1 ) ^ ( ( $z >> 7 ) * 0x11D ) ) & 0xFF;
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}
		return $z;
	}

	private static function rs_divisor( $degree ) {
		$result = array_fill( 0, $degree, 0 );
		$result[ $degree - 1 ] = 1;
		$root = 1;
		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$result[ $j ] = self::gf_mul( $result[ $j ], $root );
				if ( $j + 1 < $degree ) {
					$result[ $j ] ^= $result[ $j + 1 ];
				}
			}
			$root = self::gf_mul( $root, 0x02 );
		}
		return $result;
	}

	private static function rs_remainder( $data, $divisor ) {
		$result = array_fill( 0, count( $divisor ), 0 );
		foreach ( $data as $b ) {
			$factor = $b ^ array_shift( $result );
			$result[] = 0;
			foreach ( $divisor as $i => $coef ) {
				$result[ $i ] ^= self::gf_mul( $coef, $factor );
			}
		}
		return $result;
	}

	private function add_ecc_and_interleave( $data, $ver ) {
		$num_blocks   = self::$num_blocks[ $ver ];
		$ecc_len      = self::$ecc_per_block[ $ver ];
		$raw          = intdiv( self::num_raw_data_modules( $ver ), 8 );
		$num_short    = $num_blocks - $raw % $num_blocks;
		$short_len    = intdiv( $raw, $num_blocks );
		$divisor      = self::rs_divisor( $ecc_len );
		$blocks       = array();
		$k            = 0;
		for ( $i = 0; $i < $num_blocks; $i++ ) {
			$len = $short_len - $ecc_len + ( $i < $num_short ? 0 : 1 );
			$dat = array_slice( $data, $k, $len );
			$k  += $len;
			$ecc = self::rs_remainder( $dat, $divisor );
			if ( $i < $num_short ) {
				$dat[] = 0;
			}
			$blocks[] = array_merge( $dat, $ecc );
		}
		$result = array();
		$blen   = count( $blocks[0] );
		for ( $i = 0; $i < $blen; $i++ ) {
			foreach ( $blocks as $j => $block ) {
				if ( $i !== $short_len - $ecc_len || $j >= $num_short ) {
					$result[] = $block[ $i ];
				}
			}
		}
		return $result;
	}

	private function set( $x, $y, $dark ) {
		$this->modules[ $y ][ $x ]  = (bool) $dark;
		$this->function[ $y ][ $x ] = true;
	}

	private function draw_function_patterns( $ver ) {
		$s = $this->size;
		for ( $i = 0; $i < $s; $i++ ) {
			$this->set( 6, $i, 0 === $i % 2 );
			$this->set( $i, 6, 0 === $i % 2 );
		}
		foreach ( array( array( 3, 3 ), array( $s - 4, 3 ), array( 3, $s - 4 ) ) as $c ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $c[0] + $dx;
					$y = $c[1] + $dy;
					if ( $x >= 0 && $x < $s && $y >= 0 && $y < $s ) {
						$dist = max( abs( $dx ), abs( $dy ) );
						$this->set( $x, $y, 2 !== $dist && 4 !== $dist );
					}
				}
			}
		}
		$pos = $this->alignment_positions( $ver );
		$n   = count( $pos );
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = 0; $j < $n; $j++ ) {
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $n - 1 === $j ) || ( $n - 1 === $i && 0 === $j ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$this->set( $pos[ $i ] + $dx, $pos[ $j ] + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
					}
				}
			}
		}
		$this->draw_format_bits( 0 ); // Reserve; redrawn after masking.
		if ( $ver >= 7 ) {
			$rem = $ver;
			for ( $i = 0; $i < 12; $i++ ) {
				$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
			}
			$bits = ( $ver << 12 ) | $rem;
			for ( $i = 0; $i < 18; $i++ ) {
				$bit = ( $bits >> $i ) & 1;
				$a   = $s - 11 + $i % 3;
				$b   = intdiv( $i, 3 );
				$this->set( $a, $b, $bit );
				$this->set( $b, $a, $bit );
			}
		}
	}

	private function alignment_positions( $ver ) {
		if ( 1 === $ver ) {
			return array();
		}
		$num  = intdiv( $ver, 7 ) + 2;
		$step = (int) ( ceil( ( $ver * 4 + 4 ) / ( $num * 2 - 2 ) ) * 2 );
		$res  = array( 6 );
		for ( $pos = $this->size - 7; count( $res ) < $num; $pos -= $step ) {
			array_splice( $res, 1, 0, array( $pos ) );
		}
		return $res;
	}

	private function draw_format_bits( $mask ) {
		$data = ( 0 << 3 ) | $mask; // Level M = 0b00.
		$rem  = $data;
		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
		}
		$bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;
		$bit  = function ( $i ) use ( $bits ) {
			return ( $bits >> $i ) & 1;
		};
		$s = $this->size;
		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set( 8, $i, $bit( $i ) );
		}
		$this->set( 8, 7, $bit( 6 ) );
		$this->set( 8, 8, $bit( 7 ) );
		$this->set( 7, 8, $bit( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set( 14 - $i, 8, $bit( $i ) );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->set( $s - 1 - $i, 8, $bit( $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set( 8, $s - 15 + $i, $bit( $i ) );
		}
		$this->set( 8, $s - 8, true );
	}

	private function draw_codewords( $data ) {
		$s     = $this->size;
		$i     = 0;
		$total = count( $data ) * 8;
		for ( $right = $s - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $s; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x      = $right - $j;
					$upward = 0 === ( ( $right + 1 ) & 2 );
					$y      = $upward ? $s - 1 - $vert : $vert;
					if ( ! $this->function[ $y ][ $x ] && $i < $total ) {
						$this->modules[ $y ][ $x ] = (bool) ( ( $data[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1 );
						$i++;
					}
				}
			}
		}
	}

	private function apply_mask( $mask ) {
		$s = $this->size;
		for ( $y = 0; $y < $s; $y++ ) {
			for ( $x = 0; $x < $s; $x++ ) {
				switch ( $mask ) {
					case 0: $inv = 0 === ( $x + $y ) % 2; break;
					case 1: $inv = 0 === $y % 2; break;
					case 2: $inv = 0 === $x % 3; break;
					case 3: $inv = 0 === ( $x + $y ) % 3; break;
					case 4: $inv = 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2; break;
					case 5: $inv = 0 === $x * $y % 2 + $x * $y % 3; break;
					case 6: $inv = 0 === ( $x * $y % 2 + $x * $y % 3 ) % 2; break;
					default: $inv = 0 === ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
				}
				if ( $inv && ! $this->function[ $y ][ $x ] ) {
					$this->modules[ $y ][ $x ] = ! $this->modules[ $y ][ $x ];
				}
			}
		}
	}

	/** Simplified penalty: runs of 5+, 2x2 blocks and dark/light balance. */
	private function penalty() {
		$s = $this->size;
		$p = 0;
		$dark = 0;
		for ( $y = 0; $y < $s; $y++ ) {
			$run_x = 1;
			$run_y = 1;
			for ( $x = 0; $x < $s; $x++ ) {
				$dark += $this->modules[ $y ][ $x ] ? 1 : 0;
				if ( $x > 0 ) {
					if ( $this->modules[ $y ][ $x ] === $this->modules[ $y ][ $x - 1 ] ) {
						$run_x++;
						if ( 5 === $run_x ) {
							$p += 3;
						} elseif ( $run_x > 5 ) {
							$p++;
						}
					} else {
						$run_x = 1;
					}
					// Column runs (transpose).
					if ( $this->modules[ $x ][ $y ] === $this->modules[ $x - 1 ][ $y ] ) {
						$run_y++;
						if ( 5 === $run_y ) {
							$p += 3;
						} elseif ( $run_y > 5 ) {
							$p++;
						}
					} else {
						$run_y = 1;
					}
				}
				if ( $x > 0 && $y > 0 ) {
					$c = $this->modules[ $y ][ $x ];
					if ( $c === $this->modules[ $y ][ $x - 1 ] && $c === $this->modules[ $y - 1 ][ $x ] && $c === $this->modules[ $y - 1 ][ $x - 1 ] ) {
						$p += 3;
					}
				}
			}
		}
		$total = $s * $s;
		$k     = (int) ( ceil( abs( $dark * 20 - $total * 10 ) / $total ) - 1 );
		return $p + max( 0, $k ) * 10;
	}
}
