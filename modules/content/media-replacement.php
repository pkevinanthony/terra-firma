<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Media_Replacement extends TF_Module {

	public $id       = 'media_replacement';
	public $category = 'content';

	const PAGE = 'tf-replace-media';

	public function title() {
		return __( 'Media Replacement', 'terra-firma' );
	}

	public function description() {
		return __( 'Replace a media file with a new upload of the same type while keeping its ID, URL and every place it is used.', 'terra-firma' );
	}

	public function init() {
		add_filter( 'media_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'edit_field' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'page' ) );
		add_action( 'admin_head', array( $this, 'hide_page' ) ); // After the access check; earlier makes the page unreachable.
		add_action( 'admin_post_tf_replace_media', array( $this, 'handle' ) );
	}

	private function url( $id ) {
		return admin_url( 'upload.php?page=' . self::PAGE . '&attachment_id=' . (int) $id );
	}

	public function row_action( $actions, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$actions['tf_replace'] = '<a href="' . esc_url( $this->url( $post->ID ) ) . '">' . esc_html__( 'Replace file', 'terra-firma' ) . '</a>';
		}
		return $actions;
	}

	public function edit_field( $fields, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$fields['tf_replace'] = array(
				'label' => __( 'Replace file', 'terra-firma' ),
				'input' => 'html',
				'html'  => '<a class="button" href="' . esc_url( $this->url( $post->ID ) ) . '">' . esc_html__( 'Upload a replacement', 'terra-firma' ) . '</a>',
			);
		}
		return $fields;
	}

	public function page() {
		add_submenu_page( 'upload.php', __( 'Replace Media', 'terra-firma' ), __( 'Replace Media', 'terra-firma' ), 'upload_files', self::PAGE, array( $this, 'render' ) );
	}

	public function hide_page() {
		remove_submenu_page( 'upload.php', self::PAGE );
	}

	public function render() {
		$id   = isset( $_GET['attachment_id'] ) ? (int) $_GET['attachment_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Media item not found.', 'terra-firma' ) . '</p></div>';
			return;
		}
		$file = get_attached_file( $id );
		$err  = isset( $_GET['tf_err'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_err'] ) ) : ''; // phpcs:ignore
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Replace Media File', 'terra-firma' ); ?></h1>
			<?php if ( $err ) : ?>
				<div class="notice notice-error tf-keep"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>
			<p>
				<?php esc_html_e( 'Current file:', 'terra-firma' ); ?>
				<code><?php echo esc_html( wp_basename( (string) $file ) ); ?></code>
				(<?php echo esc_html( $post->post_mime_type ); ?>)
			</p>
			<p><?php echo wp_get_attachment_image( $id, 'medium' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="tf_replace_media" />
				<input type="hidden" name="attachment_id" value="<?php echo (int) $id; ?>" />
				<?php wp_nonce_field( 'tf_replace_media_' . $id ); ?>
				<p><input type="file" name="tf_file" required /></p>
				<p class="description"><?php esc_html_e( 'The new file must be the same type. The file name and URL stay the same; browsers may show the old version until their cache clears.', 'terra-firma' ); ?></p>
				<?php submit_button( __( 'Replace file', 'terra-firma' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function handle() {
		$id = isset( $_POST['attachment_id'] ) ? (int) $_POST['attachment_id'] : 0;
		check_admin_referer( 'tf_replace_media_' . $id );

		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}

		$fail = function ( $msg ) use ( $id ) {
			wp_safe_redirect( add_query_arg( 'tf_err', rawurlencode( $msg ), $this->url( $id ) ) );
			exit;
		};

		if ( empty( $_FILES['tf_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['tf_file']['tmp_name'] ) ) { // phpcs:ignore
			$fail( __( 'No file was uploaded.', 'terra-firma' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$name  = sanitize_file_name( wp_unslash( $_FILES['tf_file']['name'] ) ); // phpcs:ignore
		$check = wp_check_filetype_and_ext( $_FILES['tf_file']['tmp_name'], $name ); // phpcs:ignore
		if ( empty( $check['type'] ) || $check['type'] !== $post->post_mime_type ) {
			$fail( sprintf( /* translators: %s: mime type */ __( 'The replacement must be a %s file.', 'terra-firma' ), $post->post_mime_type ) );
		}

		$current = get_attached_file( $id );
		// Write to the unscaled original path so WordPress can regenerate a clean "-scaled" copy.
		$target = function_exists( 'wp_get_original_image_path' ) && wp_attachment_is_image( $id ) ? wp_get_original_image_path( $id ) : $current;
		if ( ! $target ) {
			$fail( __( 'The original file path could not be found.', 'terra-firma' ) );
		}

		// Let other filters (e.g. SVG sanitization) see the upload.
		$prefiltered = apply_filters(
			'wp_handle_upload_prefilter',
			array(
				'name'     => $name,
				'type'     => $check['type'],
				'tmp_name' => $_FILES['tf_file']['tmp_name'], // phpcs:ignore
				'error'    => 0,
				'size'     => (int) $_FILES['tf_file']['size'], // phpcs:ignore
			)
		);
		if ( ! empty( $prefiltered['error'] ) ) {
			$fail( (string) $prefiltered['error'] );
		}

		// Remove old generated sizes.
		$meta = wp_get_attachment_metadata( $id );
		if ( ! empty( $meta['sizes'] ) ) {
			$dir = dirname( $target );
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					wp_delete_file( $dir . '/' . $size['file'] );
				}
			}
		}
		if ( $current && $current !== $target ) {
			wp_delete_file( $current );
		}

		if ( ! move_uploaded_file( $_FILES['tf_file']['tmp_name'], $target ) ) { // phpcs:ignore
			$fail( __( 'Could not write the new file.', 'terra-firma' ) );
		}
		$stat  = stat( dirname( $target ) );
		$perms = $stat['mode'] & 0000666;
		chmod( $target, $perms ); // phpcs:ignore

		update_attached_file( $id, $target );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $target ) );
		wp_update_post(
			array(
				'ID'                => $id,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', true ),
			)
		);
		clean_post_cache( $id );

		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
}

return new TF_Mod_Media_Replacement();
