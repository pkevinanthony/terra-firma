<?php
/**
 * Google Analytics 4 reports (Data API v1beta) with a service account.
 *
 * Read-only: the service account only needs Viewer access to the GA4
 * property. The JSON key can live in wp-config.php as TF_GA_SERVICE_ACCOUNT.
 */

defined( 'ABSPATH' ) || exit;

class TF_GA {

	const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

	public static function settings() {
		return array(
			'id'       => strtoupper( trim( (string) TF_Settings::get_value( 'google_analytics', 'measurement_id', '' ) ) ),
			'property' => preg_replace( '/\D/', '', (string) TF_Settings::get_value( 'google_analytics', 'property_id', '' ) ),
			'key'      => defined( 'TF_GA_SERVICE_ACCOUNT' ) ? (string) TF_GA_SERVICE_ACCOUNT : (string) TF_Settings::get_value( 'google_analytics', 'service_account', '' ),
		);
	}

	/** A valid service-account key is saved (Search Console only needs this). */
	public static function has_account() {
		return is_array( self::account( self::settings()['key'] ) );
	}

	public static function client_email() {
		$a = self::account( self::settings()['key'] );
		return $a ? (string) $a['client_email'] : '';
	}

	/** Reports are set up: a property ID and a valid service-account key. */
	public static function reports_ready() {
		$s = self::settings();
		return '' !== $s['property'] && is_array( self::account( $s['key'] ) );
	}

	/** Parse a service-account JSON key. @return array|null */
	public static function account( $json ) {
		$a = json_decode( trim( (string) $json ), true );
		if ( ! is_array( $a ) || empty( $a['client_email'] ) || empty( $a['private_key'] ) ) {
			return null;
		}
		$a['private_key'] = str_replace( '\n', "\n", (string) $a['private_key'] );
		return $a;
	}

	private static function b64( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	/** An access token, cached until shortly before it expires. */
	public static function token( $scope = self::SCOPE ) {
		$s   = self::settings();
		$acc = self::account( $s['key'] );
		if ( ! $acc ) {
			throw new RuntimeException( __( 'The service-account key isn’t valid JSON from Google Cloud.', 'terra-firma' ) );
		}
		$cache = 'tf_ga_token_' . md5( $acc['client_email'] . '|' . $scope );
		$tok   = get_transient( $cache );
		if ( $tok ) {
			return $tok;
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			throw new RuntimeException( __( 'This server’s PHP has no OpenSSL, which Google sign-in needs.', 'terra-firma' ) );
		}
		$now    = time();
		$aud    = (string) ( $acc['token_uri'] ?? 'https://oauth2.googleapis.com/token' );
		$header = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::b64( wp_json_encode( array( 'iss' => $acc['client_email'], 'scope' => $scope, 'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600 ) ) );
		$sig    = '';
		$pkey   = openssl_pkey_get_private( $acc['private_key'] );
		if ( ! $pkey || ! openssl_sign( $header . '.' . $claims, $sig, $pkey, OPENSSL_ALGO_SHA256 ) ) {
			throw new RuntimeException( __( 'The private key in the service-account JSON couldn’t be read.', 'terra-firma' ) );
		}
		$r = wp_remote_post( (string) apply_filters( 'terra_firma_ga_token_url', $aud ), array( 'timeout' => 20, 'body' => array( 'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $header . '.' . $claims . '.' . self::b64( $sig ) ) ) );
		if ( is_wp_error( $r ) ) {
			throw new RuntimeException( $r->get_error_message() );
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['access_token'] ) ) {
			throw new RuntimeException( sprintf( /* translators: %s: error */ __( 'Google refused the service account: %s', 'terra-firma' ), (string) ( $j['error_description'] ?? $j['error'] ?? wp_remote_retrieve_response_code( $r ) ) ) );
		}
		set_transient( $cache, $j['access_token'], max( 60, (int) ( $j['expires_in'] ?? 3600 ) - 120 ) );
		return $j['access_token'];
	}

	/** One runReport call. @return array rows of array( dims => [...], vals => [...] ) */
	private static function run( $body ) {
		$s = self::settings();
		if ( '' === $s['property'] ) {
			throw new RuntimeException( __( 'Add your GA4 property ID first.', 'terra-firma' ) );
		}
		$url = (string) apply_filters( 'terra_firma_ga_api', 'https://analyticsdata.googleapis.com/v1beta' ) . '/properties/' . $s['property'] . ':runReport';
		$r   = wp_remote_post( $url, array( 'timeout' => 25, 'headers' => array( 'Authorization' => 'Bearer ' . self::token(), 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $r ) ) {
			throw new RuntimeException( $r->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code ) {
			$msg = (string) ( $j['error']['message'] ?? ( 'HTTP ' . $code ) );
			if ( 403 === $code ) {
				$msg = __( 'The service account can’t read this property. In GA4 → Admin → Property access management, add its email as a Viewer.', 'terra-firma' ) . ' (' . $msg . ')';
			}
			throw new RuntimeException( $msg );
		}
		$rows = array();
		foreach ( (array) ( $j['rows'] ?? array() ) as $row ) {
			$rows[] = array(
				'dims' => array_map( function ( $d ) { return (string) ( $d['value'] ?? '' ); }, (array) ( $row['dimensionValues'] ?? array() ) ),
				'vals' => array_map( function ( $m ) { return (float) ( $m['value'] ?? 0 ); }, (array) ( $row['metricValues'] ?? array() ) ),
			);
		}
		return $rows;
	}

	private static function range( $days, $offset = 0 ) {
		$end   = 1 + $offset;
		$start = $days + $offset;
		return array( 'startDate' => $start . 'daysAgo', 'endDate' => 1 === $end ? 'yesterday' : $end . 'daysAgo' );
	}

	/**
	 * The full report: totals vs the period before, daily visitors, top pages,
	 * channels and devices. Cached for an hour.
	 *
	 * @return array|WP_Error
	 */
	public static function report( $days = 28, $fresh = false ) {
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$s    = self::settings();
		$key  = 'tf_ga_report_' . $days . '_' . md5( $s['property'] . '|' . $s['key'] );
		$c    = $fresh ? false : get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		try {
			$metrics = array( 'activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'averageSessionDuration', 'keyEvents' );
			$m       = array_map( function ( $n ) { return array( 'name' => $n ); }, $metrics );
			$tot     = array();
			foreach ( array( 'now' => self::range( $days ), 'before' => self::range( $days, $days ) ) as $k => $range ) {
				$rows      = self::run( array( 'dateRanges' => array( $range ), 'metrics' => $m ) );
				$tot[ $k ] = array_combine( $metrics, $rows ? $rows[0]['vals'] : array_fill( 0, count( $metrics ), 0 ) );
			}
			$trend = array();
			foreach ( self::run( array( 'dateRanges' => array( self::range( $days ) ), 'dimensions' => array( array( 'name' => 'date' ) ), 'metrics' => array( array( 'name' => 'activeUsers' ) ), 'orderBys' => array( array( 'dimension' => array( 'dimensionName' => 'date' ) ) ) ) ) as $r ) {
				$trend[] = array( 'date' => substr( $r['dims'][0], 0, 4 ) . '-' . substr( $r['dims'][0], 4, 2 ) . '-' . substr( $r['dims'][0], 6, 2 ), 'users' => (int) $r['vals'][0] );
			}
			$pages = array();
			foreach ( self::run( array( 'dateRanges' => array( self::range( $days ) ), 'dimensions' => array( array( 'name' => 'pagePath' ) ), 'metrics' => array( array( 'name' => 'screenPageViews' ), array( 'name' => 'activeUsers' ), array( 'name' => 'engagementRate' ) ), 'orderBys' => array( array( 'metric' => array( 'metricName' => 'screenPageViews' ), 'desc' => true ) ), 'limit' => 10 ) ) as $r ) {
				$pages[] = array( 'path' => $r['dims'][0], 'views' => (int) $r['vals'][0], 'users' => (int) $r['vals'][1], 'engagement' => round( $r['vals'][2] * 100, 1 ) );
			}
			$channels = array();
			foreach ( self::run( array( 'dateRanges' => array( self::range( $days ) ), 'dimensions' => array( array( 'name' => 'sessionDefaultChannelGroup' ) ), 'metrics' => array( array( 'name' => 'sessions' ) ), 'orderBys' => array( array( 'metric' => array( 'metricName' => 'sessions' ), 'desc' => true ) ), 'limit' => 8 ) ) as $r ) {
				$channels[] = array( 'channel' => $r['dims'][0], 'sessions' => (int) $r['vals'][0] );
			}
			$devices = array();
			foreach ( self::run( array( 'dateRanges' => array( self::range( $days ) ), 'dimensions' => array( array( 'name' => 'deviceCategory' ) ), 'metrics' => array( array( 'name' => 'activeUsers' ) ) ) ) as $r ) {
				$devices[ $r['dims'][0] ] = (int) $r['vals'][0];
			}
			$out = array(
				'days'     => $days,
				'fetched'  => time(),
				'totals'   => $tot['now'],
				'previous' => $tot['before'],
				'trend'    => $trend,
				'pages'    => $pages,
				'channels' => $channels,
				'devices'  => $devices,
			);
			set_transient( $key, $out, HOUR_IN_SECONDS );
			return $out;
		} catch ( Throwable $e ) {
			return new WP_Error( 'tf_ga', $e->getMessage() );
		}
	}

	/** Percent change, or null when there's nothing to compare with. */
	public static function change( $now, $before ) {
		return $before > 0 ? round( ( $now - $before ) / $before * 100, 1 ) : null;
	}
}
