<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Image_Sizes_Panel extends TF_Module {

	public $id       = 'image_sizes_panel';
	public $category = 'content';

	public function title() {
		return __( 'Image Sizes Panel', 'terra-firma' );
	}

	public function description() {
		return __( 'Shows every generated size of an image (thumbnail, medium, large and theme sizes) with dimensions, file size and a copyable link, right in the media details.', 'terra-firma' );
	}

	public function init() {
		add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 20, 2 );
	}

	public function field( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$meta = wp_get_attachment_metadata( $post->ID );
		if ( empty( $meta['sizes'] ) ) {
			return $fields;
		}
		$dir  = trailingslashit( dirname( (string) get_attached_file( $post->ID ) ) );
		$html = '<table class="widefat striped" style="font-size:12px"><tbody>';
		$rows = $meta['sizes'];
		$rows = array( 'full' => array( 'file' => wp_basename( (string) get_attached_file( $post->ID ) ), 'width' => $meta['width'] ?? 0, 'height' => $meta['height'] ?? 0 ) ) + $rows;
		foreach ( $rows as $name => $s ) {
			$src  = wp_get_attachment_image_src( $post->ID, $name );
			$path = $dir . $s['file'];
			$size = file_exists( $path ) ? size_format( filesize( $path ) ) : '';
			$html .= '<tr><td><strong>' . esc_html( $name ) . '</strong></td><td>' . (int) $s['width'] . '×' . (int) $s['height'] . '</td><td>' . esc_html( $size ) . '</td><td>' . ( $src ? '<a href="' . esc_url( $src[0] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'terra-firma' ) . '</a>' : '' ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		$fields['tf_image_sizes'] = array(
			'label' => __( 'Image sizes', 'terra-firma' ),
			'input' => 'html',
			'html'  => $html,
		);
		return $fields;
	}
}

return new TF_Mod_Image_Sizes_Panel();
