<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Files extends TF_Forms_Module {

	public $id = 'forms_files';

	public function title() {
		return __( 'Form File Uploads', 'terra-firma' );
	}

	public function description() {
		return __( 'Rename files uploaded through Gravity Forms using the visitor’s answers (for example “Smith-invoice-1042.pdf”), and copy uploads into the Media Library so you can use them on the site.', 'terra-firma' );
	}

	public function fields() {
		return array();
	}

	protected function card_note() {
		return __( 'Set these per File Upload field: open the field, then the Advanced tab.', 'terra-firma' );
	}

	protected function hooks() {
		TF_GF::field_setting( 'tfRenameTo', array( 'label' => __( 'Rename uploaded files to (Terra Firma)', 'terra-firma' ), 'types' => array( 'fileupload' ), 'placeholder' => '{Name (Last):1.6}-{filename}', 'help' => __( 'Use merge tags, {filename} for the original name and {entry_id}. The file extension is kept.', 'terra-firma' ) ) );
		TF_GF::field_setting( 'tfToMedia', array( 'label' => __( 'Also add uploads to the Media Library (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'fileupload' ) ) );
		add_filter( 'gform_entry_post_save', array( $this, 'process' ), 8, 2 );
	}

	private function url_to_path( $url, $entry_id ) {
		if ( method_exists( 'GFFormsModel', 'get_physical_file_path' ) ) {
			$p = GFFormsModel::get_physical_file_path( $url, $entry_id );
			if ( $p && file_exists( $p ) ) {
				return $p;
			}
		}
		$up = wp_get_upload_dir();
		$u  = preg_replace( '#^https?:#', '', $url );
		$b  = preg_replace( '#^https?:#', '', $up['baseurl'] );
		if ( 0 === strpos( $u, $b ) ) {
			$p = $up['basedir'] . substr( $u, strlen( $b ) );
			if ( file_exists( $p ) ) {
				return $p;
			}
		}
		return '';
	}

	public function process( $entry, $form ) {
		if ( ! is_array( $entry ) || empty( $entry['id'] ) || 'spam' === rgar( $entry, 'status' ) ) {
			return $entry;
		}
		foreach ( $form['fields'] as $f ) {
			if ( 'fileupload' !== $f->type ) {
				continue;
			}
			$tpl   = trim( (string) TF_GF::prop( $f, 'tfRenameTo', '' ) );
			$media = (bool) TF_GF::prop( $f, 'tfToMedia', false );
			$raw   = (string) rgar( $entry, (string) $f->id );
			if ( ( '' === $tpl && ! $media ) || '' === $raw ) {
				continue;
			}
			$multi = (bool) $f->multipleFiles;
			$urls  = $multi ? json_decode( $raw, true ) : array( $raw );
			if ( ! is_array( $urls ) ) {
				continue;
			}
			$changed = false;
			$ids     = array();
			foreach ( $urls as $i => $url ) {
				$path = $this->url_to_path( $url, $entry['id'] );
				if ( ! $path ) {
					continue;
				}
				if ( '' !== $tpl ) {
					$new = $this->rename( $path, $tpl, $form, $entry, $i, count( $urls ) );
					if ( $new ) {
						$urls[ $i ] = trailingslashit( dirname( $url ) ) . rawurlencode( basename( $new ) );
						$path       = $new;
						$changed    = true;
					}
				}
				if ( $media ) {
					$id = $this->to_media( $path );
					if ( $id ) {
						$ids[] = $id;
					}
				}
			}
			if ( $changed ) {
				$value = $multi ? wp_json_encode( array_values( $urls ) ) : $urls[0];
				GFAPI::update_entry_field( $entry['id'], $f->id, $value );
				$entry[ (string) $f->id ] = $value;
			}
			if ( $ids ) {
				gform_update_meta( $entry['id'], 'tf_media_' . $f->id, implode( ',', $ids ) );
			}
		}
		return $entry;
	}

	private function rename( $path, $tpl, $form, $entry, $index, $total ) {
		$info = pathinfo( $path );
		$ext  = isset( $info['extension'] ) ? '.' . strtolower( $info['extension'] ) : '';
		$name = str_replace( array( '{filename}', '{entry_id}' ), array( $info['filename'], $entry['id'] ), $tpl );
		$name = GFCommon::replace_variables( $name, $form, $entry, false, false, false, 'text' );
		$name = sanitize_file_name( remove_accents( wp_strip_all_tags( $name ) ) );
		$name = trim( preg_replace( '/\.+/', '-', $name ), '-_ ' );
		if ( '' === $name ) {
			return '';
		}
		if ( $total > 1 ) {
			$name .= '-' . ( $index + 1 );
		}
		$name = substr( $name, 0, 120 );
		if ( $name . $ext === $info['basename'] ) {
			return '';
		}
		$target = wp_unique_filename( $info['dirname'], $name . $ext );
		$dest   = trailingslashit( $info['dirname'] ) . $target;
		return @rename( $path, $dest ) ? $dest : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}

	private function to_media( $path ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( basename( $path ) );
		if ( ! $tmp || ! @copy( $path, $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return 0;
		}
		$id = media_handle_sideload(
			array(
				'name'     => basename( $path ),
				'tmp_name' => $tmp,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}
}

return new TF_Mod_Forms_Files();
