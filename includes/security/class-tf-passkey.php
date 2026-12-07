<?php
/**
 * Passkeys (WebAuthn) without third-party libraries: makes the options the browser needs,
 * checks what comes back (CBOR attestation, COSE keys, signatures) and stores each person's keys.
 *
 * Supported key types: ES256 (Apple, Google, Windows, most security keys), RS256 (older Windows
 * Hello) and EdDSA (some security keys). Attestation is not requested ("none"), which is what the
 * big platforms send for passkeys anyway.
 */

defined( 'ABSPATH' ) || exit;

class TF_Passkey {

	const KEYS   = 'tf_2fa_passkeys';
	const LOOKUP = 'tf_2fa_pk_id';
	const HANDLE = 'tf_2fa_pk_handle';

	/* ------------------------------------------------------------------ */
	/* Encoding helpers                                                    */
	/* ------------------------------------------------------------------ */

	public static function b64u( $bin ) {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
	}

	public static function unb64u( $s ) {
		$s = strtr( (string) $s, '-_', '+/' );
		$r = base64_decode( $s . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ), true );
		return false === $r ? '' : $r;
	}

	/** Minimal CBOR decoder (RFC 8949): enough for attestation objects and COSE keys. */
	public static function cbor( $bin, &$pos = 0 ) {
		if ( $pos >= strlen( $bin ) ) {
			throw new Exception( 'cbor: end of data' );
		}
		$ib    = ord( $bin[ $pos++ ] );
		$major = $ib >> 5;
		$info  = $ib & 31;
		if ( 7 === $major ) {
			switch ( $info ) {
				case 20:
					return false;
				case 21:
					return true;
				case 22:
				case 23:
					return null;
				case 25:
					$pos += 2;
					return 0.0;
				case 26:
					$v    = unpack( 'G', substr( $bin, $pos, 4 ) )[1];
					$pos += 4;
					return $v;
				case 27:
					$v    = unpack( 'E', substr( $bin, $pos, 8 ) )[1];
					$pos += 8;
					return $v;
			}
			throw new Exception( 'cbor: unsupported simple value' );
		}
		if ( $info < 24 ) {
			$len = $info;
		} elseif ( 24 === $info ) {
			$len = ord( $bin[ $pos ] );
			++$pos;
		} elseif ( 25 === $info ) {
			$len  = unpack( 'n', substr( $bin, $pos, 2 ) )[1];
			$pos += 2;
		} elseif ( 26 === $info ) {
			$len  = unpack( 'N', substr( $bin, $pos, 4 ) )[1];
			$pos += 4;
		} elseif ( 27 === $info ) {
			$len  = unpack( 'J', substr( $bin, $pos, 8 ) )[1];
			$pos += 8;
		} else {
			throw new Exception( 'cbor: indefinite lengths are not supported' );
		}
		switch ( $major ) {
			case 0:
				return $len;
			case 1:
				return -1 - $len;
			case 2:
			case 3:
				if ( $pos + $len > strlen( $bin ) ) {
					throw new Exception( 'cbor: string past end' );
				}
				$v    = substr( $bin, $pos, $len );
				$pos += $len;
				return $v;
			case 4:
				$out = array();
				for ( $i = 0; $i < $len; $i++ ) {
					$out[] = self::cbor( $bin, $pos );
				}
				return $out;
			case 5:
				$out = array();
				for ( $i = 0; $i < $len; $i++ ) {
					$k         = self::cbor( $bin, $pos );
					$out[ $k ] = self::cbor( $bin, $pos );
				}
				return $out;
			case 6:
				return self::cbor( $bin, $pos ); // Tag: return the tagged value.
		}
		throw new Exception( 'cbor: bad type' );
	}

	private static function der_len( $n ) {
		if ( $n < 128 ) {
			return chr( $n );
		}
		$b = ltrim( pack( 'N', $n ), "\0" );
		return chr( 0x80 | strlen( $b ) ) . $b;
	}

	private static function der( $tag, $body ) {
		return chr( $tag ) . self::der_len( strlen( $body ) ) . $body;
	}

	private static function der_int( $bin ) {
		$bin = ltrim( $bin, "\0" );
		if ( '' === $bin || ord( $bin[0] ) > 127 ) {
			$bin = "\0" . $bin;
		}
		return self::der( 0x02, $bin );
	}

	private static function pem( $der ) {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	/** COSE key → array( alg, key ) where key is a PEM (ES256/RS256) or raw base64 (EdDSA). */
	public static function cose_to_key( array $c ) {
		$kty = $c[1] ?? null;
		$alg = $c[3] ?? null;
		if ( 2 === $kty && -7 === $alg && 1 === ( $c[-1] ?? 0 ) && 32 === strlen( (string) ( $c[-2] ?? '' ) ) && 32 === strlen( (string) ( $c[-3] ?? '' ) ) ) {
			$spki = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . "\x04" . $c[-2] . $c[-3];
			return array( -7, self::pem( $spki ) );
		}
		if ( 3 === $kty && -257 === $alg && ! empty( $c[-1] ) && ! empty( $c[-2] ) ) {
			$rsa  = self::der( 0x30, self::der_int( $c[-1] ) . self::der_int( $c[-2] ) );
			$algo = self::der( 0x30, hex2bin( '06092a864886f70d010101' ) . "\x05\x00" );
			return array( -257, self::pem( self::der( 0x30, $algo . self::der( 0x03, "\0" . $rsa ) ) ) );
		}
		if ( 1 === $kty && -8 === $alg && 6 === ( $c[-1] ?? 0 ) && 32 === strlen( (string) ( $c[-2] ?? '' ) ) ) {
			return array( -8, base64_encode( $c[-2] ) );
		}
		throw new Exception( 'unsupported key type' );
	}

	/** Split authenticator data into its parts. */
	public static function auth_data( $ad ) {
		if ( strlen( $ad ) < 37 ) {
			throw new Exception( 'authenticator data too short' );
		}
		$out = array(
			'rp'    => substr( $ad, 0, 32 ),
			'flags' => ord( $ad[32] ),
			'count' => unpack( 'N', substr( $ad, 33, 4 ) )[1],
		);
		if ( $out['flags'] & 0x40 ) {
			$len        = unpack( 'n', substr( $ad, 53, 2 ) )[1];
			$out['id']  = substr( $ad, 55, $len );
			$pos        = 55 + $len;
			$out['key'] = self::cbor( $ad, $pos );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Site identity                                                       */
	/* ------------------------------------------------------------------ */

	public static function rp_id() {
		return (string) apply_filters( 'terra_firma_passkey_rp_id', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	private static function origin( $url ) {
		$p = wp_parse_url( $url );
		return strtolower( ( $p['scheme'] ?? 'https' ) . '://' . ( $p['host'] ?? '' ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) );
	}

	public static function origins() {
		return array_unique( array( self::origin( home_url() ), self::origin( site_url() ), self::origin( admin_url() ) ) );
	}

	/** Passkeys need HTTPS (or localhost while developing). */
	public static function available() {
		$host = self::rp_id();
		return function_exists( 'openssl_verify' ) && ( is_ssl() || 0 === strpos( home_url(), 'https://' ) || 'localhost' === $host );
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function keys( $user_id ) {
		$k = get_user_meta( $user_id, self::KEYS, true );
		return is_array( $k ) ? $k : array();
	}

	private static function save_keys( $user_id, $keys ) {
		update_user_meta( $user_id, self::KEYS, $keys );
		delete_user_meta( $user_id, self::LOOKUP );
		foreach ( array_keys( $keys ) as $id ) {
			add_user_meta( $user_id, self::LOOKUP, $id );
		}
	}

	public static function remove( $user_id, $id ) {
		$keys = self::keys( $user_id );
		unset( $keys[ $id ] );
		self::save_keys( $user_id, $keys );
	}

	public static function remove_all( $user_id ) {
		delete_user_meta( $user_id, self::KEYS );
		delete_user_meta( $user_id, self::LOOKUP );
	}

	private static function handle( $user_id ) {
		$h = (string) get_user_meta( $user_id, self::HANDLE, true );
		if ( '' === $h ) {
			$h = self::b64u( random_bytes( 32 ) );
			update_user_meta( $user_id, self::HANDLE, $h );
		}
		return $h;
	}

	/** Who owns a credential ID (for signing in without a password). */
	public static function owner( $id ) {
		$u = get_users( array( 'meta_key' => self::LOOKUP, 'meta_value' => $id, 'number' => 2, 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return 1 === count( $u ) ? (int) $u[0] : 0;
	}

	/* ------------------------------------------------------------------ */
	/* Ceremonies                                                          */
	/* ------------------------------------------------------------------ */

	/** Options for navigator.credentials.create(); the challenge is kept for 5 minutes. */
	public static function create_options( WP_User $user ) {
		$chal = self::b64u( random_bytes( 32 ) );
		set_transient( 'tf_pk_reg_' . $user->ID, $chal, 5 * MINUTE_IN_SECONDS );
		$exclude = array();
		foreach ( self::keys( $user->ID ) as $id => $k ) {
			$exclude[] = array( 'type' => 'public-key', 'id' => $id );
		}
		return array(
			'challenge'              => $chal,
			'rp'                     => array( 'id' => self::rp_id(), 'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'user'                   => array( 'id' => self::handle( $user->ID ), 'name' => $user->user_login, 'displayName' => $user->display_name ),
			'pubKeyCredParams'       => array( array( 'type' => 'public-key', 'alg' => -7 ), array( 'type' => 'public-key', 'alg' => -8 ), array( 'type' => 'public-key', 'alg' => -257 ) ),
			'timeout'                => 120000,
			'attestation'            => 'none',
			'excludeCredentials'     => $exclude,
			'authenticatorSelection' => array( 'residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred' ),
		);
	}

	private static function check_client( $cdj, $type, $chal ) {
		$c = json_decode( (string) $cdj, true );
		if ( ! is_array( $c ) || ( $c['type'] ?? '' ) !== $type ) {
			throw new Exception( 'wrong ceremony' );
		}
		if ( ! $chal || ! hash_equals( (string) $chal, (string) ( $c['challenge'] ?? '' ) ) ) {
			throw new Exception( 'challenge mismatch or expired' );
		}
		if ( ! in_array( strtolower( (string) ( $c['origin'] ?? '' ) ), self::origins(), true ) ) {
			throw new Exception( 'origin mismatch' );
		}
	}

	/**
	 * Check a new passkey and save it.
	 *
	 * @param array $in id, clientDataJSON, attestationObject (base64url), transports.
	 * @return true|WP_Error
	 */
	public static function register( WP_User $user, array $in, $name = '' ) {
		try {
			$chal = get_transient( 'tf_pk_reg_' . $user->ID );
			delete_transient( 'tf_pk_reg_' . $user->ID );
			$cdj = self::unb64u( $in['clientDataJSON'] ?? '' );
			self::check_client( $cdj, 'webauthn.create', $chal );
			$att = self::cbor( self::unb64u( $in['attestationObject'] ?? '' ) );
			if ( ! is_array( $att ) || ! isset( $att['authData'] ) ) {
				throw new Exception( 'no authenticator data' );
			}
			$ad = self::auth_data( $att['authData'] );
			if ( ! hash_equals( hash( 'sha256', self::rp_id(), true ), $ad['rp'] ) ) {
				throw new Exception( 'site mismatch' );
			}
			if ( ! ( $ad['flags'] & 0x01 ) || empty( $ad['id'] ) || ! is_array( $ad['key'] ?? null ) ) {
				throw new Exception( 'incomplete passkey' );
			}
			list( $alg, $key ) = self::cose_to_key( $ad['key'] );
			$id                = self::b64u( $ad['id'] );
			if ( self::owner( $id ) ) {
				throw new Exception( 'this passkey is already registered' );
			}
			$keys        = self::keys( $user->ID );
			$keys[ $id ] = array(
				'alg'     => $alg,
				'key'     => $key,
				'count'   => (int) $ad['count'],
				'name'    => '' !== trim( (string) $name ) ? substr( sanitize_text_field( $name ), 0, 60 ) : self::guess_name( $in ),
				'created' => time(),
				'used'    => 0,
				'synced'  => (bool) ( $ad['flags'] & 0x08 ),
				'tr'      => array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['transports'] ?? array() ) ) ) ),
			);
			self::save_keys( $user->ID, $keys );
			return true;
		} catch ( Exception $e ) {
			/* translators: %s: reason */
			return new WP_Error( 'tf_pk', sprintf( __( 'The passkey couldn’t be added (%s). Please try again.', 'terra-firma' ), $e->getMessage() ) );
		}
	}

	private static function guess_name( $in ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore
		$tr = (array) ( $in['transports'] ?? array() );
		if ( in_array( 'usb', $tr, true ) || in_array( 'nfc', $tr, true ) ) {
			return __( 'Security key', 'terra-firma' );
		}
		foreach ( array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Macintosh' => 'Mac', 'Windows' => 'Windows', 'CrOS' => 'Chromebook', 'Linux' => 'Linux' ) as $needle => $label ) {
			if ( false !== stripos( $ua, $needle ) ) {
				/* translators: %s: device */
				return sprintf( __( 'Passkey on %s', 'terra-firma' ), $label );
			}
		}
		return __( 'Passkey', 'terra-firma' );
	}

	/** Options for navigator.credentials.get(). $user = null for “sign in with a passkey” (any account). */
	public static function get_options( $user = null, $store = '' ) {
		$chal = self::b64u( random_bytes( 32 ) );
		set_transient( 'tf_pk_auth_' . ( $store ? $store : ( $user ? 'u' . $user->ID : 'x' ) ), $chal, 5 * MINUTE_IN_SECONDS );
		$allow = array();
		if ( $user ) {
			foreach ( self::keys( $user->ID ) as $id => $k ) {
				$allow[] = array_filter( array( 'type' => 'public-key', 'id' => $id, 'transports' => $k['tr'] ?? array() ) );
			}
		}
		return array(
			'challenge'        => $chal,
			'rpId'             => self::rp_id(),
			'timeout'          => 120000,
			'userVerification' => $user ? 'preferred' : 'required',
			'allowCredentials' => $allow,
		);
	}

	/**
	 * Check a sign-in with a passkey.
	 *
	 * @param array    $in        id, clientDataJSON, authenticatorData, signature, userHandle (base64url).
	 * @param int      $user_id   The account being signed in to, or 0 to find it from the passkey.
	 * @param string   $store     Challenge key used in get_options().
	 * @param bool     $need_uv   Require the person to have unlocked it (Face ID, fingerprint, PIN).
	 * @return int|WP_Error       The user ID.
	 */
	public static function verify( array $in, $user_id, $store, $need_uv ) {
		try {
			$chal = get_transient( 'tf_pk_auth_' . $store );
			delete_transient( 'tf_pk_auth_' . $store );
			$id  = (string) ( $in['id'] ?? '' );
			$uid = $user_id ? (int) $user_id : self::owner( $id );
			if ( ! $uid ) {
				throw new Exception( 'unknown passkey' );
			}
			$keys = self::keys( $uid );
			if ( ! isset( $keys[ $id ] ) ) {
				throw new Exception( 'this passkey isn’t registered to the account' );
			}
			if ( ! $user_id && ! empty( $in['userHandle'] ) && ! hash_equals( self::handle( $uid ), (string) $in['userHandle'] ) ) {
				throw new Exception( 'account mismatch' );
			}
			$cdj = self::unb64u( $in['clientDataJSON'] ?? '' );
			self::check_client( $cdj, 'webauthn.get', $chal );
			$raw = self::unb64u( $in['authenticatorData'] ?? '' );
			$ad  = self::auth_data( $raw );
			if ( ! hash_equals( hash( 'sha256', self::rp_id(), true ), $ad['rp'] ) ) {
				throw new Exception( 'site mismatch' );
			}
			if ( ! ( $ad['flags'] & 0x01 ) || ( $need_uv && ! ( $ad['flags'] & 0x04 ) ) ) {
				throw new Exception( 'the passkey wasn’t unlocked' );
			}
			$data = $raw . hash( 'sha256', $cdj, true );
			$sig  = self::unb64u( $in['signature'] ?? '' );
			$k    = $keys[ $id ];
			if ( -8 === (int) $k['alg'] ) {
				$ok = function_exists( 'sodium_crypto_sign_verify_detached' ) && 64 === strlen( $sig ) && sodium_crypto_sign_verify_detached( $sig, $data, base64_decode( $k['key'] ) );
			} else {
				$ok = 1 === openssl_verify( $data, $sig, $k['key'], OPENSSL_ALGO_SHA256 );
			}
			if ( ! $ok ) {
				throw new Exception( 'bad signature' );
			}
			if ( $ad['count'] && $k['count'] && $ad['count'] <= $k['count'] ) {
				throw new Exception( 'this passkey may have been copied' );
			}
			$keys[ $id ]['count'] = (int) $ad['count'];
			$keys[ $id ]['used']  = time();
			self::save_keys( $uid, $keys );
			return $uid;
		} catch ( Exception $e ) {
			/* translators: %s: reason */
			return new WP_Error( 'tf_pk', sprintf( __( 'Passkey sign-in didn’t work (%s).', 'terra-firma' ), $e->getMessage() ) );
		}
	}

	/** Browser side, shared by the setup page and the login screen. */
	public static function js() {
		return <<<'JS'
window.tfPasskey=(function(){
 function b(s){s=s.replace(/-/g,'+').replace(/_/g,'/');while(s.length%4)s+='=';var r=atob(s),a=new Uint8Array(r.length);for(var i=0;i<r.length;i++)a[i]=r.charCodeAt(i);return a.buffer;}
 function e(buf){var a=new Uint8Array(buf),s='';for(var i=0;i<a.length;i++)s+=String.fromCharCode(a[i]);return btoa(s).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');}
 function ok(){return !!(window.PublicKeyCredential&&navigator.credentials);}
 async function create(o){o.challenge=b(o.challenge);o.user.id=b(o.user.id);(o.excludeCredentials||[]).forEach(function(c){c.id=b(c.id);});
  var c=await navigator.credentials.create({publicKey:o});
  return {id:c.id,clientDataJSON:e(c.response.clientDataJSON),attestationObject:e(c.response.attestationObject),transports:c.response.getTransports?c.response.getTransports():[]};}
 async function get(o,extra){o.challenge=b(o.challenge);(o.allowCredentials||[]).forEach(function(c){c.id=b(c.id);});
  var a=Object.assign({publicKey:o},extra||{});var c=await navigator.credentials.get(a);
  return {id:c.id,clientDataJSON:e(c.response.clientDataJSON),authenticatorData:e(c.response.authenticatorData),signature:e(c.response.signature),userHandle:c.response.userHandle?e(c.response.userHandle):''};}
 return {ok:ok,create:create,get:get};
})();
JS;
	}
}
