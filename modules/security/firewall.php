<?php
defined( 'ABSPATH' ) || exit;

/**
 * Web application firewall. The engine is includes/security/waf.php; this
 * module holds its settings. TF_Firewall keeps the files on disk in step.
 */
class TF_Mod_Firewall extends TF_Module {

	public $id       = 'firewall';
	public $category = 'security';

	public function title() {
		return __( 'Firewall', 'terra-firma' );
	}

	public function description() {
		return __( 'Blocks SQL injection, cross-site scripting, file inclusion, code injection, malicious uploads, hacking tools and vulnerability scanners before they reach your site, with rate limiting and IP/country blocking. Signed-in authors are never blocked. Emergency off: <code>define( \'TF_DISABLE_FIREWALL\', true );</code>', 'terra-firma' );
	}

	public function fields() {
		$ips = TF_Firewall::ip_candidates();
		$opt = array( 'REMOTE_ADDR' => __( 'Direct connection (REMOTE_ADDR)', 'terra-firma' ) );
		foreach ( array( 'HTTP_CF_CONNECTING_IP' => 'Cloudflare (CF-Connecting-IP)', 'HTTP_X_FORWARDED_FOR' => __( 'Proxy / load balancer (X-Forwarded-For)', 'terra-firma' ), 'HTTP_X_REAL_IP' => 'Nginx proxy (X-Real-IP)', 'HTTP_TRUE_CLIENT_IP' => 'Akamai / Cloudflare Enterprise (True-Client-IP)' ) as $k => $l ) {
			$opt[ $k ] = $l . ( isset( $ips[ $k ] ) ? ' — ' . $ips[ $k ] : '' );
		}
		if ( isset( $ips['REMOTE_ADDR'] ) ) {
			$opt['REMOTE_ADDR'] .= ' — ' . $ips['REMOTE_ADDR'];
		}
		return array(
			array(
				'key'         => 'mode',
				'type'        => 'select',
				'label'       => __( 'Mode', 'terra-firma' ),
				'options'     => array( 'protect' => __( 'Protect — block attacks', 'terra-firma' ), 'learning' => __( 'Learning — only log what would be blocked', 'terra-firma' ) ),
				'default'     => 'protect',
				'description' => __( 'Use Learning for a few days on complex sites, check the log for false alarms, then switch to Protect.', 'terra-firma' ),
			),
			array(
				'key'     => 'groups',
				'type'    => 'multicheck',
				'label'   => __( 'Protect against', 'terra-firma' ),
				'options' => array(
					'sqli'      => __( 'SQL injection', 'terra-firma' ),
					'xss'       => __( 'Cross-site scripting', 'terra-firma' ),
					'traversal' => __( 'Directory traversal & file inclusion', 'terra-firma' ),
					'rce'       => __( 'Code & command injection', 'terra-firma' ),
					'upload'    => __( 'Malicious file uploads', 'terra-firma' ),
					'scanners'  => __( 'Hacking tools & scanners', 'terra-firma' ),
					'probes'    => __( 'Probes for backups, .env, .git and web shells', 'terra-firma' ),
				),
				'default' => array( 'sqli', 'xss', 'traversal', 'rce', 'upload', 'scanners', 'probes' ),
			),
			array( 'key' => 'rate', 'type' => 'number', 'label' => __( 'Block visitors making more than this many page requests a minute (0 = off)', 'terra-firma' ), 'default' => 240, 'min' => 0, 'max' => 10000 ),
			array( 'key' => 'max_404', 'type' => 'number', 'label' => __( 'Block visitors who hit this many missing pages a minute (0 = off)', 'terra-firma' ), 'default' => 40, 'min' => 0, 'max' => 1000 ),
			array( 'key' => 'strikes', 'type' => 'number', 'label' => __( 'Block an IP after this many attacks in a minute (0 = off)', 'terra-firma' ), 'default' => 5, 'min' => 0, 'max' => 100 ),
			array( 'key' => 'block_minutes', 'type' => 'number', 'label' => __( 'Automatic blocks last (minutes)', 'terra-firma' ), 'default' => 60, 'min' => 1, 'max' => 43200 ),
			array( 'key' => 'ip_header', 'type' => 'select', 'label' => __( 'Visitor IP comes from', 'terra-firma' ), 'options' => $opt, 'default' => 'REMOTE_ADDR', 'description' => __( 'Pick the option showing your own IP. Behind Cloudflare choose CF-Connecting-IP. Choosing a header your server doesn’t set lets attackers fake their IP.', 'terra-firma' ) ),
			array( 'key' => 'allow_ips', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Never block these IPs (one per line, CIDR allowed)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'block_ips', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Always block these IPs (one per line, CIDR allowed)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'countries', 'type' => 'text', 'label' => __( 'Block countries (2-letter codes, comma separated)', 'terra-firma' ), 'default' => '', 'placeholder' => 'KP, IR', 'description' => __( 'Needs a country header from your CDN or server: Cloudflare sends one automatically.', 'terra-firma' ) ),
			array( 'key' => 'country_header', 'type' => 'select', 'label' => __( 'Country header', 'terra-firma' ), 'options' => array( 'HTTP_CF_IPCOUNTRY' => 'Cloudflare (CF-IPCountry)', 'HTTP_X_COUNTRY_CODE' => 'X-Country-Code (Nginx GeoIP)', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY' => 'CloudFront-Viewer-Country', 'GEOIP_COUNTRY_CODE' => 'GEOIP_COUNTRY_CODE (Apache mod_geoip)' ), 'default' => 'HTTP_CF_IPCOUNTRY' ),
			array( 'key' => 'block_agents', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Block user agents containing (one per line)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'traffic', 'type' => 'checkbox', 'label' => __( 'Record live traffic (every request, kept to about 2 MB)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'extended', 'type' => 'checkbox', 'label' => __( 'Extended protection: run the firewall before WordPress and every plugin loads', 'terra-firma' ), 'default' => false, 'description' => __( 'Adds auto_prepend_file to .user.ini (Nginx/PHP-FPM) or .htaccess (Apache/LiteSpeed). Takes up to 5 minutes to start on PHP-FPM.', 'terra-firma' ) ),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		$labels = array(
			'extended' => __( 'Extended protection — runs before WordPress.', 'terra-firma' ),
			'early'    => __( 'Running early (before regular plugins).', 'terra-firma' ),
			'starting' => __( 'Starting — reload any page.', 'terra-firma' ),
		);
		echo '<p class="tf-status">' . esc_html( $labels[ TF_Firewall::status() ] ?? '' ) . '</p><p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-security&tab=firewall' ) ) . '">' . esc_html__( 'Open firewall', 'terra-firma' ) . '</a></p>';
	}

	public function init() {
		// TF_Firewall is always loaded; nothing extra needed here.
	}
}

return new TF_Mod_Firewall();
