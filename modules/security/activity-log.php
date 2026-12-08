<?php
/**
 * Activity Log: a searchable record of sign-ins, user and role changes, plugin/theme/core changes,
 * content publishing and deletion, important settings, AI agent actions and security events.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_Activity extends TF_Module {

	public $id       = 'activity_log';
	public $category = 'security';

	public function title() {
		return __( 'Activity Log', 'terra-firma' );
	}

	public function description() {
		return __( 'Keep a record of who did what and when: sign-ins (and failed ones), new users and role changes, plugins and themes installed, updated or removed, content published or deleted, important settings, AI agent actions and security events. Search it, filter it and export it – the first thing you need after anything goes wrong.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'keep',
				'type'    => 'select',
				'label'   => __( 'Keep entries for', 'terra-firma' ),
				'options' => array(
					'30'  => __( '30 days', 'terra-firma' ),
					'90'  => __( '90 days', 'terra-firma' ),
					'180' => __( '6 months', 'terra-firma' ),
					'365' => __( '1 year', 'terra-firma' ),
					'0'   => __( 'Forever', 'terra-firma' ),
				),
				'default' => '90',
			),
		);
	}

	public function init() {
		TF_Activity::hooks();
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'menu' ), 40 );
			add_action( 'admin_post_tf_activity_export', array( $this, 'export' ) );
		}
	}

	public function card_extra() {
		if ( TF_Settings::is_on( $this->id ) ) {
			echo '<p class="tf-row"><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=tf-activity' ) ) . '">' . esc_html__( 'Open the activity log', 'terra-firma' ) . '</a></p>';
		}
	}

	public function menu() {
		add_submenu_page( 'terra-firma', __( 'Activity ‹ Terra Firma', 'terra-firma' ), __( 'Activity', 'terra-firma' ), 'manage_options', 'tf-activity', array( $this, 'page' ) );
	}

	private function args() {
		// phpcs:disable WordPress.Security.NonceVerification -- read-only filters.
		return array(
			'group' => isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '',
			'level' => isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : '',
			'user'  => isset( $_GET['user'] ) ? sanitize_user( wp_unslash( $_GET['user'] ) ) : '',
			's'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'page'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		TF_Activity::install();
		$a      = $this->args();
		$res    = TF_Activity::query( $a );
		$events = TF_Activity::events();
		$pages  = max( 1, (int) ceil( $res['total'] / 50 ) );
		$colors = array( 'critical' => '#B3261E', 'warning' => '#B7791F', 'info' => '#646970' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Activity', 'terra-firma' ); ?></h1>
			<form method="get" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:12px 0">
				<input type="hidden" name="page" value="tf-activity">
				<select name="group"><option value=""><?php esc_html_e( 'Everything', 'terra-firma' ); ?></option>
					<?php foreach ( TF_Activity::groups() as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $a['group'], $k ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="level"><option value=""><?php esc_html_e( 'Any importance', 'terra-firma' ); ?></option>
					<option value="critical" <?php selected( $a['level'], 'critical' ); ?>><?php esc_html_e( 'Critical', 'terra-firma' ); ?></option>
					<option value="warning" <?php selected( $a['level'], 'warning' ); ?>><?php esc_html_e( 'Worth a look', 'terra-firma' ); ?></option>
					<option value="info" <?php selected( $a['level'], 'info' ); ?>><?php esc_html_e( 'Routine', 'terra-firma' ); ?></option>
				</select>
				<input type="text" name="user" value="<?php echo esc_attr( $a['user'] ); ?>" placeholder="<?php esc_attr_e( 'Username', 'terra-firma' ); ?>" style="width:130px">
				<input type="search" name="s" value="<?php echo esc_attr( $a['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search (what, details or IP)', 'terra-firma' ); ?>">
				<button class="button"><?php esc_html_e( 'Filter', 'terra-firma' ); ?></button>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $a, array( 'action' => 'tf_activity_export' ) ), admin_url( 'admin-post.php' ) ), 'tf_activity_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'terra-firma' ); ?></a>
				<span class="description" style="margin-left:auto"><?php echo esc_html( sprintf( /* translators: %s: number */ _n( '%s entry', '%s entries', $res['total'], 'terra-firma' ), number_format_i18n( $res['total'] ) ) ); ?></span>
			</form>
			<table class="widefat striped">
				<thead><tr><th style="width:150px"><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th style="width:140px"><?php esc_html_e( 'Who', 'terra-firma' ); ?></th><th style="width:150px"><?php esc_html_e( 'What', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Details', 'terra-firma' ); ?></th><th style="width:120px"><?php esc_html_e( 'IP address', 'terra-firma' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $res['rows'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing recorded yet.', 'terra-firma' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $res['rows'] as $r ) : ?>
					<tr>
						<td title="<?php echo esc_attr( wp_date( 'Y-m-d H:i:s', (int) $r['t'] ) ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['t'] ) ); ?></td>
						<td><?php echo esc_html( $r['login'] ? $r['login'] : '—' ); ?></td>
						<td><span style="display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;background:<?php echo esc_attr( $colors[ $r['level'] ] ?? '#646970' ); ?>"></span><?php echo esc_html( $events[ $r['event'] ][1] ?? $r['event'] ); ?></td>
						<td><strong><?php echo esc_html( $r['object'] ); ?></strong><?php echo $r['details'] ? ' <span class="description">' . esc_html( $r['details'] ) . '</span>' : ''; ?></td>
						<td><code><?php echo esc_html( $r['ip'] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<p class="tablenav-pages" style="margin-top:10px">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $a['page'],
								'total'   => $pages,
							)
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_activity_export' );
		$a        = $this->args();
		$a['per'] = 5000;
		$a['page'] = 1;
		$res      = TF_Activity::query( $a );
		$events   = TF_Activity::events();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=activity-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'time_utc', 'user', 'event', 'importance', 'what', 'details', 'ip' ) );
		foreach ( $res['rows'] as $r ) {
			$row = array( gmdate( 'Y-m-d H:i:s', (int) $r['t'] ), $r['login'], $events[ $r['event'] ][1] ?? $r['event'], $r['level'], $r['object'], $r['details'], $r['ip'] );
			// Spreadsheet formula injection: neutralise cells starting with = + - @.
			$row = array_map(
				function ( $v ) {
					return preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v;
				},
				$row
			);
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}

return new TF_Mod_Activity();
