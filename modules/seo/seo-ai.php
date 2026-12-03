<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/seo/class-tf-seo.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-analyzer.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-proposals.php';
require_once TF_DIR . 'includes/seo/class-tf-ai-client.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-audit.php';

/**
 * AI SEO Assistant.
 *
 * 1. Agent access: registers Terra Firma SEO abilities with the WordPress
 *    Abilities API (WP 6.9+). With the official MCP Adapter plugin, any MCP
 *    client (Claude, ChatGPT, Cursor…) can read SEO data and propose changes.
 *    Proposals wait in an approval queue under Terra Firma → SEO → Approvals.
 * 2. Built-in buttons: "Suggest title & description" and "AI review" in the
 *    editor, using your own Anthropic, OpenAI or OpenAI-compatible key.
 */
class TF_Mod_SEO_AI extends TF_Module {

	public $id       = 'seo_ai';
	public $category = 'seo';

	const NS = 'terra-firma';

	public function title() {
		return __( 'AI SEO Assistant', 'terra-firma' );
	}

	public function description() {
		return __( 'Connect your AI agent (Claude, ChatGPT, Cursor and other MCP apps) to audit pages and propose SEO fixes you approve with one click — plus “Suggest with AI” buttons in the editor using your own API key. Needs the SEO module.', 'terra-firma' );
	}

	public static function ready() {
		if ( ! TF_Settings::is_enabled( 'seo_ai' ) ) {
			return false;
		}
		return TF_AI_Client::configured();
	}

	public function fields() {
		return array(
			array(
				'key'         => 'agent_access',
				'type'        => 'checkbox',
				'label'       => __( 'Let AI agents connect through MCP (WordPress Abilities API)', 'terra-firma' ),
				'default'     => true,
			),
			array(
				'key'         => 'approval',
				'type'        => 'select',
				'label'       => __( 'When an agent proposes a change', 'terra-firma' ),
				'options'     => array(
					'always'    => __( 'Always wait for my approval', 'terra-firma' ),
					'auto_meta' => __( 'Apply titles, descriptions and keywords right away; queue everything else', 'terra-firma' ),
				),
				'default'     => 'always',
				'description' => __( 'Approved changes can be reverted from the Approvals list either way.', 'terra-firma' ),
			),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		if ( ! TF_Settings::is_enabled( 'seo_core' ) ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Turn on the SEO module too — the assistant works with its fields.', 'terra-firma' ) . '</p>';
		}
		if ( ! TF_AI_Client::configured() ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'The “Suggest with AI” buttons need a key in the AI Connection module. Agents connecting through MCP don’t.', 'terra-firma' ) . '</p>';
		}
		echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-seo&view=agents' ) ) . '">' . esc_html__( 'How to connect your agent', 'terra-firma' ) . '</a> <a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-seo&view=approvals' ) ) . '">' . esc_html__( 'Approvals', 'terra-firma' ) . '</a></p>';
	}

	public function init() {
		add_action( 'wp_ajax_tf_seo_ai', array( $this, 'ajax' ) );
		if ( $this->get( 'agent_access', true ) && function_exists( 'wp_register_ability' ) ) {
			add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Built-in AI buttons                                                 */
	/* ------------------------------------------------------------------ */

	public function ajax() {
		check_ajax_referer( 'tf_seo_ai', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( ! current_user_can( 'edit_posts' ) || ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		// Simple per-user rate limit: 40 requests an hour.
		$rl  = 'tf_ai_rl_' . get_current_user_id();
		$hit = (int) get_transient( $rl );
		if ( $hit >= 40 ) {
			wp_send_json_error( array( 'message' => __( 'AI request limit reached for this hour.', 'terra-firma' ) ), 429 );
		}
		set_transient( $rl, $hit + 1, HOUR_IN_SECONDS );

		$task    = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : 'suggest';
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$kw      = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		$stitle  = isset( $_POST['seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_title'] ) ) : '';
		$sdesc   = isset( $_POST['seo_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seo_description'] ) ) : '';
		$text    = mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $content ) ) ) ), 0, 6000 );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		if ( 'review' === $task ) {
			$analysis = TF_SEO_Analyzer::analyze(
				array(
					'title'       => '' !== $stitle ? $stitle : $title,
					'description' => $sdesc,
					'keyword'     => $kw,
					'content'     => $content,
					'site_host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				)
			);
			$failing = array();
			foreach ( $analysis['checks'] as $c ) {
				if ( 'pass' !== $c['status'] ) {
					$failing[] = '- ' . $c['message'];
				}
			}
			$system = 'You are a senior SEO editor. Give specific, practical advice a site owner can act on in minutes. Write in the same language as the page. Reply with JSON only.';
			$prompt = "Site: {$site}\nPage title: {$title}\nFocus keyword: {$kw}\nSEO title: {$stitle}\nMeta description: {$sdesc}\nAutomated checks that need work:\n" . implode( "\n", $failing ) . "\n\nPage text:\n{$text}\n\nReturn {\"points\": [\"...\"]} with 3 to 6 short, concrete improvements in priority order. Quote the exact sentence or heading to change when it helps. No generic advice.";
		} else {
			$system = 'You are an expert SEO copywriter. Write titles and meta descriptions that are accurate to the page, compelling to click, and free of clickbait. Write in the same language as the page. Reply with JSON only.';
			$prompt = "Site: {$site}\nPage title: {$title}\nCurrent focus keyword: " . ( $kw ? $kw : '(none — suggest one)' ) . "\n\nPage text:\n{$text}\n\nReturn {\"options\": [{\"title\": \"...\", \"description\": \"...\", \"focus_keyword\": \"...\"}]} with exactly 3 options. Rules: title 45–60 characters with the focus keyword near the start and no site name; description 130–155 characters that includes the keyword naturally and ends with a reason to click; focus_keyword is the 2–4 word phrase this page can realistically rank for.";
		}

		$reply = TF_AI_Client::complete( $system, $prompt );
		if ( is_wp_error( $reply ) ) {
			wp_send_json_error( array( 'message' => $reply->get_error_message() ), 502 );
		}
		$data = TF_AI_Client::json( $reply );
		if ( ! $data ) {
			wp_send_json_error( array( 'message' => __( 'The AI reply could not be read. Try again.', 'terra-firma' ) ), 502 );
		}
		if ( 'review' === $task ) {
			$points = array_slice( array_map( 'sanitize_text_field', (array) ( $data['points'] ?? array() ) ), 0, 8 );
			wp_send_json_success( array( 'points' => $points ) );
		}
		$options = array();
		foreach ( array_slice( (array) ( $data['options'] ?? array() ), 0, 3 ) as $o ) {
			$options[] = array(
				'title'         => sanitize_text_field( $o['title'] ?? '' ),
				'description'   => sanitize_text_field( $o['description'] ?? '' ),
				'focus_keyword' => sanitize_text_field( $o['focus_keyword'] ?? '' ),
			);
		}
		wp_send_json_success( array( 'options' => $options ) );
	}

	/* ------------------------------------------------------------------ */
	/* Abilities (MCP)                                                     */
	/* ------------------------------------------------------------------ */

	public function register_category() {
		wp_register_ability_category(
			'terra-firma-seo',
			array(
				'label'       => __( 'Terra Firma SEO', 'terra-firma' ),
				'description' => __( 'Read SEO data and propose SEO changes that a site admin approves.', 'terra-firma' ),
			)
		);
	}

	private function meta( $readonly ) {
		return array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => false,
				'idempotent'  => $readonly,
			),
		);
	}

	public static function can_read() {
		return current_user_can( 'edit_posts' );
	}

	private static function field_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'title'          => array( 'type' => 'string', 'description' => 'SEO title (about 50–60 characters). May use %sitename% and %sep%.' ),
				'description'    => array( 'type' => 'string', 'description' => 'Meta description, 120–158 characters.' ),
				'focus_keyword'  => array( 'type' => 'string', 'description' => 'Main phrase the page should rank for.' ),
				'canonical'      => array( 'type' => 'string', 'description' => 'Absolute canonical URL, only if the content lives elsewhere.' ),
				'noindex'        => array( 'type' => 'boolean' ),
				'nofollow'       => array( 'type' => 'boolean' ),
				'og_title'       => array( 'type' => 'string' ),
				'og_description' => array( 'type' => 'string' ),
				'og_image'       => array( 'type' => 'string', 'description' => 'Absolute image URL.' ),
				'schema_type'    => array( 'type' => 'string', 'enum' => array_keys( TF_SEO::schema_types() ) ),
			),
		);
	}

	public function register_abilities() {
		$ns = self::NS;

		wp_register_ability(
			"$ns/seo-site-overview",
			array(
				'label'               => __( 'SEO site overview', 'terra-firma' ),
				'description'         => __( 'Summary of the site’s SEO setup: title templates, indexing rules, the latest audit totals, and how many proposals are waiting for approval. Call this first.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_overview' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			"$ns/seo-list-pages",
			array(
				'label'               => __( 'List pages with SEO data', 'terra-firma' ),
				'description'         => __( 'Lists published posts and pages with their SEO title, meta description, focus keyword, content score and indexing status. Filter by post type, an issue, or a search term.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'post_type' => array( 'type' => 'string', 'description' => 'e.g. post or page. Omit for all.' ),
						'issue'     => array( 'type' => 'string', 'enum' => array( 'missing_description', 'missing_keyword', 'title_length', 'desc_length', 'low_score', 'thin_content', 'missing_alt', 'duplicate_title', 'duplicate_description', 'noindex' ) ),
						'search'    => array( 'type' => 'string' ),
						'page'      => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_list_pages' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			"$ns/seo-get-page",
			array(
				'label'               => __( 'Get one page’s SEO details', 'terra-firma' ),
				'description'         => __( 'Returns a page’s SEO fields, what search engines will see, its headings, links, text (first 8,000 characters) and every content-score check with pass/warn/fail.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_get_page' ),
				'permission_callback' => function ( $input = null ) {
					$id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;
					return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
				},
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			"$ns/seo-run-audit",
			array(
				'label'               => __( 'Run SEO audit', 'terra-firma' ),
				'description'         => __( 'Scans every published page and returns sitewide problems plus counts and example pages for each SEO issue. Results are also shown on the SEO dashboard.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_audit' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => array_merge( $this->meta( true ), array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ) ),
			)
		);

		wp_register_ability(
			"$ns/seo-propose-changes",
			array(
				'label'               => __( 'Propose SEO changes for a page', 'terra-firma' ),
				'description'         => __( 'Suggests new SEO fields for one page. Changes go into an approval queue; a site admin reviews the before/after and approves or rejects. Always include a short reason. Only send fields you want to change.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id', 'changes', 'reason' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
						'changes' => self::field_schema(),
						'reason'  => array( 'type' => 'string', 'description' => 'One or two sentences the reviewer will read.' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_propose' ),
				'permission_callback' => function ( $input = null ) {
					$id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;
					return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
				},
				'meta'                => $this->meta( false ),
			)
		);

		wp_register_ability(
			"$ns/seo-propose-redirect",
			array(
				'label'               => __( 'Propose a redirect', 'terra-firma' ),
				'description'         => __( 'Suggests a 301/302/307/410 redirect rule (for example for a broken or renamed URL). It waits for admin approval, then goes into Redirect Manager.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'from', 'to', 'reason' ),
					'additionalProperties' => false,
					'properties'           => array(
						'from'   => array( 'type' => 'string', 'description' => 'Path on this site, e.g. /old-page' ),
						'to'     => array( 'type' => 'string', 'description' => 'Path or absolute URL. Empty for 410.' ),
						'code'   => array( 'type' => 'string', 'enum' => array( '301', '302', '307', '410' ), 'default' => '301' ),
						'reason' => array( 'type' => 'string' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_propose_redirect' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_others_posts' );
				},
				'meta'                => $this->meta( false ),
			)
		);

		wp_register_ability(
			"$ns/seo-list-proposals",
			array(
				'label'               => __( 'List SEO proposals', 'terra-firma' ),
				'description'         => __( 'Shows proposed changes and whether each is pending, approved, rejected or reverted — useful to avoid proposing the same thing twice.', 'terra-firma' ),
				'category'            => 'terra-firma-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'status' => array( 'type' => 'string', 'enum' => array( 'pending', 'approved', 'rejected', 'reverted' ) ),
						'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25 ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_list_proposals' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => $this->meta( true ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Ability callbacks                                                   */
	/* ------------------------------------------------------------------ */

	public function ab_overview( $input = array() ) {
		$audit = get_option( 'tf_seo_audit', array() );
		$types = array();
		foreach ( TF_SEO::post_types() as $slug => $obj ) {
			$types[ $slug ] = array(
				'label'          => $obj->labels->name,
				'published'      => (int) ( wp_count_posts( $slug )->publish ?? 0 ),
				'title_template' => TF_SEO::title_template_for( $slug ),
				'noindex'        => in_array( $slug, (array) TF_SEO::setting( 'noindex_types', array() ), true ),
			);
		}
		return array(
			'site'               => array( 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ), 'tagline' => get_bloginfo( 'description' ), 'language' => get_bloginfo( 'language' ) ),
			'search_engines_allowed' => '1' === (string) get_option( 'blog_public' ),
			'seo_module_active'  => TF_Settings::is_enabled( 'seo_core' ),
			'other_seo_plugin'   => TF_SEO::other_seo_plugin(),
			'separator'          => (string) TF_SEO::setting( 'separator', '-' ),
			'home_title'         => TF_SEO::render( (string) TF_SEO::setting( 'home_title', '%sitename% %sep% %tagline%' ) ),
			'post_types'         => $types,
			'noindex_archives'   => (array) TF_SEO::setting( 'noindex_archives', array() ),
			'latest_audit'       => $audit ? array( 'ran_at' => gmdate( 'c', (int) $audit['time'] ), 'pages' => $audit['pages'], 'issue_counts' => array_map( 'count', $audit['issues'] ), 'site_checks' => $audit['site'] ) : null,
			'pending_proposals'  => TF_SEO_Proposals::count_pending(),
			'approval_mode'      => (string) $this->get( 'approval', 'always' ),
			'tips'               => 'Use seo-list-pages with an issue filter to find work, seo-get-page to read a page, then seo-propose-changes with a reason. Do not re-propose items listed as pending in seo-list-proposals.',
		);
	}

	private function page_row( $p ) {
		$score = get_post_meta( $p->ID, '_tf_seo_score', true );
		$score = '' === $score ? TF_SEO_Analyzer::for_post( $p )['score'] : (int) $score;
		return array(
			'post_id'        => $p->ID,
			'post_type'      => $p->post_type,
			'status'         => $p->post_status,
			'title'          => wp_specialchars_decode( get_the_title( $p ), ENT_QUOTES ),
			'url'            => get_permalink( $p ),
			'seo_title'      => TF_SEO::title_for_post( $p ),
			'seo_title_is_custom' => '' !== TF_SEO::get( $p->ID, 'title' ),
			'description'    => TF_SEO::get( $p->ID, 'description' ),
			'focus_keyword'  => TF_SEO::get( $p->ID, 'focus_keyword' ),
			'score'          => $score,
			'noindex'        => TF_SEO::is_noindex( $p ),
			'modified'       => get_post_modified_time( 'c', true, $p ),
		);
	}

	public function ab_list_pages( $input = array() ) {
		$input    = (array) $input;
		$types    = array_keys( TF_SEO::post_types() );
		$type     = isset( $input['post_type'] ) && in_array( $input['post_type'], $types, true ) ? $input['post_type'] : $types;
		$per      = max( 1, min( 50, (int) ( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$args     = array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => $per,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		if ( ! empty( $input['issue'] ) ) {
			$audit = get_option( 'tf_seo_audit', array() );
			if ( ! $audit ) {
				$audit = TF_SEO_Audit::run();
			}
			$ids              = $audit['issues'][ $input['issue'] ] ?? array();
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		$q     = new WP_Query( $args );
		$items = array();
		foreach ( $q->posts as $p ) {
			$items[] = $this->page_row( $p );
		}
		return array( 'page' => $page, 'per_page' => $per, 'total' => (int) $q->found_posts, 'total_pages' => (int) $q->max_num_pages, 'items' => $items );
	}

	public function ab_get_page( $input = array() ) {
		$id = (int) ( ( (array) $input )['post_id'] ?? 0 );
		$p  = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array_keys( TF_SEO::post_types() ), true ) ) {
			return new WP_Error( 'tf_seo_no_post', __( 'No SEO-enabled post with that ID.', 'terra-firma' ) );
		}
		$analysis = TF_SEO_Analyzer::for_post( $p );
		preg_match_all( '#<(h[1-6])[^>]*>(.*?)</\1>#is', $p->post_content, $hm, PREG_SET_ORDER );
		$headings = array();
		foreach ( $hm as $h ) {
			$headings[] = strtoupper( $h[1] ) . ': ' . trim( wp_strip_all_tags( $h[2] ) );
		}
		return array_merge(
			$this->page_row( $p ),
			array(
				'fields'            => TF_SEO::get_all( $p->ID ),
				'effective'         => array(
					'title'       => TF_SEO::title_for_post( $p ),
					'description' => TF_SEO::description_for_post( $p ),
					'image'       => TF_SEO::image_for_post( $p ),
				),
				'title_template'    => TF_SEO::title_template_for( $p->post_type ),
				'slug'              => $p->post_name,
				'excerpt'           => $p->post_excerpt,
				'headings'          => $headings,
				'stats'             => $analysis['stats'],
				'checks'            => $analysis['checks'],
				'text'              => mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) ) ) ), 0, 8000 ),
				'pending_proposals' => array_values(
					array_map(
						array( 'TF_SEO_Proposals', 'export' ),
						array_filter( TF_SEO_Proposals::list_by_status( 'pending' ), function ( $x ) use ( $id ) { return (int) $x['post_id'] === $id; } )
					)
				),
			)
		);
	}

	public function ab_audit( $input = array() ) {
		$a = TF_SEO_Audit::run();
		$examples = array();
		foreach ( $a['issues'] as $key => $ids ) {
			$examples[ $key ] = array(
				'count'    => count( $ids ),
				'examples' => array_map(
					function ( $id ) {
						return array( 'post_id' => $id, 'title' => wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ) );
					},
					array_slice( $ids, 0, 5 )
				),
			);
		}
		return array( 'ran_at' => gmdate( 'c', $a['time'] ), 'pages_scanned' => $a['pages'], 'average_score' => $a['average'], 'site_checks' => $a['site'], 'issues' => $examples );
	}

	public function ab_propose( $input = array() ) {
		$input = (array) $input;
		$res   = TF_SEO_Proposals::propose_post( (int) ( $input['post_id'] ?? 0 ), (array) ( $input['changes'] ?? array() ), (string) ( $input['reason'] ?? '' ), 'agent' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$out            = TF_SEO_Proposals::export( $res );
		$out['message'] = 'approved' === $res['status']
			? __( 'Applied automatically (low-risk fields). An admin can revert it.', 'terra-firma' )
			: __( 'Queued for admin approval.', 'terra-firma' );
		return $out;
	}

	public function ab_propose_redirect( $input = array() ) {
		$input = (array) $input;
		$res   = TF_SEO_Proposals::propose_redirect( $input['from'] ?? '', $input['to'] ?? '', $input['code'] ?? '301', $input['reason'] ?? '' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$out            = TF_SEO_Proposals::export( $res );
		$out['message'] = __( 'Queued for admin approval.', 'terra-firma' );
		return $out;
	}

	public function ab_list_proposals( $input = array() ) {
		$input = (array) $input;
		$list  = TF_SEO_Proposals::list_by_status( (string) ( $input['status'] ?? '' ) );
		$limit = max( 1, min( 100, (int) ( $input['limit'] ?? 25 ) ) );
		return array( 'items' => array_map( array( 'TF_SEO_Proposals', 'export' ), array_slice( $list, 0, $limit ) ), 'pending_total' => TF_SEO_Proposals::count_pending() );
	}
}

return new TF_Mod_SEO_AI();
