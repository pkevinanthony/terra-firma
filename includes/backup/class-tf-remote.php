<?php
/**
 * Off-site copies of backups: Google Drive, Dropbox and FTP / FTPS / SFTP.
 *
 * Uploads and downloads run as resumable jobs in the backup engine
 * (types "push" and "pull"), a few megabytes per step, so any size works
 * on any host. OAuth tokens and passwords live in their own option that
 * is never autoloaded and never exported in a backup's settings.
 */

defined( 'ABSPATH' ) || exit;

class TF_Remote {

	const OPT   = 'tf_backup_remote';
	const INDEX = 'tf_backup_remote_index';
	const LAST  = 'tf_backup_remote_last';
	const QUEUE = 'tf_backup_push_queue';
	const CRON  = 'tf_backup_push_continue';
	/** 8 MiB: a multiple of 256 KiB, as Google Drive requires. */
	const CHUNK = 8388608;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::CRON, array( __CLASS__, 'continue_queue' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public static function dests() {
		return array(
			'gdrive'  => __( 'Google Drive', 'terra-firma' ),
			'dropbox' => __( 'Dropbox', 'terra-firma' ),
			'ftp'     => __( 'FTP / SFTP', 'terra-firma' ),
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		// Tokens and passwords are stored encrypted (TF_Secrets seals them on save).
		$s = is_array( $s ) ? ( class_exists( 'TF_Secrets' ) ? TF_Secrets::open_deep( $s ) : $s ) : array();
		$s = array_merge( array( 'auto' => true, 'keep' => 10, 'delete_local' => false ), $s );
		foreach ( array_keys( self::dests() ) as $d ) {
			$s[ $d ] = isset( $s[ $d ] ) && is_array( $s[ $d ] ) ? $s[ $d ] : array();
		}
		$s['ftp'] = array_merge( array( 'proto' => 'sftp', 'host' => '', 'port' => '', 'user' => '', 'pass' => '', 'key' => '', 'path' => 'terra-firma-backups', 'insecure' => false, 'active' => false, 'enabled' => false ), $s['ftp'] );
		return $s;
	}

	public static function save( $s ) {
		update_option( self::OPT, $s, false );
	}

	/** Merge values into one destination's settings. */
	public static function update_dest( $dest, $values ) {
		$s          = self::settings();
		$s[ $dest ] = array_merge( $s[ $dest ], $values );
		self::save( $s );
		return $s[ $dest ];
	}

	/** @return TF_Remote_Driver|null */
	public static function driver( $dest ) {
		$s = self::settings();
		switch ( $dest ) {
			case 'gdrive':
				return new TF_Remote_GDrive( $s['gdrive'] );
			case 'dropbox':
				return new TF_Remote_Dropbox( $s['dropbox'] );
			case 'ftp':
				return new TF_Remote_FTP( $s['ftp'] );
		}
		return null;
	}

	/** Destinations that are set up and switched on. */
	public static function connected() {
		$out = array();
		foreach ( array_keys( self::dests() ) as $d ) {
			$drv = self::driver( $d );
			if ( $drv && $drv->ready() ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/** Folder name used in the cloud: one per site, so several sites can share an account. */
	public static function folder_name() {
		$host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		return 'Terra Firma - ' . ( $host ? $host : 'site' );
	}

	/* ------------------------------------------------------------------ */
	/* OAuth (Google Drive, Dropbox)                                       */
	/* ------------------------------------------------------------------ */

	/** No query string, so it can be registered exactly in Google and Dropbox. */
	public static function redirect_uri() {
		return (string) apply_filters( 'terra_firma_oauth_redirect', rest_url( 'terra-firma/v1/oauth' ) );
	}

	public static function routes() {
		register_rest_route(
			'terra-firma/v1',
			'/oauth',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'oauth_callback' ),
				'permission_callback' => '__return_true', // Authorised by the single-use state token below.
			)
		);
	}

	/** Start connecting: remember who asked, return the provider's sign-in address. */
	public static function oauth_start( $dest, $paste = false ) {
		$drv = self::driver( $dest );
		if ( ! $drv instanceof TF_Remote_OAuth ) {
			return '';
		}
		$state = strtolower( wp_generate_password( 32, false ) );
		set_transient( 'tf_bk_oauth_' . $state, array( 'user' => get_current_user_id(), 'dest' => $dest, 'paste' => (bool) $paste ), 20 * MINUTE_IN_SECONDS );
		return $drv->auth_url( $state, $paste ? '' : self::redirect_uri() );
	}

	public static function oauth_callback( $req ) {
		$state = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $req->get_param( 'state' ) ) );
		$info  = $state ? get_transient( 'tf_bk_oauth_' . $state ) : false;
		$back  = admin_url( 'admin.php?page=terra-firma-backups&tab=cloud' );
		if ( ! $info ) {
			wp_safe_redirect( add_query_arg( 'tf_msg', rawurlencode( __( 'That sign-in link expired. Click Connect again.', 'terra-firma' ) ), $back ) );
			exit;
		}
		delete_transient( 'tf_bk_oauth_' . $state );
		$err = (string) $req->get_param( 'error' );
		$msg = $err ? sprintf( /* translators: %s: error code */ __( 'Connection cancelled (%s).', 'terra-firma' ), sanitize_text_field( $err ) ) : self::finish_oauth( $info['dest'], (string) $req->get_param( 'code' ), self::redirect_uri() );
		wp_safe_redirect( add_query_arg( 'tf_msg', rawurlencode( $msg ), $back ) );
		exit;
	}

	/** Swap the one-time code for a long-lived refresh token. Returns a message for the user. */
	public static function finish_oauth( $dest, $code, $redirect ) {
		$drv = self::driver( $dest );
		if ( ! $drv instanceof TF_Remote_OAuth || '' === trim( $code ) ) {
			return __( 'No sign-in code was received.', 'terra-firma' );
		}
		try {
			$drv->exchange( trim( $code ), $redirect );
			self::update_dest( $dest, array( 'enabled' => true ) );
			$drv     = self::driver( $dest );
			$account = $drv->account();
			self::update_dest( $dest, array( 'account' => $account ) );
			/* translators: 1: service 2: account */
			return sprintf( __( '%1$s connected: %2$s', 'terra-firma' ), self::dests()[ $dest ], $account );
		} catch ( Throwable $e ) {
			/* translators: %s: error */
			return sprintf( __( 'Couldn’t connect: %s', 'terra-firma' ), $e->getMessage() );
		}
	}

	public static function disconnect( $dest ) {
		$s = self::settings();
		if ( 'ftp' === $dest ) {
			$s['ftp']['enabled'] = false;
		} else {
			$keep       = array_intersect_key( $s[ $dest ], array_flip( array( 'client_id', 'client_secret' ) ) );
			$s[ $dest ] = $keep;
		}
		self::save( $s );
		delete_transient( 'tf_bk_list_' . $dest );
	}

	/* ------------------------------------------------------------------ */
	/* HTTP                                                                */
	/* ------------------------------------------------------------------ */

	/** @return array code, body, json, headers. Throws on network errors. */
	public static function http( $method, $url, $args = array() ) {
		$args = array_merge( array( 'method' => $method, 'timeout' => 120, 'redirection' => 0 ), $args );
		$r    = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			throw new RuntimeException( $r->get_error_message() );
		}
		$body = (string) wp_remote_retrieve_body( $r );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $r ),
			'body' => $body,
			'json' => json_decode( $body, true ),
			'raw'  => $r,
		);
	}

	public static function header( $res, $name ) {
		return (string) wp_remote_retrieve_header( $res['raw'], $name );
	}

	/** Pull a readable message out of an API error response. */
	public static function api_error( $res ) {
		$j = $res['json'];
		$m = '';
		if ( is_array( $j ) ) {
			if ( isset( $j['error']['message'] ) ) {
				$m = $j['error']['message'];
			} elseif ( isset( $j['error_summary'] ) ) {
				$m = $j['error_summary'];
			} elseif ( isset( $j['error_description'] ) ) {
				$m = $j['error_description'];
			} elseif ( isset( $j['error'] ) && is_string( $j['error'] ) ) {
				$m = $j['error'];
			}
		}
		return trim( 'HTTP ' . $res['code'] . ( $m ? ': ' . $m : '' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Where each backup has been copied                                   */
	/* ------------------------------------------------------------------ */

	public static function index() {
		$i = get_option( self::INDEX, array() );
		return is_array( $i ) ? $i : array();
	}

	public static function mark( $name, $dest, $id ) {
		$i                   = self::index();
		$i[ $name ][ $dest ] = array( 'id' => (string) $id, 'time' => time() );
		update_option( self::INDEX, $i, false );
		delete_transient( 'tf_bk_list_' . $dest );
	}

	public static function unmark( $name, $dest ) {
		$i = self::index();
		unset( $i[ $name ][ $dest ] );
		if ( empty( $i[ $name ] ) ) {
			unset( $i[ $name ] );
		}
		update_option( self::INDEX, $i, false );
		delete_transient( 'tf_bk_list_' . $dest );
	}

	/** @return array dest => record, for one backup. */
	public static function where( $name ) {
		$i = self::index();
		return isset( $i[ $name ] ) ? (array) $i[ $name ] : array();
	}

	/** Backups stored in one destination (cached 10 minutes). @return array|WP_Error */
	public static function files( $dest, $fresh = false ) {
		$key = 'tf_bk_list_' . $dest;
		$c   = $fresh ? false : get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$drv = self::driver( $dest );
		if ( ! $drv || ! $drv->ready() ) {
			return array();
		}
		try {
			$files = $drv->files();
			usort( $files, function ( $a, $b ) { return $b['time'] <=> $a['time']; } );
			set_transient( $key, $files, 10 * MINUTE_IN_SECONDS );
			return $files;
		} catch ( Throwable $e ) {
			return new WP_Error( 'tf_remote', $e->getMessage() );
		}
	}

	public static function delete_remote( $dest, $id, $name = '' ) {
		$drv = self::driver( $dest );
		if ( ! $drv || ! $drv->ready() ) {
			return false;
		}
		try {
			$drv->delete( $id );
		} catch ( Throwable $e ) {
			return false;
		}
		if ( $name ) {
			self::unmark( $name, $dest );
		}
		delete_transient( 'tf_bk_list_' . $dest );
		return true;
	}

	/** Keep only the newest N automatic backups in a destination. */
	public static function retention( $dest ) {
		$keep = (int) self::settings()['keep'];
		if ( $keep < 1 ) {
			return;
		}
		$files = self::files( $dest, true );
		if ( is_wp_error( $files ) ) {
			return;
		}
		$auto = array_values( array_filter( $files, function ( $f ) { return false !== strpos( $f['name'], '-auto-' ); } ) );
		foreach ( array_slice( $auto, $keep ) as $f ) {
			self::delete_remote( $dest, $f['id'], $f['name'] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Jobs                                                                */
	/* ------------------------------------------------------------------ */

	/** Copy a local backup to some or all connected destinations. */
	public static function start_push( $archive, $dests = null ) {
		$dests = null === $dests ? self::connected() : array_values( array_intersect( (array) $dests, self::connected() ) );
		if ( ! $dests || ! TF_Backup::path( $archive ) ) {
			return null;
		}
		return TF_Backup::new_job( 'push', array( 'archive' => basename( $archive ), 'dests' => $dests ) );
	}

	/** Called when a backup finishes: queue the upload and let cron finish it if the tab is closed. */
	public static function queue_push( $archive ) {
		$s = self::settings();
		if ( empty( $s['auto'] ) ) {
			return null;
		}
		$job = self::start_push( $archive );
		if ( ! $job ) {
			return null;
		}
		$q   = (array) get_option( self::QUEUE, array() );
		$q[] = $job['id'];
		update_option( self::QUEUE, array_values( array_unique( $q ) ), false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 90, self::CRON );
		}
		return $job;
	}

	/** Cron: keep queued uploads moving, 25 seconds per run. */
	public static function continue_queue() {
		$q    = (array) get_option( self::QUEUE, array() );
		$left = array();
		foreach ( $q as $id ) {
			$job = TF_Backup::step( $id, 25 );
			if ( $job && 'running' === $job['status'] ) {
				$left[] = $id;
			}
		}
		update_option( self::QUEUE, $left, false );
		if ( $left ) {
			wp_schedule_single_event( time() + 20, self::CRON );
		}
	}

	/** Download a cloud backup to this server so it can be restored. */
	public static function start_pull( $dest, $id ) {
		$files = self::files( $dest, true );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		foreach ( $files as $f ) {
			if ( (string) $f['id'] === (string) $id ) {
				return TF_Backup::new_job( 'pull', array( 'dest' => $dest, 'id' => $f['id'], 'name' => $f['name'], 'size' => (int) $f['size'] ) );
			}
		}
		return new WP_Error( 'tf_remote', __( 'That backup is no longer in the cloud.', 'terra-firma' ) );
	}

	/* push ---------------------------------------------------------------- */

	public static function push_init( $job, $deadline ) {
		$path = TF_Backup::path( $job['params']['archive'] );
		if ( ! $path ) {
			throw new RuntimeException( __( 'Backup file not found.', 'terra-firma' ) );
		}
		$job['c'] = array( 'size' => (int) filesize( $path ), 'di' => 0, 'off' => 0, 'state' => null, 'tries' => 0, 'ok' => array(), 'errors' => array() );
		$job['step'] = 'send';
		return $job;
	}

	public static function push_send( $job, $deadline ) {
		$c     = &$job['c'];
		$dests = (array) $job['params']['dests'];
		$dest  = $dests[ $c['di'] ];
		$label = self::dests()[ $dest ] ?? $dest;
		$path  = TF_Backup::path( $job['params']['archive'] );
		$drv   = self::driver( $dest );
		try {
			if ( ! $drv || ! $drv->ready() ) {
				throw new RuntimeException( __( 'Not connected.', 'terra-firma' ) );
			}
			if ( null === $c['state'] ) {
				$c['state'] = $drv->upload_start( $job['params']['archive'], $c['size'] );
				$c['off']   = 0;
			}
			while ( $c['off'] < $c['size'] && microtime( true ) < $deadline ) {
				$len        = (int) min( self::CHUNK, $c['size'] - $c['off'] );
				$c['state'] = $drv->upload_chunk( $c['state'], $path, $c['off'], $len, $c['size'] );
				$c['off']  += $len;
				$c['tries'] = 0;
			}
			if ( $c['off'] >= $c['size'] ) {
				$id = $drv->upload_finish( $c['state'], $job['params']['archive'], $c['size'] );
				self::mark( $job['params']['archive'], $dest, $id );
				$c['ok'][] = $dest;
				self::retention( $dest );
				self::next_dest( $job );
			}
		} catch ( Throwable $e ) {
			// Network hiccup: ask the service how much it has, then carry on from there.
			if ( null !== $c['state'] && $c['tries'] < 3 ) {
				++$c['tries'];
				try {
					list( $c['off'], $c['state'] ) = $drv->confirm_offset( $c['state'], $c['size'] );
					return $job;
				} catch ( Throwable $e2 ) {
					$e = $e2;
				}
			}
			$c['errors'][ $dest ] = $e->getMessage();
			self::next_dest( $job );
		}
		if ( 'send' === $job['step'] ) {
			$n               = max( 1, count( $dests ) );
			$job['progress'] = (int) floor( ( $c['di'] + $c['off'] / max( 1, $c['size'] ) ) / $n * 100 );
			/* translators: 1: service 2: percent */
			$job['message']  = sprintf( __( 'Copying to %1$s… %2$s%%', 'terra-firma' ), $label, (int) floor( $c['off'] / max( 1, $c['size'] ) * 100 ) );
		}
		return $job;
	}

	private static function next_dest( &$job ) {
		$job['c']['di']++;
		$job['c']['state'] = null;
		$job['c']['off']   = 0;
		$job['c']['tries'] = 0;
		if ( $job['c']['di'] >= count( (array) $job['params']['dests'] ) ) {
			$job['step'] = 'finish';
		}
	}

	public static function push_finish( $job, $deadline ) {
		$names = self::dests();
		$last  = (array) get_option( self::LAST, array() );
		foreach ( (array) $job['params']['dests'] as $d ) {
			$last[ $d ] = array( 'time' => time(), 'ok' => in_array( $d, $job['c']['ok'], true ), 'error' => (string) ( $job['c']['errors'][ $d ] ?? '' ), 'name' => $job['params']['archive'] );
		}
		update_option( self::LAST, $last, false );
		$ok  = array_map( function ( $d ) use ( $names ) { return $names[ $d ] ?? $d; }, $job['c']['ok'] );
		$bad = array();
		foreach ( $job['c']['errors'] as $d => $m ) {
			$bad[] = ( $names[ $d ] ?? $d ) . ': ' . $m;
		}
		if ( $ok && ! $bad && ! empty( self::settings()['delete_local'] ) && false === strpos( $job['params']['archive'], 'before-restore' ) ) {
			TF_Backup::delete( $job['params']['archive'] );
		}
		$job['progress'] = 100;
		$job['status']   = $ok ? 'done' : 'error';
		$job['message']  = trim(
			( $ok ? sprintf( /* translators: %s: list of services */ __( 'Copied to %s.', 'terra-firma' ), implode( ', ', $ok ) ) : '' ) . ' ' .
			( $bad ? sprintf( /* translators: %s: errors */ __( 'Failed: %s', 'terra-firma' ), implode( '; ', $bad ) ) : '' )
		);
		if ( $bad && TF_Settings::get_value( 'backup_migration', 'notify', true ) && empty( $job['user'] ) ) {
			wp_mail( get_option( 'admin_email' ), sprintf( '[%s] %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), __( 'Backup couldn’t be copied to the cloud', 'terra-firma' ) ), implode( "\n", $bad ) . "\n\n" . admin_url( 'admin.php?page=terra-firma-backups&tab=cloud' ) );
		}
		return $job;
	}

	/* pull ---------------------------------------------------------------- */

	public static function pull_init( $job, $deadline ) {
		$job['c'] = array( 'off' => 0, 'part' => TF_Backup::dir() . '/pull-' . $job['id'] . '.part' );
		file_put_contents( $job['c']['part'], '' );
		$job['step'] = 'fetch';
		return $job;
	}

	public static function pull_fetch( $job, $deadline ) {
		$p    = $job['params'];
		$drv  = self::driver( $p['dest'] );
		$size = (int) $p['size'];
		if ( ! $drv || ! $drv->ready() ) {
			throw new RuntimeException( __( 'Not connected.', 'terra-firma' ) );
		}
		$h = fopen( $job['c']['part'], 'ab' );
		while ( $job['c']['off'] < $size && microtime( true ) < $deadline ) {
			$len = (int) min( self::CHUNK, $size - $job['c']['off'] );
			$got = $drv->download_chunk( $p['id'], $job['c']['off'], $len, $h );
			if ( $got <= 0 ) {
				throw new RuntimeException( __( 'The download stopped. Try again.', 'terra-firma' ) );
			}
			$job['c']['off'] += $got;
		}
		fclose( $h );
		$job['progress'] = (int) floor( $job['c']['off'] / max( 1, $size ) * 100 );
		/* translators: 1: service 2: percent */
		$job['message'] = sprintf( __( 'Downloading from %1$s… %2$s%%', 'terra-firma' ), self::dests()[ $p['dest'] ] ?? '', $job['progress'] );
		if ( $job['c']['off'] >= $size ) {
			$job['step'] = 'finish';
		}
		return $job;
	}

	public static function pull_finish( $job, $deadline ) {
		$name = sanitize_file_name( basename( (string) $job['params']['name'] ) );
		$name = preg_match( '/\.wpress$/', $name ) ? $name : $name . '.wpress';
		if ( TF_Backup::path( $name ) ) {
			$name = preg_replace( '/\.wpress$/', '', $name ) . '-' . strtolower( wp_generate_password( 4, false ) ) . '.wpress';
		}
		rename( $job['c']['part'], TF_Backup::dir() . '/' . $name );
		self::mark( $name, $job['params']['dest'], $job['params']['id'] );
		$job['status']   = 'done';
		$job['progress'] = 100;
		$job['message']  = __( 'Downloaded.', 'terra-firma' );
		$job['result']   = array( 'name' => $name );
		return $job;
	}
}

/* ====================================================================== */
/* Drivers                                                                 */
/* ====================================================================== */

abstract class TF_Remote_Driver {

	protected $s;

	public function __construct( $s ) {
		$this->s = (array) $s;
	}

	abstract public function ready();

	/** Who / where we're connected to, for display. Throws on failure. */
	abstract public function account();

	/** @return array[] id, name, size, time. */
	abstract public function files();

	abstract public function upload_start( $name, $size );

	abstract public function upload_chunk( $state, $path, $off, $len, $size );

	/** @return string remote id */
	abstract public function upload_finish( $state, $name, $size );

	/** @return array( offset the service already has, state ) */
	abstract public function confirm_offset( $state, $size );

	/** Append bytes [off, off+len) to $fh. @return int bytes written */
	abstract public function download_chunk( $id, $off, $len, $fh );

	abstract public function delete( $id );

	protected static function read( $path, $off, $len ) {
		$h = fopen( $path, 'rb' );
		fseek( $h, $off );
		$data = (string) fread( $h, $len );
		while ( strlen( $data ) < $len && ! feof( $h ) ) {
			$data .= (string) fread( $h, $len - strlen( $data ) );
		}
		fclose( $h );
		return $data;
	}
}

/** Shared OAuth 2 plumbing: refresh tokens, retry once on 401. */
abstract class TF_Remote_OAuth extends TF_Remote_Driver {

	abstract protected function dest();

	abstract protected function token_url();

	abstract public function auth_url( $state, $redirect );

	public function ready() {
		return ! empty( $this->s['enabled'] ) && ! empty( $this->s['refresh_token'] ) && ! empty( $this->s['client_id'] );
	}

	public function has_app() {
		return ! empty( $this->s['client_id'] ) && ! empty( $this->s['client_secret'] );
	}

	public function exchange( $code, $redirect ) {
		$body = array( 'code' => $code, 'grant_type' => 'authorization_code', 'client_id' => $this->s['client_id'] ?? '', 'client_secret' => $this->s['client_secret'] ?? '' );
		if ( $redirect ) {
			$body['redirect_uri'] = $redirect;
		}
		$r = TF_Remote::http( 'POST', $this->token_url(), array( 'body' => $body ) );
		if ( 200 !== $r['code'] || empty( $r['json']['refresh_token'] ) ) {
			throw new RuntimeException( empty( $r['json']['refresh_token'] ) && 200 === $r['code'] ? __( 'No refresh token was returned. Remove the app’s access in your account settings and connect again.', 'terra-firma' ) : TF_Remote::api_error( $r ) );
		}
		$this->s = TF_Remote::update_dest(
			$this->dest(),
			array(
				'refresh_token' => $r['json']['refresh_token'],
				'access_token'  => $r['json']['access_token'] ?? '',
				'expires'       => time() + (int) ( $r['json']['expires_in'] ?? 3000 ),
			)
		);
	}

	protected function token( $force = false ) {
		if ( ! $force && ! empty( $this->s['access_token'] ) && (int) ( $this->s['expires'] ?? 0 ) > time() + 60 ) {
			return $this->s['access_token'];
		}
		$r = TF_Remote::http( 'POST', $this->token_url(), array( 'body' => array( 'grant_type' => 'refresh_token', 'refresh_token' => $this->s['refresh_token'] ?? '', 'client_id' => $this->s['client_id'] ?? '', 'client_secret' => $this->s['client_secret'] ?? '' ) ) );
		if ( 200 !== $r['code'] || empty( $r['json']['access_token'] ) ) {
			throw new RuntimeException( __( 'Sign-in expired or was revoked. Connect again.', 'terra-firma' ) . ' (' . TF_Remote::api_error( $r ) . ')' );
		}
		$this->s = TF_Remote::update_dest( $this->dest(), array( 'access_token' => $r['json']['access_token'], 'expires' => time() + (int) ( $r['json']['expires_in'] ?? 3000 ) ) );
		return $this->s['access_token'];
	}

	protected function api( $method, $url, $args = array() ) {
		$args['headers'] = array_merge( (array) ( $args['headers'] ?? array() ), array( 'Authorization' => 'Bearer ' . $this->token() ) );
		$r               = TF_Remote::http( $method, $url, $args );
		if ( 401 === $r['code'] ) {
			$args['headers']['Authorization'] = 'Bearer ' . $this->token( true );
			$r                                = TF_Remote::http( $method, $url, $args );
		}
		return $r;
	}
}

/** Google Drive, v3 API, scope drive.file (only sees files it created). */
class TF_Remote_GDrive extends TF_Remote_OAuth {

	const API    = 'https://www.googleapis.com/drive/v3';
	const UPLOAD = 'https://www.googleapis.com/upload/drive/v3';

	protected function dest() {
		return 'gdrive';
	}

	protected function token_url() {
		return (string) apply_filters( 'terra_firma_gdrive_token_url', 'https://oauth2.googleapis.com/token' );
	}

	protected function base( $which = 'api' ) {
		return (string) apply_filters( 'terra_firma_gdrive_base', 'api' === $which ? self::API : self::UPLOAD, $which );
	}

	public function auth_url( $state, $redirect ) {
		return add_query_arg(
			array_map(
				'rawurlencode',
				array(
					'client_id'              => $this->s['client_id'] ?? '',
					'redirect_uri'           => $redirect,
					'response_type'          => 'code',
					'scope'                  => 'https://www.googleapis.com/auth/drive.file',
					'access_type'            => 'offline',
					'prompt'                 => 'consent',
					'include_granted_scopes' => 'true',
					'state'                  => $state,
				)
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
	}

	public function account() {
		$r = $this->api( 'GET', $this->base() . '/about?fields=' . rawurlencode( 'user(emailAddress),storageQuota(limit,usage)' ) );
		if ( 200 !== $r['code'] ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
		$q    = (array) ( $r['json']['storageQuota'] ?? array() );
		$free = isset( $q['limit'] ) ? max( 0, (float) $q['limit'] - (float) ( $q['usage'] ?? 0 ) ) : null;
		/* translators: %s: size */
		return trim( ( $r['json']['user']['emailAddress'] ?? '' ) . ( null !== $free ? ' · ' . sprintf( __( '%s free', 'terra-firma' ), size_format( $free, 1 ) ) : '' ) );
	}

	/** The site's folder in Drive, created on first use. */
	protected function folder() {
		if ( ! empty( $this->s['folder_id'] ) ) {
			return $this->s['folder_id'];
		}
		$name = TF_Remote::folder_name();
		$q    = "mimeType='application/vnd.google-apps.folder' and name='" . str_replace( "'", "\\'", $name ) . "' and trashed=false";
		$r    = $this->api( 'GET', $this->base() . '/files?q=' . rawurlencode( $q ) . '&fields=' . rawurlencode( 'files(id)' ) );
		$id   = 200 === $r['code'] ? (string) ( $r['json']['files'][0]['id'] ?? '' ) : '';
		if ( ! $id ) {
			$r = $this->api( 'POST', $this->base() . '/files?fields=id', array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'name' => $name, 'mimeType' => 'application/vnd.google-apps.folder' ) ) ) );
			if ( 200 !== $r['code'] || empty( $r['json']['id'] ) ) {
				throw new RuntimeException( TF_Remote::api_error( $r ) );
			}
			$id = (string) $r['json']['id'];
		}
		$this->s = TF_Remote::update_dest( 'gdrive', array( 'folder_id' => $id ) );
		return $id;
	}

	public function files() {
		$out   = array();
		$token = '';
		do {
			$q = "'" . $this->folder() . "' in parents and trashed=false";
			$r = $this->api( 'GET', $this->base() . '/files?pageSize=1000&q=' . rawurlencode( $q ) . '&fields=' . rawurlencode( 'nextPageToken,files(id,name,size,createdTime)' ) . ( $token ? '&pageToken=' . rawurlencode( $token ) : '' ) );
			if ( 404 === $r['code'] ) {
				$this->s = TF_Remote::update_dest( 'gdrive', array( 'folder_id' => '' ) );
				return array();
			}
			if ( 200 !== $r['code'] ) {
				throw new RuntimeException( TF_Remote::api_error( $r ) );
			}
			foreach ( (array) ( $r['json']['files'] ?? array() ) as $f ) {
				if ( preg_match( '/\.wpress$/i', (string) $f['name'] ) ) {
					$out[] = array( 'id' => (string) $f['id'], 'name' => (string) $f['name'], 'size' => (int) ( $f['size'] ?? 0 ), 'time' => (int) strtotime( (string) ( $f['createdTime'] ?? '' ) ) );
				}
			}
			$token = (string) ( $r['json']['nextPageToken'] ?? '' );
		} while ( $token );
		return $out;
	}

	public function upload_start( $name, $size ) {
		$r = $this->api(
			'POST',
			$this->base( 'upload' ) . '/files?uploadType=resumable&fields=id',
			array(
				'headers' => array( 'Content-Type' => 'application/json; charset=UTF-8', 'X-Upload-Content-Type' => 'application/octet-stream', 'X-Upload-Content-Length' => (string) $size ),
				'body'    => wp_json_encode( array( 'name' => $name, 'parents' => array( $this->folder() ) ) ),
			)
		);
		$uri = TF_Remote::header( $r, 'location' );
		if ( 200 !== $r['code'] || ! $uri ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
		return array( 'uri' => $uri, 'id' => '' );
	}

	public function upload_chunk( $state, $path, $off, $len, $size ) {
		$r = $this->api(
			'PUT',
			$state['uri'],
			array(
				'headers' => array( 'Content-Type' => 'application/octet-stream', 'Content-Range' => 'bytes ' . $off . '-' . ( $off + $len - 1 ) . '/' . $size ),
				'body'    => self::read( $path, $off, $len ),
				'timeout' => 300,
			)
		);
		if ( 308 === $r['code'] ) {
			$range = TF_Remote::header( $r, 'range' );
			if ( ! preg_match( '/bytes=0-(\d+)/', $range, $m ) || (int) $m[1] !== $off + $len - 1 ) {
				throw new RuntimeException( 'Drive kept only part of the chunk.' );
			}
			return $state;
		}
		if ( in_array( $r['code'], array( 200, 201 ), true ) && ! empty( $r['json']['id'] ) ) {
			$state['id'] = (string) $r['json']['id'];
			return $state;
		}
		throw new RuntimeException( TF_Remote::api_error( $r ) );
	}

	public function confirm_offset( $state, $size ) {
		$r = $this->api( 'PUT', $state['uri'], array( 'headers' => array( 'Content-Range' => 'bytes */' . $size ), 'body' => '' ) );
		if ( in_array( $r['code'], array( 200, 201 ), true ) ) {
			$state['id'] = (string) ( $r['json']['id'] ?? '' );
			return array( $size, $state );
		}
		if ( 308 === $r['code'] ) {
			$range = TF_Remote::header( $r, 'range' );
			return array( preg_match( '/bytes=0-(\d+)/', $range, $m ) ? (int) $m[1] + 1 : 0, $state );
		}
		throw new RuntimeException( TF_Remote::api_error( $r ) );
	}

	public function upload_finish( $state, $name, $size ) {
		if ( empty( $state['id'] ) ) {
			throw new RuntimeException( 'Drive didn’t confirm the upload.' );
		}
		return $state['id'];
	}

	public function download_chunk( $id, $off, $len, $fh ) {
		$r = $this->api( 'GET', $this->base() . '/files/' . rawurlencode( $id ) . '?alt=media', array( 'headers' => array( 'Range' => 'bytes=' . $off . '-' . ( $off + $len - 1 ) ), 'timeout' => 300 ) );
		if ( 206 === $r['code'] || ( 200 === $r['code'] && 0 === $off ) ) {
			return (int) fwrite( $fh, 200 === $r['code'] ? substr( $r['body'], 0, $len ) : $r['body'] );
		}
		throw new RuntimeException( TF_Remote::api_error( $r ) );
	}

	public function delete( $id ) {
		$r = $this->api( 'DELETE', $this->base() . '/files/' . rawurlencode( $id ) );
		if ( ! in_array( $r['code'], array( 200, 204, 404 ), true ) ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
	}
}

/** Dropbox, API v2, "App folder" access. */
class TF_Remote_Dropbox extends TF_Remote_OAuth {

	protected function dest() {
		return 'dropbox';
	}

	protected function token_url() {
		return (string) apply_filters( 'terra_firma_dropbox_token_url', 'https://api.dropboxapi.com/oauth2/token' );
	}

	protected function api_url( $path, $content = false ) {
		return (string) apply_filters( 'terra_firma_dropbox_base', $content ? 'https://content.dropboxapi.com/2' : 'https://api.dropboxapi.com/2', $content ) . $path;
	}

	public function auth_url( $state, $redirect ) {
		$args = array( 'client_id' => $this->s['client_id'] ?? '', 'response_type' => 'code', 'token_access_type' => 'offline', 'state' => $state );
		if ( $redirect ) {
			$args['redirect_uri'] = $redirect;
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), 'https://www.dropbox.com/oauth2/authorize' );
	}

	protected function folder() {
		return '/' . TF_Remote::folder_name();
	}

	protected function rpc( $path, $args ) {
		return $this->api( 'POST', $this->api_url( $path ), array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => null === $args ? 'null' : wp_json_encode( $args ) ) );
	}

	/** Dropbox-API-Arg must be ASCII; wp_json_encode escapes everything else. */
	protected function content( $path, $arg, $body = '', $extra = array() ) {
		return $this->api( 'POST', $this->api_url( $path, true ), array( 'headers' => array_merge( array( 'Dropbox-API-Arg' => wp_json_encode( $arg ), 'Content-Type' => 'application/octet-stream' ), $extra ), 'body' => $body, 'timeout' => 300 ) );
	}

	public function account() {
		$r = $this->rpc( '/users/get_current_account', null );
		if ( 200 !== $r['code'] ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
		$u    = $this->rpc( '/users/get_space_usage', null );
		$free = 200 === $u['code'] && isset( $u['json']['allocation']['allocated'] ) ? max( 0, (float) $u['json']['allocation']['allocated'] - (float) $u['json']['used'] ) : null;
		/* translators: %s: size */
		return trim( ( $r['json']['email'] ?? '' ) . ( null !== $free ? ' · ' . sprintf( __( '%s free', 'terra-firma' ), size_format( $free, 1 ) ) : '' ) );
	}

	public function files() {
		$r = $this->rpc( '/files/list_folder', array( 'path' => $this->folder(), 'limit' => 2000 ) );
		if ( 409 === $r['code'] && false !== strpos( $r['body'], 'not_found' ) ) {
			return array();
		}
		$out = array();
		while ( true ) {
			if ( 200 !== $r['code'] ) {
				throw new RuntimeException( TF_Remote::api_error( $r ) );
			}
			foreach ( (array) ( $r['json']['entries'] ?? array() ) as $e ) {
				if ( 'file' === ( $e['.tag'] ?? '' ) && preg_match( '/\.wpress$/i', (string) $e['name'] ) ) {
					$out[] = array( 'id' => (string) $e['id'], 'name' => (string) $e['name'], 'size' => (int) $e['size'], 'time' => (int) strtotime( (string) ( $e['server_modified'] ?? '' ) ) );
				}
			}
			if ( empty( $r['json']['has_more'] ) ) {
				break;
			}
			$r = $this->rpc( '/files/list_folder/continue', array( 'cursor' => $r['json']['cursor'] ) );
		}
		return $out;
	}

	public function upload_start( $name, $size ) {
		return array( 'sid' => '' );
	}

	public function upload_chunk( $state, $path, $off, $len, $size ) {
		$data = self::read( $path, $off, $len );
		if ( '' === $state['sid'] ) {
			$r = $this->content( '/files/upload_session/start', array( 'close' => false ), $data );
			if ( 200 !== $r['code'] || empty( $r['json']['session_id'] ) ) {
				throw new RuntimeException( TF_Remote::api_error( $r ) );
			}
			$state['sid'] = (string) $r['json']['session_id'];
			return $state;
		}
		$r = $this->content( '/files/upload_session/append_v2', array( 'cursor' => array( 'session_id' => $state['sid'], 'offset' => $off ), 'close' => false ), $data );
		if ( 200 !== $r['code'] ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
		return $state;
	}

	public function confirm_offset( $state, $size ) {
		if ( '' === $state['sid'] ) {
			return array( 0, $state );
		}
		// An empty append at offset 0 is refused with the offset Dropbox actually has.
		$r = $this->content( '/files/upload_session/append_v2', array( 'cursor' => array( 'session_id' => $state['sid'], 'offset' => 0 ), 'close' => false ), '' );
		if ( 200 === $r['code'] ) {
			return array( 0, $state );
		}
		if ( isset( $r['json']['error']['correct_offset'] ) ) {
			return array( (int) $r['json']['error']['correct_offset'], $state );
		}
		throw new RuntimeException( TF_Remote::api_error( $r ) );
	}

	public function upload_finish( $state, $name, $size ) {
		$r = $this->content(
			'/files/upload_session/finish',
			array(
				'cursor' => array( 'session_id' => $state['sid'], 'offset' => $size ),
				'commit' => array( 'path' => $this->folder() . '/' . $name, 'mode' => 'add', 'autorename' => true, 'mute' => true ),
			),
			''
		);
		if ( 200 !== $r['code'] || empty( $r['json']['id'] ) ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
		return (string) $r['json']['id'];
	}

	public function download_chunk( $id, $off, $len, $fh ) {
		$r = $this->api( 'POST', $this->api_url( '/files/download', true ), array( 'headers' => array( 'Dropbox-API-Arg' => wp_json_encode( array( 'path' => $id ) ), 'Range' => 'bytes=' . $off . '-' . ( $off + $len - 1 ) ), 'body' => '', 'timeout' => 300 ) );
		if ( 206 === $r['code'] || ( 200 === $r['code'] && 0 === $off ) ) {
			return (int) fwrite( $fh, 200 === $r['code'] ? substr( $r['body'], 0, $len ) : $r['body'] );
		}
		throw new RuntimeException( TF_Remote::api_error( $r ) );
	}

	public function delete( $id ) {
		$r = $this->rpc( '/files/delete_v2', array( 'path' => $id ) );
		if ( 200 !== $r['code'] && ! ( 409 === $r['code'] && false !== strpos( $r['body'], 'not_found' ) ) ) {
			throw new RuntimeException( TF_Remote::api_error( $r ) );
		}
	}
}

/** FTP, FTPS (explicit TLS) and SFTP through PHP's cURL. */
class TF_Remote_FTP extends TF_Remote_Driver {

	public static function supported( $proto ) {
		if ( ! function_exists( 'curl_init' ) ) {
			return false;
		}
		$v = curl_version();
		return in_array( 'sftp' === $proto ? 'sftp' : 'ftp', (array) $v['protocols'], true );
	}

	public function ready() {
		return ! empty( $this->s['enabled'] ) && ! empty( $this->s['host'] ) && ! empty( $this->s['user'] ) && self::supported( $this->s['proto'] );
	}

	protected function sftp() {
		return 'sftp' === $this->s['proto'];
	}

	/** Folder as the user typed it: relative to the login folder unless it starts with "/". */
	protected function dir() {
		return trim( str_replace( '\\', '/', (string) $this->s['path'] ) );
	}

	protected function url( $file = '' ) {
		$port = (int) $this->s['port'] ? (int) $this->s['port'] : ( $this->sftp() ? 22 : 21 );
		$host = preg_replace( '#^[a-z]+://#i', '', trim( (string) $this->s['host'] ) );
		$host = rtrim( $host, '/' );
		$dir  = $this->dir();
		$abs  = 0 === strpos( $dir, '/' );
		$segs = array_values( array_filter( explode( '/', $dir ), 'strlen' ) );
		$path = implode( '/', array_map( 'rawurlencode', $segs ) );
		if ( $this->sftp() ) {
			$prefix = $abs ? '/' : '/~/';
		} else {
			$prefix = $abs ? '/%2F' : '/';
		}
		return ( $this->sftp() ? 'sftp' : 'ftp' ) . '://' . $host . ':' . $port . $prefix . ( '' !== $path ? $path . '/' : '' ) . rawurlencode( $file );
	}

	/** Path for quoted commands (rename, delete). */
	protected function qpath( $file ) {
		if ( ! $this->sftp() ) {
			return $file; // FTP commands run inside the folder.
		}
		$dir = trim( $this->dir(), '/' );
		$abs = 0 === strpos( $this->dir(), '/' );
		return '"' . ( $abs ? '/' : '' ) . ( '' !== $dir ? $dir . '/' : '' ) . $file . '"';
	}

	protected function curl( $url, $opts = array() ) {
		$ch = curl_init( $url );
		$o  = array(
			CURLOPT_USERNAME              => (string) $this->s['user'],
			CURLOPT_PASSWORD              => (string) $this->s['pass'],
			CURLOPT_CONNECTTIMEOUT        => 20,
			CURLOPT_TIMEOUT               => 300,
			CURLOPT_RETURNTRANSFER        => true,
			CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR_RETRY,
		);
		if ( 'ftps' === $this->s['proto'] ) {
			$o[ CURLOPT_USE_SSL ] = CURLUSESSL_ALL;
		}
		if ( ! empty( $this->s['insecure'] ) ) {
			$o[ CURLOPT_SSL_VERIFYPEER ] = false;
			$o[ CURLOPT_SSL_VERIFYHOST ] = 0;
		}
		if ( ! $this->sftp() && ! empty( $this->s['active'] ) ) {
			$o[ CURLOPT_FTPPORT ] = '-';
		}
		$keyfile = '';
		if ( $this->sftp() && '' !== trim( (string) $this->s['key'] ) ) {
			$keyfile = TF_Backup::jobs_dir() . '/k' . wp_generate_password( 12, false );
			file_put_contents( $keyfile, trim( (string) $this->s['key'] ) . "\n" );
			@chmod( $keyfile, 0600 ); // phpcs:ignore
			$o[ CURLOPT_SSH_PRIVATE_KEYFILE ] = $keyfile;
			$o[ CURLOPT_SSH_AUTH_TYPES ]      = CURLSSH_AUTH_PUBLICKEY | CURLSSH_AUTH_PASSWORD;
			if ( '' !== (string) $this->s['pass'] ) {
				$o[ CURLOPT_KEYPASSWD ] = (string) $this->s['pass'];
			}
		}
		foreach ( $opts as $k => $v ) {
			$o[ $k ] = $v;
		}
		curl_setopt_array( $ch, $o );
		$out  = curl_exec( $ch );
		$err  = curl_errno( $ch );
		$msg  = curl_error( $ch );
		$info = curl_getinfo( $ch );
		if ( PHP_VERSION_ID < 80000 ) {
			curl_close( $ch ); // phpcs:ignore
		}
		if ( $keyfile ) {
			@unlink( $keyfile ); // phpcs:ignore
		}
		if ( $err ) {
			throw new RuntimeException( strtoupper( $this->s['proto'] ) . ': ' . $msg, $err );
		}
		return array( $out, $info );
	}

	public function account() {
		// A real test: write a small file, then delete it.
		$name = 'terra-firma-test-' . strtolower( wp_generate_password( 6, false ) ) . '.txt';
		$h    = fopen( 'php://temp', 'w+b' );
		fwrite( $h, 'ok' );
		rewind( $h );
		$this->curl( $this->url( $name ), array( CURLOPT_UPLOAD => true, CURLOPT_INFILE => $h, CURLOPT_INFILESIZE => 2 ) );
		fclose( $h );
		$this->delete( $name );
		$host = preg_replace( '#^[a-z]+://#i', '', (string) $this->s['host'] );
		return $this->s['user'] . '@' . $host . '/' . ltrim( $this->dir(), '/' );
	}

	public function files() {
		list( $out ) = $this->curl( $this->url(), array( CURLOPT_DIRLISTONLY => true ) );
		$list        = array();
		foreach ( preg_split( '/\r?\n/', (string) $out ) as $n ) {
			$n = basename( trim( $n ) );
			if ( ! preg_match( '/\.wpress$/i', $n ) ) {
				continue;
			}
			list( , $info ) = $this->curl( $this->url( $n ), array( CURLOPT_NOBODY => true, CURLOPT_FILETIME => true ) );
			$list[]         = array( 'id' => $n, 'name' => $n, 'size' => (int) max( 0, $info['download_content_length'] ), 'time' => (int) max( 0, $info['filetime'] ) );
		}
		return $list;
	}

	public function upload_start( $name, $size ) {
		return array( 'tmp' => $name . '.part' );
	}

	public function upload_chunk( $state, $path, $off, $len, $size ) {
		$h    = fopen( $path, 'rb' );
		fseek( $h, $off );
		$left = $len;
		$this->curl(
			$this->url( $state['tmp'] ),
			array(
				CURLOPT_UPLOAD       => true,
				CURLOPT_APPEND       => $off > 0,
				CURLOPT_INFILESIZE   => $len,
				CURLOPT_READFUNCTION => function ( $ch, $fd, $want ) use ( $h, &$left ) {
					if ( $left <= 0 ) {
						return '';
					}
					$d     = (string) fread( $h, (int) min( $want, $left ) );
					$left -= strlen( $d );
					return $d;
				},
			)
		);
		fclose( $h );
		if ( $left > 0 ) {
			throw new RuntimeException( 'Upload ended early.' );
		}
		return $state;
	}

	/** Size of a remote file, or 0 if it isn't there. */
	protected function size( $file ) {
		try {
			list( , $info ) = $this->curl( $this->url( $file ), array( CURLOPT_NOBODY => true ) );
			return (int) max( 0, $info['download_content_length'] );
		} catch ( RuntimeException $e ) {
			return 0;
		}
	}

	public function confirm_offset( $state, $size ) {
		return array( min( $size, $this->size( $state['tmp'] ) ), $state );
	}

	protected function command( $cmds ) {
		$this->curl( $this->url(), array( CURLOPT_NOBODY => true, CURLOPT_POSTQUOTE => $cmds ) );
	}

	public function upload_finish( $state, $name, $size ) {
		if ( $this->sftp() ) {
			$this->command( array( 'rename ' . $this->qpath( $state['tmp'] ) . ' ' . $this->qpath( $name ) ) );
		} else {
			$this->command( array( 'RNFR ' . $state['tmp'], 'RNTO ' . $name ) );
		}
		return $name;
	}

	public function download_chunk( $id, $off, $len, $fh ) {
		$n = 0;
		$this->curl(
			$this->url( basename( $id ) ),
			array(
				CURLOPT_RETURNTRANSFER => false,
				CURLOPT_RANGE          => $off . '-' . ( $off + $len - 1 ),
				CURLOPT_WRITEFUNCTION  => function ( $ch, $data ) use ( $fh, &$n, $len ) {
					$take = substr( $data, 0, max( 0, $len - $n ) );
					if ( '' !== $take ) {
						$n += (int) fwrite( $fh, $take );
					}
					return strlen( $data );
				},
			)
		);
		return $n;
	}

	public function delete( $id ) {
		$f = basename( (string) $id );
		$this->command( array( $this->sftp() ? 'rm ' . $this->qpath( $f ) : 'DELE ' . $f ) );
	}
}
