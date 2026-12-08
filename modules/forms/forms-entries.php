<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Entries extends TF_Forms_Module {

	public $id   = 'forms_entries';
	public $wide = true;

	const META       = 'tf_revisions';
	const IMPORT_PG  = 'tf_gf_import';
	const IMPORT_OPT = 'tf_gf_import_job_';
	const BATCH      = 100;

	/** Set while restoring, so the restore itself is recorded once with a clear note. */
	private static $note = '';

	/** "X entries changed", shown on the Entries screen after a bulk change. */
	private static $bulk_msg = '';

	public function title() {
		return __( 'Entry Tools', 'terra-firma' );
	}

	public function description() {
		return __( 'Look after Gravity Forms entries: a history of every change with one-click restore, change a field on many entries at once, import entries from a CSV file, and show entries on a calendar by any Date field.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'revisions', 'type' => 'checkbox', 'label' => __( 'Keep a history of changes to entries', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'keep', 'type' => 'number', 'label' => __( 'Changes kept per entry', 'terra-firma' ), 'default' => 50 ),
			array( 'key' => 'bulk', 'type' => 'checkbox', 'label' => __( 'Add “Change a field” to the Entries screen’s bulk actions', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'import', 'type' => 'checkbox', 'label' => __( 'Add Forms → Import Entries (from a CSV file)', 'terra-firma' ), 'default' => true ),
			array(
				'key'         => 's_cal',
				'type'        => 'section',
				'label'       => __( 'Calendars', 'terra-firma' ),
				'description' => __( '[tf_form_calendar form="3" date="5" title="{1} – {4}"] shows a month of entries by the Date field 5, with each entry titled from its answers. Add time="6" to show a Time field, status="all" to include spam, and link="entry" so people who can view entries open them.', 'terra-firma' ),
			),
			array( 'key' => 'cal_public', 'type' => 'text', 'label' => __( 'Forms whose calendar anyone can see (IDs, comma-separated)', 'terra-firma' ), 'default' => '', 'placeholder' => '3, 7', 'description' => __( 'Other forms only show their calendar to people who can view entries.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'History appears in a box on each entry’s page. “Change a field” is in the Entries screen’s Bulk actions menu.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'revisions', true ) ) {
			add_action( 'gform_after_update_entry', array( $this, 'after_admin_update' ), 10, 3 );
			add_action( 'gform_post_update_entry', array( $this, 'after_api_update' ), 10, 2 );
			add_filter( 'gform_entry_detail_meta_boxes', array( $this, 'meta_box' ), 10, 3 );
			add_action( 'admin_post_tf_gf_restore', array( $this, 'restore' ) );
		}
		if ( $this->get( 'bulk', true ) ) {
			add_filter( 'gform_entry_list_bulk_actions', array( $this, 'bulk_actions' ), 10, 2 );
			add_action( 'gform_entry_list_action', array( $this, 'bulk_run' ), 10, 3 );
			add_action( 'admin_footer', array( $this, 'bulk_js' ) );
		}
		if ( $this->get( 'import', true ) ) {
			add_action( 'admin_menu', array( $this, 'import_menu' ), 9999 );
			add_action( 'admin_post_tf_gf_import_upload', array( $this, 'import_upload' ) );
			add_action( 'wp_ajax_tf_gf_import_step', array( $this, 'import_step' ) );
		}
		add_shortcode( 'tf_form_calendar', array( $this, 'calendar' ) );
	}

	private static function can( $cap ) {
		return class_exists( 'GFCommon' ) && GFCommon::current_user_can_any( $cap );
	}

	/* =================== Revisions =================== */

	public function after_admin_update( $form, $entry_id, $original ) {
		$entry = GFAPI::get_entry( $entry_id );
		if ( ! is_wp_error( $entry ) ) {
			$this->record( $form, $original, $entry );
		}
	}

	public function after_api_update( $entry, $original ) {
		$form = GFAPI::get_form( rgar( $entry, 'form_id' ) );
		if ( $form ) {
			$this->record( $form, $original, $entry );
		}
	}

	private function record( $form, $old, $new ) {
		if ( ! is_array( $old ) || ! is_array( $new ) || empty( $new['id'] ) ) {
			return;
		}
		$changes = array();
		foreach ( $form['fields'] as $f ) {
			$ids = is_array( $f->inputs ) && $f->inputs ? wp_list_pluck( $f->inputs, 'id' ) : array( $f->id );
			foreach ( $ids as $id ) {
				$a = (string) rgar( $old, (string) $id );
				$b = (string) rgar( $new, (string) $id );
				if ( $a !== $b ) {
					$changes[ (string) $id ] = array( $a, $b );
				}
			}
		}
		if ( ! $changes ) {
			return;
		}
		$list   = (array) gform_get_meta( $new['id'], self::META );
		$list   = array_values( array_filter( $list, 'is_array' ) );
		$list[] = array(
			't'    => time(),
			'u'    => get_current_user_id(),
			'c'    => $changes,
			'note' => self::$note,
		);
		$keep = max( 5, min( 500, (int) $this->get( 'keep', 50 ) ) );
		gform_update_meta( $new['id'], self::META, array_slice( $list, -$keep ), $form['id'] );
	}

	public function meta_box( $boxes, $entry, $form ) {
		$boxes['tf_revisions'] = array(
			'title'    => __( 'Change history (Terra Firma)', 'terra-firma' ),
			'callback' => array( $this, 'render_box' ),
			'context'  => 'normal',
		);
		return $boxes;
	}

	private function label( $form, $id ) {
		$field = GFAPI::get_field( $form, (int) $id );
		if ( ! $field ) {
			return '#' . $id;
		}
		$label = GFCommon::get_label( $field, false !== strpos( (string) $id, '.' ) ? $id : 0 );
		return wp_strip_all_tags( $label );
	}

	public function render_box( $args ) {
		$entry = $args['entry'];
		$form  = $args['form'];
		$list  = array_reverse( array_values( array_filter( (array) gform_get_meta( $entry['id'], self::META ), 'is_array' ) ) );
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'No changes since this entry was submitted.', 'terra-firma' ) . '</p>';
			return;
		}
		$can = self::can( 'gravityforms_edit_entries' );
		echo '<table class="widefat striped" style="border:0"><thead><tr><th>' . esc_html__( 'When', 'terra-firma' ) . '</th><th>' . esc_html__( 'Who', 'terra-firma' ) . '</th><th>' . esc_html__( 'Changes', 'terra-firma' ) . '</th><th></th></tr></thead><tbody>';
		$n = count( $list );
		foreach ( $list as $i => $rev ) {
			$u     = $rev['u'] ? get_userdata( $rev['u'] ) : null;
			$parts = array();
			foreach ( $rev['c'] as $id => $pair ) {
				$parts[] = '<b>' . esc_html( $this->label( $form, $id ) ) . ':</b> <del>' . esc_html( '' === $pair[0] ? '—' : mb_strimwidth( $pair[0], 0, 120, '…' ) ) . '</del> → <ins style="text-decoration:none;background:#edfaef">' . esc_html( '' === $pair[1] ? '—' : mb_strimwidth( $pair[1], 0, 120, '…' ) ) . '</ins>';
			}
			$index = $n - 1 - $i;
			$btn   = '';
			if ( $can ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=tf_gf_restore&entry=' . (int) $entry['id'] . '&rev=' . $index ), 'tf_gf_restore_' . (int) $entry['id'] );
				$btn = '<a class="button button-small" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Put these fields back to how they were before this change?', 'terra-firma' ) ) ) . ')">' . esc_html__( 'Undo this change', 'terra-firma' ) . '</a>';
			}
			echo '<tr><td style="white-space:nowrap">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $rev['t'] ) ) . ( $rev['note'] ? '<br><span class="description">' . esc_html( $rev['note'] ) . '</span>' : '' ) . '</td><td>' . esc_html( $u ? $u->display_name : __( 'Someone (or the site)', 'terra-firma' ) ) . '</td><td>' . implode( '<br>', $parts ) . '</td><td>' . $btn . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- parts escaped above.
		}
		echo '</tbody></table>';
	}

	public function restore() {
		$eid = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$idx = isset( $_GET['rev'] ) ? absint( $_GET['rev'] ) : -1;
		if ( ! $eid || ! self::can( 'gravityforms_edit_entries' ) || ! check_admin_referer( 'tf_gf_restore_' . $eid ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$entry = GFAPI::get_entry( $eid );
		$list  = array_values( array_filter( (array) gform_get_meta( $eid, self::META ), 'is_array' ) );
		if ( is_wp_error( $entry ) || ! isset( $list[ $idx ] ) ) {
			wp_die( esc_html__( 'That change can’t be found.', 'terra-firma' ) );
		}
		foreach ( $list[ $idx ]['c'] as $id => $pair ) {
			$entry[ (string) $id ] = $pair[0];
		}
		/* translators: %s: date and time */
		self::$note = sprintf( __( 'Undid the change from %s', 'terra-firma' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $list[ $idx ]['t'] ) );
		GFAPI::update_entry( $entry );
		self::$note = '';
		wp_safe_redirect( admin_url( 'admin.php?page=gf_entries&view=entry&id=' . (int) $entry['form_id'] . '&lid=' . $eid ) );
		exit;
	}

	/* =================== Bulk: change a field =================== */

	public function bulk_actions( $actions, $form_id ) {
		if ( self::can( 'gravityforms_edit_entries' ) ) {
			$actions['tf_set_field'] = __( 'Change a field (Terra Firma)', 'terra-firma' );
		}
		return $actions;
	}

	private function editable_fields( $form ) {
		$out = array();
		foreach ( $form['fields'] as $f ) {
			if ( in_array( $f->type, array( 'html', 'section', 'page', 'captcha', 'fileupload', 'password', 'creditcard', 'list', 'signature', 'consent', 'total', 'calculation' ), true ) || $f->displayOnly ) {
				continue;
			}
			if ( is_array( $f->inputs ) && $f->inputs && 'checkbox' !== $f->type ) {
				foreach ( $f->inputs as $in ) {
					if ( empty( $in['isHidden'] ) ) {
						$out[ (string) $in['id'] ] = wp_strip_all_tags( GFCommon::get_label( $f ) . ' – ' . $in['label'] );
					}
				}
			} else {
				$out[ (string) $f->id ] = wp_strip_all_tags( GFCommon::get_label( $f ) );
			}
		}
		return $out;
	}

	public function bulk_js() {
		if ( 'gf_entries' !== rgget( 'page' ) || rgget( 'view' ) || ! self::can( 'gravityforms_edit_entries' ) ) {
			return;
		}
		$fid  = absint( rgget( 'id' ) );
		$form = $fid ? GFAPI::get_form( $fid ) : null;
		if ( ! $form ) {
			$forms = GFAPI::get_forms();
			$form  = $forms ? $forms[0] : null;
		}
		if ( ! $form ) {
			return;
		}
		$fields = $this->editable_fields( $form );
		if ( '' !== self::$bulk_msg ) {
			// Gravity Forms has already drawn its messages by the time list actions run, so add ours to the page here.
			echo '<script>(function(){var n=document.createElement("div");n.className="notice notice-success is-dismissible";n.innerHTML="<p></p>";n.firstChild.textContent=' . wp_json_encode( self::$bulk_msg ) . ';var at=document.getElementById("entry_list_form");if(at){at.parentNode.insertBefore(n,at);}})();</script>';
		}
		$i18n   = array(
			'field' => __( 'Field to change', 'terra-firma' ),
			'value' => __( 'New value (blank clears it). For checkboxes, separate choices with commas.', 'terra-firma' ),
			'go'    => __( 'Change entries', 'terra-firma' ),
			'none'  => __( 'Tick the entries to change first.', 'terra-firma' ),
		);
		?>
		<script>
		(function(){var F=<?php echo wp_json_encode( $fields ); ?>,T=<?php echo wp_json_encode( $i18n ); ?>;var form=document.getElementById('entry_list_form');if(!form){return;}
		form.addEventListener('submit',function(e){var sel=form.querySelector('select[name=action]'),sel2=form.querySelector('select[name=action2]'),act=(sel&&sel.value!=='-1'?sel.value:(sel2?sel2.value:''));if(act!=='tf_set_field'||form.querySelector('[name=tf_set_value]')){return;}
		e.preventDefault();if(!form.querySelector('input[name="entry[]"]:checked')&&!form.querySelector('[name=all_entries][value="1"]')){alert(T.none);return;}
		var d=document.createElement('dialog');d.style.cssText='border:0;border-radius:8px;padding:20px;min-width:340px;box-shadow:0 10px 40px rgba(0,0,0,.3)';var s='<p><label><b>'+T.field+'</b><br><select id="tfbf" style="width:100%">';Object.keys(F).forEach(function(k){var o=document.createElement('option');o.value=k;o.textContent=F[k];s+=o.outerHTML;});
		s+='</select></label></p><p><label><b>'+T.value.split('.')[0]+'</b><br><input id="tfbv" type="text" style="width:100%"></label><br><span class="description">'+T.value.split('. ').slice(1).join('. ')+'</span></p><p><button type="button" class="button button-primary" id="tfbgo">'+T.go+'</button> <button type="button" class="button" id="tfbx">×</button></p>';
		d.innerHTML=s;document.body.appendChild(d);d.showModal();d.querySelector('#tfbx').onclick=function(){d.close();d.remove();};
		d.querySelector('#tfbgo').onclick=function(){['tf_set_field','tf_set_value'].forEach(function(n,i){var h=document.createElement('input');h.type='hidden';h.name=n;h.value=d.querySelector(i?'#tfbv':'#tfbf').value;form.appendChild(h);});d.close();d.remove();form.requestSubmit?form.requestSubmit():form.submit();};},true);})();
		</script>
		<?php
	}

	public function bulk_run( $action, $entries, $form_id ) {
		if ( 'tf_set_field' !== $action || ! self::can( 'gravityforms_edit_entries' ) ) {
			return;
		}
		// Gravity Forms checks its own nonce before running list actions.
		$form  = GFAPI::get_form( $form_id );
		$key   = isset( $_POST['tf_set_field'] ) ? sanitize_text_field( wp_unslash( $_POST['tf_set_field'] ) ) : '';
		$value = isset( $_POST['tf_set_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tf_set_value'] ) ) : '';
		if ( ! $form || ! isset( $this->editable_fields( $form )[ $key ] ) ) {
			return;
		}
		$field = GFAPI::get_field( $form, (int) $key );
		$done  = 0;
		/* translators: %s: field label */
		self::$note = sprintf( __( 'Bulk change of %s', 'terra-firma' ), $this->editable_fields( $form )[ $key ] );
		foreach ( (array) $entries as $eid ) {
			$entry = GFAPI::get_entry( (int) $eid );
			if ( is_wp_error( $entry ) || (int) $entry['form_id'] !== (int) $form_id ) {
				continue;
			}
			if ( 'checkbox' === $field->type ) {
				$want = array_map( 'strtolower', array_map( 'trim', explode( ',', $value ) ) );
				foreach ( $field->inputs as $n => $in ) {
					$c                              = $field->choices[ $n ];
					$entry[ (string) $in['id'] ] = in_array( strtolower( $c['value'] ), $want, true ) || in_array( strtolower( $c['text'] ), $want, true ) ? $c['value'] : '';
				}
			} else {
				$entry[ $key ] = $value;
			}
			if ( true === GFAPI::update_entry( $entry ) ) {
				$done++;
			}
		}
		self::$note = '';
		/* translators: %d: number of entries */
		self::$bulk_msg = sprintf( _n( '%d entry changed.', '%d entries changed.', $done, 'terra-firma' ), $done );
	}

	/* =================== CSV import =================== */

	public function import_menu() {
		if ( ! class_exists( 'GFCommon' ) ) {
			return;
		}
		$cap = GFCommon::current_user_can_any( 'gform_full_access' ) ? 'gform_full_access' : 'gravityforms_edit_entries';
		add_submenu_page( 'gf_edit_forms', __( 'Import Entries', 'terra-firma' ), __( 'Import Entries', 'terra-firma' ), $cap, self::IMPORT_PG, array( $this, 'import_page' ) );
	}

	private function job_key() {
		return self::IMPORT_OPT . get_current_user_id();
	}

	private function read_csv_head( $path ) {
		$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return array();
		}
		$first = fgets( $fh );
		$delim = substr_count( (string) $first, ';' ) > substr_count( (string) $first, ',' ) ? ';' : ( substr_count( (string) $first, "\t" ) > substr_count( (string) $first, ',' ) ? "\t" : ',' );
		rewind( $fh );
		$head = fgetcsv( $fh, 0, $delim );
		$rows = 0;
		while ( false !== fgetcsv( $fh, 0, $delim ) ) {
			$rows++;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $head && isset( $head[0] ) ) {
			$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $head[0] );
		}
		return array( (array) $head, $delim, $rows );
	}

	public function import_page() {
		if ( ! self::can( 'gravityforms_edit_entries' ) ) {
			return;
		}
		$job = get_option( $this->job_key() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Import Entries', 'terra-firma' ) . '</h1>';
		if ( is_array( $job ) && ! empty( $job['path'] ) && file_exists( $job['path'] ) ) {
			$form = GFAPI::get_form( $job['form'] );
			list( $head, , $rows ) = $this->read_csv_head( $job['path'] );
			$fields = array( '' => __( '— skip this column —', 'terra-firma' ), 'date_created' => __( 'Date submitted', 'terra-firma' ) ) + $this->editable_fields( $form );
			/* translators: 1: number of rows, 2: form title */
			echo '<p>' . esc_html( sprintf( __( '%1$d rows to import into “%2$s”. Match each column to a field:', 'terra-firma' ), $rows, $form['title'] ) ) . '</p>';
			echo '<form id="tf-imp"><table class="widefat striped" style="max-width:820px"><thead><tr><th>' . esc_html__( 'Column in the file', 'terra-firma' ) . '</th><th>' . esc_html__( 'Field', 'terra-firma' ) . '</th></tr></thead><tbody>';
			foreach ( $head as $i => $h ) {
				$guess = '';
				foreach ( $fields as $k => $l ) {
					if ( '' !== $k && 0 === strcasecmp( trim( $l ), trim( $h ) ) ) {
						$guess = $k;
					}
				}
				echo '<tr><td>' . esc_html( $h ) . '</td><td><select name="map[' . (int) $i . ']">';
				foreach ( $fields as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '" ' . selected( $guess, (string) $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select></td></tr>';
			}
			echo '</tbody></table><p><label><input type="checkbox" name="notify" value="1"> ' . esc_html__( 'Send the form’s notifications for each imported entry', 'terra-firma' ) . '</label></p>';
			echo '<p><button class="button button-primary" type="submit">' . esc_html__( 'Import', 'terra-firma' ) . '</button> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=tf_gf_import_step&cancel=1' ), 'tf_gf_import' ) ) . '">' . esc_html__( 'Cancel', 'terra-firma' ) . '</a></p><p id="tf-imp-status" role="status"></p></form>';
			?>
			<script>
			(function(){var f=document.getElementById('tf-imp'),st=document.getElementById('tf-imp-status');f.addEventListener('submit',function(e){e.preventDefault();f.querySelector('button[type=submit]').disabled=true;var base=new FormData(f);base.append('action','tf_gf_import_step');base.append('_wpnonce',<?php echo wp_json_encode( wp_create_nonce( 'tf_gf_import' ) ); ?>);
			(function step(offset){var fd=new FormData();base.forEach(function(v,k){fd.append(k,v);});fd.append('offset',offset);fetch(ajaxurl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){if(!j.success){st.textContent=(j.data&&j.data.message)||'Error';return;}
			st.textContent=j.data.message;if(!j.data.done){step(j.data.offset);}}).catch(function(){st.textContent='Error';});})(0);});})();
			</script>
			<?php
			echo '</div>';
			return;
		}
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tf_gf_import_upload">' . wp_nonce_field( 'tf_gf_import', '_wpnonce', true, false );
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Into form', 'terra-firma' ) . '</th><td><select name="form" required><option value="">—</option>';
		foreach ( GFAPI::get_forms() as $f ) {
			echo '<option value="' . (int) $f['id'] . '">' . esc_html( $f['title'] ) . '</option>';
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'CSV file', 'terra-firma' ) . '</th><td><input type="file" name="csv" accept=".csv,text/csv" required><p class="description">' . esc_html__( 'The first row must hold column names. Comma, semicolon and tab separated files all work.', 'terra-firma' ) . '</p></td></tr></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Next: match columns', 'terra-firma' ) . '</button></p></form></div>';
	}

	public function import_upload() {
		if ( ! self::can( 'gravityforms_edit_entries' ) || ! check_admin_referer( 'tf_gf_import' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$fid = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		if ( ! $fid || ! GFAPI::get_form( $fid ) || empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_die( esc_html__( 'Choose a form and a CSV file.', 'terra-firma' ) );
		}
		$dir = trailingslashit( get_temp_dir() ) . 'tf-gf-import';
		wp_mkdir_p( $dir );
		$path = $dir . '/' . wp_generate_password( 20, false ) . '.csv';
		if ( ! move_uploaded_file( $_FILES['csv']['tmp_name'], $path ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_die( esc_html__( 'The file couldn’t be saved.', 'terra-firma' ) );
		}
		update_option(
			$this->job_key(),
			array(
				'form' => $fid,
				'path' => $path,
				'done' => 0,
			),
			false
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::IMPORT_PG ) );
		exit;
	}

	private function clear_job( $job ) {
		if ( is_array( $job ) && ! empty( $job['path'] ) ) {
			wp_delete_file( $job['path'] );
		}
		delete_option( $this->job_key() );
	}

	public function import_step() {
		if ( ! self::can( 'gravityforms_edit_entries' ) || ! check_ajax_referer( 'tf_gf_import', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'terra-firma' ) ) );
		}
		$job = get_option( $this->job_key() );
		if ( isset( $_GET['cancel'] ) ) {
			$this->clear_job( $job );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::IMPORT_PG ) );
			exit;
		}
		if ( ! is_array( $job ) || empty( $job['path'] ) || ! file_exists( $job['path'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to import. Upload the file again.', 'terra-firma' ) ) );
		}
		$form   = GFAPI::get_form( $job['form'] );
		$map    = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['map'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$valid  = $this->editable_fields( $form );
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$notify = ! empty( $_POST['notify'] );
		list( , $delim, $total ) = $this->read_csv_head( $job['path'] );
		$fh = fopen( $job['path'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fgetcsv( $fh, 0, $delim ); // Header.
		for ( $i = 0; $i < $offset; $i++ ) {
			fgetcsv( $fh, 0, $delim );
		}
		$added = 0;
		$n     = 0;
		while ( $n < self::BATCH && false !== ( $row = fgetcsv( $fh, 0, $delim ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$n++;
			$entry = array(
				'form_id' => $form['id'],
				'status'  => 'active',
			);
			foreach ( $map as $col => $key ) {
				if ( '' === $key || ! isset( $row[ $col ] ) ) {
					continue;
				}
				$v = trim( (string) $row[ $col ] );
				if ( 'date_created' === $key ) {
					$ts = strtotime( $v );
					if ( $ts ) {
						$entry['date_created'] = get_gmt_from_date( gmdate( 'Y-m-d H:i:s', $ts ) );
					}
					continue;
				}
				if ( ! isset( $valid[ $key ] ) ) {
					continue;
				}
				$field = GFAPI::get_field( $form, (int) $key );
				if ( $field && 'checkbox' === $field->type ) {
					$want = array_map( 'strtolower', array_map( 'trim', explode( ',', $v ) ) );
					foreach ( $field->inputs as $k => $in ) {
						$c = $field->choices[ $k ];
						if ( in_array( strtolower( $c['value'] ), $want, true ) || in_array( strtolower( $c['text'] ), $want, true ) ) {
							$entry[ (string) $in['id'] ] = $c['value'];
						}
					}
				} elseif ( $field && 'date' === $field->type && '' !== $v && strtotime( $v ) ) {
					$entry[ $key ] = gmdate( 'Y-m-d', strtotime( $v ) );
				} else {
					$entry[ $key ] = $v;
				}
			}
			$id = GFAPI::add_entry( $entry );
			if ( ! is_wp_error( $id ) ) {
				$added++;
				if ( $notify ) {
					GFAPI::send_notifications( $form, GFAPI::get_entry( $id ) );
				}
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$offset      += $n;
		$job['done']  = (int) $job['done'] + $added;
		$done         = $offset >= $total || 0 === $n;
		if ( $done ) {
			$this->clear_job( $job );
		} else {
			update_option( $this->job_key(), $job, false );
		}
		wp_send_json_success(
			array(
				'offset'  => $offset,
				'done'    => $done,
				/* translators: 1: imported, 2: rows read, 3: total rows */
				'message' => $done ? sprintf( __( 'Finished: %1$d entries imported from %3$d rows.', 'terra-firma' ), $job['done'], $offset, $total ) : sprintf( __( 'Imported %1$d so far (%2$d of %3$d rows)…', 'terra-firma' ), $job['done'], $offset, $total ),
			)
		);
	}

	/* =================== Calendar =================== */

	public function calendar( $atts ) {
		$a   = shortcode_atts(
			array(
				'form'   => 0,
				'date'   => '',
				'time'   => '',
				'title'  => '',
				'status' => 'active',
				'link'   => '',
			),
			$atts,
			'tf_form_calendar'
		);
		$fid = absint( $a['form'] );
		$did = absint( $a['date'] );
		if ( ! $fid || ! $did ) {
			return '';
		}
		$public = array_filter( array_map( 'intval', preg_split( '/[\s,]+/', (string) $this->get( 'cal_public', '' ) ) ) );
		$staff  = self::can( 'gravityforms_view_entries' );
		if ( ! $staff && ! in_array( $fid, $public, true ) ) {
			return '';
		}
		$form = GFAPI::get_form( $fid );
		if ( ! $form ) {
			return '';
		}
		$tz    = wp_timezone();
		$param = 'tfcal' . $fid;
		$month = isset( $_GET[ $param ] ) && preg_match( '/^\d{4}-\d{2}$/', wp_unslash( $_GET[ $param ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) : wp_date( 'Y-m' ); // phpcs:ignore WordPress.Security.NonceVerification
		$first = new DateTimeImmutable( $month . '-01', $tz );
		$days  = (int) $first->format( 't' );
		$crit  = array(
			'status'        => 'all' === $a['status'] && $staff ? null : 'active',
			'field_filters' => array(
				array(
					'key'      => (string) $did,
					'operator' => 'like',
					'value'    => $first->format( 'Y-m-' ) . '%',
				),
			),
		);
		if ( null === $crit['status'] ) {
			unset( $crit['status'] );
		}
		$entries = GFAPI::get_entries( $fid, $crit, array( 'key' => (string) $did, 'direction' => 'ASC' ), array( 'offset' => 0, 'page_size' => 500 ) );
		$by_day  = array();
		foreach ( is_wp_error( $entries ) ? array() : $entries as $e ) {
			$d = (string) rgar( $e, (string) $did );
			if ( ! preg_match( '/^\d{4}-\d{2}-(\d{2})$/', $d, $m ) ) {
				continue;
			}
			$tpl   = '' !== $a['title'] ? $a['title'] : '#{id}';
			$title = preg_replace_callback(
				'/\{(id|\d+(?:\.\d+)?)\}/',
				function ( $mm ) use ( $e ) {
					return TF_GF_Expr::clean( rgar( $e, $mm[1] ) );
				},
				$tpl
			);
			$time  = '' !== $a['time'] ? (string) rgar( $e, (string) absint( $a['time'] ) ) : '';
			$by_day[ (int) $m[1] ][] = array(
				'title' => trim( $title ),
				'time'  => $time,
				'url'   => $staff && 'entry' === $a['link'] ? admin_url( 'admin.php?page=gf_entries&view=entry&id=' . $fid . '&lid=' . (int) $e['id'] ) : '',
			);
		}
		$base  = remove_query_arg( $param );
		$prev  = add_query_arg( $param, $first->modify( '-1 month' )->format( 'Y-m' ), $base );
		$next  = add_query_arg( $param, $first->modify( '+1 month' )->format( 'Y-m' ), $base );
		$start = (int) get_option( 'start_of_week', 1 );
		$lead  = ( (int) $first->format( 'w' ) - $start + 7 ) % 7;
		$today = wp_date( 'Y-m-d' );
		$acc   = (string) TF_Settings::get_value( 'forms_reports', 'color_accent', '#2b44c4' );
		$acc   = sanitize_hex_color( $acc ) ? $acc : '#2b44c4';
		$html  = '<div class="tf-cal" id="tf-cal-' . $fid . '" style="--tf-acc:' . esc_attr( $acc ) . '">';
		$html .= '<div class="tf-cal__head"><a href="' . esc_url( $prev ) . '#tf-cal-' . $fid . '" aria-label="' . esc_attr__( 'Previous month', 'terra-firma' ) . '">‹</a><h3>' . esc_html( wp_date( 'F Y', $first->getTimestamp() ) ) . '</h3><a href="' . esc_url( $next ) . '#tf-cal-' . $fid . '" aria-label="' . esc_attr__( 'Next month', 'terra-firma' ) . '">›</a></div>';
		$html .= '<div class="tf-cal__grid" role="grid">';
		for ( $i = 0; $i < 7; $i++ ) {
			$html .= '<div class="tf-cal__dow" role="columnheader">' . esc_html( $GLOBALS['wp_locale']->get_weekday_abbrev( $GLOBALS['wp_locale']->get_weekday( ( $start + $i ) % 7 ) ) ) . '</div>';
		}
		for ( $i = 0; $i < $lead; $i++ ) {
			$html .= '<div class="tf-cal__day is-empty"></div>';
		}
		for ( $d = 1; $d <= $days; $d++ ) {
			$ymd   = $first->format( 'Y-m-' ) . sprintf( '%02d', $d );
			$html .= '<div class="tf-cal__day' . ( $ymd === $today ? ' is-today' : '' ) . '" role="gridcell"><span class="tf-cal__n">' . $d . '</span>';
			foreach ( isset( $by_day[ $d ] ) ? $by_day[ $d ] : array() as $ev ) {
				$label = ( '' !== $ev['time'] ? $ev['time'] . ' ' : '' ) . $ev['title'];
				$html .= $ev['url'] ? '<a class="tf-cal__ev" href="' . esc_url( $ev['url'] ) . '">' . esc_html( $label ) . '</a>' : '<span class="tf-cal__ev">' . esc_html( $label ) . '</span>';
			}
			$html .= '</div>';
		}
		$html .= '</div></div>';
		static $css = false;
		if ( ! $css ) {
			$css   = true;
			$html .= '<style>.tf-cal{margin:1em 0}.tf-cal__head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.5em}.tf-cal__head h3{margin:0}.tf-cal__head a{text-decoration:none;font-size:1.6em;padding:0 .4em}.tf-cal__grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px}.tf-cal__dow{font-size:.8em;text-align:center;opacity:.7;padding:4px 0}.tf-cal__day{min-height:84px;border:1px solid rgba(0,0,0,.08);border-radius:4px;padding:4px;font-size:.85em;overflow:hidden}.tf-cal__day.is-empty{border:0}.tf-cal__day.is-today{outline:2px solid var(--tf-acc)}.tf-cal__n{display:block;font-weight:600;margin-bottom:2px}.tf-cal__ev{display:block;margin:2px 0;padding:2px 4px;border-radius:3px;background:var(--tf-acc);color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-decoration:none}@media (max-width:600px){.tf-cal__day{min-height:56px}.tf-cal__ev{font-size:.75em}}</style>';
		}
		return $html;
	}
}

return new TF_Mod_Forms_Entries();
