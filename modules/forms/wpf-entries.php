<?php
/**
 * WPForms Saved Entries: keep every submission in WordPress (free WPForms only emails them),
 * with a list, search, view, edit, trash and CSV / Excel export.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Entries extends TF_WPF_Module {

	public $id   = 'forms_wpf_entries';
	public $wide = true;

	const PAGE = 'tf-wpf-entries';

	public function title() {
		return __( 'WPForms Saved Entries', 'terra-firma' );
	}

	public function description() {
		return __( 'Keep every WPForms submission in WordPress — the free version only emails them. Search, read, correct and export entries (CSV or Excel) under WPForms → Saved Entries.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'per_page', 'type' => 'number', 'label' => __( 'Entries per page', 'terra-firma' ), 'default' => 25, 'min' => 10, 'max' => 200 ),
			array( 'key' => 'columns', 'type' => 'number', 'label' => __( 'Answers shown as columns in the list', 'terra-firma' ), 'default' => 3, 'min' => 1, 'max' => 6 ),
		);
	}

	protected function card_note() {
		return __( 'A form can opt out under its Settings → Saved entries in the form builder. With WPForms Pro, which saves entries itself, this stays idle.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_entries', __( 'Saved entries', 'terra-firma' ), array( $this, 'builder' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_tf_wpf_entry', array( $this, 'action' ) );
		add_action( 'admin_post_tf_wpf_export', array( $this, 'export' ) );
		if ( ! TF_WPF::is_pro() ) {
			add_action( 'wpforms_process_complete', array( $this, 'store' ), 5, 4 );
		}
	}

	public function builder( $form_data ) {
		TF_WPF::note( __( 'Terra Firma keeps each submission under WPForms → Saved Entries.', 'terra-firma' ) );
		TF_WPF::field( 'toggle', 'tf_no_store', $form_data, __( 'Don’t save entries for this form', 'terra-firma' ), array( 'tooltip' => __( 'Notifications still go out. Limits still count submissions, without keeping the answers.', 'terra-firma' ) ) );
	}

	public function store( $fields, $entry, $form_data, $entry_id ) {
		$form_id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		if ( ! $form_id || TF_WPF::setting( $form_data, 'tf_no_store', '' ) ) {
			return;
		}
		TF_WPF::save( $form_id, $fields, true );
	}

	/* ------------------------------------------------------------------ */
	/* Admin screens                                                       */
	/* ------------------------------------------------------------------ */

	public function menu() {
		add_submenu_page( 'wpforms-overview', __( 'Saved Entries', 'terra-firma' ), __( 'Saved Entries', 'terra-firma' ), TF_WPF::cap(), self::PAGE, array( $this, 'page' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/** Filters from the request. */
	private function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		return array(
			'form'   => isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0,
			'status' => isset( $_GET['status'] ) && 'trash' === $_GET['status'] ? 'trash' : 'active',
			's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'from'   => isset( $_GET['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['from'] ) ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'     => isset( $_GET['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['to'] ) ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
	}

	/** WHERE clause and its values for the filters. */
	private function where( $f ) {
		global $wpdb;
		$w = array( 'form_id = %d', 'status = %s' );
		$v = array( $f['form'], $f['status'] );
		if ( '' !== $f['s'] ) {
			$w[] = '(fields LIKE %s OR email LIKE %s)';
			$like = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$v[]  = $like;
			$v[]  = $like;
		}
		if ( $f['from'] ) {
			$w[] = 'created >= %s';
			$v[] = get_gmt_from_date( $f['from'] . ' 00:00:00' );
		}
		if ( $f['to'] ) {
			$w[] = 'created <= %s';
			$v[] = get_gmt_from_date( $f['to'] . ' 23:59:59' );
		}
		return array( implode( ' AND ', $w ), $v );
	}

	public function page() {
		if ( ! current_user_can( TF_WPF::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		echo '<div class="wrap">';
		if ( TF_WPF::is_pro() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'WPForms Pro saves entries itself (WPForms → Entries), so Terra Firma isn’t saving new ones. Entries saved before are still here.', 'terra-firma' ) . '</p></div>';
		}
		$this->notice();
		if ( $view ) {
			$this->view( $view );
		} else {
			$this->listing();
		}
		echo '</div>';
	}

	private function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$m    = isset( $_GET['tf_msg'] ) ? sanitize_key( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$msgs = array(
			'saved'    => __( 'Entry updated.', 'terra-firma' ),
			'trashed'  => __( 'Entry moved to the trash.', 'terra-firma' ),
			'restored' => __( 'Entry restored.', 'terra-firma' ),
			'deleted'  => __( 'Entry deleted for good.', 'terra-firma' ),
			'emptied'  => __( 'Trash emptied.', 'terra-firma' ),
		);
		if ( isset( $msgs[ $m ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $m ] ) . '</p></div>';
		}
	}

	private function listing() {
		global $wpdb;
		$forms = TF_WPF::forms();
		$f     = $this->filters();
		if ( ! $f['form'] && $forms ) {
			$f['form'] = (int) array_key_first( $forms );
		}
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Saved Entries', 'terra-firma' ) . '</h1>';
		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'There are no WPForms forms yet.', 'terra-firma' ) . '</p>';
			return;
		}
		if ( ! TF_WPF::table_exists() ) {
			echo '<p>' . esc_html__( 'No entries have been saved yet. New submissions will appear here.', 'terra-firma' ) . '</p>';
			return;
		}
		$t        = TF_WPF::table();
		$per      = max( 10, min( 200, (int) $this->get( 'per_page', 25 ) ) );
		list( $where, $vals ) = $this->where( $f );
		$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$where}", $vals ) ); // phpcs:ignore WordPress.DB
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY created DESC, id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( $per, ( $f['paged'] - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$trash    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE form_id = %d AND status = 'trash'", $f['form'] ) ); // phpcs:ignore WordPress.DB
		$active   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE form_id = %d AND status = 'active'", $f['form'] ) ); // phpcs:ignore WordPress.DB
		$labels   = TF_WPF::field_labels( TF_WPF::form_data( $f['form'] ) );
		$cols     = array_slice( $labels, 0, max( 1, min( 6, (int) $this->get( 'columns', 3 ) ) ), true );
		$base     = array( 'form' => $f['form'] );
		?>
		<form method="get" style="margin:14px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>">
			<select name="form" onchange="this.form.submit()">
				<?php foreach ( $forms as $id => $title ) : ?>
					<option value="<?php echo (int) $id; ?>" <?php selected( $id, $f['form'] ); ?>><?php echo esc_html( $title ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search answers', 'terra-firma' ); ?>">
			<label><?php esc_html_e( 'From', 'terra-firma' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
			<label><?php esc_html_e( 'To', 'terra-firma' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
			<button class="button"><?php esc_html_e( 'Filter', 'terra-firma' ); ?></button>
			<?php
			$exp = array(
				'action' => 'tf_wpf_export',
				'form'   => $f['form'],
				'status' => $f['status'],
				's'      => $f['s'],
				'from'   => $f['from'],
				'to'     => $f['to'],
			);
			?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( $exp + array( 'format' => 'csv' ), admin_url( 'admin-post.php' ) ), 'tf_wpf_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'terra-firma' ); ?></a>
			<?php if ( $this->xlsx_ok() ) : ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( $exp + array( 'format' => 'xlsx' ), admin_url( 'admin-post.php' ) ), 'tf_wpf_export' ) ); ?>"><?php esc_html_e( 'Export Excel', 'terra-firma' ); ?></a>
			<?php endif; ?>
		</form>
		<ul class="subsubsub" style="float:none;margin:0 0 8px">
			<li><a href="<?php echo esc_url( self::url( $base ) ); ?>" class="<?php echo 'active' === $f['status'] ? 'current' : ''; ?>"><?php esc_html_e( 'Entries', 'terra-firma' ); ?> <span class="count">(<?php echo (int) $active; ?>)</span></a> |</li>
			<li><a href="<?php echo esc_url( self::url( $base + array( 'status' => 'trash' ) ) ); ?>" class="<?php echo 'trash' === $f['status'] ? 'current' : ''; ?>"><?php esc_html_e( 'Trash', 'terra-firma' ); ?> <span class="count">(<?php echo (int) $trash; ?>)</span></a></li>
			<?php if ( 'trash' === $f['status'] && $trash ) : ?>
				<li> | <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_wpf_entry&do=empty&form=' . $f['form'] ), 'tf_wpf_entry' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete every entry in the trash for good?', 'terra-firma' ) ); ?>')"><?php esc_html_e( 'Empty trash', 'terra-firma' ); ?></a></li>
			<?php endif; ?>
		</ul>
		<table class="widefat striped">
			<thead><tr>
				<?php foreach ( $cols as $label ) : ?>
					<th><?php echo esc_html( $label ); ?></th>
				<?php endforeach; ?>
				<th style="width:170px"><?php esc_html_e( 'Submitted', 'terra-firma' ); ?></th>
				<th style="width:200px"></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="<?php echo count( $cols ) + 2; ?>"><?php esc_html_e( 'No entries match.', 'terra-firma' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $rows as $r ) :
				$vals = json_decode( (string) $r['fields'], true );
				$view = self::url( array( 'entry' => (int) $r['id'] ) );
				?>
				<tr>
					<?php
					$first = true;
					foreach ( array_keys( $cols ) as $fid ) :
						$v = isset( $vals[ $fid ]['value'] ) ? (string) $vals[ $fid ]['value'] : '';
						$v = wp_html_excerpt( $v, 90, '…' );
						?>
						<td><?php echo $first ? '<a href="' . esc_url( $view ) . '"><strong>' . esc_html( '' !== $v ? $v : '#' . $r['id'] ) . '</strong></a>' : esc_html( $v ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<?php
						$first = false;
					endforeach;
					?>
					<td><?php echo esc_html( get_date_from_gmt( $r['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
					<td>
						<a href="<?php echo esc_url( $view ); ?>"><?php esc_html_e( 'View', 'terra-firma' ); ?></a>
						<?php if ( 'trash' === $f['status'] ) : ?>
							| <a href="<?php echo esc_url( $this->act( 'restore', $r ) ); ?>"><?php esc_html_e( 'Restore', 'terra-firma' ); ?></a>
							| <a style="color:#b32d2e" href="<?php echo esc_url( $this->act( 'delete', $r ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this entry for good?', 'terra-firma' ) ); ?>')"><?php esc_html_e( 'Delete for good', 'terra-firma' ); ?></a>
						<?php else : ?>
							| <a style="color:#b32d2e" href="<?php echo esc_url( $this->act( 'trash', $r ) ); ?>"><?php esc_html_e( 'Trash', 'terra-firma' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $f['paged'],
					'total'   => $pages,
				)
			) . '</div></div>';
		}
	}

	private function act( $do, $row ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=tf_wpf_entry&do=' . $do . '&id=' . (int) $row['id'] . '&form=' . (int) $row['form_id'] ), 'tf_wpf_entry' );
	}

	private function view( $id ) {
		$row = TF_WPF::get( $id );
		if ( ! $row || 'count' === $row['status'] ) {
			echo '<h1>' . esc_html__( 'Entry not found', 'terra-firma' ) . '</h1>';
			return;
		}
		$forms = TF_WPF::forms();
		$back  = self::url( array( 'form' => (int) $row['form_id'] ) );
		$user  = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
		?>
		<h1><?php echo esc_html( sprintf( /* translators: 1: entry id 2: form */ __( 'Entry #%1$d — %2$s', 'terra-firma' ), $row['id'], $forms[ (int) $row['form_id'] ] ?? '#' . $row['form_id'] ) ); ?></h1>
		<p><a href="<?php echo esc_url( $back ); ?>">← <?php esc_html_e( 'All entries', 'terra-firma' ); ?></a></p>
		<div style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="flex:1 1 520px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:18px 22px">
				<input type="hidden" name="action" value="tf_wpf_entry">
				<input type="hidden" name="do" value="save">
				<input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
				<?php wp_nonce_field( 'tf_wpf_entry' ); ?>
				<?php foreach ( $row['fields'] as $fid => $fv ) : ?>
					<p style="margin:0 0 14px">
						<label style="display:block;font-weight:600;margin-bottom:4px" for="tfwf-<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $fv['name'] ? $fv['name'] : '#' . $fid ); ?></label>
						<textarea id="tfwf-<?php echo esc_attr( $fid ); ?>" name="tf_fields[<?php echo esc_attr( $fid ); ?>]" rows="<?php echo max( 1, min( 8, substr_count( (string) $fv['value'], "\n" ) + 1 ) ); ?>" style="width:100%"><?php echo esc_textarea( (string) $fv['value'] ); ?></textarea>
					</p>
				<?php endforeach; ?>
				<button class="button button-primary"><?php esc_html_e( 'Save changes', 'terra-firma' ); ?></button>
			</form>
			<div style="flex:0 1 280px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 18px">
				<p><strong><?php esc_html_e( 'Submitted', 'terra-firma' ); ?></strong><br><?php echo esc_html( get_date_from_gmt( $row['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></p>
				<?php if ( $row['updated'] ) : ?>
					<p><strong><?php esc_html_e( 'Last edited', 'terra-firma' ); ?></strong><br><?php echo esc_html( get_date_from_gmt( $row['updated'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></p>
				<?php endif; ?>
				<p><strong><?php esc_html_e( 'User', 'terra-firma' ); ?></strong><br><?php echo $user ? esc_html( $user->display_name ) : esc_html__( 'Not logged in', 'terra-firma' ); ?></p>
				<p><strong><?php esc_html_e( 'IP address', 'terra-firma' ); ?></strong><br><?php echo esc_html( $row['ip'] ); ?></p>
				<?php if ( $row['source'] ) : ?>
					<p><strong><?php esc_html_e( 'Page', 'terra-firma' ); ?></strong><br><a href="<?php echo esc_url( $row['source'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $row['source'], PHP_URL_PATH ) ? wp_parse_url( $row['source'], PHP_URL_PATH ) : $row['source'] ); ?></a></p>
				<?php endif; ?>
				<p>
					<?php if ( 'trash' === $row['status'] ) : ?>
						<a class="button" href="<?php echo esc_url( $this->act( 'restore', $row ) ); ?>"><?php esc_html_e( 'Restore', 'terra-firma' ); ?></a>
					<?php else : ?>
						<a class="button" href="<?php echo esc_url( $this->act( 'trash', $row ) ); ?>"><?php esc_html_e( 'Move to trash', 'terra-firma' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	public function action() {
		if ( ! current_user_can( TF_WPF::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_wpf_entry' );
		global $wpdb;
		$t    = TF_WPF::table();
		$do   = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$id   = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		$form = isset( $_REQUEST['form'] ) ? absint( $_REQUEST['form'] ) : 0;
		$msg  = '';
		$args = array( 'form' => $form );
		switch ( $do ) {
			case 'save':
				$row = TF_WPF::get( $id );
				if ( $row && 'count' !== $row['status'] ) {
					$in = isset( $_POST['tf_fields'] ) && is_array( $_POST['tf_fields'] ) ? wp_unslash( $_POST['tf_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					foreach ( $row['fields'] as $fid => $fv ) {
						if ( isset( $in[ $fid ] ) ) {
							$row['fields'][ $fid ]['value'] = sanitize_textarea_field( (string) $in[ $fid ] );
						}
					}
					$wpdb->update( $t, array( 'fields' => wp_json_encode( $row['fields'] ), 'email' => substr( TF_WPF::email_of( $row['fields'] ), 0, 190 ), 'updated' => current_time( 'mysql', true ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
					$msg  = 'saved';
					$args = array( 'entry' => $id );
				}
				break;
			case 'trash':
			case 'restore':
				$wpdb->update( $t, array( 'status' => 'trash' === $do ? 'trash' : 'active' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
				$msg = 'trash' === $do ? 'trashed' : 'restored';
				if ( 'restore' === $do ) {
					$args['status'] = 'trash';
				}
				break;
			case 'delete':
				$wpdb->delete( $t, array( 'id' => $id, 'status' => 'trash' ) ); // phpcs:ignore WordPress.DB
				$msg            = 'deleted';
				$args['status'] = 'trash';
				break;
			case 'empty':
				$wpdb->delete( $t, array( 'form_id' => $form, 'status' => 'trash' ) ); // phpcs:ignore WordPress.DB
				$msg = 'emptied';
				break;
		}
		wp_safe_redirect( self::url( $args + array( 'tf_msg' => $msg ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Export                                                              */
	/* ------------------------------------------------------------------ */

	private function xlsx_ok() {
		$file = TF_DIR . 'includes/forms/reports/class-tf-fr-xlsx-writer.php';
		if ( ! class_exists( 'TF_FR_XLSX_Writer' ) && file_exists( $file ) ) {
			require_once $file;
		}
		return class_exists( 'TF_FR_XLSX_Writer' ) && TF_FR_XLSX_Writer::supported();
	}

	public function export() {
		if ( ! current_user_can( TF_WPF::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_wpf_export' );
		global $wpdb;
		$f      = $this->filters();
		$format = isset( $_GET['format'] ) && 'xlsx' === $_GET['format'] && $this->xlsx_ok() ? 'xlsx' : 'csv';
		$t      = TF_WPF::table();
		list( $where, $vals ) = $this->where( $f );
		$rows   = TF_WPF::table_exists() ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY created ASC, id ASC", $vals ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB
		$labels = TF_WPF::field_labels( TF_WPF::form_data( $f['form'] ) );
		// Columns: the form's fields now, plus any that only old entries have.
		foreach ( $rows as $r ) {
			foreach ( (array) json_decode( (string) $r['fields'], true ) as $fid => $fv ) {
				if ( ! isset( $labels[ $fid ] ) ) {
					$labels[ $fid ] = $fv['name'] ?? '#' . $fid;
				}
			}
		}
		$head = array_merge( array( __( 'Entry', 'terra-firma' ), __( 'Submitted', 'terra-firma' ) ), array_values( $labels ), array( __( 'User', 'terra-firma' ), __( 'IP address', 'terra-firma' ), __( 'Page', 'terra-firma' ) ) );
		$data = array();
		foreach ( $rows as $r ) {
			$vals = (array) json_decode( (string) $r['fields'], true );
			$line = array( (int) $r['id'], get_date_from_gmt( $r['created'], 'Y-m-d H:i:s' ) );
			foreach ( array_keys( $labels ) as $fid ) {
				$line[] = isset( $vals[ $fid ]['value'] ) ? (string) $vals[ $fid ]['value'] : '';
			}
			$u      = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
			$line[] = $u ? $u->user_login : '';
			$line[] = $r['ip'];
			$line[] = $r['source'];
			$data[] = $line;
		}
		$forms = TF_WPF::forms();
		$name  = sanitize_file_name( ( $forms[ $f['form'] ] ?? 'form-' . $f['form'] ) . '-entries-' . gmdate( 'Y-m-d' ) );
		if ( 'xlsx' === $format ) {
			$x = new TF_FR_XLSX_Writer( 'Entries' );
			$x->set_columns(
				array_map(
					function ( $l, $i ) {
						return array( 'label' => $l, 'kind' => 0 === $i ? 'number' : ( 1 === $i ? 'datetime' : 'text' ) );
					},
					$head,
					array_keys( $head )
				)
			);
			foreach ( $data as $line ) {
				$x->add_row( $line );
			}
			$tmp = wp_tempnam( 'tf-wpf' );
			$x->save( $tmp );
			nocache_headers();
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.xlsx"' );
			readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $tmp );
			$x->cleanup();
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, $head );
		foreach ( $data as $line ) {
			// Stop spreadsheet apps running formulas typed into a form.
			fputcsv( $out, array_map( function ( $v ) { return is_string( $v ) && preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; }, $line ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}

return new TF_Mod_Wpf_Entries();
