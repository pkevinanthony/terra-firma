<?php
/**
 * Google Search Console: clicks, impressions, CTR and position for the site,
 * its top searches and pages, and per-page numbers. Uses the same
 * service-account key as the Google Analytics module (read-only scope).
 */

defined( 'ABSPATH' ) || exit;

class TF_GSC {

	const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
	const API   = 'https://www.googleapis.com/webmasters/v3';

	/** Property as Search Console names it: "sc-domain:example.com" or "https://example.com/". */
	public static function property() {
		$p = trim( (string) TF_SEO::setting( 'gsc_property', '' ) );
		return '' !== $p ? $p : trailingslashit( home_url() );
	}

	public static function ready() {
		return class_exists( 'TF_GA' ) && TF_GA::has_account();
	}

	private static function request( $method, $path, $body = null ) {
		$token = TF_GA::token( self::SCOPE );
		$args  = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( (string) apply_filters( 'terra_firma_gsc_api', self::API ) . $path, $args );
		if ( is_wp_error( $r ) ) {
			throw new RuntimeException( $r->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 400 ) {
			$msg = (string) ( $j['error']['message'] ?? 'HTTP ' . $code );
			if ( 403 === $code || 404 === $code ) {
				/* translators: 1: service account email 2: property */
				$msg = sprintf( __( 'Search Console didn’t allow access. In Search Console → Settings → Users and permissions for %2$s, add %1$s as a user (Restricted is enough). Google said: %3$s', 'terra-firma' ), TF_GA::client_email(), self::property(), $msg );
			}
			throw new RuntimeException( $msg );
		}
		return is_array( $j ) ? $j : array();
	}

	/** Properties the service account can see. */
	public static function sites() {
		$j = self::request( 'GET', '/sites' );
		return array_map(
			function ( $s ) {
				return array( 'property' => $s['siteUrl'], 'permission' => $s['permissionLevel'] );
			},
			(array) ( $j['siteEntry'] ?? array() )
		);
	}

	private static function query( $body ) {
		$j = self::request( 'POST', '/sites/' . rawurlencode( self::property() ) . '/searchAnalytics/query', $body );
		return (array) ( $j['rows'] ?? array() );
	}

	private static function dates( $days, $offset = 0 ) {
		// Search Console data lags by about two days.
		$end   = time() - ( 2 + $offset ) * DAY_IN_SECONDS;
		$start = $end - ( $days - 1 ) * DAY_IN_SECONDS;
		return array( 'startDate' => gmdate( 'Y-m-d', $start ), 'endDate' => gmdate( 'Y-m-d', $end ) );
	}

	private static function row( $r ) {
		return array(
			'key'         => $r['keys'][0] ?? '',
			'clicks'      => (int) ( $r['clicks'] ?? 0 ),
			'impressions' => (int) ( $r['impressions'] ?? 0 ),
			'ctr'         => round( (float) ( $r['ctr'] ?? 0 ) * 100, 1 ),
			'position'    => round( (float) ( $r['position'] ?? 0 ), 1 ),
		);
	}

	/**
	 * Site report: totals now vs the previous period, top queries and pages.
	 *
	 * @return array
	 */
	public static function report( $days = 28, $fresh = false ) {
		$days = max( 7, min( 90, (int) $days ) );
		$key  = 'tf_gsc_report_' . md5( self::property() . '|' . $days );
		$c    = $fresh ? false : get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$now  = self::query( self::dates( $days ) + array( 'rowLimit' => 1 ) );
		$prev = self::query( self::dates( $days, $days ) + array( 'rowLimit' => 1 ) );
		$tot  = function ( $rows ) {
			$r = $rows ? $rows[0] : array();
			return array( 'clicks' => (int) ( $r['clicks'] ?? 0 ), 'impressions' => (int) ( $r['impressions'] ?? 0 ), 'ctr' => round( (float) ( $r['ctr'] ?? 0 ) * 100, 1 ), 'position' => round( (float) ( $r['position'] ?? 0 ), 1 ) );
		};
		$out = array(
			'property' => self::property(),
			'days'     => $days,
			'range'    => self::dates( $days ),
			'totals'   => $tot( $now ),
			'previous' => $tot( $prev ),
			'queries'  => array_map( array( __CLASS__, 'row' ), self::query( self::dates( $days ) + array( 'dimensions' => array( 'query' ), 'rowLimit' => 25 ) ) ),
			'pages'    => array_map( array( __CLASS__, 'row' ), self::query( self::dates( $days ) + array( 'dimensions' => array( 'page' ), 'rowLimit' => 25 ) ) ),
			// Searches where the site shows on page 2 with real demand: the quickest wins.
			'opportunities' => array_values(
				array_filter(
					array_map( array( __CLASS__, 'row' ), self::query( self::dates( $days ) + array( 'dimensions' => array( 'query' ), 'rowLimit' => 250 ) ) ),
					function ( $r ) {
						return $r['position'] > 8 && $r['position'] <= 20 && $r['impressions'] >= 20;
					}
				)
			),
			'time'     => time(),
		);
		$out['opportunities'] = array_slice( $out['opportunities'], 0, 15 );
		set_transient( $key, $out, 6 * HOUR_IN_SECONDS );
		return $out;
	}

	/** One page: totals and its top searches. */
	public static function page( $url, $days = 28 ) {
		$days   = max( 7, min( 90, (int) $days ) );
		$filter = array( 'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'equals', 'expression' => $url ) ) ) ) );
		$tot    = self::query( self::dates( $days ) + $filter + array( 'rowLimit' => 1 ) );
		$q      = self::query( self::dates( $days ) + $filter + array( 'dimensions' => array( 'query' ), 'rowLimit' => 20 ) );
		$t      = $tot ? self::row( array( 'keys' => array( $url ) ) + $tot[0] ) : array( 'key' => $url, 'clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0 );
		return array( 'url' => $url, 'days' => $days, 'totals' => $t, 'queries' => array_map( array( __CLASS__, 'row' ), $q ) );
	}

	/** Google's index status for a URL (URL Inspection API). */
	public static function inspect( $url ) {
		$token = TF_GA::token( 'https://www.googleapis.com/auth/webmasters.readonly' );
		$r     = wp_remote_post(
			'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',
			array(
				'timeout' => 25,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'inspectionUrl' => $url, 'siteUrl' => self::property() ) ),
			)
		);
		if ( is_wp_error( $r ) ) {
			throw new RuntimeException( $r->get_error_message() );
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['inspectionResult'] ) ) {
			throw new RuntimeException( (string) ( $j['error']['message'] ?? __( 'Google returned no inspection result.', 'terra-firma' ) ) );
		}
		$i = $j['inspectionResult']['indexStatusResult'] ?? array();
		return array(
			'url'           => $url,
			'verdict'       => $i['verdict'] ?? '',
			'coverage'      => $i['coverageState'] ?? '',
			'indexing'      => $i['indexingState'] ?? '',
			'last_crawl'    => $i['lastCrawlTime'] ?? '',
			'google_canonical' => $i['googleCanonical'] ?? '',
			'user_canonical'   => $i['userCanonical'] ?? '',
			'robots'        => $i['robotsTxtState'] ?? '',
			'mobile'        => $j['inspectionResult']['mobileUsabilityResult']['verdict'] ?? '',
			'rich_results'  => array_map( function ( $d ) { return $d['richResultType'] ?? ''; }, (array) ( $j['inspectionResult']['richResultsResult']['detectedItems'] ?? array() ) ),
			'link'          => $j['inspectionResult']['inspectionResultLink'] ?? '',
		);
	}
}
