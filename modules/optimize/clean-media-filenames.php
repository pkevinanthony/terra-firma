<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Clean_Media_Filenames extends TF_Module {

	public $id       = 'clean_media_filenames';
	public $category = 'optimize';

	public function title() {
		return __( 'Clean Media Filenames', 'terra-firma' );
	}

	public function description() {
		return __( 'Uploaded files get tidy names: lowercase, accents removed, spaces and underscores turned into dashes. “Café Menu_2026 FINAL.JPG” becomes “cafe-menu-2026-final.jpg”.', 'terra-firma' );
	}

	public function init() {
		add_filter( 'sanitize_file_name', array( $this, 'clean' ), 10, 2 );
	}

	public function clean( $filename, $raw ) {
		$info = pathinfo( $filename );
		$ext  = isset( $info['extension'] ) ? '.' . strtolower( $info['extension'] ) : '';
		$name = isset( $info['filename'] ) ? $info['filename'] : $filename;

		$name = remove_accents( $name );
		$name = strtolower( $name );
		$name = preg_replace( '/[\s_.]+/', '-', $name );
		$name = preg_replace( '/[^a-z0-9-]/', '', $name );
		$name = trim( preg_replace( '/-+/', '-', $name ), '-' );

		if ( '' === $name ) {
			$name = 'file-' . gmdate( 'Ymd-His' );
		}
		return $name . $ext;
	}
}

return new TF_Mod_Clean_Media_Filenames();
