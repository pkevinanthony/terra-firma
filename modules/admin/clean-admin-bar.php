<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Clean_Admin_Bar extends TF_Module {

	public $id       = 'clean_admin_bar';
	public $category = 'admin';

	public function title() {
		return __( 'Clean Up Admin Bar', 'terra-firma' );
	}

	public function description() {
		return __( 'Remove items you never use from the admin bar.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'remove',
				'type'    => 'multicheck',
				'label'   => __( 'Remove', 'terra-firma' ),
				'options' => array(
					'wp-logo'     => __( 'WordPress logo menu', 'terra-firma' ),
					'customize'   => __( 'Customize', 'terra-firma' ),
					'updates'     => __( 'Updates counter', 'terra-firma' ),
					'comments'    => __( 'Comments counter', 'terra-firma' ),
					'new-content' => __( '+ New menu', 'terra-firma' ),
					'search'      => __( 'Search (front end)', 'terra-firma' ),
					'howdy'       => __( '“Howdy,” greeting', 'terra-firma' ),
				),
				'default' => array( 'wp-logo', 'customize' ),
			),
		);
	}

	public function init() {
		add_action( 'admin_bar_menu', array( $this, 'clean' ), 9999 );
	}

	public function clean( $bar ) {
		$remove = (array) $this->get( 'remove', array( 'wp-logo', 'customize' ) );
		foreach ( $remove as $node ) {
			if ( 'howdy' === $node ) {
				$acct = $bar->get_node( 'my-account' );
				if ( $acct ) {
					/* translators: core string */
					$howdy = sprintf( __( 'Howdy, %s' ), '' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
					$bar->add_node(
						array(
							'id'    => 'my-account',
							'title' => str_replace( $howdy, '', $acct->title ),
						)
					);
				}
				continue;
			}
			$bar->remove_node( $node );
		}
	}
}

return new TF_Mod_Clean_Admin_Bar();
