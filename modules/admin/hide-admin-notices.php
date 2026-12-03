<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Hide_Admin_Notices extends TF_Module {

	public $id       = 'hide_admin_notices';
	public $category = 'admin';

	public function title() {
		return __( 'Hide Admin Notices', 'terra-firma' );
	}

	public function description() {
		return __( 'Moves admin notices out of the way into a “Notices” panel you open from the admin bar. “Settings saved” messages still show normally.', 'terra-firma' );
	}

	public function init() {
		add_action( 'admin_bar_menu', array( $this, 'node' ), 999 );
		add_action( 'admin_head', array( $this, 'css' ) );
		add_action( 'admin_footer', array( $this, 'js' ), 99 );
	}

	public function node( $bar ) {
		if ( is_admin() ) {
			$bar->add_node(
				array(
					'id'     => 'tf-notices',
					'parent' => 'top-secondary',
					'title'  => esc_html__( 'Notices', 'terra-firma' ) . ' <span class="tf-n-count">0</span>',
					'href'   => '#',
				)
			);
		}
	}

	private function selector() {
		return '#wpbody-content .notice:not(.inline):not(.hidden):not(.tf-keep):not(#setting-error-settings_updated),'
			. '#wpbody-content div.error:not(.inline):not(.hidden):not(.tf-keep),'
			. '#wpbody-content div.updated:not(.inline):not(.hidden):not(.tf-keep):not(#setting-error-settings_updated),'
			. '#wpbody-content .update-nag';
	}

	public function css() {
		echo '<style>'
			. esc_html( $this->selector() ) . '{display:none}'
			. '#tf-notices-panel{display:none;margin:12px 20px 0 0;padding:12px 16px;background:#fff;border:1px solid #c3c4c7;border-radius:6px}'
			. '#tf-notices-panel.is-open{display:block}'
			. '#tf-notices-panel .notice,#tf-notices-panel div.error,#tf-notices-panel div.updated,#tf-notices-panel .update-nag{display:block !important;margin:8px 0}'
			. '#wp-admin-bar-tf-notices .tf-n-count{display:inline-block;min-width:16px;padding:0 5px;border-radius:9px;background:#d63638;color:#fff;font-size:11px;line-height:16px;text-align:center}'
			. '#wp-admin-bar-tf-notices.tf-none{display:none}'
			. '</style>';
	}

	public function js() {
		?>
		<script>
		( function () {
			function run() {
				var sel = <?php echo wp_json_encode( $this->selector() ); ?>;
				var body = document.getElementById( 'wpbody-content' );
				var node = document.getElementById( 'wp-admin-bar-tf-notices' );
				if ( ! body || ! node ) { return; }
				var panel = document.createElement( 'div' );
				panel.id = 'tf-notices-panel';
				var found = Array.prototype.slice.call( document.querySelectorAll( sel ) ).filter( function ( n ) {
					return ! n.closest( '#tf-notices-panel' );
				} );
				found.forEach( function ( n ) { panel.appendChild( n ); } );
				body.insertBefore( panel, body.firstChild );
				node.querySelector( '.tf-n-count' ).textContent = found.length;
				if ( ! found.length ) { node.classList.add( 'tf-none' ); }
				node.querySelector( 'a' ).addEventListener( 'click', function ( e ) {
					e.preventDefault();
					panel.classList.toggle( 'is-open' );
				} );
			}
			if ( document.readyState === 'loading' ) {
				document.addEventListener( 'DOMContentLoaded', run );
			} else {
				run();
			}
		} )();
		</script>
		<?php
	}
}

return new TF_Mod_Hide_Admin_Notices();
