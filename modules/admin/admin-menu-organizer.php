<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Admin_Menu_Organizer extends TF_Module {

	public $id       = 'admin_menu_organizer';
	public $category = 'admin';
	public $wide     = true;

	/** Top-level menu as WordPress built it, before our changes: slug => title. */
	private $original = array();

	public function title() {
		return __( 'Admin Menu Organizer', 'terra-firma' );
	}

	public function description() {
		return __( 'Drag to reorder the admin sidebar, rename items, and hide the ones you don’t need. Hidden items stay one click away under “Show all”. New menu items from plugins appear at the bottom.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'items',
				'type'    => 'custom',
				'label'   => __( 'Menu items', 'terra-firma' ),
				'default' => array(),
			),
		);
	}

	public function init() {
		add_action( 'admin_menu', array( $this, 'capture_and_apply' ), PHP_INT_MAX );
		add_action( 'admin_head', array( $this, 'css' ) );
		add_action( 'adminmenu', array( $this, 'toggle_link' ) );
	}

	private static function strip_title( $title ) {
		// Remove counters like "<span class='update-plugins'>…</span>".
		return trim( wp_strip_all_tags( preg_replace( '#<span.*$#is', '', (string) $title ) ) );
	}

	private function current_menu() {
		global $menu;
		$out = array();
		foreach ( (array) $menu as $item ) {
			if ( empty( $item[2] ) ) {
				continue;
			}
			$is_sep        = false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' );
			$out[ $item[2] ] = $is_sep ? '—' : self::strip_title( $item[0] );
		}
		return $out;
	}

	public function capture_and_apply() {
		global $menu;
		$this->original = $this->current_menu();

		$saved = (array) $this->get( 'items', array() );
		if ( ! $saved || ! is_array( $menu ) ) {
			return;
		}

		$by_slug = array();
		foreach ( $menu as $pos => $item ) {
			if ( ! empty( $item[2] ) ) {
				$by_slug[ $item[2] ] = $item;
			}
		}

		$new  = array();
		$used = array();
		foreach ( $saved as $row ) {
			$slug = $row['slug'];
			if ( ! isset( $by_slug[ $slug ] ) ) {
				continue;
			}
			$item = $by_slug[ $slug ];
			if ( '' !== $row['title'] ) {
				$suffix  = preg_match( '#(<span.*)$#is', (string) $item[0], $m ) ? ' ' . $m[1] : '';
				$item[0] = esc_html( $row['title'] ) . $suffix;
			}
			if ( ! empty( $row['hidden'] ) ) {
				$item[4] = trim( ( $item[4] ?? '' ) . ' tf-menu-hidden' );
			}
			$new[]         = $item;
			$used[ $slug ] = true;
		}
		// Anything not in the saved list (newly added plugins) keeps its place at the end.
		foreach ( $menu as $item ) {
			if ( ! empty( $item[2] ) && ! isset( $used[ $item[2] ] ) ) {
				$new[] = $item;
			}
		}

		$menu = array();
		$pos  = 1;
		foreach ( $new as $item ) {
			$menu[ $pos ] = $item;
			$pos++;
		}
	}

	public function css() {
		echo '<style>#adminmenu li.tf-menu-hidden{display:none}body.tf-show-hidden #adminmenu li.tf-menu-hidden{display:block;opacity:.6}#adminmenu li.tf-menu-toggle a{font-size:12px;color:#a7aaad}</style>';
	}

	public function toggle_link() {
		$saved = (array) $this->get( 'items', array() );
		$any   = false;
		foreach ( $saved as $r ) {
			$any = $any || ! empty( $r['hidden'] );
		}
		if ( ! $any ) {
			return;
		}
		echo '<li class="tf-menu-toggle"><a href="#" onclick="document.body.classList.toggle(\'tf-show-hidden\');return false;"><span class="wp-menu-name">' . esc_html__( 'Show all ↕', 'terra-firma' ) . '</span></a></li>';
	}

	public function render_custom( $field, $name, $value ) {
		$original = $this->original ? $this->original : $this->current_menu();
		$saved    = is_array( $value ) ? $value : array();

		// Saved order first, then anything new.
		$rows = array();
		foreach ( $saved as $r ) {
			if ( isset( $original[ $r['slug'] ] ) ) {
				$rows[ $r['slug'] ] = $r;
			}
		}
		foreach ( $original as $slug => $title ) {
			if ( ! isset( $rows[ $slug ] ) ) {
				$rows[ $slug ] = array( 'slug' => $slug, 'title' => '', 'hidden' => false );
			}
		}

		echo '<ul class="tf-sortable">';
		$i = 0;
		foreach ( $rows as $slug => $r ) {
			$orig   = $original[ $slug ];
			$is_sep = '—' === $orig;
			$n      = $name . '[' . $i . ']';
			echo '<li class="' . ( $is_sep ? 'is-sep' : '' ) . '">';
			echo '<span class="tf-handle dashicons dashicons-menu" aria-hidden="true"></span>';
			echo '<input type="hidden" name="' . esc_attr( $n . '[slug]' ) . '" value="' . esc_attr( $slug ) . '" />';
			if ( $is_sep ) {
				echo '<span class="tf-mi-title">' . esc_html__( 'Separator', 'terra-firma' ) . '</span>';
				echo '<input type="hidden" name="' . esc_attr( $n . '[title]' ) . '" value="" />';
			} else {
				echo '<span class="tf-mi-orig">' . esc_html( $orig ) . '</span>';
				echo '<input type="text" class="tf-mi-title" name="' . esc_attr( $n . '[title]' ) . '" value="' . esc_attr( $r['title'] ) . '" placeholder="' . esc_attr__( 'Rename…', 'terra-firma' ) . '" />';
			}
			echo '<label><input type="checkbox" name="' . esc_attr( $n . '[hidden]' ) . '" value="1"' . checked( ! empty( $r['hidden'] ), true, false ) . ' /> ' . esc_html__( 'Hide', 'terra-firma' ) . '</label>';
			echo '</li>';
			$i++;
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Changes apply after saving. To reset, uncheck every Hide box, clear the names and save — or switch this module off.', 'terra-firma' ) . '</p>';
	}

	public function sanitize_custom( $field, $value, $old ) {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['slug'] ) ) {
				continue;
			}
			$out[] = array(
				'slug'   => sanitize_text_field( $row['slug'] ),
				'title'  => sanitize_text_field( $row['title'] ?? '' ),
				'hidden' => ! empty( $row['hidden'] ),
			);
		}
		return $out;
	}
}

return new TF_Mod_Admin_Menu_Organizer();
