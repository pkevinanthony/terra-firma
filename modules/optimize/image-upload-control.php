<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Image_Upload_Control extends TF_Module {

	public $id       = 'image_upload_control';
	public $category = 'optimize';

	public function title() {
		return __( 'Image Upload Control', 'terra-firma' );
	}

	public function description() {
		return __( 'Shrinks oversized JPG, PNG and WebP uploads to a maximum size, and can convert JPG and PNG to WebP. The original is replaced, so keep your own copies of full-size photos.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'max_width', 'type' => 'number', 'label' => __( 'Maximum width (px)', 'terra-firma' ), 'default' => 1920, 'min' => 0, 'max' => 10000, 'description' => __( '0 = no limit.', 'terra-firma' ) ),
			array( 'key' => 'max_height', 'type' => 'number', 'label' => __( 'Maximum height (px)', 'terra-firma' ), 'default' => 1920, 'min' => 0, 'max' => 10000 ),
			array( 'key' => 'quality', 'type' => 'number', 'label' => __( 'Quality (1–100)', 'terra-firma' ), 'default' => 82, 'min' => 1, 'max' => 100 ),
			array( 'key' => 'webp', 'type' => 'checkbox', 'label' => __( 'Convert JPG and PNG uploads to WebP', 'terra-firma' ), 'default' => false ),
		);
	}

	public function card_extra() {
		if ( $this->get( 'webp', false ) && function_exists( 'wp_image_editor_supports' ) && ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			echo '<p class="description tf-warn">' . esc_html__( 'This server’s image library cannot write WebP, so conversion will be skipped.', 'terra-firma' ) . '</p>';
		}
	}

	public function init() {
		add_filter( 'wp_handle_upload', array( $this, 'process' ), 5 );
		// We already resized, so skip WordPress's own "-scaled" copy for our sizes.
		add_filter( 'big_image_size_threshold', array( $this, 'threshold' ) );
	}

	public function threshold( $threshold ) {
		$w = (int) $this->get( 'max_width', 1920 );
		$h = (int) $this->get( 'max_height', 1920 );
		return ( $w || $h ) ? max( $threshold, $w, $h ) : $threshold;
	}

	public function process( $upload ) {
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return $upload;
		}
		$type = $upload['type'] ?? '';
		if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return $upload;
		}

		$editor = wp_get_image_editor( $upload['file'] );
		if ( is_wp_error( $editor ) ) {
			return $upload;
		}

		$size    = $editor->get_size();
		$max_w   = (int) $this->get( 'max_width', 1920 );
		$max_h   = (int) $this->get( 'max_height', 1920 );
		$resize  = ( $max_w && $size['width'] > $max_w ) || ( $max_h && $size['height'] > $max_h );
		$to_webp = $this->get( 'webp', false ) && 'image/webp' !== $type && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );

		if ( ! $resize && ! $to_webp ) {
			return $upload;
		}

		$editor->set_quality( (int) $this->get( 'quality', 82 ) );
		if ( $resize ) {
			$editor->resize( $max_w ? $max_w : null, $max_h ? $max_h : null, false );
		}

		if ( $to_webp ) {
			$info     = pathinfo( $upload['file'] );
			$new_name = wp_unique_filename( $info['dirname'], $info['filename'] . '.webp' );
			$new_path = $info['dirname'] . '/' . $new_name;
			$saved    = $editor->save( $new_path, 'image/webp' );
			if ( is_wp_error( $saved ) ) {
				return $upload;
			}
			wp_delete_file( $upload['file'] );
			$upload['file'] = $saved['path'];
			$upload['url']  = trailingslashit( dirname( $upload['url'] ) ) . wp_basename( $saved['path'] );
			$upload['type'] = 'image/webp';
		} else {
			$saved = $editor->save( $upload['file'] );
			if ( is_wp_error( $saved ) ) {
				return $upload;
			}
		}
		return $upload;
	}
}

return new TF_Mod_Image_Upload_Control();
