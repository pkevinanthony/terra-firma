<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Revisions_Heartbeat extends TF_Module {

	public $id       = 'revisions_heartbeat';
	public $category = 'optimize';

	public function title() {
		return __( 'Revisions & Heartbeat Control', 'terra-firma' );
	}

	public function description() {
		return __( 'Cap how many revisions each post keeps, and slow down or stop the Heartbeat API to reduce server load.', 'terra-firma' );
	}

	public function fields() {
		$freq = array(
			'default' => __( 'WordPress default', 'terra-firma' ),
			'30'      => __( 'Every 30 seconds', 'terra-firma' ),
			'60'      => __( 'Every 60 seconds', 'terra-firma' ),
			'120'     => __( 'Every 120 seconds', 'terra-firma' ),
			'off'     => __( 'Disable', 'terra-firma' ),
		);
		return array(
			array(
				'key'         => 'revisions',
				'type'        => 'number',
				'label'       => __( 'Revisions to keep per post', 'terra-firma' ),
				'default'     => 10,
				'min'         => -1,
				'max'         => 1000,
				'description' => __( '-1 keeps every revision; 0 turns revisions off.', 'terra-firma' ),
			),
			array(
				'key'     => 'hb_admin',
				'type'    => 'select',
				'label'   => __( 'Heartbeat in the admin', 'terra-firma' ),
				'options' => $freq,
				'default' => '60',
			),
			array(
				'key'         => 'hb_editor',
				'type'        => 'select',
				'label'       => __( 'Heartbeat in the post editor', 'terra-firma' ),
				'options'     => $freq,
				'default'     => 'default',
				'description' => __( 'The editor uses Heartbeat for autosave and post locking, so disabling it here is not recommended.', 'terra-firma' ),
			),
			array(
				'key'     => 'hb_front',
				'type'    => 'select',
				'label'   => __( 'Heartbeat on the front end', 'terra-firma' ),
				'options' => $freq,
				'default' => 'off',
			),
		);
	}

	public function init() {
		add_filter( 'wp_revisions_to_keep', array( $this, 'revisions' ), 99 );
		add_filter( 'heartbeat_settings', array( $this, 'interval' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_disable' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_disable' ), 99 );
	}

	public function revisions( $num ) {
		return (int) $this->get( 'revisions', 10 );
	}

	private function context_setting() {
		if ( ! is_admin() ) {
			return (string) $this->get( 'hb_front', 'off' );
		}
		global $pagenow;
		if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			return (string) $this->get( 'hb_editor', 'default' );
		}
		return (string) $this->get( 'hb_admin', '60' );
	}

	public function interval( $settings ) {
		$v = $this->context_setting();
		if ( is_numeric( $v ) ) {
			$settings['interval']        = (int) $v;
			$settings['minimalInterval'] = (int) $v;
		}
		return $settings;
	}

	public function maybe_disable() {
		if ( 'off' === $this->context_setting() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}
}

return new TF_Mod_Revisions_Heartbeat();
