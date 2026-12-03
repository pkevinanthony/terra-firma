<?php
/**
 * .wpress archive reader/writer — the same simple format All-in-One WP
 * Migration uses, so backups move both ways between the two plugins.
 *
 * Each file is a 4377-byte header followed by its raw bytes:
 *   name  255  file name (no path)
 *   size   14  content size in bytes (decimal)
 *   mtime  12  modification time
 *   path 4096  folder inside the archive ('.' for the top level)
 * The archive ends with a 4377-byte block of zeros.
 *
 * Pure PHP, no zip extension needed, and every operation can stop and resume
 * at a byte offset so huge sites never hit a timeout.
 */

defined( 'ABSPATH' ) || exit;

class TF_Archive {

	const HEADER = 4377;
	const CHUNK  = 524288;

	private $file;
	private $h;

	public function __construct( $file, $mode = 'r' ) {
		$this->file = $file;
		$this->h    = @fopen( $file, 'a' === $mode ? 'cb' : 'rb' ); // phpcs:ignore
		if ( ! $this->h ) {
			throw new RuntimeException( 'Can’t open archive: ' . basename( $file ) );
		}
		if ( 'a' === $mode ) {
			fseek( $this->h, 0, SEEK_END );
		}
	}

	public function __destruct() {
		if ( $this->h ) {
			fclose( $this->h );
		}
	}

	public function tell() {
		return (int) ftell( $this->h );
	}

	public function seek( $offset ) {
		fseek( $this->h, (int) $offset, SEEK_SET );
	}

	public function size() {
		$st = fstat( $this->h );
		return (int) $st['size'];
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	public static function header( $rel, $size, $mtime ) {
		$rel  = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
		$name = basename( $rel );
		$dir  = dirname( $rel );
		return pack( 'a255a14a12a4096', $name, (string) (int) $size, (string) (int) $mtime, '' === $dir ? '.' : $dir );
	}

	private function write( $data ) {
		$n = fwrite( $this->h, $data );
		if ( false === $n || strlen( $data ) !== $n ) {
			throw new RuntimeException( 'Out of disk space while writing the backup.' );
		}
	}

	/**
	 * Add a file (or continue adding it).
	 *
	 * @param string $abs      Source file.
	 * @param string $rel      Path inside the archive.
	 * @param int    $offset   Bytes already copied (0 = new file; updated).
	 * @param float  $deadline microtime() to stop at.
	 * @return bool True when the whole file is in.
	 */
	public function add_file( $abs, $rel, &$offset, $deadline ) {
		$in = @fopen( $abs, 'rb' ); // phpcs:ignore
		if ( ! $in ) {
			return true; // Vanished or unreadable: skip it.
		}
		$st = fstat( $in );
		if ( 0 === (int) $offset ) {
			$this->write( self::header( $rel, $st['size'], $st['mtime'] ) );
			$offset = 0;
		}
		fseek( $in, $offset );
		$left = (int) $st['size'] - (int) $offset;
		while ( $left > 0 ) {
			$buf = fread( $in, min( self::CHUNK, $left ) );
			if ( false === $buf || '' === $buf ) {
				// File shrank while we read it: pad so the header stays truthful.
				$buf = str_repeat( "\0", min( self::CHUNK, $left ) );
			}
			$this->write( $buf );
			$offset += strlen( $buf );
			$left   -= strlen( $buf );
			if ( $left > 0 && microtime( true ) > $deadline ) {
				fclose( $in );
				return false;
			}
		}
		fclose( $in );
		$offset = 0;
		return true;
	}

	public function add_string( $rel, $content ) {
		$this->write( self::header( $rel, strlen( $content ), time() ) . $content );
	}

	public function close() {
		$this->write( str_repeat( "\0", self::HEADER ) );
		fflush( $this->h );
	}

	/** Remove a half-written file entry after a crash, before resuming. */
	public function truncate( $offset ) {
		ftruncate( $this->h, (int) $offset );
		fseek( $this->h, 0, SEEK_END );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Read the header at the current position.
	 *
	 * @return array|null array( path, size, mtime, data_offset ) or null at the end.
	 */
	public function next() {
		$block = fread( $this->h, self::HEADER );
		if ( false === $block || strlen( $block ) < self::HEADER || str_repeat( "\0", self::HEADER ) === $block ) {
			return null;
		}
		$d    = unpack( 'a255name/a14size/a12mtime/a4096path', $block );
		$name = rtrim( $d['name'], "\0" );
		$path = rtrim( $d['path'], "\0" );
		if ( '' === $name ) {
			return null;
		}
		return array(
			'path'   => ( '.' === $path || '' === $path ) ? $name : $path . '/' . $name,
			'size'   => (int) rtrim( $d['size'], "\0" ),
			'mtime'  => (int) rtrim( $d['mtime'], "\0" ),
			'offset' => $this->tell(),
		);
	}

	public function skip( $entry ) {
		$this->seek( $entry['offset'] + $entry['size'] );
	}

	public function read( $entry, $max = 0 ) {
		$this->seek( $entry['offset'] );
		$len = $max ? min( $max, $entry['size'] ) : $entry['size'];
		return $len > 0 ? (string) fread( $this->h, $len ) : '';
	}

	/**
	 * Copy an entry to disk, resumable.
	 *
	 * @param int $done Bytes already written (updated).
	 * @return bool True when finished.
	 */
	public function extract( $entry, $dest, &$done, $deadline ) {
		$dir = dirname( $dest );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			throw new RuntimeException( 'Can’t create folder ' . $dir );
		}
		$out = @fopen( $dest, $done ? 'cb' : 'wb' ); // phpcs:ignore
		if ( ! $out ) {
			throw new RuntimeException( 'Can’t write ' . $dest );
		}
		fseek( $out, $done );
		$this->seek( $entry['offset'] + $done );
		$left = $entry['size'] - $done;
		while ( $left > 0 ) {
			$buf = fread( $this->h, min( self::CHUNK, $left ) );
			if ( false === $buf || '' === $buf ) {
				fclose( $out );
				throw new RuntimeException( 'The backup file is incomplete (it may not have finished uploading).' );
			}
			fwrite( $out, $buf );
			$done += strlen( $buf );
			$left -= strlen( $buf );
			if ( $left > 0 && microtime( true ) > $deadline ) {
				fclose( $out );
				return false;
			}
		}
		fclose( $out );
		if ( $entry['mtime'] ) {
			@touch( $dest, $entry['mtime'] ); // phpcs:ignore
		}
		$done = 0;
		$this->seek( $entry['offset'] + $entry['size'] );
		return true;
	}

	/** Quick sanity check: last block is the end marker. */
	public function complete() {
		$size = $this->size();
		if ( $size < self::HEADER ) {
			return false;
		}
		$pos = $this->tell();
		$this->seek( $size - self::HEADER );
		$end = fread( $this->h, self::HEADER );
		$this->seek( $pos );
		return str_repeat( "\0", self::HEADER ) === $end;
	}

	/** Find root-level metadata files (package.json, database.sql). */
	public function locate( $names ) {
		$found = array();
		$this->seek( 0 );
		while ( ( $e = $this->next() ) ) {
			if ( in_array( $e['path'], $names, true ) ) {
				$found[ $e['path'] ] = $e;
				if ( count( $found ) === count( $names ) ) {
					break;
				}
			}
			$this->skip( $e );
		}
		$this->seek( 0 );
		return $found;
	}
}
