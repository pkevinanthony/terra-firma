<?php
/**
 * Terra Firma → SEO: site audit, bulk editor, AI approvals and the agent
 * connection guide.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Admin {

	const PAGE = 'terra-firma-seo';

	private $hook = '';

	/** @var TF_SEO_Admin|null */
	public static $instance = null;

	/**
	 * @param bool $full False builds a helper that only renders approvals and
	 *                   handles decisions (used by the Performance page when
	 *                   the SEO module is off).
	 */
	public function __construct( $full = true ) {
		self::$instance = $this;
		add_action( 'admin_post_tf_seo_decide', array( $this, 'decide' ) );
		if ( ! $full ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_tf_seo_audit', array( $this, 'ajax_audit' ) );
		add_action( 'wp_ajax_tf_seo_bulk_save', array( $this, 'ajax_bulk_save' ) );
		add_action( 'wp_ajax_tf_seo_import', array( $this, 'ajax_import' ) );
		add_action( 'admin_post_tf_404_action', array( $this, 'action_404' ) );
		add_action( 'admin_post_tf_indexnow_submit', array( $this, 'action_indexnow' ) );
		add_action( 'admin_post_tf_gsc_refresh', array( $this, 'action_gsc_refresh' ) );
	}

	public function menu() {
		$count = class_exists( 'TF_SEO_Proposals' ) && TF_Settings::is_enabled( 'seo_ai' ) ? TF_SEO_Proposals::count_pending_types( array( 'post', 'redirect' ) ) : 0;
		$label = __( 'SEO', 'terra-firma' ) . ( $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '' );
		$this->hook = add_submenu_page( 'terra-firma', __( 'SEO ‹ Terra Firma', 'terra-firma' ), $label, 'edit_others_posts', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		TF_Admin::enqueue_shell();
		wp_enqueue_style( 'tf-seo', TF_URL . 'assets/seo.css', array( 'tf-admin' ), TF_VERSION );
		wp_enqueue_script( 'jquery' );
	}

	private function view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$v     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'audit';
		$views = $this->views();
		return isset( $views[ $v ] ) ? $v : 'audit';
	}

	private function views() {
		$v = array(
			'audit'  => __( 'Site audit', 'terra-firma' ),
			'bulk'   => __( 'Bulk editor', 'terra-firma' ),
			'search' => __( 'Search performance', 'terra-firma' ),
		);
		if ( TF_Settings::is_enabled( 'seo_404_monitor' ) && class_exists( 'TF_SEO_404' ) ) {
			$v['404'] = __( '404 log', 'terra-firma' );
		}
		if ( current_user_can( 'manage_options' ) ) {
			$v['import'] = __( 'Import', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'seo_ai' ) ) {
			$n               = TF_SEO_Proposals::count_pending_types( array( 'post', 'redirect' ) );
			$v['approvals']  = __( 'AI approvals', 'terra-firma' ) . ( $n ? ' (' . $n . ')' : '' );
			$v['agents']     = __( 'Connect an AI agent', 'terra-firma' );
		}
		return $v;
	}

	private function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public function render() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$view  = $this->view();
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		} else {
			echo '<div class="wrap tf-app"><h1 class="tf-h1">' . esc_html__( 'SEO', 'terra-firma' ) . '</h1>';
		}
		echo '<nav class="tf-seo-subnav" aria-label="' . esc_attr__( 'SEO sections', 'terra-firma' ) . '">';
		foreach ( $this->views() as $k => $label ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none"%3$s>%4$s</a>', $k === $view ? ' is-active' : '', esc_url( $this->url( array( 'view' => $k ) ) ), $k === $view ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_seo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_seo_msg'] ) ) : '';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}

		switch ( $view ) {
			case 'bulk':
				$this->view_bulk();
				break;
			case 'approvals':
				$this->view_approvals();
				break;
			case 'agents':
				$this->view_agents();
				break;
			case 'search':
				$this->view_search();
				break;
			case '404':
				$this->view_404();
				break;
			case 'import':
				$this->view_import();
				break;
			default:
				$this->view_audit();
		}
		if ( $admin ) {
			$admin->shell_end();
		} else {
			echo '</div>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Audit                                                               */
	/* ------------------------------------------------------------------ */

	private function view_audit() {
		$audit  = get_option( TF_SEO_Audit::OPTION, array() );
		$labels = TF_SEO_Audit::labels();
		?>
		<div class="tf-head-row">
			<p class="tf-muted">
				<?php
				if ( $audit ) {
					/* translators: 1: pages 2: time ago */
					echo esc_html( sprintf( __( 'Last audit scanned %1$d published pages %2$s ago.', 'terra-firma' ), (int) $audit['pages'], human_time_diff( (int) $audit['time'] ) ) );
				} else {
					esc_html_e( 'Scan every published page for missing descriptions, duplicate titles, thin content and more.', 'terra-firma' );
				}
				?>
			</p>
			<button type="button" class="tf-btn tf-btn-primary" id="tf-run-audit"><?php echo $audit ? esc_html__( 'Run audit again', 'terra-firma' ) : esc_html__( 'Run SEO audit', 'terra-firma' ); ?></button>
		</div>
		<?php if ( ! $audit ) : ?>
			<?php $this->audit_script(); ?>
			<?php return; ?>
		<?php endif; ?>

		<div class="tf-grid-4">
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Average content score', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo (int) $audit['average']; ?><span class="tf-muted" style="font-size:16px"> / 100</span></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Pages scanned', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo (int) $audit['pages']; ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Pages with issues', 'terra-firma' ); ?></div>
				<div class="tf-big">
					<?php
					$with = array();
					foreach ( $audit['issues'] as $k => $ids ) {
						if ( 'noindex' !== $k ) {
							$with = array_merge( $with, $ids );
						}
					}
					echo (int) count( array_unique( $with ) );
					?>
				</div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Sitewide checks passing', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo (int) count( array_filter( wp_list_pluck( $audit['site'], 'ok' ) ) ) . ' / ' . (int) count( $audit['site'] ); ?></div>
			</section>
		</div>

		<h2 class="tf-h3"><?php esc_html_e( 'Page issues', 'terra-firma' ); ?></h2>
		<div class="tf-seo-cards">
			<?php foreach ( $labels as $k => $l ) : ?>
				<?php
				$n     = count( $audit['issues'][ $k ] ?? array() );
				$state = 0 === $n ? 'good' : $l[1];
				?>
				<a class="tf-seo-card is-<?php echo esc_attr( $state ); ?>" href="<?php echo esc_url( $this->url( array( 'view' => 'bulk', 'issue' => $k ) ) ); ?>">
					<span class="n"><?php echo (int) $n; ?></span>
					<span class="tf-strong"><?php echo esc_html( $l[0] ); ?></span>
					<span class="tf-muted tf-small"><?php echo esc_html( $l[2] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>

		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Sitewide checks', 'terra-firma' ); ?></h2>
			<?php foreach ( $audit['site'] as $c ) : ?>
				<div class="tf-check">
					<span class="tf-dot <?php echo $c['ok'] ? 'is-ok' : 'is-todo'; ?>" aria-hidden="true"><?php echo $c['ok'] ? '✓' : '!'; ?></span>
					<div class="tf-grow">
						<div class="tf-strong"><?php echo esc_html( $c['check'] ); ?></div>
						<?php if ( ! $c['ok'] && $c['fix'] ) : ?>
							<div class="tf-muted tf-small"><?php echo esc_html( $c['fix'] ); ?></div>
						<?php endif; ?>
					</div>
					<span class="<?php echo $c['ok'] ? 'tf-done' : 'tf-muted tf-small'; ?>"><?php echo $c['ok'] ? esc_html__( 'OK', 'terra-firma' ) : esc_html__( 'Fix', 'terra-firma' ); ?></span>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
		$this->audit_script();
	}

	private function audit_script() {
		?>
		<script>
		jQuery( function ( $ ) {
			$( '#tf-run-audit' ).on( 'click', function () {
				var $b = $( this ).prop( 'disabled', true ).text( <?php echo wp_json_encode( __( 'Scanning…', 'terra-firma' ) ); ?> );
				$.post( ajaxurl, { action: 'tf_seo_audit', nonce: <?php echo wp_json_encode( wp_create_nonce( 'tf_seo_admin' ) ); ?> } )
					.done( function () { window.location.reload(); } )
					.fail( function () { $b.prop( 'disabled', false ).text( <?php echo wp_json_encode( __( 'Audit failed — try again', 'terra-firma' ) ); ?> ); } );
			} );
		} );
		</script>
		<?php
	}

	public function ajax_audit() {
		check_ajax_referer( 'tf_seo_admin', 'nonce' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$a = TF_SEO_Audit::run();
		wp_send_json_success( array( 'pages' => $a['pages'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Bulk editor                                                         */
	/* ------------------------------------------------------------------ */

	private function view_bulk() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$types  = TF_SEO::post_types();
		$type   = isset( $_GET['ptype'] ) ? sanitize_key( wp_unslash( $_GET['ptype'] ) ) : '';
		$type   = isset( $types[ $type ] ) ? $type : '';
		$issue  = isset( $_GET['issue'] ) ? sanitize_key( wp_unslash( $_GET['issue'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		// phpcs:enable
		$labels = TF_SEO_Audit::labels();
		$args   = array(
			'post_type'      => $type ? $type : array_keys( $types ),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 25,
			'paged'          => $paged,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( $search ) {
			$args['s'] = $search;
		}
		$audit = get_option( TF_SEO_Audit::OPTION, array() );
		if ( $issue && isset( $labels[ $issue ] ) ) {
			$ids              = $audit['issues'][ $issue ] ?? array();
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		$q = new WP_Query( $args );
		?>
		<form method="get" class="tf-row" style="margin-bottom:14px">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
			<input type="hidden" name="view" value="bulk" />
			<label class="screen-reader-text" for="tf-bulk-type"><?php esc_html_e( 'Post type', 'terra-firma' ); ?></label>
			<select id="tf-bulk-type" name="ptype" class="tf-input" style="min-width:160px">
				<option value=""><?php esc_html_e( 'All content types', 'terra-firma' ); ?></option>
				<?php foreach ( $types as $slug => $obj ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $type, $slug ); ?>><?php echo esc_html( $obj->labels->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="tf-bulk-issue"><?php esc_html_e( 'Issue', 'terra-firma' ); ?></label>
			<select id="tf-bulk-issue" name="issue" class="tf-input" style="min-width:220px">
				<option value=""><?php esc_html_e( 'Any issue or none', 'terra-firma' ); ?></option>
				<?php foreach ( $labels as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $issue, $k ); ?>><?php echo esc_html( $l[0] ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="tf-bulk-s"><?php esc_html_e( 'Search', 'terra-firma' ); ?></label>
			<input type="search" id="tf-bulk-s" name="s" value="<?php echo esc_attr( $search ); ?>" class="tf-input" placeholder="<?php esc_attr_e( 'Search titles…', 'terra-firma' ); ?>" />
			<button type="submit" class="tf-btn"><?php esc_html_e( 'Filter', 'terra-firma' ); ?></button>
			<?php if ( $issue && ! $audit ) : ?>
				<span class="tf-muted tf-small"><?php esc_html_e( 'Run the site audit first to filter by issue.', 'terra-firma' ); ?></span>
			<?php endif; ?>
		</form>

		<section class="tf-panel tf-flush">
			<div class="tf-scroll">
				<table class="tf-table tf-bulk" style="min-width:980px">
					<thead><tr>
						<th style="width:22%"><?php esc_html_e( 'Page', 'terra-firma' ); ?></th>
						<th style="width:26%"><?php esc_html_e( 'SEO title', 'terra-firma' ); ?></th>
						<th style="width:32%"><?php esc_html_e( 'Meta description', 'terra-firma' ); ?></th>
						<th style="width:12%"><?php esc_html_e( 'Focus keyword', 'terra-firma' ); ?></th>
						<th style="width:8%"><?php esc_html_e( 'Score', 'terra-firma' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $q->posts ) : ?>
						<tr><td colspan="5" class="tf-muted"><?php esc_html_e( 'Nothing matches these filters.', 'terra-firma' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $q->posts as $p ) : ?>
						<?php
						$v     = TF_SEO::get_all( $p->ID );
						$score = get_post_meta( $p->ID, '_tf_seo_score', true );
						$score = '' === $score ? TF_SEO_Analyzer::for_post( $p )['score'] : (int) $score;
						$tags  = array();
						foreach ( $labels as $k => $l ) {
							if ( in_array( $p->ID, $audit['issues'][ $k ] ?? array(), true ) ) {
								$tags[] = '<span class="tf-issue' . ( 'bad' === $l[1] ? '' : ' is-warn' ) . '">' . esc_html( $l[0] ) . '</span>';
							}
						}
						?>
						<tr data-id="<?php echo (int) $p->ID; ?>">
							<td>
								<a class="tf-strong" href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ? get_the_title( $p ) : __( '(no title)', 'terra-firma' ) ); ?></a>
								<div class="tf-muted tf-small"><?php echo esc_html( $types[ $p->post_type ]->labels->singular_name . ( 'publish' !== $p->post_status ? ' · ' . $p->post_status : '' ) ); ?></div>
								<div style="margin-top:4px"><?php echo implode( '', $tags ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></div>
							</td>
							<td>
								<label class="screen-reader-text" for="tf-t-<?php echo (int) $p->ID; ?>"><?php esc_html_e( 'SEO title', 'terra-firma' ); ?></label>
								<input type="text" id="tf-t-<?php echo (int) $p->ID; ?>" data-f="title" data-min="30" data-max="60" value="<?php echo esc_attr( $v['title'] ); ?>" placeholder="<?php echo esc_attr( TF_SEO::title_for_post( $p ) ); ?>" />
								<div class="tf-c"></div>
							</td>
							<td>
								<label class="screen-reader-text" for="tf-d-<?php echo (int) $p->ID; ?>"><?php esc_html_e( 'Meta description', 'terra-firma' ); ?></label>
								<textarea id="tf-d-<?php echo (int) $p->ID; ?>" data-f="description" data-min="120" data-max="158"><?php echo esc_textarea( $v['description'] ); ?></textarea>
								<div class="tf-c"></div>
							</td>
							<td>
								<label class="screen-reader-text" for="tf-k-<?php echo (int) $p->ID; ?>"><?php esc_html_e( 'Focus keyword', 'terra-firma' ); ?></label>
								<input type="text" id="tf-k-<?php echo (int) $p->ID; ?>" data-f="focus_keyword" value="<?php echo esc_attr( $v['focus_keyword'] ); ?>" />
							</td>
							<td><span class="tf-seo-pill is-<?php echo esc_attr( TF_SEO_Analyzer::grade( $score ) ); ?>" style="display:inline-block;min-width:30px;padding:2px 8px;border-radius:10px;font-weight:600;text-align:center"><?php echo (int) $score; ?></span></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>

		<div class="tf-savebar" style="position:sticky;bottom:0;background:rgba(240,240,241,.96);padding:12px 0;margin-top:12px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
			<button type="button" class="tf-btn tf-btn-primary" id="tf-bulk-save" disabled><?php esc_html_e( 'Save changes', 'terra-firma' ); ?></button>
			<span class="tf-muted tf-small" id="tf-bulk-status"><?php esc_html_e( 'Edit any field; changed rows are highlighted.', 'terra-firma' ); ?></span>
			<span class="tf-grow"></span>
			<?php
			$base = array( 'view' => 'bulk', 'ptype' => $type, 'issue' => $issue, 's' => $search );
			if ( $paged > 1 ) {
				echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( $this->url( array_merge( $base, array( 'paged' => $paged - 1 ) ) ) ) . '">← ' . esc_html__( 'Previous', 'terra-firma' ) . '</a>';
			}
			/* translators: 1: page 2: pages */
			echo '<span class="tf-muted tf-small">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'terra-firma' ), $paged, max( 1, (int) $q->max_num_pages ) ) ) . '</span>';
			if ( $paged < (int) $q->max_num_pages ) {
				echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( $this->url( array_merge( $base, array( 'paged' => $paged + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'terra-firma' ) . ' →</a>';
			}
			?>
		</div>

		<script>
		jQuery( function ( $ ) {
			var dirty = {};
			function count( $f ) {
				var n = $f.val().trim().length || ( $f.attr( 'placeholder' ) || '' ).length;
				var min = +$f.data( 'min' ), max = +$f.data( 'max' );
				if ( ! max ) { return; }
				$f.siblings( '.tf-c' ).text( n + ' / ' + max ).attr( 'class', 'tf-c ' + ( n > max ? 'is-over' : ( n >= min ? 'is-good' : '' ) ) );
			}
			$( '.tf-bulk [data-f]' ).each( function () { count( $( this ) ); } ).on( 'input', function () {
				var $tr = $( this ).closest( 'tr' ).addClass( 'tf-row-dirty' );
				dirty[ $tr.data( 'id' ) ] = true;
				count( $( this ) );
				$( '#tf-bulk-save' ).prop( 'disabled', false );
			} );
			$( window ).on( 'beforeunload', function () { if ( Object.keys( dirty ).length ) { return true; } } );
			$( '#tf-bulk-save' ).on( 'click', function () {
				var rows = {};
				Object.keys( dirty ).forEach( function ( id ) {
					var $tr = $( '.tf-bulk tr[data-id="' + id + '"]' ), r = {};
					$tr.find( '[data-f]' ).each( function () { r[ $( this ).data( 'f' ) ] = $( this ).val(); } );
					rows[ id ] = r;
				} );
				var $b = $( this ).prop( 'disabled', true );
				$( '#tf-bulk-status' ).text( <?php echo wp_json_encode( __( 'Saving…', 'terra-firma' ) ); ?> );
				$.post( ajaxurl, { action: 'tf_seo_bulk_save', nonce: <?php echo wp_json_encode( wp_create_nonce( 'tf_seo_admin' ) ); ?>, rows: JSON.stringify( rows ) } )
					.done( function ( r ) {
						$.each( ( r && r.data && r.data.scores ) || {}, function ( id, s ) {
							var $tr = $( '.tf-bulk tr[data-id="' + id + '"]' ).removeClass( 'tf-row-dirty' );
							$tr.find( '.tf-seo-pill' ).text( s.score ).attr( 'class', 'tf-seo-pill is-' + s.grade );
						} );
						dirty = {};
						$( '#tf-bulk-status' ).text( <?php echo wp_json_encode( __( 'Saved.', 'terra-firma' ) ); ?> );
					} )
					.fail( function () { $b.prop( 'disabled', false ); $( '#tf-bulk-status' ).text( <?php echo wp_json_encode( __( 'Saving failed. Reload and try again.', 'terra-firma' ) ); ?> ); } );
			} );
		} );
		</script>
		<style>.tf-seo-pill.is-good{background:#E3EEEC;color:#245C59}.tf-seo-pill.is-ok{background:#FCF3E3;color:#7A4708}.tf-seo-pill.is-bad{background:#FBEAE8;color:#8C1D18}</style>
		<?php
	}

	public function ajax_bulk_save() {
		check_ajax_referer( 'tf_seo_admin', 'nonce' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$rows   = json_decode( isset( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : '[]', true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value cleaned in TF_SEO::set().
		$scores = array();
		foreach ( (array) $rows as $id => $r ) {
			$id = (int) $id;
			if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! is_array( $r ) ) {
				continue;
			}
			foreach ( array( 'title', 'description', 'focus_keyword' ) as $f ) {
				if ( array_key_exists( $f, $r ) ) {
					TF_SEO::set( $id, $f, $r[ $f ] );
				}
			}
			$s             = TF_SEO_Analyzer::for_post( $id )['score'];
			$scores[ $id ] = array( 'score' => $s, 'grade' => TF_SEO_Analyzer::grade( $s ) );
		}
		wp_send_json_success( array( 'scores' => $scores ) );
	}

	/* ------------------------------------------------------------------ */
	/* Approvals                                                           */
	/* ------------------------------------------------------------------ */

	private function field_label( $k ) {
		if ( false !== strpos( $k, '.' ) ) {
			list( $mid, $field ) = explode( '.', $k, 2 );
			$module = TF_Plugin::instance()->module( $mid );
			$label  = $field;
			if ( 'enabled' === $field ) {
				$label = __( 'Switched on', 'terra-firma' );
			} elseif ( $module ) {
				foreach ( $module->fields() as $f ) {
					if ( $f['key'] === $field ) {
						$label = wp_strip_all_tags( $f['label'] );
					}
				}
			}
			return ( $module ? $module->title() : $mid ) . ' → ' . $label;
		}
		$l = array(
			'title'          => __( 'SEO title', 'terra-firma' ),
			'description'    => __( 'Meta description', 'terra-firma' ),
			'focus_keyword'  => __( 'Focus keyword', 'terra-firma' ),
			'canonical'      => __( 'Canonical URL', 'terra-firma' ),
			'noindex'        => __( 'Hide from search', 'terra-firma' ),
			'nofollow'       => __( 'Nofollow links', 'terra-firma' ),
			'og_title'       => __( 'Social title', 'terra-firma' ),
			'og_description' => __( 'Social description', 'terra-firma' ),
			'og_image'       => __( 'Social image', 'terra-firma' ),
			'schema_type'    => __( 'Schema type', 'terra-firma' ),
			'schema_data'    => __( 'Schema details', 'terra-firma' ),
			'faq'            => __( 'FAQ', 'terra-firma' ),
			'from'           => __( 'From', 'terra-firma' ),
			'to'             => __( 'To', 'terra-firma' ),
			'code'           => __( 'Type', 'terra-firma' ),
		);
		return $l[ $k ] ?? $k;
	}

	private function show_val( $v ) {
		if ( is_array( $v ) ) {
			return $v ? implode( ', ', array_map( function ( $x ) { return is_scalar( $x ) ? (string) $x : wp_json_encode( $x ); }, $v ) ) : '—';
		}
		if ( is_bool( $v ) ) {
			return $v ? __( 'Yes', 'terra-firma' ) : __( 'No', 'terra-firma' );
		}
		return '' === (string) $v ? '—' : (string) $v;
	}

	/**
	 * The approvals list. Also used by the Performance page for settings
	 * proposals, so links and form redirects point back to the calling page.
	 */
	public function view_approvals( $page = self::PAGE, $types = array( 'post', 'redirect' ), $extra = array( 'view' => 'approvals' ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'pending';
		$list   = TF_SEO_Proposals::list_by_status( 'all' === $status ? '' : $status, $types );
		$base   = add_query_arg( $extra, admin_url( 'admin.php?page=' . $page ) );
		$tabs   = array(
			'pending'  => __( 'Waiting', 'terra-firma' ),
			'approved' => __( 'Approved', 'terra-firma' ),
			'rejected' => __( 'Rejected', 'terra-firma' ),
			'reverted' => __( 'Reverted', 'terra-firma' ),
			'all'      => __( 'All', 'terra-firma' ),
		);
		?>
		<div class="tf-head-row">
			<div class="tf-chips">
				<?php foreach ( $tabs as $k => $l ) : ?>
					<a class="tf-chip<?php echo $k === $status ? ' is-active' : ''; ?>" style="display:inline-flex;align-items:center;text-decoration:none" href="<?php echo esc_url( add_query_arg( 'status', $k, $base ) ); ?>"><?php echo esc_html( $l ); ?></a>
				<?php endforeach; ?>
			</div>
			<?php if ( 'pending' === $status && $list ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Approve every waiting change?', 'terra-firma' ) ) ); ?>)">
					<input type="hidden" name="action" value="tf_seo_decide" />
					<input type="hidden" name="decision" value="approve_all" />
					<input type="hidden" name="back" value="<?php echo esc_attr( $base ); ?>" />
					<input type="hidden" name="types" value="<?php echo esc_attr( implode( ',', (array) $types ) ); ?>" />
					<?php wp_nonce_field( 'tf_seo_decide' ); ?>
					<button type="submit" class="tf-btn"><?php esc_html_e( 'Approve all', 'terra-firma' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<section class="tf-panel tf-flush">
			<?php if ( ! $list ) : ?>
				<p class="tf-muted" style="padding:20px 24px;margin:0">
					<?php 'pending' === $status ? esc_html_e( 'Nothing is waiting for approval. When your AI agent proposes changes, they appear here.', 'terra-firma' ) : esc_html_e( 'Nothing here yet.', 'terra-firma' ); ?>
				</p>
			<?php endif; ?>
			<?php foreach ( $list as $p ) : ?>
				<?php $u = get_userdata( (int) $p['user'] ); ?>
				<div class="tf-proposal">
					<div class="tf-row" style="justify-content:space-between">
						<div>
							<span class="tf-pill is-<?php echo esc_attr( $p['status'] ); ?>"><?php echo esc_html( ucfirst( $p['status'] ) . ( ! empty( $p['auto'] ) ? ' · ' . __( 'auto', 'terra-firma' ) : '' ) ); ?></span>
							<strong style="margin-left:6px">
								<?php
								if ( 'post' === $p['type'] ) {
									echo '<a href="' . esc_url( (string) get_edit_post_link( $p['post_id'] ) ) . '">' . esc_html( get_the_title( $p['post_id'] ) ) . '</a>';
								} elseif ( 'settings' === $p['type'] ) {
									esc_html_e( 'Performance settings change', 'terra-firma' );
								} else {
									esc_html_e( 'New redirect', 'terra-firma' );
								}
								?>
							</strong>
						</div>
						<span class="tf-muted tf-small">
							<?php
							/* translators: 1: user 2: time */
							echo esc_html( sprintf( __( 'Proposed by %1$s via AI agent · %2$s ago', 'terra-firma' ), $u ? $u->display_name : '?', human_time_diff( (int) $p['created'] ) ) );
							?>
						</span>
					</div>
					<?php if ( $p['reason'] ) : ?>
						<p class="tf-small" style="margin:8px 0 0"><strong><?php esc_html_e( 'Why:', 'terra-firma' ); ?></strong> <?php echo esc_html( $p['reason'] ); ?></p>
					<?php endif; ?>
					<?php do_action( 'terra_firma_proposal_extra', $p ); ?>
					<table>
						<?php foreach ( $p['changes'] as $k => $new ) : ?>
							<tr>
								<th><?php echo esc_html( $this->field_label( $k ) ); ?></th>
								<td>
									<?php if ( 'redirect' !== $p['type'] ) : ?>
										<div class="tf-diff-old"><?php echo esc_html( $this->show_val( $p['before'][ $k ] ?? '' ) ); ?></div>
									<?php endif; ?>
									<div class="tf-diff-new"><?php echo esc_html( $this->show_val( $new ) ); ?></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
					<div class="tf-row">
						<?php
						$actions = array();
						if ( 'pending' === $p['status'] ) {
							$actions = array( 'approve' => __( 'Approve', 'terra-firma' ), 'reject' => __( 'Reject', 'terra-firma' ) );
						} elseif ( 'approved' === $p['status'] ) {
							$actions = array( 'revert' => __( 'Revert', 'terra-firma' ) );
						}
						foreach ( $actions as $act => $label ) :
							?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="tf_seo_decide" />
								<input type="hidden" name="decision" value="<?php echo esc_attr( $act ); ?>" />
								<input type="hidden" name="proposal" value="<?php echo esc_attr( $p['id'] ); ?>" />
								<input type="hidden" name="back" value="<?php echo esc_attr( $base ); ?>" />
								<?php wp_nonce_field( 'tf_seo_decide' ); ?>
								<button type="submit" class="tf-btn tf-btn-sm<?php echo 'approve' === $act ? ' tf-btn-primary' : ''; ?>"><?php echo esc_html( $label ); ?></button>
							</form>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	public function decide() {
		check_admin_referer( 'tf_seo_decide' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$id       = isset( $_POST['proposal'] ) ? sanitize_text_field( wp_unslash( $_POST['proposal'] ) ) : '';
		$msg      = '';
		if ( 'approve_all' === $decision ) {
			$n = 0;
			$types = isset( $_POST['types'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['types'] ) ) ) ) ) : null;
			foreach ( TF_SEO_Proposals::list_by_status( 'pending', $types ? $types : null ) as $p ) {
				$n += is_wp_error( TF_SEO_Proposals::approve( $p['id'] ) ) ? 0 : 1;
			}
			/* translators: %d: count */
			$msg = sprintf( _n( 'Approved %d change.', 'Approved %d changes.', $n, 'terra-firma' ), $n );
		} else {
			$map = array(
				'approve' => array( 'approve', __( 'Change approved and live.', 'terra-firma' ) ),
				'reject'  => array( 'reject', __( 'Change rejected.', 'terra-firma' ) ),
				'revert'  => array( 'revert', __( 'Change reverted.', 'terra-firma' ) ),
			);
			if ( isset( $map[ $decision ] ) ) {
				$res = call_user_func( array( 'TF_SEO_Proposals', $map[ $decision ][0] ), $id );
				$msg = is_wp_error( $res ) ? $res->get_error_message() : $map[ $decision ][1];
			}
		}
		$back = isset( $_POST['back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ) ), '' ) : '';
		$back = $back ? remove_query_arg( array( 'tf_seo_msg', 'status' ), $back ) : $this->url( array( 'view' => 'approvals' ) );
		wp_safe_redirect( add_query_arg( 'tf_seo_msg', rawurlencode( $msg ), $back ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Agent connection guide                                              */
	/* ------------------------------------------------------------------ */

	private function view_agents() {
		$abilities_api = function_exists( 'wp_register_ability' );
		$adapter       = class_exists( 'WP\\MCP\\Core\\McpAdapter' );
		$access        = (bool) TF_Settings::get_value( 'seo_ai', 'agent_access', true );
		$app_pw_off    = TF_Settings::is_enabled( 'smaller_components' ) && in_array( 'app_passwords', (array) TF_Settings::get_value( 'smaller_components', 'items', array() ), true );
		$user          = wp_get_current_user();
		$endpoint      = rest_url( 'mcp/mcp-adapter-default-server' );
		$config        = array(
			'mcpServers' => array(
				'terra-firma-' . sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ) => array(
					'command' => 'npx',
					'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
					'env'     => array(
						'WP_API_URL'      => $endpoint,
						'WP_API_USERNAME' => $user->user_login,
						'WP_API_PASSWORD' => 'xxxx xxxx xxxx xxxx xxxx xxxx',
					),
				),
			),
		);
		$steps = array(
			array( __( 'WordPress 6.9 or newer (Abilities API)', 'terra-firma' ), $abilities_api, __( 'Update WordPress.', 'terra-firma' ) ),
			array( __( 'MCP Adapter plugin installed and active', 'terra-firma' ), $adapter, __( 'Install the official “MCP Adapter” plugin from WordPress.org or GitHub (WordPress/mcp-adapter).', 'terra-firma' ) ),
			array( __( 'Agent access switched on in AI SEO Assistant', 'terra-firma' ), $access, __( 'Turn on “Let AI agents connect” in the module settings.', 'terra-firma' ) ),
			array( __( 'Application passwords available', 'terra-firma' ), ! $app_pw_off, __( 'Disable Smaller Components is blocking them — untick “Application Passwords” there.', 'terra-firma' ) ),
		);
		?>
		<div class="tf-grid-2" style="align-items:start">
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Readiness', 'terra-firma' ); ?></h2>
				<?php foreach ( $steps as $s ) : ?>
					<div class="tf-check">
						<span class="tf-dot <?php echo $s[1] ? 'is-ok' : 'is-todo'; ?>" aria-hidden="true"><?php echo $s[1] ? '✓' : '!'; ?></span>
						<div class="tf-grow"><div class="tf-strong"><?php echo esc_html( $s[0] ); ?></div><?php if ( ! $s[1] ) : ?><div class="tf-muted tf-small"><?php echo esc_html( $s[2] ); ?></div><?php endif; ?></div>
					</div>
				<?php endforeach; ?>
				<h2 class="tf-h3" style="margin-top:18px"><?php esc_html_e( 'What your agent can do', 'terra-firma' ); ?></h2>
				<ul style="list-style:disc;margin-left:18px">
					<li><?php esc_html_e( 'Read the site’s SEO overview and the latest audit', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'List pages by issue (missing descriptions, low scores, duplicates…)', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'Read a page’s content, headings, links and every score check', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'Run a fresh audit', 'terra-firma' ); ?></li>
					<li><strong><?php esc_html_e( 'Propose', 'terra-firma' ); ?></strong> <?php esc_html_e( 'new titles, descriptions, keywords, social fields, canonical/noindex and redirects — which wait for you under AI approvals', 'terra-firma' ); ?></li>
				</ul>
				<p class="tf-muted tf-small"><?php esc_html_e( 'The agent acts as the WordPress user whose application password it uses, so it can never do more than that user could. It can’t edit post content, delete anything or change plugin settings.', 'terra-firma' ); ?></p>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Connect Claude Desktop, Cursor or another MCP app', 'terra-firma' ); ?></h2>
				<ol style="margin-left:18px">
					<li>
						<?php esc_html_e( 'Create an application password for the account the agent should use:', 'terra-firma' ); ?>
						<a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'Your profile → Application Passwords', 'terra-firma' ); ?></a>.
						<?php esc_html_e( 'An Editor account is a good choice: it can propose changes but not approve redirects.', 'terra-firma' ); ?>
					</li>
					<li><?php esc_html_e( 'Add this to your app’s MCP configuration (for Claude Desktop: Settings → Developer → Edit Config), replacing the password:', 'terra-firma' ); ?></li>
				</ol>
				<div class="tf-code-block"><?php echo esc_html( wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></div>
				<p class="tf-small" style="margin-top:10px"><?php esc_html_e( 'Needs Node.js on the computer running the app. Restart the app, then try:', 'terra-firma' ); ?></p>
				<div class="tf-alert tf-alert-info">“<?php esc_html_e( 'Use the Terra Firma SEO tools to find the 10 pages with the lowest SEO scores, read each one, and propose a better title, meta description and focus keyword for each, with a reason.', 'terra-firma' ); ?>”</div>
				<p class="tf-muted tf-small">
					<?php
					/* translators: %s: endpoint URL */
					echo esc_html( sprintf( __( 'MCP endpoint: %s', 'terra-firma' ), $endpoint ) );
					?>
				</p>
			</section>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Search performance: Search Console + IndexNow                       */
	/* ------------------------------------------------------------------ */

	private function delta( $now, $before, $lower_is_better = false ) {
		if ( ! $before ) {
			return '';
		}
		$diff = $now - $before;
		if ( abs( $diff ) < 0.05 ) {
			return '<span class="tf-muted tf-small">' . esc_html__( 'no change', 'terra-firma' ) . '</span>';
		}
		$good = $lower_is_better ? $diff < 0 : $diff > 0;
		$pct  = $before ? round( $diff / $before * 100 ) : 0;
		$txt  = ( $diff > 0 ? '+' : '' ) . ( $lower_is_better ? number_format_i18n( $diff, 1 ) : $pct . '%' );
		return '<span class="tf-small" style="color:' . ( $good ? '#245C59' : '#8C1D18' ) . '">' . esc_html( $txt ) . '</span>';
	}

	private function gsc_table( $title, $rows, $label, $empty ) {
		echo '<section class="tf-panel tf-flush"><h2 class="tf-h3" style="padding:18px 24px 0">' . esc_html( $title ) . '</h2><div class="tf-scroll"><table class="tf-table" style="min-width:560px"><thead><tr>';
		echo '<th>' . esc_html( $label ) . '</th><th style="text-align:right">' . esc_html__( 'Clicks', 'terra-firma' ) . '</th><th style="text-align:right">' . esc_html__( 'Impressions', 'terra-firma' ) . '</th><th style="text-align:right">CTR</th><th style="text-align:right">' . esc_html__( 'Position', 'terra-firma' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5" class="tf-muted">' . esc_html( $empty ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			$key = $r['key'];
			if ( 0 === strpos( $key, 'http' ) ) {
				$id   = url_to_postid( $key );
				$show = '<a href="' . esc_url( $key ) . '" target="_blank" rel="noopener">' . esc_html( wp_make_link_relative( $key ) ) . '</a>' . ( $id ? ' <a class="tf-small" href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'terra-firma' ) . '</a>' : '' );
			} else {
				$show = esc_html( $key );
			}
			printf(
				'<tr><td>%1$s</td><td style="text-align:right">%2$s</td><td style="text-align:right">%3$s</td><td style="text-align:right">%4$s%%</td><td style="text-align:right">%5$s</td></tr>',
				$show, // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
				esc_html( number_format_i18n( $r['clicks'] ) ),
				esc_html( number_format_i18n( $r['impressions'] ) ),
				esc_html( number_format_i18n( $r['ctr'], 1 ) ),
				esc_html( number_format_i18n( $r['position'], 1 ) )
			);
		}
		echo '</tbody></table></div></section>';
	}

	private function view_search() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$days    = isset( $_GET['days'] ) ? max( 7, min( 90, (int) $_GET['days'] ) ) : 28;
		$inspect = isset( $_GET['inspect'] ) ? esc_url_raw( wp_unslash( $_GET['inspect'] ) ) : '';
		// phpcs:enable
		echo '<div class="tf-grid-2" style="align-items:start">';
		echo '<div class="tf-stack" style="display:flex;flex-direction:column;gap:16px">';

		if ( ! TF_GSC::ready() ) {
			?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Connect Google Search Console', 'terra-firma' ); ?></h2>
				<p><?php esc_html_e( 'See the searches people use to find you, your top pages, clicks, impressions and average position — right here, and for your AI agent.', 'terra-firma' ); ?></p>
				<ol style="margin-left:18px">
					<li><?php esc_html_e( 'In the Google Analytics module, paste a service-account key (JSON) from Google Cloud. If you already set up Analytics reports, this step is done.', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'In Google Cloud, enable the “Google Search Console API” for the same project.', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'In Search Console → Settings → Users and permissions, add the service account’s email as a user. Restricted access is enough.', 'terra-firma' ); ?></li>
				</ol>
				<p><a class="tf-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-google_analytics' ) ); ?>"><?php esc_html_e( 'Open the Google Analytics module', 'terra-firma' ); ?></a></p>
			</section>
			<?php
		} else {
			try {
				$rep = TF_GSC::report( $days );
				$t   = $rep['totals'];
				$p   = $rep['previous'];
				?>
				<div class="tf-head-row">
					<p class="tf-muted">
						<?php
						/* translators: 1: property 2: start 3: end */
						echo esc_html( sprintf( __( '%1$s · %2$s to %3$s, compared with the period before.', 'terra-firma' ), $rep['property'], $rep['range']['startDate'], $rep['range']['endDate'] ) );
						?>
					</p>
					<span class="tf-row" style="gap:6px">
						<?php foreach ( array( 7, 28, 90 ) as $d ) : ?>
							<a class="tf-chip<?php echo $d === $days ? ' is-active' : ''; ?>" style="text-decoration:none" href="<?php echo esc_url( $this->url( array( 'view' => 'search', 'days' => $d ) ) ); ?>"<?php echo $d === $days ? ' aria-current="page"' : ''; ?>><?php echo esc_html( sprintf( /* translators: %d: days */ __( '%d days', 'terra-firma' ), $d ) ); ?></a>
						<?php endforeach; ?>
						<a class="tf-btn tf-btn-sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_gsc_refresh&days=' . $days ), 'tf_gsc_refresh' ) ); ?>"><?php esc_html_e( 'Refresh', 'terra-firma' ); ?></a>
					</span>
				</div>
				<div class="tf-grid-4">
					<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Clicks', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $t['clicks'] ) ); ?></div><?php echo $this->delta( $t['clicks'], $p['clicks'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></section>
					<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Impressions', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $t['impressions'] ) ); ?></div><?php echo $this->delta( $t['impressions'], $p['impressions'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></section>
					<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Click rate', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $t['ctr'], 1 ) ); ?>%</div><?php echo $this->delta( $t['ctr'], $p['ctr'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></section>
					<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Average position', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $t['position'], 1 ) ); ?></div><?php echo $this->delta( $t['position'], $p['position'], true ); // phpcs:ignore WordPress.Security.EscapeOutput ?></section>
				</div>
				<?php
				$this->gsc_table( __( 'Top searches', 'terra-firma' ), $rep['queries'], __( 'Search', 'terra-firma' ), __( 'No search data yet for this period.', 'terra-firma' ) );
				$this->gsc_table( __( 'Quick wins: searches where you’re on page 2', 'terra-firma' ), $rep['opportunities'], __( 'Search', 'terra-firma' ), __( 'Nothing sitting just off page one right now.', 'terra-firma' ) );
				$this->gsc_table( __( 'Top pages', 'terra-firma' ), $rep['pages'], __( 'Page', 'terra-firma' ), __( 'No page data yet for this period.', 'terra-firma' ) );
			} catch ( Exception $e ) {
				echo '<div class="tf-alert tf-alert-warn"><strong>' . esc_html__( 'Search Console couldn’t be reached.', 'terra-firma' ) . '</strong> ' . esc_html( $e->getMessage() ) . '</div>';
			}
		}
		echo '</div><div style="display:flex;flex-direction:column;gap:16px">';

		// URL inspection.
		if ( TF_GSC::ready() ) {
			?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Is this page on Google?', 'terra-firma' ); ?></h2>
				<form method="get" class="tf-row">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
					<input type="hidden" name="view" value="search" />
					<label class="screen-reader-text" for="tf-inspect"><?php esc_html_e( 'Page address', 'terra-firma' ); ?></label>
					<input type="url" id="tf-inspect" name="inspect" class="tf-input tf-grow" value="<?php echo esc_attr( $inspect ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" required />
					<button type="submit" class="tf-btn"><?php esc_html_e( 'Check', 'terra-firma' ); ?></button>
				</form>
				<?php
				if ( $inspect ) {
					try {
						$i  = TF_GSC::inspect( $inspect );
						$ok = 'PASS' === $i['verdict'];
						echo '<div class="tf-alert ' . ( $ok ? 'tf-alert-info' : 'tf-alert-warn' ) . '" style="margin-top:12px"><strong>' . esc_html( $i['coverage'] ? $i['coverage'] : $i['verdict'] ) . '</strong>';
						echo '<ul style="margin:8px 0 0 18px;list-style:disc">';
						if ( $i['last_crawl'] ) {
							/* translators: %s: date */
							echo '<li>' . esc_html( sprintf( __( 'Last crawled %s', 'terra-firma' ), wp_date( get_option( 'date_format' ), strtotime( $i['last_crawl'] ) ) ) ) . '</li>';
						}
						if ( $i['google_canonical'] && $i['google_canonical'] !== $i['user_canonical'] ) {
							/* translators: %s: URL */
							echo '<li>' . esc_html( sprintf( __( 'Google prefers a different address: %s', 'terra-firma' ), $i['google_canonical'] ) ) . '</li>';
						}
						if ( $i['rich_results'] ) {
							/* translators: %s: types */
							echo '<li>' . esc_html( sprintf( __( 'Rich results found: %s', 'terra-firma' ), implode( ', ', $i['rich_results'] ) ) ) . '</li>';
						}
						echo '</ul>';
						if ( $i['link'] ) {
							echo '<p style="margin:8px 0 0"><a href="' . esc_url( $i['link'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Search Console', 'terra-firma' ) . '</a></p>';
						}
						echo '</div>';
					} catch ( Exception $e ) {
						echo '<div class="tf-alert tf-alert-warn" style="margin-top:12px">' . esc_html( $e->getMessage() ) . '</div>';
					}
				}
				?>
			</section>
			<?php
		}

		// IndexNow.
		$on  = (bool) TF_SEO::setting( 'indexnow', true );
		$log = TF_IndexNow::log();
		?>
		<section class="tf-panel">
			<h2 class="tf-h3">IndexNow</h2>
			<?php if ( ! $on ) : ?>
				<p class="tf-muted"><?php esc_html_e( 'Off. Switch it on in the SEO module settings under “Search engines”.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<p class="tf-muted tf-small">
					<?php
					echo TF_IndexNow::allowed()
						? esc_html__( 'On. Bing, Yandex and other IndexNow engines hear about every page you publish, update or remove.', 'terra-firma' )
						: esc_html__( 'On, but paused: this site discourages search engines or looks like a local or staging address.', 'terra-firma' );
					?>
				</p>
				<p class="tf-small">
					<?php
					/* translators: %s: URL */
					echo wp_kses_post( sprintf( __( 'Key file: %s', 'terra-firma' ), '<a href="' . esc_url( TF_IndexNow::key_url() ) . '" target="_blank" rel="noopener"><code>' . esc_html( wp_make_link_relative( TF_IndexNow::key_url() ) ) . '</code></a>' ) );
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tf_indexnow_submit" />
					<?php wp_nonce_field( 'tf_indexnow_submit' ); ?>
					<button type="submit" class="tf-btn tf-btn-sm"><?php esc_html_e( 'Submit every published page now', 'terra-firma' ); ?></button>
				</form>
				<?php if ( $log ) : ?>
					<table class="tf-table" style="min-width:0;margin-top:12px">
						<thead><tr><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Pages', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Result', 'terra-firma' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( array_slice( $log, 0, 8 ) as $l ) : ?>
							<tr>
								<td class="tf-small"><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $l['time'] ) ) ); ?></td>
								<td class="tf-small" title="<?php echo esc_attr( implode( "\n", (array) $l['urls'] ) ); ?>"><?php echo 1 === (int) $l['count'] ? esc_html( wp_make_link_relative( $l['urls'][0] ) ) : esc_html( number_format_i18n( (int) $l['count'] ) ); ?></td>
								<td class="tf-small"><?php echo esc_html( $l['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
		echo '</div></div>';
	}

	public function action_gsc_refresh() {
		check_admin_referer( 'tf_gsc_refresh' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$days = isset( $_GET['days'] ) ? (int) $_GET['days'] : 28;
		$msg  = '';
		try {
			TF_GSC::report( $days, true );
		} catch ( Exception $e ) {
			$msg = $e->getMessage();
		}
		wp_safe_redirect( $this->url( array_filter( array( 'view' => 'search', 'days' => $days, 'tf_seo_msg' => $msg ) ) ) );
		exit;
	}

	public function action_indexnow() {
		check_admin_referer( 'tf_indexnow_submit' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$ids  = get_posts( array( 'post_type' => array_keys( TF_SEO::post_types() ), 'post_status' => 'publish', 'numberposts' => 10000, 'fields' => 'ids', 'no_found_rows' => true ) );
		$urls = array();
		foreach ( $ids as $id ) {
			if ( ! TF_SEO::is_noindex( $id ) ) {
				$urls[] = get_permalink( $id );
			}
		}
		$urls[] = home_url( '/' );
		$r      = TF_IndexNow::submit( array_unique( $urls ), true );
		/* translators: 1: count 2: result */
		$msg = sprintf( __( 'Submitted %1$d addresses to IndexNow: %2$s', 'terra-firma' ), count( array_unique( $urls ) ), $r['message'] );
		wp_safe_redirect( $this->url( array( 'view' => 'search', 'tf_seo_msg' => $msg ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* 404 log                                                             */
	/* ------------------------------------------------------------------ */

	private function view_404() {
		TF_SEO_404::maybe_install();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$order  = isset( $_GET['orderby'] ) && 'hits' === $_GET['orderby'] ? 'hits' : 'last_seen';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		// phpcs:enable
		$per   = 40;
		$data  = TF_SEO_404::rows( array( 'orderby' => $order, 'search' => $search, 'limit' => $per, 'offset' => ( $paged - 1 ) * $per ) );
		$stats = TF_SEO_404::stats();
		$pages = max( 1, (int) ceil( $data['total'] / $per ) );
		$admin = current_user_can( 'manage_options' );
		?>
		<div class="tf-grid-4">
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Missing addresses', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $stats['urls'] ) ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Hits in total', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $stats['hits'] ) ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Seen in the last 7 days', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( $stats['recent'] ) ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Redirect rules', 'terra-firma' ); ?></div><div class="tf-big"><?php echo esc_html( number_format_i18n( count( (array) TF_Settings::get_value( 'redirect_manager', 'rules', array() ) ) ) ); ?></div></section>
		</div>
		<form method="get" class="tf-row" style="margin:16px 0 14px">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
			<input type="hidden" name="view" value="404" />
			<label class="screen-reader-text" for="tf-404-order"><?php esc_html_e( 'Sort by', 'terra-firma' ); ?></label>
			<select id="tf-404-order" name="orderby" class="tf-input">
				<option value="last_seen" <?php selected( $order, 'last_seen' ); ?>><?php esc_html_e( 'Most recent first', 'terra-firma' ); ?></option>
				<option value="hits" <?php selected( $order, 'hits' ); ?>><?php esc_html_e( 'Most hits first', 'terra-firma' ); ?></option>
			</select>
			<label class="screen-reader-text" for="tf-404-s"><?php esc_html_e( 'Search addresses', 'terra-firma' ); ?></label>
			<input type="search" id="tf-404-s" name="s" value="<?php echo esc_attr( $search ); ?>" class="tf-input" placeholder="<?php esc_attr_e( 'Search addresses…', 'terra-firma' ); ?>" />
			<button type="submit" class="tf-btn"><?php esc_html_e( 'Filter', 'terra-firma' ); ?></button>
			<span class="tf-grow"></span>
			<?php if ( $admin && $stats['urls'] ) : ?>
				<a class="tf-btn tf-btn-sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_404_action&do=clear' ), 'tf_404_action' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Clear the whole 404 log? Redirects are not affected.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Clear log', 'terra-firma' ); ?></a>
			<?php endif; ?>
		</form>
		<section class="tf-panel tf-flush">
			<div class="tf-scroll">
				<table class="tf-table" style="min-width:900px">
					<thead><tr>
						<th style="width:34%"><?php esc_html_e( 'Missing address', 'terra-firma' ); ?></th>
						<th style="width:7%;text-align:right"><?php esc_html_e( 'Hits', 'terra-firma' ); ?></th>
						<th style="width:13%"><?php esc_html_e( 'Last seen', 'terra-firma' ); ?></th>
						<th style="width:12%"><?php esc_html_e( 'Came from', 'terra-firma' ); ?></th>
						<th style="width:34%"><?php echo $admin ? esc_html__( 'Fix it', 'terra-firma' ) : ''; ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $data['rows'] ) : ?>
						<tr><td colspan="5" class="tf-muted"><?php echo $search ? esc_html__( 'No logged addresses match.', 'terra-firma' ) : esc_html__( 'No missing pages logged yet. Good news — or the monitor was only just switched on.', 'terra-firma' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $data['rows'] as $r ) : ?>
						<?php
						$ref  = (string) $r['referrer'];
						$host = $ref ? (string) wp_parse_url( $ref, PHP_URL_HOST ) : '';
						$own  = $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
						$bot  = (bool) preg_match( '/bot|crawl|spider|slurp/i', (string) $r['agent'] );
						?>
						<tr>
							<td style="word-break:break-all">
								<code><?php echo esc_html( $r['url'] ); ?></code>
								<?php if ( $bot ) : ?>
									<span class="tf-badge tf-badge-info" title="<?php echo esc_attr( $r['agent'] ); ?>"><?php esc_html_e( 'crawler', 'terra-firma' ); ?></span>
								<?php endif; ?>
								<?php if ( $own ) : ?>
									<div class="tf-small" style="color:#8C1D18"><?php esc_html_e( 'Linked from your own site — fix the link too.', 'terra-firma' ); ?></div>
								<?php endif; ?>
							</td>
							<td style="text-align:right"><?php echo esc_html( number_format_i18n( (int) $r['hits'] ) ); ?></td>
							<td class="tf-small"><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( strtotime( $r['last_seen'] . ' UTC' ) ) ) ); ?></td>
							<td class="tf-small"><?php echo $ref ? '<a href="' . esc_url( $ref ) . '" target="_blank" rel="noopener nofollow" title="' . esc_attr( $ref ) . '">' . esc_html( $own ? wp_make_link_relative( $ref ) : $host ) . '</a>' : '<span class="tf-muted">—</span>'; ?></td>
							<td>
								<?php if ( $admin ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-row" style="gap:6px;flex-wrap:nowrap">
										<input type="hidden" name="action" value="tf_404_action" />
										<input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>" />
										<?php wp_nonce_field( 'tf_404_action' ); ?>
										<label class="screen-reader-text" for="tf-404-to-<?php echo (int) $r['id']; ?>"><?php esc_html_e( 'Redirect to', 'terra-firma' ); ?></label>
										<input type="text" id="tf-404-to-<?php echo (int) $r['id']; ?>" name="to" class="tf-input" style="min-width:0;flex:1" value="<?php echo esc_attr( TF_SEO_404::suggest( $r['url'] ) ); ?>" placeholder="/new-page" />
										<button type="submit" name="do" value="redirect" class="tf-btn tf-btn-sm tf-btn-primary"><?php esc_html_e( 'Redirect', 'terra-firma' ); ?></button>
										<button type="submit" name="do" value="delete" class="tf-btn tf-btn-sm" aria-label="<?php esc_attr_e( 'Remove from log', 'terra-firma' ); ?>" title="<?php esc_attr_e( 'Remove from log', 'terra-firma' ); ?>">✕</button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php if ( $pages > 1 ) : ?>
			<p class="tf-row" style="margin-top:12px">
				<?php
				$base = array( 'view' => '404', 'orderby' => $order, 's' => $search );
				if ( $paged > 1 ) {
					echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( $this->url( array_merge( $base, array( 'paged' => $paged - 1 ) ) ) ) . '">← ' . esc_html__( 'Previous', 'terra-firma' ) . '</a>';
				}
				/* translators: 1: page 2: pages */
				echo '<span class="tf-muted tf-small">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'terra-firma' ), $paged, $pages ) ) . '</span>';
				if ( $paged < $pages ) {
					echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( $this->url( array_merge( $base, array( 'paged' => $paged + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'terra-firma' ) . ' →</a>';
				}
				?>
			</p>
		<?php endif; ?>
		<p class="tf-muted tf-small" style="margin-top:12px"><?php esc_html_e( 'Redirects are added to the Redirect Manager module, where you can edit or remove them. The suggested target is a published page with a matching name.', 'terra-firma' ); ?></p>
		<?php
	}

	public function action_404() {
		check_admin_referer( 'tf_404_action' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
		$do  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$id  = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
		$to  = isset( $_REQUEST['to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['to'] ) ) : '';
		// phpcs:enable
		$msg = '';
		if ( 'clear' === $do ) {
			TF_SEO_404::clear();
			$msg = __( 'The 404 log is empty.', 'terra-firma' );
		} elseif ( 'delete' === $do && $id ) {
			TF_SEO_404::delete( array( $id ) );
			$msg = __( 'Removed from the log.', 'terra-firma' );
		} elseif ( 'redirect' === $do && $id ) {
			$row = TF_SEO_404::get_row( $id );
			if ( $row ) {
				$r = TF_SEO_404::redirect( $row['url'], $to );
				if ( is_wp_error( $r ) ) {
					$msg = $r->get_error_message();
				} else {
					TF_SEO_404::delete( array( $id ) );
					/* translators: 1: from 2: to */
					$msg = sprintf( __( '%1$s now redirects to %2$s.', 'terra-firma' ), $row['url'], $to );
				}
			}
		}
		wp_safe_redirect( $this->url( array( 'view' => '404', 'tf_seo_msg' => $msg ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Import                                                              */
	/* ------------------------------------------------------------------ */

	private function view_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once TF_DIR . 'includes/seo/class-tf-seo-import.php';
		$found = TF_SEO_Import::detect();
		$names = TF_SEO_Import::sources();
		$state = (array) get_option( TF_SEO_Import::STATE, array() );
		$any   = false;
		?>
		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Bring your SEO data with you', 'terra-firma' ); ?></h2>
			<p class="tf-muted"><?php esc_html_e( 'Copies titles, meta descriptions, focus keywords, canonical addresses, noindex and nofollow settings, social titles and images, category and tag SEO, and redirects into Terra Firma. The other plugin’s data is only read, never changed, so you can import, check, and then deactivate it.', 'terra-firma' ); ?></p>
			<p><label><input type="checkbox" id="tf-import-overwrite" /> <?php esc_html_e( 'Replace values already set in Terra Firma', 'terra-firma' ); ?></label></p>
		</section>
		<section class="tf-panel tf-flush">
			<table class="tf-table">
				<thead><tr>
					<th><?php esc_html_e( 'Plugin', 'terra-firma' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Pages', 'terra-firma' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Categories & tags', 'terra-firma' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Redirects', 'terra-firma' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $found as $src => $f ) : ?>
					<?php $any = $any || $f['total'] > 0; ?>
					<tr>
						<td>
							<span class="tf-strong"><?php echo esc_html( $names[ $src ] ); ?></span>
							<?php if ( $f['active'] ) : ?>
								<span class="tf-badge tf-badge-warn"><?php esc_html_e( 'active', 'terra-firma' ); ?></span>
							<?php endif; ?>
							<?php if ( isset( $state[ $src ] ) ) : ?>
								<div class="tf-muted tf-small"><?php echo esc_html( sprintf( /* translators: %s: time */ __( 'Imported %s ago', 'terra-firma' ), human_time_diff( (int) $state[ $src ]['time'] ) ) ); ?></div>
							<?php endif; ?>
						</td>
						<td style="text-align:right"><?php echo esc_html( number_format_i18n( $f['posts'] ) ); ?></td>
						<td style="text-align:right"><?php echo esc_html( number_format_i18n( $f['terms'] ) ); ?></td>
						<td style="text-align:right"><?php echo esc_html( number_format_i18n( $f['redirects'] ) ); ?></td>
						<td style="text-align:right">
							<?php if ( $f['total'] ) : ?>
								<button type="button" class="tf-btn tf-btn-sm tf-btn-primary tf-import" data-source="<?php echo esc_attr( $src ); ?>" data-total="<?php echo (int) $f['posts']; ?>"><?php esc_html_e( 'Import', 'terra-firma' ); ?></button>
							<?php else : ?>
								<span class="tf-muted tf-small"><?php esc_html_e( 'Nothing found', 'terra-firma' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<p class="tf-small" id="tf-import-status" aria-live="polite" style="margin-top:12px"><?php echo $any ? '' : esc_html__( 'No data from other SEO plugins was found on this site.', 'terra-firma' ); ?></p>
		<?php if ( TF_SEO::other_seo_plugin() ) : ?>
			<div class="tf-alert tf-alert-warn">
				<?php
				/* translators: %s: plugin */
				echo esc_html( sprintf( __( '%s is still active, so Terra Firma isn’t adding SEO tags yet. After importing, deactivate it to let Terra Firma take over.', 'terra-firma' ), TF_SEO::other_seo_plugin() ) );
				?>
			</div>
		<?php endif; ?>
		<script>
		jQuery( function ( $ ) {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'tf_seo_import' ) ); ?>;
			$( '.tf-import' ).on( 'click', function () {
				var $b = $( this ), src = $b.data( 'source' ), total = parseInt( $b.data( 'total' ), 10 ) || 0;
				var sum = { posts: 0, terms: 0, redirects: 0, skipped: 0 };
				$( '.tf-import' ).prop( 'disabled', true );
				function step( offset ) {
					$( '#tf-import-status' ).text( <?php echo wp_json_encode( __( 'Importing…', 'terra-firma' ) ); ?> + ( total ? ' ' + Math.min( offset, total ) + ' / ' + total : '' ) );
					$.post( ajaxurl, { action: 'tf_seo_import', nonce: nonce, source: src, offset: offset, overwrite: $( '#tf-import-overwrite' ).is( ':checked' ) ? 1 : 0 } )
						.done( function ( r ) {
							if ( ! r || ! r.success ) { fail(); return; }
							var d = r.data;
							sum.posts += d.posts; sum.terms += d.terms; sum.redirects += d.redirects; sum.skipped += d.skipped;
							if ( d.done ) {
								$( '#tf-import-status' ).text( <?php echo wp_json_encode( __( 'Done. Pages updated: %1$s · categories and tags: %2$s · redirects added: %3$s · pages already set: %4$s.', 'terra-firma' ) ); ?>.replace( '%1$s', sum.posts ).replace( '%2$s', sum.terms ).replace( '%3$s', sum.redirects ).replace( '%4$s', sum.skipped ) );
								$( '.tf-import' ).prop( 'disabled', false );
								$b.text( <?php echo wp_json_encode( __( 'Import again', 'terra-firma' ) ); ?> );
							} else {
								step( d.offset );
							}
						} ).fail( fail );
				}
				function fail() {
					$( '#tf-import-status' ).text( <?php echo wp_json_encode( __( 'The import stopped. Reload and try again — anything already imported is kept.', 'terra-firma' ) ); ?> );
					$( '.tf-import' ).prop( 'disabled', false );
				}
				step( 0 );
			} );
		} );
		</script>
		<?php
	}

	public function ajax_import() {
		check_ajax_referer( 'tf_seo_import', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		require_once TF_DIR . 'includes/seo/class-tf-seo-import.php';
		$src = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$off = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		$ow  = ! empty( $_POST['overwrite'] );
		wp_send_json_success( TF_SEO_Import::run( $src, $off, $ow ) );
	}
}
