<?php
/**
 * Terra Firma dynamic tags for Elementor: fill a text, link or image setting from the page,
 * the site, the visitor or a custom field.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Modules\DynamicTags\Module as TagsModule;

abstract class TF_El_Tag extends \Elementor\Core\DynamicTags\Tag {
	const NAME  = '';
	const TITLE = '';
	public function get_name() {
		return 'tf-' . static::NAME;
	}
	public function get_title() {
		return static::TITLE;
	}
	public function get_group() {
		return 'terra-firma';
	}
	public function get_categories() {
		return array( TagsModule::TEXT_CATEGORY );
	}
	/** The post this tag reads: the one being shown (or edited). */
	protected static function post_id() {
		$id = get_the_ID();
		if ( ! $id && is_singular() ) {
			$id = get_queried_object_id();
		}
		return (int) $id;
	}
}

abstract class TF_El_Data_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
	const NAME  = '';
	const TITLE = '';
	public function get_name() {
		return 'tf-' . static::NAME;
	}
	public function get_title() {
		return static::TITLE;
	}
	public function get_group() {
		return 'terra-firma';
	}
}

class TF_El_Tag_Post_Title extends TF_El_Tag {
	const NAME = 'post-title';
	const TITLE = 'Post title';
	public function render() {
		echo esc_html( get_the_title( self::post_id() ) );
	}
}

class TF_El_Tag_Post_Excerpt extends TF_El_Tag {
	const NAME = 'post-excerpt';
	const TITLE = 'Post excerpt';
	public function render() {
		$p = get_post( self::post_id() );
		if ( $p ) {
			echo esc_html( has_excerpt( $p ) ? $p->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 30 ) );
		}
	}
}

class TF_El_Tag_Post_Date extends TF_El_Tag {
	const NAME = 'post-date';
	const TITLE = 'Post date';
	protected function register_controls() {
		$this->add_control( 'which', array( 'label' => __( 'Date', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'published' => __( 'Published', 'terra-firma' ), 'modified' => __( 'Last updated', 'terra-firma' ) ), 'default' => 'published' ) );
		$this->add_control( 'format', array( 'label' => __( 'Format (empty: the site’s)', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => 'F j, Y' ) );
	}
	public function render() {
		$f = (string) $this->get_settings( 'format' );
		$f = '' !== $f ? $f : get_option( 'date_format' );
		echo esc_html( 'modified' === $this->get_settings( 'which' ) ? get_the_modified_date( $f, self::post_id() ) : get_the_date( $f, self::post_id() ) );
	}
}

class TF_El_Tag_Author extends TF_El_Tag {
	const NAME = 'author';
	const TITLE = 'Author name';
	public function render() {
		$p = get_post( self::post_id() );
		if ( $p ) {
			echo esc_html( get_the_author_meta( 'display_name', (int) $p->post_author ) );
		}
	}
}

class TF_El_Tag_Terms extends TF_El_Tag {
	const NAME = 'terms';
	const TITLE = 'Categories or tags';
	protected function register_controls() {
		$tx = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $t ) {
			$tx[ $t->name ] = $t->labels->name;
		}
		$this->add_control( 'tax', array( 'label' => __( 'Taxonomy', 'terra-firma' ), 'type' => CM::SELECT, 'options' => $tx, 'default' => 'category' ) );
		$this->add_control( 'sep', array( 'label' => __( 'Separator', 'terra-firma' ), 'type' => CM::TEXT, 'default' => ', ' ) );
	}
	public function render() {
		$t = get_the_terms( self::post_id(), sanitize_key( (string) $this->get_settings( 'tax' ) ) );
		if ( $t && ! is_wp_error( $t ) ) {
			echo esc_html( implode( (string) $this->get_settings( 'sep' ), wp_list_pluck( $t, 'name' ) ) );
		}
	}
}

class TF_El_Tag_Custom_Field extends TF_El_Tag {
	const NAME = 'custom-field';
	const TITLE = 'Custom field';
	protected function register_controls() {
		$this->add_control( 'key', array( 'label' => __( 'Field name (meta key)', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => 'price' ) );
		$this->add_control( 'fallback_text', array( 'label' => __( 'If empty, show', 'terra-firma' ), 'type' => CM::TEXT ) );
	}
	public function render() {
		$key = (string) $this->get_settings( 'key' );
		// Fields starting with _ are private to plugins and stay private.
		$val = ( '' !== $key && '_' !== $key[0] ) ? get_post_meta( self::post_id(), $key, true ) : '';
		if ( is_array( $val ) || is_object( $val ) ) {
			$val = '';
		}
		echo wp_kses_post( '' !== (string) $val ? (string) $val : (string) $this->get_settings( 'fallback_text' ) );
	}
}

class TF_El_Tag_Site extends TF_El_Tag {
	const NAME = 'site';
	const TITLE = 'Site name or tagline';
	protected function register_controls() {
		$this->add_control( 'which', array( 'label' => __( 'Show', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'name' => __( 'Site name', 'terra-firma' ), 'description' => __( 'Tagline', 'terra-firma' ) ), 'default' => 'name' ) );
	}
	public function render() {
		echo esc_html( get_bloginfo( 'description' === $this->get_settings( 'which' ) ? 'description' : 'name' ) );
	}
}

class TF_El_Tag_Today extends TF_El_Tag {
	const NAME = 'today';
	const TITLE = 'Today’s date or the year';
	protected function register_controls() {
		$this->add_control( 'format', array( 'label' => __( 'Format', 'terra-firma' ), 'type' => CM::TEXT, 'default' => 'Y', 'description' => __( '“Y” gives the year, for a footer’s © line.', 'terra-firma' ) ) );
	}
	public function render() {
		echo esc_html( wp_date( (string) $this->get_settings( 'format' ) ? (string) $this->get_settings( 'format' ) : 'Y' ) );
	}
}

class TF_El_Tag_User extends TF_El_Tag {
	const NAME = 'user';
	const TITLE = 'Signed-in visitor’s name';
	protected function register_controls() {
		$this->add_control( 'which', array( 'label' => __( 'Show', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'first_name' => __( 'First name', 'terra-firma' ), 'display_name' => __( 'Display name', 'terra-firma' ) ), 'default' => 'first_name' ) );
		$this->add_control( 'guest', array( 'label' => __( 'For visitors who aren’t signed in', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'there', 'terra-firma' ) ) );
	}
	public function render() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$u = wp_get_current_user();
		$v = $u && $u->ID ? (string) ( 'display_name' === $this->get_settings( 'which' ) ? $u->display_name : get_user_meta( $u->ID, 'first_name', true ) ) : '';
		echo esc_html( '' !== $v ? $v : (string) $this->get_settings( 'guest' ) );
	}
}

class TF_El_Tag_Param extends TF_El_Tag {
	const NAME = 'param';
	const TITLE = 'Value from the address (?name=…)';
	protected function register_controls() {
		$this->add_control( 'key', array( 'label' => __( 'Parameter', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => 'name' ) );
	}
	public function render() {
		$k = sanitize_key( (string) $this->get_settings( 'key' ) );
		if ( '' !== $k && isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			echo esc_html( mb_substr( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ), 0, 100 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}
}

class TF_El_Tag_Product_Price extends TF_El_Tag {
	const NAME = 'product-price';
	const TITLE = 'Product price';
	public function render() {
		if ( function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( self::post_id() );
			if ( $p ) {
				echo wp_kses_post( $p->get_price_html() );
			}
		}
	}
}

class TF_El_Tag_Post_URL extends TF_El_Data_Tag {
	const NAME = 'post-url';
	const TITLE = 'Post or site address';
	public function get_categories() {
		return array( TagsModule::URL_CATEGORY );
	}
	protected function register_controls() {
		$this->add_control( 'which', array( 'label' => __( 'Link to', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'post' => __( 'This post', 'terra-firma' ), 'home' => __( 'Home page', 'terra-firma' ), 'author' => __( 'Author’s posts', 'terra-firma' ), 'shop' => __( 'Shop', 'terra-firma' ) ), 'default' => 'post' ) );
	}
	public function get_value( array $options = array() ) {
		$id = (int) get_the_ID();
		switch ( $this->get_settings( 'which' ) ) {
			case 'home':
				return home_url( '/' );
			case 'author':
				$p = get_post( $id );
				return $p ? get_author_posts_url( (int) $p->post_author ) : '';
			case 'shop':
				return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		}
		return $id ? get_permalink( $id ) : '';
	}
}

class TF_El_Tag_Featured_Image extends TF_El_Data_Tag {
	const NAME = 'featured-image';
	const TITLE = 'Featured image';
	public function get_categories() {
		return array( TagsModule::IMAGE_CATEGORY );
	}
	public function get_value( array $options = array() ) {
		$tid = (int) get_post_thumbnail_id( (int) get_the_ID() );
		return $tid ? array( 'id' => $tid, 'url' => (string) wp_get_attachment_image_url( $tid, 'full' ) ) : array( 'id' => '', 'url' => '' );
	}
}

class TF_El_Tags {
	public static function classes() {
		$c = array( 'TF_El_Tag_Post_Title', 'TF_El_Tag_Post_Excerpt', 'TF_El_Tag_Post_Date', 'TF_El_Tag_Author', 'TF_El_Tag_Terms', 'TF_El_Tag_Custom_Field', 'TF_El_Tag_Site', 'TF_El_Tag_Today', 'TF_El_Tag_User', 'TF_El_Tag_Param', 'TF_El_Tag_Post_URL', 'TF_El_Tag_Featured_Image' );
		if ( class_exists( 'WooCommerce' ) ) {
			$c[] = 'TF_El_Tag_Product_Price';
		}
		return $c;
	}
}
