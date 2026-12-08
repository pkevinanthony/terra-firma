<?php
/**
 * Backup encryption: a finished .wpress archive is streamed through libsodium's secretstream
 * (XChaCha20-Poly1305) with a key derived from the owner's backup password (Argon2id).
 *
 * File layout:
 *   "TFENC1\0\0"            8   magic
 *   salt                   16   Argon2id salt
 *   opslimit                4   big-endian
 *   memlimit                4   big-endian, in KiB
 *   secretstream header    24
 *   chunks…                     1 MiB of archive + 17 bytes each; the last one is tagged FINAL
 *
 * Every step can stop and resume (the stream state is kept in the job), so big sites never time out.
 * A file that was cut short or altered fails to decrypt instead of restoring garbage.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

class TF_Backup_Crypt {

	const MAGIC = "TFENC1\0\0";
	const CHUNK = 1048576;
	const HEAD  = 56; // 8 + 16 + 4 + 4 + 24.

	public static function available() {
		return function_exists( 'sodium_crypto_secretstream_xchacha20poly1305_init_push' ) && function_exists( 'sodium_crypto_pwhash' ) && defined( 'SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13' );
	}

	/** The site's backup password, if encryption is on and possible. */
	public static function site_password() {
		if ( ! self::available() || ! TF_Settings::get_value( 'backup_migration', 'encrypt', false ) ) {
			return '';
		}
		$pw = (string) TF_Settings::get_value( 'backup_migration', 'password', '' );
		return strlen( $pw ) >= 12 ? $pw : '';
	}

	/** Encryption is switched on but can't work: say why (or '' when fine). */
	public static function problem() {
		if ( ! TF_Settings::get_value( 'backup_migration', 'encrypt', false ) ) {
			return '';
		}
		if ( ! self::available() ) {
			return __( 'Backup encryption is on, but this server’s PHP is missing libsodium, so backups are NOT encrypted.', 'terra-firma' );
		}
		if ( '' === self::site_password() ) {
			return __( 'Backup encryption is on, but the backup password is missing or shorter than 12 characters, so backups are NOT encrypted. Set it in the Backup & Migration settings.', 'terra-firma' );
		}
		return '';
	}

	public static function is_encrypted( $file ) {
		$h = @fopen( $file, 'rb' ); // phpcs:ignore
		if ( ! $h ) {
			return false;
		}
		$m = fread( $h, 8 );
		fclose( $h );
		return self::MAGIC === $m;
	}

	private static function derive( $password, $salt, $ops, $mem_kib ) {
		return sodium_crypto_pwhash( SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, (string) $password, $salt, $ops, $mem_kib * 1024, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13 );
	}

	/**
	 * Encrypt $src into $dst, resumably. $c is the job's crypto cursor (empty to start).
	 *
	 * @return bool True when finished.
	 */
	public static function encrypt_step( &$c, $src, $dst, $password, $deadline ) {
		if ( empty( $c['state'] ) ) {
			$salt = random_bytes( SODIUM_CRYPTO_PWHASH_SALTBYTES );
			$ops  = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;
			$mem  = (int) ( SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE / 1024 );
			$key  = self::derive( $password, $salt, $ops, $mem );
			list( $state, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( $key );
			sodium_memzero( $key );
			file_put_contents( $dst, self::MAGIC . $salt . pack( 'NN', $ops, $mem ) . $header ); // phpcs:ignore
			$c = array( 'state' => base64_encode( $state ), 'pos' => 0, 'out' => self::HEAD );
		}
		$in  = fopen( $src, 'rb' );
		$out = fopen( $dst, 'cb' );
		if ( ! $in || ! $out ) {
			throw new RuntimeException( __( 'Couldn’t open the backup to encrypt it.', 'terra-firma' ) );
		}
		// A request that died mid-write leaves extra bytes: cut back to the last whole chunk.
		ftruncate( $out, (int) $c['out'] );
		fseek( $out, (int) $c['out'] );
		fseek( $in, (int) $c['pos'] );
		$size  = filesize( $src );
		$state = base64_decode( $c['state'] );
		$done  = false;
		while ( true ) {
			$buf   = (string) fread( $in, self::CHUNK );
			$last  = ftell( $in ) >= $size;
			$enc   = sodium_crypto_secretstream_xchacha20poly1305_push( $state, $buf, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE );
			if ( strlen( $enc ) !== fwrite( $out, $enc ) ) {
				throw new RuntimeException( __( 'Couldn’t write the encrypted backup (is the disk full?).', 'terra-firma' ) );
			}
			$c['pos'] = ftell( $in );
			$c['out'] = ftell( $out );
			if ( $last ) {
				$done = true;
				break;
			}
			if ( microtime( true ) > $deadline ) {
				break;
			}
		}
		$c['state'] = base64_encode( $state );
		fclose( $in );
		fclose( $out );
		if ( $done ) {
			$c['state'] = '';
		}
		return $done;
	}

	/**
	 * Decrypt $src into $dst, resumably.
	 *
	 * @return bool True when finished. Throws on a wrong password or a damaged file.
	 */
	public static function decrypt_step( &$c, $src, $dst, $password, $deadline ) {
		$in = fopen( $src, 'rb' );
		if ( ! $in ) {
			throw new RuntimeException( __( 'Couldn’t open the encrypted backup.', 'terra-firma' ) );
		}
		if ( empty( $c['state'] ) ) {
			$head = fread( $in, self::HEAD );
			if ( strlen( $head ) !== self::HEAD || self::MAGIC !== substr( $head, 0, 8 ) ) {
				throw new RuntimeException( __( 'This isn’t an encrypted Terra Firma backup.', 'terra-firma' ) );
			}
			$lim = unpack( 'Nops/Nmem', substr( $head, 24, 8 ) );
			if ( $lim['ops'] < 1 || $lim['ops'] > 20 || $lim['mem'] < 8192 || $lim['mem'] > 1048576 ) {
				throw new RuntimeException( __( 'This encrypted backup’s header is damaged.', 'terra-firma' ) );
			}
			$key   = self::derive( $password, substr( $head, 8, 16 ), $lim['ops'], $lim['mem'] );
			$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull( substr( $head, 32, 24 ), $key );
			sodium_memzero( $key );
			file_put_contents( $dst, '' ); // phpcs:ignore
			$c = array( 'state' => base64_encode( $state ), 'pos' => self::HEAD, 'out' => 0, 'first' => true );
		}
		$out = fopen( $dst, 'cb' );
		ftruncate( $out, (int) $c['out'] );
		fseek( $out, (int) $c['out'] );
		fseek( $in, (int) $c['pos'] );
		$size  = filesize( $src );
		$state = base64_decode( $c['state'] );
		$done  = false;
		while ( true ) {
			$buf = (string) fread( $in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES );
			$res = '' === $buf ? false : sodium_crypto_secretstream_xchacha20poly1305_pull( $state, $buf );
			if ( false === $res ) {
				fclose( $in );
				fclose( $out );
				@unlink( $dst ); // phpcs:ignore
				throw new RuntimeException( ! empty( $c['first'] ) ? __( 'Wrong backup password.', 'terra-firma' ) : __( 'The encrypted backup is damaged or incomplete.', 'terra-firma' ) );
			}
			$c['first'] = false;
			list( $plain, $tag ) = $res;
			fwrite( $out, $plain );
			$c['pos'] = ftell( $in );
			$c['out'] = ftell( $out );
			if ( SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $tag ) {
				if ( $c['pos'] < $size ) {
					throw new RuntimeException( __( 'The encrypted backup has extra data after its end.', 'terra-firma' ) );
				}
				$done = true;
				break;
			}
			if ( $c['pos'] >= $size ) {
				throw new RuntimeException( __( 'The encrypted backup is damaged or incomplete.', 'terra-firma' ) );
			}
			if ( microtime( true ) > $deadline ) {
				break;
			}
		}
		$c['state'] = $done ? '' : base64_encode( $state );
		fclose( $in );
		fclose( $out );
		return $done;
	}

	/** Quick password check: derive the key and open the first chunk only. */
	public static function check_password( $file, $password ) {
		$c   = array();
		$tmp = wp_tempnam( 'tf-dec' );
		try {
			self::decrypt_step( $c, $file, $tmp, $password, 0 ); // Deadline 0: stop after the first chunk.
			$ok = true;
		} catch ( Throwable $e ) {
			$ok = false;
		}
		@unlink( $tmp ); // phpcs:ignore
		return $ok;
	}
}
