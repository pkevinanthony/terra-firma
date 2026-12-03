<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Local_Avatar extends TF_Module {

	public $id       = 'local_avatar';
	public $category = 'login';

	const META = 'tf_avatar_id';

	public function title() {
		return __( 'Local User Avatars', 'terra-firma' );
	}

	public function description() {
		return __( 'Users can pick a profile picture from the Media Library instead of using Gravatar.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'no_gravatar', 'type' => 'checkbox', 'label' => __( 'Never contact Gravatar (users without a local picture get the default silhouette)', 'terra-firma' ), 'default' => false ),
		);
	}

	public function init() {
		add_action( 'show_user_profile', array( $this, 'field' ), 1 );
		add_action( 'edit_user_profile', array( $this, 'field' ), 1 );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
		add_filter( 'pre_get_avatar_data', array( $this, 'avatar' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( $hook ) {
		if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
	}

	public function field( $user ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$id  = (int) get_user_meta( $user->ID, self::META, true );
		$src = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		wp_nonce_field( 'tf_avatar_' . $user->ID, 'tf_avatar_nonce' );
		?>
		<h2><?php esc_html_e( 'Profile picture', 'terra-firma' ); ?></h2>
		<table class="form-table" role="presentation"><tr><th><?php esc_html_e( 'Picture', 'terra-firma' ); ?></th><td>
			<img id="tf-avatar-preview" src="<?php echo esc_url( (string) $src ); ?>" style="width:96px;height:96px;border-radius:50%;object-fit:cover;<?php echo $src ? '' : 'display:none'; ?>" alt="" />
			<input type="hidden" name="tf_avatar_id" id="tf-avatar-id" value="<?php echo (int) $id; ?>" />
			<p>
				<button type="button" class="button" id="tf-avatar-pick"><?php esc_html_e( 'Choose picture', 'terra-firma' ); ?></button>
				<button type="button" class="button-link button-link-delete" id="tf-avatar-remove" <?php echo $id ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Remove', 'terra-firma' ); ?></button>
			</p>
		</td></tr></table>
		<script>
		jQuery( function ( $ ) {
			var frame;
			$( '#tf-avatar-pick' ).on( 'click', function ( e ) {
				e.preventDefault();
				frame = frame || wp.media( { title: <?php echo wp_json_encode( __( 'Choose profile picture', 'terra-firma' ) ); ?>, library: { type: 'image' }, multiple: false } );
				frame.off( 'select' ).on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					$( '#tf-avatar-id' ).val( a.id );
					$( '#tf-avatar-preview' ).attr( 'src', ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url ) ).show();
					$( '#tf-avatar-remove' ).show();
				} );
				frame.open();
			} );
			$( '#tf-avatar-remove' ).on( 'click', function () {
				$( '#tf-avatar-id' ).val( '' );
				$( '#tf-avatar-preview' ).hide();
				$( this ).hide();
			} );
		} );
		</script>
		<?php
	}

	public function save( $user_id ) {
		if ( ! isset( $_POST['tf_avatar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_avatar_nonce'] ) ), 'tf_avatar_' . $user_id ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$id = isset( $_POST['tf_avatar_id'] ) ? (int) $_POST['tf_avatar_id'] : 0;
		if ( $id && wp_attachment_is_image( $id ) ) {
			update_user_meta( $user_id, self::META, $id );
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}

	private function user_id( $id_or_email ) {
		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}
		if ( $id_or_email instanceof WP_User ) {
			return $id_or_email->ID;
		}
		if ( $id_or_email instanceof WP_Post ) {
			return (int) $id_or_email->post_author;
		}
		if ( $id_or_email instanceof WP_Comment ) {
			return (int) $id_or_email->user_id;
		}
		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$u = get_user_by( 'email', $id_or_email );
			return $u ? $u->ID : 0;
		}
		return 0;
	}

	public function avatar( $args, $id_or_email ) {
		$uid = $this->user_id( $id_or_email );
		$att = $uid ? (int) get_user_meta( $uid, self::META, true ) : 0;
		if ( $att ) {
			$size = (int) ( $args['size'] ?? 96 );
			$src  = wp_get_attachment_image_src( $att, array( $size * 2, $size * 2 ) );
			if ( $src ) {
				$args['url']          = $src[0];
				$args['found_avatar'] = true;
				return $args;
			}
		}
		if ( $this->get( 'no_gravatar', false ) ) {
			$args['url']          = includes_url( 'images/blank.gif' );
			$args['found_avatar'] = true;
			$args['class']        = array_merge( (array) ( $args['class'] ?? array() ), array( 'tf-no-avatar' ) );
		}
		return $args;
	}
}

return new TF_Mod_Local_Avatar();
