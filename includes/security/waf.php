<?php
/**
 * Terra Firma firewall — the request filter.
 *
 * Runs as early as possible: from PHP's auto_prepend_file (extended
 * protection), from the page cache drop-in, or from a must-use plugin. Pure
 * PHP: no WordPress functions exist yet. Data lives in TF_WAF_DIR
 * (wp-content/terra-firma-waf): config.php, blocks.json, logs.
 *
 * Requests from signed-in users (or carrying API credentials) are never
 * blocked here: matches are handed to WordPress, which blocks them only if
 * the credentials turn out to be fake (see TF_Firewall::settle()).
 */

if ( ! function_exists( 'tf_waf_run' ) ) {

	function tf_waf_config() {
		static $cfg = null;
		if ( null === $cfg ) {
			$f   = TF_WAF_DIR . '/config.php';
			$cfg = is_file( $f ) ? include $f : array();
			$cfg = is_array( $cfg ) ? $cfg : array();
		}
		return $cfg;
	}

	/** Visitor IP, using the header the site owner said to trust. */
	function tf_waf_ip( $cfg = null ) {
		$cfg    = $cfg ? $cfg : tf_waf_config();
		$source = isset( $cfg['ip_header'] ) ? (string) $cfg['ip_header'] : 'REMOTE_ADDR';
		$ip     = '';
		if ( 'REMOTE_ADDR' !== $source && ! empty( $_SERVER[ $source ] ) ) {
			$parts = explode( ',', (string) $_SERVER[ $source ] );
			$ip    = trim( $parts[0] );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/** Does $ip match an address or CIDR range in $list? */
	function tf_waf_ip_in( $ip, $list ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore
		if ( false === $bin ) {
			return false;
		}
		foreach ( (array) $list as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( false === strpos( $entry, '/' ) ) {
				if ( $entry === $ip ) {
					return true;
				}
				continue;
			}
			list( $net, $bits ) = explode( '/', $entry, 2 );
			$nbin = @inet_pton( $net ); // phpcs:ignore
			if ( false === $nbin || strlen( $nbin ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $bytes ) !== substr( $nbin, 0, $bytes ) ) {
				continue;
			}
			$rem = $bits % 8;
			if ( 0 === $rem ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			if ( ( $bin[ $bytes ] & $mask ) === ( $nbin[ $bytes ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/** Temporary blocks: ip => array( until, reason ). */
	function tf_waf_blocks() {
		$f = TF_WAF_DIR . '/blocks.json';
		$b = is_file( $f ) ? json_decode( (string) @file_get_contents( $f ), true ) : array(); // phpcs:ignore
		return is_array( $b ) ? $b : array();
	}

	function tf_waf_temp_block( $ip, $minutes, $reason ) {
		$f = TF_WAF_DIR . '/blocks.json';
		$h = @fopen( $f, 'c+' ); // phpcs:ignore
		if ( ! $h ) {
			return;
		}
		flock( $h, LOCK_EX );
		$raw  = stream_get_contents( $h );
		$list = json_decode( (string) $raw, true );
		$list = is_array( $list ) ? $list : array();
		$now  = time();
		foreach ( $list as $k => $v ) {
			if ( (int) ( $v['until'] ?? 0 ) < $now ) {
				unset( $list[ $k ] );
			}
		}
		$list[ $ip ] = array( 'until' => $now + max( 1, (int) $minutes ) * 60, 'reason' => (string) $reason, 'at' => $now );
		ftruncate( $h, 0 );
		rewind( $h );
		fwrite( $h, json_encode( $list ) );
		fflush( $h );
		flock( $h, LOCK_UN );
		fclose( $h );
	}

	/** Count an event for an IP in the current minute; returns the new count. */
	function tf_waf_count( $ip, $what ) {
		$dir = TF_WAF_DIR . '/rl';
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0755, true ); // phpcs:ignore
		}
		$f   = $dir . '/' . $what . '-' . md5( $ip );
		$min = (int) floor( time() / 60 );
		$h   = @fopen( $f, 'c+' ); // phpcs:ignore
		if ( ! $h ) {
			return 0;
		}
		flock( $h, LOCK_EX );
		$parts = explode( ':', (string) stream_get_contents( $h ) );
		$n     = ( (int) $parts[0] === $min ) ? (int) ( $parts[1] ?? 0 ) + 1 : 1;
		ftruncate( $h, 0 );
		rewind( $h );
		fwrite( $h, $min . ':' . $n );
		flock( $h, LOCK_UN );
		fclose( $h );
		return $n;
	}

	function tf_waf_log( $file, $row ) {
		$path = TF_WAF_DIR . '/' . $file;
		if ( is_file( $path ) && filesize( $path ) > 2 * 1024 * 1024 ) {
			@rename( $path, $path . '.1' ); // phpcs:ignore
		}
		@file_put_contents( $path, json_encode( $row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore
	}

	/**
	 * The rules. targets: uri, query, post, cookie, ua, files, body.
	 * Kept deliberately specific to avoid blocking real visitors.
	 */
	function tf_waf_rules() {
		return array(
			array( 'id' => 'sqli-union', 'group' => 'sqli', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/\bunion\b[\s\/*()+]+(?:all[\s\/*()+]+|distinct[\s\/*()+]+)?select\b/i', 'title' => 'SQL injection (UNION SELECT)' ),
			array( 'id' => 'sqli-time', 'group' => 'sqli', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/(?:\b(?:sleep|benchmark|pg_sleep)\s*\(\s*\d|\bwaitfor\s+delay\s+[\'"]\d)/i', 'title' => 'SQL injection (time-based)' ),
			array( 'id' => 'sqli-schema', 'group' => 'sqli', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/\binformation_schema\b|\bload_file\s*\(|\binto\s+(?:out|dump)file\b|\bextractvalue\s*\(|\bupdatexml\s*\(/i', 'title' => 'SQL injection (schema probing)' ),
			array( 'id' => 'sqli-tautology', 'group' => 'sqli', 'sev' => 'medium', 'targets' => array( 'query', 'cookie' ), 're' => '/[\'"`)]\s*(?:or|and|\|\||&&)\s*[\'"`(]?\s*(\d+|[\'"]\w*[\'"])\s*[\'"`)]?\s*(?:=|like)\s*[\'"`(]?\s*\1/i', 'title' => 'SQL injection (always-true condition)' ),
			array( 'id' => 'xss-script', 'group' => 'xss', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/<\s*\/?\s*script\b/i', 'title' => 'Cross-site scripting (<script>)' ),
			array( 'id' => 'xss-handler', 'group' => 'xss', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/<[a-z][^>]*[\s\/"\']on(?:error|load|mouseover|focus|click|animationstart|toggle|pointerenter|begin)\s*=/i', 'title' => 'Cross-site scripting (event handler)' ),
			array( 'id' => 'xss-proto', 'group' => 'xss', 'sev' => 'medium', 'targets' => array( 'query', 'cookie' ), 're' => '/(?:^|[\'"=(\s])(?:javascript|vbscript)\s*:\s*[^\s]/i', 'title' => 'Cross-site scripting (javascript: link)' ),
			array( 'id' => 'traversal', 'group' => 'traversal', 'sev' => 'high', 'targets' => array( 'uri', 'query', 'post', 'cookie' ), 're' => '/(?:\.\.[\/\\\\]){2,}|(?:\.\.[\/\\\\]).*(?:wp-config|etc\/passwd|\.env\b|proc\/self)|\/etc\/(?:passwd|shadow)\b|proc\/self\/environ/i', 'title' => 'Directory traversal' ),
			array( 'id' => 'lfi-wrapper', 'group' => 'traversal', 'sev' => 'high', 'targets' => array( 'query', 'post', 'cookie' ), 're' => '/\b(?:php|phar|zip|expect|glob):\/\/|\bdata:\/\/|\bfile:\/\/\//i', 'title' => 'File inclusion (stream wrapper)' ),
			array( 'id' => 'rce-shell', 'group' => 'rce', 'sev' => 'critical', 'targets' => array( 'query', 'post', 'cookie', 'ua' ), 're' => '/(?:;|\|\|?|`|\$\(|&&)\s*(?:wget|curl|bash|sh|nc|ncat|python\d?|perl|chmod|rm\s+-rf|cat\s+\/etc)\b/i', 'title' => 'Command injection' ),
			array( 'id' => 'rce-php', 'group' => 'rce', 'sev' => 'critical', 'targets' => array( 'query', 'post', 'cookie', 'ua' ), 're' => '/\b(?:eval|assert|system|passthru|shell_exec|proc_open|popen|exec)\s*\(\s*(?:\$_(?:GET|POST|REQUEST|COOKIE|SERVER)|base64_decode|gzinflate|str_rot13|hex2bin)/i', 'title' => 'PHP code injection' ),
			array( 'id' => 'php-tag', 'group' => 'rce', 'sev' => 'high', 'targets' => array( 'query', 'cookie', 'ua' ), 're' => '/<\?(?:php|=)/i', 'title' => 'PHP code in request' ),
			array( 'id' => 'object-injection', 'group' => 'rce', 'sev' => 'high', 'targets' => array( 'query', 'cookie' ), 're' => '/(?:^|[;{"\'])O:\d+:"[a-z_\\\\][\w\\\\]*":\d+:\{/i', 'title' => 'PHP object injection' ),
			array( 'id' => 'upload-php', 'group' => 'upload', 'sev' => 'critical', 'targets' => array( 'files' ), 're' => '/\.(?:php\d?|phtml|phar|pht|phps|shtml|cgi|pl|asp|aspx|jsp)(?:\.|$)|(?:^|\/)\.(?:htaccess|user\.ini)$/i', 'title' => 'Executable file upload' ),
			array( 'id' => 'scanner', 'group' => 'scanners', 'sev' => 'medium', 'targets' => array( 'ua' ), 're' => '/(?:sqlmap|nikto|nmap scripting|masscan|zgrab|wpscan|acunetix|nessus|dirbuster|gobuster|ffuf|nuclei|havij|w3af|openvas|fimap|jorgee|netsparker|appscan|xsser|commix)/i', 'title' => 'Hacking tool' ),
			array( 'id' => 'sensitive-file', 'group' => 'probes', 'sev' => 'medium', 'targets' => array( 'uri' ), 're' => '/\/\.(?:git|svn|hg)\/|\/\.env(?:\.|$)|wp-config\.php[._~-]|wp-config\.(?:bak|old|save|swp|txt|orig)|\/\.(?:DS_Store|htpasswd)$|\/(?:phpinfo|info|shell|wso|c99|r57|alfa|adminer)\.php$|\.(?:sql|sql\.gz|bak)$|\/(?:backup|db|dump|site)\.(?:zip|tar|tar\.gz|tgz|sql)$/i', 'title' => 'Probe for sensitive files' ),
			array( 'id' => 'xmlrpc-multicall', 'group' => 'probes', 'sev' => 'high', 'targets' => array( 'body' ), 're' => '/system\.multicall/i', 'title' => 'XML-RPC multicall brute force', 'path' => 'xmlrpc.php' ),
		);
	}

	/** Flatten a request array into key path => string value. */
	function tf_waf_flatten( $data, $prefix = '', &$out = array(), $depth = 0 ) {
		if ( $depth > 6 || count( $out ) > 500 ) {
			return $out;
		}
		foreach ( (array) $data as $k => $v ) {
			$key = '' === $prefix ? (string) $k : $prefix . '[' . $k . ']';
			if ( is_array( $v ) ) {
				tf_waf_flatten( $v, $key, $out, $depth + 1 );
			} else {
				$out[ $key ] = substr( (string) $v, 0, 65536 );
				// Keys can carry payloads too.
				$out[ $key . '#key' ] = (string) $k;
			}
		}
		return $out;
	}

	/** Decode the common evasion layers. */
	function tf_waf_normalize( $v ) {
		$v = (string) $v;
		for ( $i = 0; $i < 2; $i++ ) {
			$d = rawurldecode( $v );
			if ( $d === $v ) {
				break;
			}
			$v = $d;
		}
		$v = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$v = str_replace( array( "\0", '/**/' ), array( '', ' ' ), $v );
		return $v;
	}

	function tf_waf_has_credentials() {
		foreach ( array_keys( $_COOKIE ) as $c ) {
			if ( 0 === strpos( (string) $c, 'wordpress_logged_in_' ) ) {
				return true;
			}
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( (string) $_SERVER['REQUEST_URI'], '/mcp/k/tfk_' ) ) {
			return true; // MCP key in the URL; WordPress checks it.
		}
		return ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['HTTP_X_TF_KEY'] );
	}

	/** First rule that matches this request, or null. */
	function tf_waf_inspect( $cfg ) {
		$groups = isset( $cfg['groups'] ) ? (array) $cfg['groups'] : array( 'sqli', 'xss', 'traversal', 'rce', 'upload', 'scanners', 'probes' );
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$path   = (string) parse_url( $uri, PHP_URL_PATH );
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';

		$targets = array(
			'uri'    => array( 'path' => tf_waf_normalize( $path ) ),
			'query'  => tf_waf_flatten( $_GET ),
			'post'   => tf_waf_flatten( $_POST ),
			'cookie' => tf_waf_flatten( $_COOKIE ),
			'ua'     => array( 'user-agent' => $ua ),
			'files'  => array(),
			'body'   => array(),
		);
		// Requests with JSON bodies (REST API) are checked like form posts.
		$type = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( (string) $_SERVER['CONTENT_TYPE'] ) : '';
		if ( ! $_POST && false !== strpos( $type, 'json' ) ) {
			$raw  = (string) @file_get_contents( 'php://input', false, null, 0, 262144 ); // phpcs:ignore
			$json = json_decode( $raw, true );
			if ( is_array( $json ) ) {
				$targets['post'] = tf_waf_flatten( $json );
			}
		}
		if ( false !== stripos( $path, 'xmlrpc.php' ) ) {
			$targets['body'] = array( 'body' => (string) @file_get_contents( 'php://input', false, null, 0, 262144 ) ); // phpcs:ignore
		}
		foreach ( (array) $_FILES as $field => $f ) {
			foreach ( (array) ( $f['name'] ?? array() ) as $i => $name ) {
				if ( is_string( $name ) && '' !== $name ) {
					$targets['files'][ $field . '[' . $i . ']' ] = $name;
				}
			}
		}

		$exceptions = isset( $cfg['exceptions'] ) ? (array) $cfg['exceptions'] : array();
		foreach ( tf_waf_rules() as $rule ) {
			if ( ! in_array( $rule['group'], $groups, true ) ) {
				continue;
			}
			if ( isset( $rule['path'] ) && false === stripos( $path, $rule['path'] ) ) {
				continue;
			}
			foreach ( $rule['targets'] as $t ) {
				foreach ( $targets[ $t ] as $k => $v ) {
					if ( '' === $v ) {
						continue;
					}
					$n = 'files' === $t || 'ua' === $t ? $v : tf_waf_normalize( $v );
					if ( preg_match( $rule['re'], $n, $m ) ) {
						foreach ( $exceptions as $ex ) {
							if ( ( $ex['rule'] ?? '' ) === $rule['id'] && ( '' === ( $ex['path'] ?? '' ) || 0 === strpos( $path, (string) $ex['path'] ) ) && ( '' === ( $ex['param'] ?? '' ) || $ex['param'] === preg_replace( '/#key$/', '', $k ) ) ) {
								continue 3;
							}
						}
						return array(
							'rule'  => $rule['id'],
							'group' => $rule['group'],
							'sev'   => $rule['sev'],
							'title' => $rule['title'],
							'where' => $t . ':' . preg_replace( '/#key$/', '', (string) $k ),
							'match' => substr( $m[0], 0, 80 ),
						);
					}
				}
			}
		}
		return null;
	}

	function tf_waf_block( $why, $row = array() ) {
		$ref = substr( md5( microtime( true ) . mt_rand() ), 0, 10 );
		$cfg = tf_waf_config();
		tf_waf_log(
			'blocked.log',
			array_merge(
				array(
					't'      => time(),
					'ip'     => tf_waf_ip( $cfg ),
					'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET',
					'uri'    => substr( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/', 0, 300 ),
					'ua'     => substr( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '', 0, 200 ),
					'ref'    => $ref,
					'action' => 'blocked',
				),
				$row
			)
		);
		$GLOBALS['tf_waf_blocked'] = true;
		if ( ! headers_sent() ) {
			http_response_code( 403 );
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Cache-Control: no-store' );
			header( 'X-TF-Firewall: blocked' );
		}
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Request blocked</title><style>body{font:16px/1.5 -apple-system,Segoe UI,sans-serif;color:#1c1f1d;background:#f6f7f5;display:grid;place-items:center;min-height:100vh;margin:0}main{max-width:460px;padding:32px;background:#fff;border:1px solid #e2e5e0;border-radius:12px}small{color:#5b615d}</style></head><body><main><h1 style="font-size:22px;margin:0 0 8px">This request was blocked</h1><p>The site’s firewall stopped it because it looked unsafe. If you think this is a mistake, contact the site owner and give them this reference.</p><small>Reference: ' . htmlspecialchars( $ref ) . ' · ' . htmlspecialchars( (string) $why ) . '</small></main></body></html>';
		exit;
	}

	function tf_waf_run() {
		if ( defined( 'TF_WAF_RAN' ) ) {
			return;
		}
		define( 'TF_WAF_RAN', true );
		if ( PHP_SAPI === 'cli' || ( defined( 'TF_DISABLE_FIREWALL' ) && TF_DISABLE_FIREWALL ) ) {
			return;
		}
		$cfg = tf_waf_config();
		if ( empty( $cfg['enabled'] ) ) {
			return;
		}
		$ip = tf_waf_ip( $cfg );

		// Traffic log (written at the end of the request, so it has the status code).
		if ( ! empty( $cfg['traffic'] ) ) {
			$start = microtime( true );
			register_shutdown_function(
				function () use ( $ip, $start ) {
					if ( ! empty( $GLOBALS['tf_waf_blocked'] ) ) {
						return;
					}
					tf_waf_log(
						'traffic.log',
						array(
							't'      => time(),
							'ip'     => $ip,
							'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET',
							'uri'    => substr( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/', 0, 300 ),
							'status' => (int) http_response_code(),
							'ua'     => substr( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '', 0, 200 ),
							'user'   => isset( $GLOBALS['tf_waf_user'] ) ? (string) $GLOBALS['tf_waf_user'] : '',
							'ms'     => (int) round( ( microtime( true ) - $start ) * 1000 ),
						)
					);
				}
			);
		}

		if ( ! empty( $cfg['allow_ips'] ) && tf_waf_ip_in( $ip, $cfg['allow_ips'] ) ) {
			return;
		}
		$server_ip = isset( $_SERVER['SERVER_ADDR'] ) ? (string) $_SERVER['SERVER_ADDR'] : '';
		if ( $ip === $server_ip || '127.0.0.1' === $ip || '::1' === $ip ) {
			return; // The site calling itself (cron, preload).
		}
		$learning = isset( $cfg['mode'] ) && 'learning' === $cfg['mode'];

		if ( ! empty( $cfg['block_ips'] ) && tf_waf_ip_in( $ip, $cfg['block_ips'] ) ) {
			tf_waf_block( 'blocked IP', array( 'rule' => 'ip-blocklist', 'title' => 'Blocked IP address', 'sev' => 'info' ) );
		}
		$temp = tf_waf_blocks();
		if ( isset( $temp[ $ip ] ) && (int) $temp[ $ip ]['until'] > time() ) {
			tf_waf_block( 'temporarily blocked', array( 'rule' => 'temp-block', 'title' => 'Temporarily blocked: ' . (string) ( $temp[ $ip ]['reason'] ?? '' ), 'sev' => 'info' ) );
		}
		if ( ! empty( $cfg['countries'] ) ) {
			$h  = isset( $cfg['country_header'] ) ? (string) $cfg['country_header'] : 'HTTP_CF_IPCOUNTRY';
			$cc = isset( $_SERVER[ $h ] ) ? strtoupper( substr( (string) $_SERVER[ $h ], 0, 2 ) ) : '';
			if ( '' !== $cc && in_array( $cc, (array) $cfg['countries'], true ) ) {
				tf_waf_block( 'country', array( 'rule' => 'country', 'title' => 'Blocked country ' . $cc, 'sev' => 'info' ) );
			}
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		if ( ! empty( $cfg['block_agents'] ) ) {
			foreach ( (array) $cfg['block_agents'] as $a ) {
				if ( '' !== trim( (string) $a ) && false !== stripos( $ua, trim( (string) $a ) ) ) {
					tf_waf_block( 'user agent', array( 'rule' => 'agent', 'title' => 'Blocked user agent', 'sev' => 'info' ) );
				}
			}
		}

		$creds = tf_waf_has_credentials();
		if ( ! empty( $cfg['rate'] ) && ! $creds ) {
			$n = tf_waf_count( $ip, 'req' );
			if ( $n > (int) $cfg['rate'] ) {
				if ( ! $learning ) {
					tf_waf_temp_block( $ip, (int) ( $cfg['block_minutes'] ?? 30 ), 'too many requests' );
				}
				$row = array( 'rule' => 'rate-limit', 'title' => 'Too many requests (' . $n . '/min)', 'sev' => 'medium' );
				if ( $learning ) {
					tf_waf_log( 'blocked.log', array_merge( array( 't' => time(), 'ip' => $ip, 'uri' => substr( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), 0, 300 ), 'action' => 'logged' ), $row ) );
				} else {
					tf_waf_block( 'rate limit', $row );
				}
			}
		}

		$hit = tf_waf_inspect( $cfg );
		if ( ! $hit ) {
			return;
		}
		if ( $creds && ! in_array( $hit['group'], array( 'scanners' ), true ) ) {
			// Let WordPress decide once it knows who this is.
			$GLOBALS['tf_waf_deferred'] = $hit;
			return;
		}
		if ( $learning ) {
			tf_waf_log( 'blocked.log', array_merge( array( 't' => time(), 'ip' => $ip, 'method' => (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ), 'uri' => substr( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), 0, 300 ), 'ua' => substr( $ua, 0, 200 ), 'action' => 'logged' ), $hit ) );
			return;
		}
		// Repeat attackers get a temporary block.
		if ( in_array( $hit['sev'], array( 'high', 'critical' ), true ) && ! empty( $cfg['strikes'] ) ) {
			if ( tf_waf_count( $ip, 'strike' ) >= (int) $cfg['strikes'] ) {
				tf_waf_temp_block( $ip, (int) ( $cfg['block_minutes'] ?? 30 ), 'repeated attacks' );
			}
		}
		tf_waf_block( $hit['title'], $hit );
	}
}

if ( defined( 'TF_WAF_DIR' ) ) {
	tf_waf_run();
}
