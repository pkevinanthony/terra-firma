<?php
/**
 * File manager engine: every file operation, confined to wp-content.
 *
 * Paths come in relative to wp-content ("themes/x/style.css") and are
 * resolved with realpath(), so "..", absolute paths and symlinks that point
 * outside wp-content are refused. Deleting moves files to a Trash folder and
 * saving keeps the previous version, so mistakes can be undone.
 */

defined( 'ABSPATH' ) || exit;

class TF_Files {

	const MOD       = 'file_manager';
	const TRASH_DIR = 'terra-firma-trash';
	const TRASH_IDX = 'tf_fm_trash';
	const LOG       = 'tf_fm_log';
	const MAX_EDIT  = 2097152; // 2 MB: larger files are view/download only.

	/** Files whose loss or a typo in which takes the site down. */
	const CRITICAL = array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'maintenance.php', 'sunrise.php', 'index.php' );

	public static function root() {
		static $root = null;
		if ( null === $root ) {
			$root = wp_normalize_path( (string) realpath( WP_CONTENT_DIR ) );
		}
		return $root;
	}

	public static function trash_root() {
		return self::root() . '/' . self::TRASH_DIR;
	}

	/* ------------------------------------------------------------------ */
	/* What's allowed                                                      */
	/* ------------------------------------------------------------------ */

	/** No changes at all: DISALLOW_FILE_MODS or the module's read-only switch. */
	public static function read_only() {
		return ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) || (bool) TF_Settings::get_value( self::MOD, 'read_only', false );
	}

	/** Editing file contents in the browser: off with DISALLOW_FILE_EDIT too. */
	public static function can_edit() {
		return ! self::read_only() && ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT );
	}

	/* ------------------------------------------------------------------ */
	/* Paths                                                               */
	/* ------------------------------------------------------------------ */

	/** Clean a relative path: forward slashes, no leading slash, no "." parts. */
	public static function clean( $rel ) {
		$rel = wp_normalize_path( (string) $rel );
		if ( false !== strpos( $rel, "\0" ) ) {
			return null;
		}
		$out = array();
		foreach ( explode( '/', $rel ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				return null;
			}
			$out[] = $part;
		}
		return implode( '/', $out );
	}

	/**
	 * Absolute path of an existing file or folder inside wp-content.
	 *
	 * @return string|WP_Error
	 */
	public static function existing( $rel ) {
		$rel = self::clean( $rel );
		if ( null === $rel ) {
			return new WP_Error( 'tf_fm', __( 'That path isn’t allowed.', 'terra-firma' ) );
		}
		$abs  = self::root() . ( '' === $rel ? '' : '/' . $rel );
		$real = realpath( $abs );
		if ( false === $real ) {
			return new WP_Error( 'tf_fm', __( 'That file or folder doesn’t exist (any more).', 'terra-firma' ) );
		}
		$real = wp_normalize_path( $real );
		if ( $real !== self::root() && 0 !== strpos( $real, self::root() . '/' ) ) {
			return new WP_Error( 'tf_fm', __( 'That path leads outside wp-content, so it’s blocked.', 'terra-firma' ) );
		}
		return $real;
	}

	/**
	 * Absolute path for a new item named $name in folder $dir_rel.
	 *
	 * @return string|WP_Error
	 */
	public static function new_path( $dir_rel, $name ) {
		$dir = self::existing( $dir_rel );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		if ( ! is_dir( $dir ) ) {
			return new WP_Error( 'tf_fm', __( 'That folder doesn’t exist.', 'terra-firma' ) );
		}
		$name = self::valid_name( $name );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		return $dir . '/' . $name;
	}

	public static function valid_name( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name || '.' === $name || '..' === $name || preg_match( '#[/\\\\\x00-\x1f]#', $name ) || strlen( $name ) > 200 ) {
			return new WP_Error( 'tf_fm', __( 'Use a name without slashes or special characters.', 'terra-firma' ) );
		}
		return $name;
	}

	/** wp-content-relative path of an absolute one. */
	public static function rel( $abs ) {
		$abs = wp_normalize_path( $abs );
		return ltrim( (string) substr( $abs, strlen( self::root() ) ), '/' );
	}

	private static function in_trash( $abs ) {
		$abs = wp_normalize_path( $abs );
		return $abs === self::trash_root() || 0 === strpos( $abs, self::trash_root() . '/' );
	}

	/** Changes to wp-content itself and the Trash folder go through their own tools only. */
	private static function guard_write( $abs ) {
		if ( self::read_only() ) {
			return new WP_Error( 'tf_fm', __( 'The file manager is read-only on this site.', 'terra-firma' ) );
		}
		if ( wp_normalize_path( $abs ) === self::root() ) {
			return new WP_Error( 'tf_fm', __( 'The wp-content folder itself can’t be changed.', 'terra-firma' ) );
		}
		if ( self::in_trash( $abs ) ) {
			return new WP_Error( 'tf_fm', __( 'Use Trash to restore or remove deleted files.', 'terra-firma' ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function info( $abs ) {
		$is_dir = is_dir( $abs );
		$name   = basename( $abs );
		return array(
			'name'     => $name,
			'path'     => self::rel( $abs ),
			'type'     => $is_dir ? 'dir' : 'file',
			'ext'      => $is_dir ? '' : strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ),
			'size'     => $is_dir ? null : (int) @filesize( $abs ), // phpcs:ignore
			'modified' => (int) @filemtime( $abs ), // phpcs:ignore
			'perms'    => substr( sprintf( '%o', (int) @fileperms( $abs ) ), -4 ), // phpcs:ignore
			'writable' => wp_is_writable( $abs ),
			'link'     => is_link( $abs ),
			'critical' => ! $is_dir && dirname( wp_normalize_path( $abs ) ) === self::root() && in_array( $name, self::CRITICAL, true ),
		);
	}

	/** @return array|WP_Error */
	public static function listing( $rel ) {
		$dir = self::existing( $rel );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		if ( ! is_dir( $dir ) ) {
			return new WP_Error( 'tf_fm', __( 'That’s a file, not a folder.', 'terra-firma' ) );
		}
		if ( self::in_trash( $dir ) ) {
			return new WP_Error( 'tf_fm', __( 'Open Trash to see deleted files.', 'terra-firma' ) );
		}
		$items = array();
		$names = @scandir( $dir ); // phpcs:ignore
		if ( false === $names ) {
			return new WP_Error( 'tf_fm', __( 'This folder can’t be read (permissions).', 'terra-firma' ) );
		}
		foreach ( $names as $n ) {
			if ( '.' === $n || '..' === $n ) {
				continue;
			}
			$abs = $dir . '/' . $n;
			if ( self::in_trash( $abs ) ) {
				continue;
			}
			$real = realpath( $abs );
			if ( false !== $real && 0 !== strpos( wp_normalize_path( $real ) . '/', self::root() . '/' ) ) {
				continue; // Symlink pointing outside wp-content.
			}
			$items[] = self::info( $abs );
		}
		usort(
			$items,
			function ( $a, $b ) {
				return 'dir' === $a['type'] && 'dir' !== $b['type'] ? -1 : ( 'dir' !== $a['type'] && 'dir' === $b['type'] ? 1 : strnatcasecmp( $a['name'], $b['name'] ) );
			}
		);
		return array( 'path' => self::rel( $dir ), 'writable' => wp_is_writable( $dir ), 'items' => $items );
	}

	public static function is_text( $abs ) {
		$ext = strtolower( pathinfo( $abs, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'ico', 'zip', 'gz', 'tar', 'pdf', 'mp4', 'mov', 'mp3', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'wpress', 'sql.gz' ), true ) ) {
			return false;
		}
		$fh = @fopen( $abs, 'rb' ); // phpcs:ignore
		if ( ! $fh ) {
			return false;
		}
		$chunk = (string) fread( $fh, 8192 ); // phpcs:ignore
		fclose( $fh ); // phpcs:ignore
		return false === strpos( $chunk, "\0" );
	}

	/** @return array|WP_Error */
	public static function read( $rel ) {
		$abs = self::existing( $rel );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_file( $abs ) || self::in_trash( $abs ) ) {
			return new WP_Error( 'tf_fm', __( 'That isn’t a file.', 'terra-firma' ) );
		}
		$info = self::info( $abs );
		if ( $info['size'] > self::MAX_EDIT ) {
			return $info + array( 'content' => null, 'reason' => __( 'This file is too large to open here (over 2 MB). Download it instead.', 'terra-firma' ) );
		}
		if ( ! self::is_text( $abs ) ) {
			return $info + array( 'content' => null, 'reason' => __( 'This isn’t a text file. Download it to open it.', 'terra-firma' ) );
		}
		$c = (string) file_get_contents( $abs ); // phpcs:ignore
		if ( ! seems_utf8( $c ) ) {
			$c = mb_convert_encoding( $c, 'UTF-8', 'ISO-8859-1' );
		}
		return $info + array( 'content' => $c, 'editable' => self::can_edit() && $info['writable'] );
	}

	/** Filenames under a folder containing $q (case-insensitive). */
	public static function search( $rel, $q, $limit = 300 ) {
		$dir = self::existing( $rel );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$q = trim( (string) $q );
		if ( strlen( $q ) < 2 ) {
			return new WP_Error( 'tf_fm', __( 'Type at least two letters to search.', 'terra-firma' ) );
		}
		$out   = array();
		$start = microtime( true );
		$it    = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
				function ( $f ) {
					return ! ( $f->isDir() && ( self::in_trash( $f->getPathname() ) || in_array( $f->getFilename(), array( '.git', 'node_modules' ), true ) || $f->isLink() ) );
				}
			),
			RecursiveIteratorIterator::SELF_FIRST,
			RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $it as $f ) {
			if ( false !== stripos( $f->getFilename(), $q ) ) {
				$out[] = self::info( $f->getPathname() );
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
			if ( microtime( true ) - $start > 20 ) {
				break; // Huge folders: return what we have.
			}
		}
		return array( 'query' => $q, 'items' => $out, 'truncated' => count( $out ) >= $limit );
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Save text. Refuses if the file changed since it was opened, and PHP that
	 * wouldn't parse (a typo there can take the whole site down).
	 */
	public static function save( $rel, $content, $expected_mtime = 0 ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'tf_fm', __( 'Editing files is turned off on this site (DISALLOW_FILE_EDIT or read-only mode).', 'terra-firma' ) );
		}
		$abs = self::existing( $rel );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = self::guard_write( $abs );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! is_file( $abs ) || ! is_writable( $abs ) ) { // phpcs:ignore
			return new WP_Error( 'tf_fm', __( 'This file can’t be written (permissions).', 'terra-firma' ) );
		}
		clearstatcache( true, $abs );
		if ( $expected_mtime && (int) filemtime( $abs ) !== (int) $expected_mtime ) {
			return new WP_Error( 'tf_fm_conflict', __( 'This file was changed by someone or something else since you opened it. Reopen it to see the latest version.', 'terra-firma' ) );
		}
		$ext = strtolower( pathinfo( $abs, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'php', 'phtml', 'inc' ), true ) ) {
			$lint = self::lint_php( $content );
			if ( is_wp_error( $lint ) ) {
				return $lint;
			}
		}
		self::keep_version( $abs );
		if ( false === file_put_contents( $abs, $content, LOCK_EX ) ) { // phpcs:ignore
			return new WP_Error( 'tf_fm', __( 'Saving failed.', 'terra-firma' ) );
		}
		clearstatcache( true, $abs );
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $abs, true ); // phpcs:ignore
		}
		self::log( 'edit', self::rel( $abs ), size_format( strlen( $content ) ) );
		return self::info( $abs );
	}

	/** PHP syntax check without running the code. */
	public static function lint_php( $code ) {
		try {
			token_get_all( (string) $code, TOKEN_PARSE );
		} catch ( ParseError $e ) {
			/* translators: 1: line 2: message */
			return new WP_Error( 'tf_fm_lint', sprintf( __( 'Not saved: PHP error on line %1$d: %2$s. Saving this would likely break the site.', 'terra-firma' ), $e->getLine(), $e->getMessage() ), array( 'line' => $e->getLine() ) );
		}
		return true;
	}

	/** Keep the previous copy of a file before it's overwritten (last 10 per file). */
	private static function keep_version( $abs ) {
		$dir = self::trash_root() . '/versions/' . md5( self::rel( $abs ) );
		if ( ! self::ensure_trash() || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			return;
		}
		@copy( $abs, $dir . '/' . gmdate( 'Ymd-His' ) . '-' . basename( $abs ) ); // phpcs:ignore
		$all = glob( $dir . '/*' );
		if ( $all && count( $all ) > 10 ) {
			sort( $all );
			foreach ( array_slice( $all, 0, count( $all ) - 10 ) as $old ) {
				@unlink( $old ); // phpcs:ignore
			}
		}
	}

	/** Earlier versions of a file, newest first. */
	public static function versions( $rel ) {
		$rel = self::clean( $rel );
		$dir = self::trash_root() . '/versions/' . md5( (string) $rel );
		$out = array();
		foreach ( (array) glob( $dir . '/*' ) as $f ) {
			$out[] = array( 'id' => basename( $f ), 'saved' => (int) filemtime( $f ), 'size' => (int) filesize( $f ) );
		}
		usort( $out, function ( $a, $b ) { return strcmp( $b['id'], $a['id'] ); } );
		return $out;
	}

	public static function version_content( $rel, $id ) {
		$id  = basename( (string) $id );
		$abs = self::trash_root() . '/versions/' . md5( (string) self::clean( $rel ) ) . '/' . $id;
		return is_file( $abs ) ? (string) file_get_contents( $abs ) : new WP_Error( 'tf_fm', __( 'That version is gone.', 'terra-firma' ) ); // phpcs:ignore
	}

	public static function create( $dir_rel, $name, $type ) {
		$abs = self::new_path( $dir_rel, $name );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = self::guard_write( $abs );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( file_exists( $abs ) ) {
			return new WP_Error( 'tf_fm', __( 'Something with that name is already here.', 'terra-firma' ) );
		}
		$done = 'dir' === $type ? wp_mkdir_p( $abs ) : false !== file_put_contents( $abs, '' ); // phpcs:ignore
		if ( ! $done ) {
			return new WP_Error( 'tf_fm', __( 'It couldn’t be created (permissions).', 'terra-firma' ) );
		}
		self::log( 'dir' === $type ? 'new folder' : 'new file', self::rel( $abs ) );
		return self::info( $abs );
	}

	public static function rename( $rel, $new_name ) {
		$abs = self::existing( $rel );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = self::guard_write( $abs );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$to = self::new_path( self::rel( dirname( $abs ) ), $new_name );
		if ( is_wp_error( $to ) ) {
			return $to;
		}
		if ( file_exists( $to ) ) {
			return new WP_Error( 'tf_fm', __( 'Something with that name is already here.', 'terra-firma' ) );
		}
		if ( ! @rename( $abs, $to ) ) { // phpcs:ignore
			return new WP_Error( 'tf_fm', __( 'Renaming failed (permissions).', 'terra-firma' ) );
		}
		self::log( 'rename', self::rel( $abs ), '→ ' . basename( $to ) );
		return self::info( $to );
	}

	/** Move or copy items into a folder. */
	public static function transfer( $rels, $dest_rel, $copy = false ) {
		$dest = self::existing( $dest_rel );
		if ( is_wp_error( $dest ) || ! is_dir( $dest ) ) {
			return is_wp_error( $dest ) ? $dest : new WP_Error( 'tf_fm', __( 'Choose a folder to move into.', 'terra-firma' ) );
		}
		$ok = self::guard_write( $dest . '/x' );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$done = array();
		$errs = array();
		foreach ( (array) $rels as $rel ) {
			$abs = self::existing( $rel );
			if ( is_wp_error( $abs ) || is_wp_error( self::guard_write( $abs ) ) ) {
				$errs[] = (string) $rel;
				continue;
			}
			if ( is_dir( $abs ) && ( $dest === $abs || 0 === strpos( $dest . '/', $abs . '/' ) ) ) {
				$errs[] = (string) $rel . ' (' . __( 'can’t go inside itself', 'terra-firma' ) . ')';
				continue;
			}
			$to = self::unique( $dest . '/' . basename( $abs ) );
			$r  = $copy ? self::copy_any( $abs, $to ) : @rename( $abs, $to ); // phpcs:ignore
			if ( $r ) {
				$done[] = self::rel( $to );
			} else {
				$errs[] = (string) $rel;
			}
		}
		if ( $done ) {
			self::log( $copy ? 'copy' : 'move', implode( ', ', array_map( 'strval', (array) $rels ) ), '→ ' . ( self::rel( $dest ) ? self::rel( $dest ) : 'wp-content' ) );
		}
		return array( 'done' => $done, 'failed' => $errs );
	}

	private static function copy_any( $from, $to ) {
		if ( is_file( $from ) ) {
			return @copy( $from, $to ); // phpcs:ignore
		}
		if ( ! wp_mkdir_p( $to ) ) {
			return false;
		}
		foreach ( (array) scandir( $from ) as $n ) {
			if ( '.' === $n || '..' === $n ) {
				continue;
			}
			if ( ! self::copy_any( $from . '/' . $n, $to . '/' . $n ) ) {
				return false;
			}
		}
		return true;
	}

	/** "name.txt" → "name (2).txt" if taken. */
	public static function unique( $abs ) {
		if ( ! file_exists( $abs ) ) {
			return $abs;
		}
		$dir  = dirname( $abs );
		$base = basename( $abs );
		$dot  = strrpos( $base, '.' );
		$stem = $dot ? substr( $base, 0, $dot ) : $base;
		$ext  = $dot ? substr( $base, $dot ) : '';
		for ( $i = 2; $i < 1000; $i++ ) {
			$try = $dir . '/' . $stem . ' (' . $i . ')' . $ext;
			if ( ! file_exists( $try ) ) {
				return $try;
			}
		}
		return $dir . '/' . $stem . '-' . wp_generate_password( 6, false ) . $ext;
	}

	/* ------------------------------------------------------------------ */
	/* Trash                                                               */
	/* ------------------------------------------------------------------ */

	private static function ensure_trash() {
		$t = self::trash_root();
		if ( ! is_dir( $t ) && ! wp_mkdir_p( $t ) ) {
			return false;
		}
		if ( ! is_file( $t . '/.htaccess' ) ) {
			@file_put_contents( $t . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			@file_put_contents( $t . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		return true;
	}

	/** Move items to the Trash (kept 30 days). */
	public static function delete( $rels ) {
		if ( ! self::ensure_trash() ) {
			return new WP_Error( 'tf_fm', __( 'The Trash folder couldn’t be created, so nothing was deleted.', 'terra-firma' ) );
		}
		$index = (array) get_option( self::TRASH_IDX, array() );
		$done  = array();
		$errs  = array();
		foreach ( (array) $rels as $rel ) {
			$abs = self::existing( $rel );
			if ( is_wp_error( $abs ) || is_wp_error( self::guard_write( $abs ) ) ) {
				$errs[] = (string) $rel;
				continue;
			}
			$id  = gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 6, false );
			$box = self::trash_root() . '/' . $id;
			if ( ! wp_mkdir_p( $box ) || ! @rename( $abs, $box . '/' . basename( $abs ) ) ) { // phpcs:ignore
				$errs[] = (string) $rel;
				continue;
			}
			$index[ $id ] = array( 'path' => self::rel( $abs ), 'name' => basename( $abs ), 'dir' => is_dir( $box . '/' . basename( $abs ) ), 'time' => time(), 'user' => get_current_user_id() );
			$done[]       = self::rel( $abs );
		}
		update_option( self::TRASH_IDX, $index, false );
		if ( $done ) {
			self::log( 'delete', implode( ', ', $done ), __( 'moved to Trash', 'terra-firma' ) );
		}
		return array( 'done' => $done, 'failed' => $errs );
	}

	public static function trash_list() {
		$index = (array) get_option( self::TRASH_IDX, array() );
		$out   = array();
		foreach ( $index as $id => $t ) {
			if ( is_dir( self::trash_root() . '/' . $id ) ) {
				$out[] = array( 'id' => $id ) + $t;
			}
		}
		usort( $out, function ( $a, $b ) { return $b['time'] <=> $a['time']; } );
		return $out;
	}

	public static function restore( $id ) {
		if ( self::read_only() ) {
			return new WP_Error( 'tf_fm', __( 'The file manager is read-only on this site.', 'terra-firma' ) );
		}
		$index = (array) get_option( self::TRASH_IDX, array() );
		$id    = basename( (string) $id );
		if ( ! isset( $index[ $id ] ) ) {
			return new WP_Error( 'tf_fm', __( 'That item isn’t in the Trash.', 'terra-firma' ) );
		}
		$t    = $index[ $id ];
		$from = self::trash_root() . '/' . $id . '/' . $t['name'];
		$dir  = self::rel( dirname( self::root() . '/' . $t['path'] ) );
		$dest = self::existing( $dir );
		if ( is_wp_error( $dest ) ) {
			wp_mkdir_p( self::root() . '/' . self::clean( $dir ) );
			$dest = self::existing( $dir );
			if ( is_wp_error( $dest ) ) {
				return $dest;
			}
		}
		$to = self::unique( $dest . '/' . $t['name'] );
		if ( ! @rename( $from, $to ) ) { // phpcs:ignore
			return new WP_Error( 'tf_fm', __( 'Restoring failed (permissions).', 'terra-firma' ) );
		}
		@rmdir( self::trash_root() . '/' . $id ); // phpcs:ignore
		unset( $index[ $id ] );
		update_option( self::TRASH_IDX, $index, false );
		self::log( 'restore', self::rel( $to ) );
		return self::info( $to );
	}

	/** Permanently remove Trash items (all, or those older than $days). */
	public static function empty_trash( $ids = null, $days = 0 ) {
		$index = (array) get_option( self::TRASH_IDX, array() );
		$n     = 0;
		foreach ( $index as $id => $t ) {
			if ( ( null !== $ids && ! in_array( $id, (array) $ids, true ) ) || ( $days && $t['time'] > time() - $days * DAY_IN_SECONDS ) ) {
				continue;
			}
			self::rrmdir( self::trash_root() . '/' . $id );
			unset( $index[ $id ] );
			$n++;
		}
		update_option( self::TRASH_IDX, $index, false );
		if ( $n && ! $days ) {
			self::log( 'empty trash', '', sprintf( /* translators: %d: count */ _n( '%d item', '%d items', $n, 'terra-firma' ), $n ) );
		}
		return $n;
	}

	private static function rrmdir( $p ) {
		if ( is_link( $p ) || is_file( $p ) ) {
			return @unlink( $p ); // phpcs:ignore
		}
		if ( ! is_dir( $p ) ) {
			return true;
		}
		foreach ( (array) scandir( $p ) as $n ) {
			if ( '.' !== $n && '..' !== $n ) {
				self::rrmdir( $p . '/' . $n );
			}
		}
		return @rmdir( $p ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Upload, zip                                                         */
	/* ------------------------------------------------------------------ */

	/** One uploaded file ($_FILES entry) into a folder. */
	public static function upload( $dir_rel, $file, $overwrite = false ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'tf_fm', __( 'The upload didn’t arrive. It may be larger than the server allows.', 'terra-firma' ) );
		}
		$abs = self::new_path( $dir_rel, $file['name'] );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = self::guard_write( $abs );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( file_exists( $abs ) ) {
			if ( $overwrite && is_file( $abs ) ) {
				self::keep_version( $abs );
			} else {
				$abs = self::unique( $abs );
			}
		}
		if ( ! @move_uploaded_file( $file['tmp_name'], $abs ) ) { // phpcs:ignore
			return new WP_Error( 'tf_fm', __( 'The file couldn’t be saved there (permissions).', 'terra-firma' ) );
		}
		@chmod( $abs, 0644 ); // phpcs:ignore
		self::log( 'upload', self::rel( $abs ), size_format( (int) filesize( $abs ) ) );
		return self::info( $abs );
	}

	public static function zip( $rels, $dir_rel, $name ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'tf_fm', __( 'This server can’t make zip files (PHP zip extension missing).', 'terra-firma' ) );
		}
		$name = preg_match( '/\.zip$/i', (string) $name ) ? $name : $name . '.zip';
		$to   = self::new_path( $dir_rel, $name );
		if ( is_wp_error( $to ) ) {
			return $to;
		}
		$ok = self::guard_write( $to );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$to  = self::unique( $to );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $to, ZipArchive::CREATE ) ) {
			return new WP_Error( 'tf_fm', __( 'The zip file couldn’t be created.', 'terra-firma' ) );
		}
		foreach ( (array) $rels as $rel ) {
			$abs = self::existing( $rel );
			if ( is_wp_error( $abs ) || self::in_trash( $abs ) ) {
				continue;
			}
			self::zip_add( $zip, $abs, basename( $abs ) );
		}
		$zip->close();
		self::log( 'zip', self::rel( $to ), implode( ', ', array_map( 'strval', (array) $rels ) ) );
		return self::info( $to );
	}

	public static function zip_add( $zip, $abs, $as ) {
		if ( is_file( $abs ) ) {
			$zip->addFile( $abs, $as );
			return;
		}
		$zip->addEmptyDir( $as );
		foreach ( (array) scandir( $abs ) as $n ) {
			if ( '.' === $n || '..' === $n || is_link( $abs . '/' . $n ) || self::in_trash( $abs . '/' . $n ) ) {
				continue;
			}
			self::zip_add( $zip, $abs . '/' . $n, $as . '/' . $n );
		}
	}

	/** Extract a zip into a new folder next to it (never overwrites). */
	public static function unzip( $rel ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'tf_fm', __( 'This server can’t open zip files (PHP zip extension missing).', 'terra-firma' ) );
		}
		$abs = self::existing( $rel );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$ok = self::guard_write( $abs );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $abs ) ) {
			return new WP_Error( 'tf_fm', __( 'That zip file couldn’t be opened.', 'terra-firma' ) );
		}
		$total = 0;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$st = $zip->statIndex( $i );
			$n  = wp_normalize_path( (string) $st['name'] );
			if ( '' === $n || '/' === $n[0] || preg_match( '#(^|/)\.\.(/|$)#', $n ) || preg_match( '#^[a-z]:#i', $n ) ) {
				$zip->close();
				return new WP_Error( 'tf_fm', __( 'This zip tries to put files outside its folder, so it wasn’t extracted.', 'terra-firma' ) );
			}
			$total += (int) $st['size'];
		}
		if ( $total > 1073741824 ) {
			$zip->close();
			return new WP_Error( 'tf_fm', __( 'This zip unpacks to more than 1 GB, so it wasn’t extracted here.', 'terra-firma' ) );
		}
		$dest = self::unique( dirname( $abs ) . '/' . preg_replace( '/\.zip$/i', '', basename( $abs ) ) );
		if ( ! wp_mkdir_p( $dest ) || ! $zip->extractTo( $dest ) ) {
			$zip->close();
			return new WP_Error( 'tf_fm', __( 'Extracting failed (permissions or disk space).', 'terra-firma' ) );
		}
		$zip->close();
		self::log( 'unzip', self::rel( $abs ), '→ ' . self::rel( $dest ) );
		return self::info( $dest );
	}

	/* ------------------------------------------------------------------ */
	/* Activity log                                                        */
	/* ------------------------------------------------------------------ */

	public static function log( $action, $path, $detail = '' ) {
		$log   = (array) get_option( self::LOG, array() );
		$u     = wp_get_current_user();
		$log[] = array(
			't'      => time(),
			'user'   => $u->ID ? $u->user_login : '',
			'ip'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			'action' => (string) $action,
			'path'   => mb_substr( (string) $path, 0, 300 ),
			'detail' => mb_substr( (string) $detail, 0, 200 ),
		);
		update_option( self::LOG, array_slice( $log, -300 ), false );
	}

	public static function read_log( $n = 100 ) {
		return array_slice( array_reverse( (array) get_option( self::LOG, array() ) ), 0, $n );
	}
}
