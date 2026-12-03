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
			'audit' => __( 'Site audit', 'terra-firma' ),
			'bulk'  => __( 'Bulk editor', 'terra-firma' ),
		);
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
		<style>.tf-seo-pill.is-good{background:#E6F0EA;color:#1F4C37}.tf-seo-pill.is-ok{background:#FCF3E3;color:#7A4708}.tf-seo-pill.is-bad{background:#FBEAE8;color:#8C1D18}</style>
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
}
