<?php
/**
 * Base class every Terra Firma module extends.
 *
 * A module declares its metadata and settings fields, and registers its
 * hooks in init(). init() only runs when the module is switched on.
 */

defined( 'ABSPATH' ) || exit;

abstract class TF_Module {

	/** Unique id, used as the settings key. */
	public $id = '';

	/** Human title shown on the settings card. Override; called lazily so translations load at the right time. */
	public function title() {
		return $this->id;
	}

	/** One or two sentence description. */
	public function description() {
		return '';
	}

	/**
	 * Category slug: content, admin, login, code, disable, security, optimize, utilities.
	 */
	/** Its file, relative to the plugin folder (set while loading; used by the crash guard). */
	public $file = '';

	public $category = 'utilities';

	/** Other categories this module is also listed under on the Modules screen (its settings stay in one place). */
	public $also = array();

	/** Span the full width of the settings grid (for modules with big UIs). */
	public $wide = false;

	/**
	 * Settings fields. Each field is an array:
	 *   key, type (checkbox|text|textarea|code|number|select|multicheck|password|email|color|url),
	 *   label, description, default, options (for select/multicheck), min, max, placeholder.
	 *
	 * Called lazily (admin page and sanitization), so it is safe to read post types and roles here.
	 *
	 * @return array
	 */
	public function fields() {
		return array();
	}

	/**
	 * Register hooks. Runs at plugin load time, only when the module is enabled.
	 */
	abstract public function init();

	/**
	 * Optional extra HTML shown inside the module card (status info, buttons).
	 */
	public function card_extra() {}

	/**
	 * Sanitize a field of type "custom". Override when using one.
	 */
	public function sanitize_custom( $field, $value, $old_value ) {
		return $old_value;
	}

	/**
	 * Render a field of type "custom". $name is the input name prefix.
	 */
	public function render_custom( $field, $name, $value ) {}

	/**
	 * Read one of this module's settings.
	 *
	 * @param string $key     Field key.
	 * @param mixed  $default Fallback when nothing is saved.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		return TF_Settings::get_value( $this->id, $key, $default );
	}

	/** Helper: list of roles as slug => name. */
	protected function role_options() {
		$roles = array();
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $slug => $name ) {
				$roles[ $slug ] = translate_user_role( $name );
			}
		}
		return $roles;
	}

	/** Helper: public post types as slug => label (attachments excluded). */
	protected function post_type_options( $args = array( 'public' => true ) ) {
		$types = array();
		foreach ( get_post_types( $args, 'objects' ) as $slug => $obj ) {
			if ( 'attachment' === $slug ) {
				continue;
			}
			$types[ $slug ] = $obj->labels->name;
		}
		return $types;
	}

	/** Helper: does the current user have at least one of the given roles? */
	protected function user_has_role( $roles, $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		if ( ! $user || empty( $user->roles ) || empty( $roles ) ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, (array) $roles );
	}
}
