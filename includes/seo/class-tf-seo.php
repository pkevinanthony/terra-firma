<?php
/**
 * Shared SEO helpers: per-post fields, title/description resolution and
 * template variables. Used by the SEO module, the analyzer, the bulk editor
 * and the AI agent abilities.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO {

	const MOD = 'seo_core';

	/** Field key => meta key. */
	public static function fields() {
		return array(
			'title'          => '_tf_seo_title',
			'description'    => '_tf_seo_desc',
			'focus_keyword'  => '_tf_seo_kw',
			'canonical'      => '_tf_seo_canonical',
			'noindex'        => '_tf_seo_noindex',
			'nofollow'       => '_tf_seo_nofollow',
			'og_title'       => '_tf_seo_og_title',
			'og_description' => '_tf_seo_og_desc',
			'og_image'       => '_tf_seo_og_image',
			'schema_type'    => '_tf_seo_schema',
		);
	}

	public static function schema_types() {
		return array(
			''            => __( 'Default for this post type', 'terra-firma' ),
			'Article'     => __( 'Article', 'terra-firma' ),
			'BlogPosting' => __( 'Blog post', 'terra-firma' ),
			'NewsArticle' => __( 'News article', 'terra-firma' ),
			'WebPage'     => __( 'Web page', 'terra-firma' ),
			'AboutPage'   => __( 'About page', 'terra-firma' ),
			'ContactPage' => __( 'Contact page', 'terra-firma' ),
			'none'        => __( 'No schema', 'terra-firma' ),
		);
	}

	public static function setting( $key, $default = '' ) {
		return TF_Settings::get_value( self::MOD, $key, $default );
	}

	public static function get( $post_id, $field ) {
		$map = self::fields();
		if ( ! isset( $map[ $field ] ) ) {
			return '';
		}
		$v = get_post_meta( $post_id, $map[ $field ], true );
		return in_array( $field, array( 'noindex', 'nofollow' ), true ) ? (bool) $v : (string) $v;
	}

	public static function get_all( $post_id ) {
		$out = array();
		foreach ( array_keys( self::fields() ) as $f ) {
			$out[ $f ] = self::get( $post_id, $f );
		}
		return $out;
	}

	/** Clean a value for a field. Returns null when the value is unusable. */
	public static function clean( $field, $value ) {
		switch ( $field ) {
			case 'noindex':
			case 'nofollow':
				return ! empty( $value ) && 'false' !== $value && '0' !== $value;
			case 'canonical':
			case 'og_image':
				$v = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
				return $v;
			case 'schema_type':
				return array_key_exists( (string) $value, self::schema_types() ) ? (string) $value : '';
			case 'description':
			case 'og_description':
				return sanitize_textarea_field( (string) $value );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	public static function set( $post_id, $field, $value ) {
		$map = self::fields();
		if ( ! isset( $map[ $field ] ) ) {
			return false;
		}
		$v = self::clean( $field, $value );
		if ( '' === $v || false === $v || null === $v ) {
			delete_post_meta( $post_id, $map[ $field ] );
		} else {
			update_post_meta( $post_id, $map[ $field ], true === $v ? '1' : wp_slash( $v ) );
		}
		delete_post_meta( $post_id, '_tf_seo_score' ); // Recalculated on next analysis.
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Templates                                                           */
	/* ------------------------------------------------------------------ */

	public static function separators() {
		return array(
			'-'  => '-',
			'–'  => '–',
			'—'  => '—',
			'|'  => '|',
			'·'  => '·',
			'•'  => '•',
			'»'  => '»',
			'/'  => '/',
		);
	}

	public static function vars_help() {
		return '%title% %sitename% %tagline% %sep% %category% %year% %page% %term% %search% %author%';
	}

	/**
	 * Fill a template like "%title% %sep% %sitename%".
	 *
	 * @param string       $tpl  Template.
	 * @param WP_Post|null $post Context post.
	 * @param array        $extra Extra vars (term, search, author…).
	 */
	public static function render( $tpl, $post = null, $extra = array() ) {
		$sep  = (string) self::setting( 'separator', '-' );
		$vars = array(
			'%sitename%' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'%tagline%'  => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'%sep%'      => $sep,
			'%year%'     => wp_date( 'Y' ),
			'%page%'     => '',
			'%title%'    => '',
			'%category%' => '',
			'%term%'     => '',
			'%search%'   => '',
			'%author%'   => '',
		);
		if ( $post instanceof WP_Post ) {
			$vars['%title%'] = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
			$cats            = get_the_category( $post->ID );
			$vars['%category%'] = $cats ? $cats[0]->name : '';
			$author             = get_userdata( (int) $post->post_author );
			$vars['%author%']   = $author ? $author->display_name : '';
		}
		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		if ( $paged > 1 ) {
			/* translators: %d: page number */
			$vars['%page%'] = $sep . ' ' . sprintf( __( 'Page %d', 'terra-firma' ), $paged );
		}
		foreach ( $extra as $k => $v ) {
			$vars[ '%' . $k . '%' ] = (string) $v;
		}
		$out = strtr( (string) $tpl, $vars );
		// Tidy doubled or dangling separators left by empty variables.
		$q   = preg_quote( $sep, '/' );
		$out = preg_replace( '/\s*(' . $q . '\s*){2,}/u', ' ' . $sep . ' ', $out );
		$out = preg_replace( '/^\s*' . $q . '\s*|\s*' . $q . '\s*$/u', '', $out );
		return trim( preg_replace( '/\s{2,}/', ' ', $out ) );
	}

	public static function title_template_for( $post_type ) {
		$tpl = (string) self::setting( 'title_' . $post_type, '' );
		if ( '' === $tpl ) {
			$tpl = (string) self::setting( 'title_single', '%title% %sep% %sitename%' );
		}
		return $tpl;
	}

	/** The title search engines will see for a post. */
	public static function title_for_post( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		$custom = self::get( $post->ID, 'title' );
		$tpl    = '' !== $custom ? $custom : self::title_template_for( $post->post_type );
		return self::render( $tpl, $post );
	}

	/** Meta description: custom, else excerpt, else first words of content. */
	public static function description_for_post( $post, $fallback = true ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		$custom = self::get( $post->ID, 'description' );
		if ( '' !== $custom ) {
			return self::render( $custom, $post );
		}
		if ( ! $fallback || ! self::setting( 'auto_description', true ) ) {
			return '';
		}
		$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
		return self::trim_text( $text, 155 );
	}

	public static function trim_text( $html, $max ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( (string) $html ) ) ) ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( $sp ? mb_substr( $cut, 0, $sp ) : $cut, " ,.;:-" ) . '…';
	}

	public static function image_for_post( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		$custom = self::get( $post->ID, 'og_image' );
		if ( $custom ) {
			return $custom;
		}
		$thumb = get_the_post_thumbnail_url( $post, 'large' );
		if ( $thumb ) {
			return $thumb;
		}
		return (string) self::setting( 'default_image', '' );
	}

	public static function is_noindex( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}
		if ( self::get( $post->ID, 'noindex' ) ) {
			return true;
		}
		return in_array( $post->post_type, (array) self::setting( 'noindex_types', array() ), true );
	}

	/** Post types SEO applies to. */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/** Active third-party SEO plugin, if any (we then stay out of the page head). */
	public static function other_seo_plugin() {
		$known  = array(
			'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
			'seo-by-rank-math/rank-math.php'              => 'Rank Math',
			'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
			'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
			'wp-seopress/seopress.php'                    => 'SEOPress',
			'autodescription/autodescription.php'         => 'The SEO Framework',
			'slim-seo/slim-seo.php'                       => 'Slim SEO',
			'squirrly-seo/squirrly.php'                   => 'Squirrly SEO',
		);
		$active = TF_Meta::active_plugins();
		foreach ( $known as $file => $name ) {
			if ( isset( $active[ $file ] ) ) {
				return $name;
			}
		}
		return '';
	}
}
