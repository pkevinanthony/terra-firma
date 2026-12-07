<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/seo/class-tf-seo.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-analyzer.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-audit.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-schema.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-links.php';
require_once TF_DIR . 'includes/seo/class-tf-indexnow.php';
require_once TF_DIR . 'includes/seo/class-tf-gsc.php';

class TF_Mod_SEO_Core extends TF_Module {

	public $id       = 'seo_core';
	public $category = 'seo';
	public $wide     = true;

	public function title() {
		return __( 'SEO', 'terra-firma' );
	}

	public function description() {
		return __( 'Titles, meta descriptions, social cards, canonical URLs, robots rules, schema and sitemap tweaks — plus a live content score in the editor. Manage everything sitewide under Terra Firma → SEO.', 'terra-firma' );
	}

	public function fields() {
		$f = array(
			array( 'key' => 's_titles', 'type' => 'section', 'label' => __( 'Titles and descriptions', 'terra-firma' ) ),
			array( 'key' => 'separator', 'type' => 'select', 'label' => __( 'Title separator', 'terra-firma' ), 'options' => TF_SEO::separators(), 'default' => '-' ),
			array( 'key' => 'home_title', 'type' => 'text', 'label' => __( 'Home page title', 'terra-firma' ), 'default' => '%sitename% %sep% %tagline%' ),
			array( 'key' => 'home_description', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Home page meta description', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'title_single', 'type' => 'text', 'label' => __( 'Title template for posts, pages and custom types', 'terra-firma' ), 'default' => '%title% %page% %sep% %sitename%', 'description' => __( 'Variables:', 'terra-firma' ) . ' <code>' . esc_html( TF_SEO::vars_help() ) . '</code>' ),
			array( 'key' => 'title_archive', 'type' => 'text', 'label' => __( 'Title template for category, tag and other archives', 'terra-firma' ), 'default' => '%term% %page% %sep% %sitename%' ),
			array( 'key' => 'title_search', 'type' => 'text', 'label' => __( 'Title template for search results', 'terra-firma' ), 'default' => '%search% %sep% %sitename%' ),
			array( 'key' => 'auto_description', 'type' => 'checkbox', 'label' => __( 'When a page has no meta description, use its excerpt or opening text', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'noindex_types',
				'type'    => 'multicheck',
				'label'   => __( 'Keep these post types out of search results', 'terra-firma' ),
				'options' => $this->post_type_options(),
				'default' => array(),
			),
			array(
				'key'     => 'noindex_archives',
				'type'    => 'multicheck',
				'label'   => __( 'Keep these archive pages out of search results', 'terra-firma' ),
				'options' => array(
					'search' => __( 'Search results', 'terra-firma' ),
					'date'   => __( 'Date archives', 'terra-firma' ),
					'author' => __( 'Author archives', 'terra-firma' ),
					'tag'    => __( 'Tag archives', 'terra-firma' ),
					'paged'  => __( 'Page 2+ of archives', 'terra-firma' ),
				),
				'default' => array( 'search', 'date' ),
			),
			array( 'key' => 's_social', 'type' => 'section', 'label' => __( 'Social sharing and your brand', 'terra-firma' ) ),
			array( 'key' => 'default_image', 'type' => 'image', 'label' => __( 'Default social sharing image', 'terra-firma' ), 'default' => '', 'description' => __( 'Used when a page has no featured image. 1200×630 works best.', 'terra-firma' ) ),
			array( 'key' => 'x_handle', 'type' => 'text', 'label' => __( 'X (Twitter) username', 'terra-firma' ), 'default' => '', 'placeholder' => '@yourbrand' ),
			array(
				'key'     => 'entity',
				'type'    => 'select',
				'label'   => __( 'This site represents', 'terra-firma' ),
				'options' => array(
					'organization' => __( 'An organization or business', 'terra-firma' ),
					'person'       => __( 'A person', 'terra-firma' ),
				),
				'default' => 'organization',
			),
			array( 'key' => 'entity_name', 'type' => 'text', 'label' => __( 'Organization or person name', 'terra-firma' ), 'default' => '', 'placeholder' => get_bloginfo( 'name' ) ),
			array( 'key' => 'entity_logo', 'type' => 'url', 'label' => __( 'Logo URL (for Google’s knowledge panel)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'same_as', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Social profile URLs (one per line)', 'terra-firma' ), 'default' => '', 'placeholder' => "https://www.facebook.com/…\nhttps://www.linkedin.com/company/…" ),
			array( 'key' => 's_local', 'type' => 'section', 'label' => __( 'Local business', 'terra-firma' ), 'description' => __( 'For businesses customers visit or that serve an area. Adds your address, phone and hours to Google’s knowledge of the site. Show them on a page with the [tf_business_info] shortcode.', 'terra-firma' ) ),
			array( 'key' => 'local_enabled', 'type' => 'checkbox', 'label' => __( 'This is a local business', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'local_type', 'type' => 'select', 'label' => __( 'Type of business', 'terra-firma' ), 'options' => TF_SEO_Schema::business_types(), 'default' => 'LocalBusiness' ),
			array( 'key' => 'local_street', 'type' => 'text', 'label' => __( 'Street address', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_city', 'type' => 'text', 'label' => __( 'City', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_region', 'type' => 'text', 'label' => __( 'State or region', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_postcode', 'type' => 'text', 'label' => __( 'ZIP or postal code', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_country', 'type' => 'text', 'label' => __( 'Country (two-letter code, e.g. US)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_phone', 'type' => 'text', 'label' => __( 'Phone', 'terra-firma' ), 'default' => '', 'placeholder' => '+1 555 555 0100' ),
			array( 'key' => 'local_email', 'type' => 'email', 'label' => __( 'Public email', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_price', 'type' => 'text', 'label' => __( 'Price range', 'terra-firma' ), 'default' => '', 'placeholder' => '$$' ),
			array( 'key' => 'local_hours', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Opening hours (one line per rule)', 'terra-firma' ), 'default' => '', 'placeholder' => "Mo-Fr 09:00-17:00\nSa 10:00-14:00", 'description' => __( 'Days: Mo Tu We Th Fr Sa Su. Use 24-hour times.', 'terra-firma' ) ),
			array( 'key' => 'local_lat', 'type' => 'text', 'label' => __( 'Latitude (optional)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'local_lng', 'type' => 'text', 'label' => __( 'Longitude (optional)', 'terra-firma' ), 'default' => '' ),
		);
		if ( function_exists( 'WC' ) || class_exists( 'WooCommerce' ) ) {
			$f[] = array( 'key' => 's_products', 'type' => 'section', 'label' => __( 'WooCommerce products', 'terra-firma' ) );
			$f[] = array( 'key' => 'woo_schema', 'type' => 'checkbox', 'label' => __( 'Add complete product schema (price, stock, SKU, GTIN, brand, reviews) and product social tags', 'terra-firma' ), 'default' => true, 'description' => __( 'Replaces WooCommerce’s own basic product data so Google sees one clean description of each product.', 'terra-firma' ) );
			$f[] = array( 'key' => 'woo_brand', 'type' => 'text', 'label' => __( 'Brand for products without one', 'terra-firma' ), 'default' => '', 'placeholder' => get_bloginfo( 'name' ) );
		}
		$f = array_merge(
			$f,
			array(
				array( 'key' => 's_images', 'type' => 'section', 'label' => __( 'Images', 'terra-firma' ) ),
				array( 'key' => 'image_alt', 'type' => 'checkbox', 'label' => __( 'Fill in missing image alt text automatically', 'terra-firma' ), 'default' => true, 'description' => __( 'New uploads get alt text from their file name, and images on pages that still have none get it when the page is shown. Alt text you write is never changed.', 'terra-firma' ) ),
				array(
					'key'     => 'image_alt_source',
					'type'    => 'select',
					'label'   => __( 'Alt text for images on pages comes from', 'terra-firma' ),
					'options' => array(
						'image' => __( 'The image’s title', 'terra-firma' ),
						'post'  => __( 'The page’s title', 'terra-firma' ),
						'both'  => __( 'Image title – page title', 'terra-firma' ),
					),
					'default' => 'image',
				),
				array( 'key' => 's_engines', 'type' => 'section', 'label' => __( 'Search engines', 'terra-firma' ) ),
				array( 'key' => 'sitemap_exclude_noindex', 'type' => 'checkbox', 'label' => __( 'Leave noindexed pages out of the XML sitemap', 'terra-firma' ), 'default' => true ),
				array( 'key' => 'indexnow', 'type' => 'checkbox', 'label' => __( 'Tell Bing, Yandex and other IndexNow engines the moment pages are published, updated or removed', 'terra-firma' ), 'default' => true, 'description' => __( 'IndexNow is free and needs no account. Google doesn’t use it yet — it finds changes through your sitemap.', 'terra-firma' ) ),
				array( 'key' => 'gsc_property', 'type' => 'text', 'label' => __( 'Search Console property (optional)', 'terra-firma' ), 'default' => '', 'placeholder' => 'sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ), 'description' => __( 'Leave blank to use this site’s address. Search Console uses the service-account key from the Google Analytics module — add its email as a user in Search Console.', 'terra-firma' ) ),
				array( 'key' => 'content_score', 'type' => 'checkbox', 'label' => __( 'Show the live content score in the editor and an SEO column in post lists', 'terra-firma' ), 'default' => true ),
			)
		);
		return $f;
	}

	public function card_extra() {
		$other = TF_SEO::other_seo_plugin();
		if ( $other ) {
			/* translators: %s: plugin name */
			echo '<p class="tf-alert tf-alert-warn">' . esc_html( sprintf( __( '%s is active, so Terra Firma will not add SEO tags to your pages (two SEO plugins would print duplicate tags). Deactivate it to let Terra Firma take over. Your editor fields still save.', 'terra-firma' ), $other ) ) . '</p>';
		}
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-seo' ) ) . '">' . esc_html__( 'Open SEO dashboard', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {
		// Editor and admin.
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'editor_assets' ) );
		add_action( 'admin_init', array( $this, 'term_hooks' ) );
		add_action( 'admin_init', array( $this, 'list_columns' ) );
		add_shortcode( 'tf_breadcrumbs', array( $this, 'breadcrumbs_shortcode' ) );
		add_shortcode( 'tf_business_info', array( 'TF_SEO_Schema', 'business_shortcode' ) );
		add_shortcode( 'tf_faq', array( $this, 'faq_shortcode' ) );
		add_filter( 'the_content', array( $this, 'append_faq' ), 30 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'sitemap_args' ), 10, 2 );
		add_action( 'save_post', array( $this, 'count_links' ), 20, 2 );

		if ( TF_SEO::setting( 'indexnow', true ) ) {
			TF_IndexNow::init();
		}
		if ( TF_SEO::setting( 'image_alt', true ) ) {
			add_action( 'add_attachment', array( $this, 'alt_on_upload' ) );
			add_filter( 'wp_get_attachment_image_attributes', array( $this, 'alt_attr' ), 20, 2 );
			add_filter( 'the_content', array( $this, 'alt_in_content' ), 25 );
			add_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'alt_in_content' ), 25 );
		}

		if ( is_admin() ) {
			require_once TF_DIR . 'includes/seo/class-tf-seo-admin.php';
			new TF_SEO_Admin();
		}

		// Front end — only when no other SEO plugin is in charge.
		if ( ! is_admin() ) {
			add_action( 'wp', array( $this, 'frontend_hooks' ) );
		}
	}

	public function frontend_hooks() {
		if ( TF_SEO::other_seo_plugin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( $this, 'document_title' ), 20 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		add_filter( 'get_canonical_url', array( $this, 'canonical_filter' ), 20, 2 );
		add_action( 'wp_head', array( $this, 'head' ), 1 );
		TF_SEO_Schema::quiet_woocommerce();
	}

	/* ------------------------------------------------------------------ */
	/* FAQ, links and image alt text                                       */
	/* ------------------------------------------------------------------ */

	public function faq_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tf_faq' );
		$id   = (int) $atts['id'] ? (int) $atts['id'] : get_the_ID();
		return $id ? TF_SEO_Schema::faq_html( $id ) : '';
	}

	public function append_faq( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$d = TF_SEO::schema_data_for( get_the_ID() );
		if ( empty( $d['faq_show'] ) || false !== strpos( $content, 'class="tf-faq"' ) ) {
			return $content;
		}
		return $content . TF_SEO_Schema::faq_html( get_the_ID() );
	}

	public function count_links( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! array_key_exists( $post->post_type, TF_SEO::post_types() ) ) {
			return;
		}
		TF_SEO_Links::update( $post );
	}

	/** Readable text from a file name: "cafe-menu_2026-final" → "Cafe menu 2026 final". */
	public static function humanize( $name ) {
		$name = preg_replace( '/\.[a-z0-9]{2,4}$/i', '', (string) $name );
		$name = preg_replace( '/[-_]+|(?<=[a-z])(?=[A-Z])/', ' ', $name );
		$name = preg_replace( '/\b(?:img|dsc|image|photo|screenshot|scaled|\d{3,4}x\d{3,4}|e\d{10,})\b/i', '', $name );
		$name = trim( preg_replace( '/\s+/', ' ', $name ) );
		return '' === $name ? '' : ucfirst( mb_strtolower( $name ) );
	}

	public function alt_on_upload( $id ) {
		if ( ! wp_attachment_is_image( $id ) || '' !== (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
			return;
		}
		$title = get_the_title( $id );
		$alt   = self::humanize( '' !== $title ? $title : basename( (string) get_attached_file( $id ) ) );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
	}

	private function alt_for( $attachment_id ) {
		$src   = (string) TF_SEO::setting( 'image_alt_source', 'image' );
		$img   = $attachment_id ? self::humanize( get_the_title( $attachment_id ) ) : '';
		$page  = is_singular() ? wp_strip_all_tags( get_the_title( get_queried_object_id() ) ) : '';
		if ( 'post' === $src ) {
			return '' !== $page ? $page : $img;
		}
		if ( 'both' === $src && '' !== $img && '' !== $page && $img !== $page ) {
			return $img . ' – ' . $page;
		}
		return '' !== $img ? $img : $page;
	}

	public function alt_attr( $attr, $attachment ) {
		if ( is_admin() || ( isset( $attr['alt'] ) && '' !== trim( (string) $attr['alt'] ) ) ) {
			return $attr;
		}
		if ( isset( $attr['role'] ) && 'presentation' === $attr['role'] ) {
			return $attr;
		}
		$alt = $this->alt_for( $attachment->ID );
		if ( '' !== $alt ) {
			$attr['alt'] = $alt;
		}
		return $attr;
	}

	public function alt_in_content( $html ) {
		if ( is_admin() || false === stripos( (string) $html, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'img' ) ) {
			$alt = $p->get_attribute( 'alt' );
			if ( ( is_string( $alt ) && '' !== trim( $alt ) ) || 'presentation' === $p->get_attribute( 'role' ) || 'true' === $p->get_attribute( 'aria-hidden' ) ) {
				continue;
			}
			$id = 0;
			if ( preg_match( '/wp-image-(\d+)/', (string) $p->get_attribute( 'class' ), $m ) ) {
				$id = (int) $m[1];
			} elseif ( $p->get_attribute( 'data-id' ) ) {
				$id = (int) $p->get_attribute( 'data-id' );
			}
			if ( $id ) {
				$stored = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
				if ( '' !== $stored ) {
					$p->set_attribute( 'alt', $stored );
					continue;
				}
			}
			$new = $this->alt_for( $id );
			if ( '' !== $new ) {
				$p->set_attribute( 'alt', $new );
			}
		}
		return $p->get_updated_html();
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	private function current_title() {
		if ( is_front_page() && ! is_singular() ) {
			return TF_SEO::render( (string) TF_SEO::setting( 'home_title', '%sitename% %sep% %tagline%' ) );
		}
		if ( is_front_page() && is_singular() ) {
			$custom = TF_SEO::get( get_queried_object_id(), 'title' );
			return '' !== $custom ? TF_SEO::render( $custom, get_queried_object() ) : TF_SEO::render( (string) TF_SEO::setting( 'home_title', '%sitename% %sep% %tagline%' ), get_queried_object() );
		}
		if ( is_home() ) {
			$page = get_option( 'page_for_posts' ) ? get_post( get_option( 'page_for_posts' ) ) : null;
			return $page ? TF_SEO::title_for_post( $page ) : TF_SEO::render( (string) TF_SEO::setting( 'home_title', '%sitename%' ) );
		}
		if ( is_singular() ) {
			return TF_SEO::title_for_post( get_queried_object() );
		}
		if ( is_search() ) {
			return TF_SEO::render( (string) TF_SEO::setting( 'title_search', '%search% %sep% %sitename%' ), null, array( 'search' => get_search_query( false ) ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term   = get_queried_object();
			$custom = (string) get_term_meta( $term->term_id, '_tf_seo_title', true );
			$tpl    = '' !== $custom ? $custom : (string) TF_SEO::setting( 'title_archive', '%term% %page% %sep% %sitename%' );
			return TF_SEO::render( $tpl, null, array( 'term' => $term->name ) );
		}
		if ( is_archive() ) {
			return TF_SEO::render( (string) TF_SEO::setting( 'title_archive', '%term% %page% %sep% %sitename%' ), null, array( 'term' => wp_strip_all_tags( get_the_archive_title() ), 'author' => is_author() ? get_the_author_meta( 'display_name', get_queried_object_id() ) : '' ) );
		}
		return '';
	}

	private function current_description() {
		if ( is_front_page() && ! is_singular() ) {
			$d = (string) TF_SEO::setting( 'home_description', '' );
			return '' !== $d ? TF_SEO::render( $d ) : wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		}
		if ( is_singular() ) {
			$d = TF_SEO::description_for_post( get_queried_object() );
			if ( '' === $d && is_front_page() ) {
				$d = (string) TF_SEO::setting( 'home_description', '' );
			}
			return $d;
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$d    = (string) get_term_meta( $term->term_id, '_tf_seo_desc', true );
			return '' !== $d ? $d : TF_SEO::trim_text( term_description( $term ), 155 );
		}
		return '';
	}

	public function document_title( $title ) {
		$t = $this->current_title();
		return '' !== $t ? $t : $title;
	}

	private function noindex_here() {
		$arch = (array) TF_SEO::setting( 'noindex_archives', array( 'search', 'date' ) );
		if ( is_singular() ) {
			return TF_SEO::is_noindex( get_queried_object() );
		}
		if ( ( is_category() || is_tag() || is_tax() ) && get_term_meta( get_queried_object_id(), '_tf_seo_noindex', true ) ) {
			return true;
		}
		if ( is_search() && in_array( 'search', $arch, true ) ) {
			return true;
		}
		if ( is_date() && in_array( 'date', $arch, true ) ) {
			return true;
		}
		if ( is_author() && in_array( 'author', $arch, true ) ) {
			return true;
		}
		if ( is_tag() && in_array( 'tag', $arch, true ) ) {
			return true;
		}
		if ( is_paged() && in_array( 'paged', $arch, true ) ) {
			return true;
		}
		return false;
	}

	public function robots( $robots ) {
		if ( $this->noindex_here() ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		if ( is_singular() && TF_SEO::get( get_queried_object_id(), 'nofollow' ) ) {
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	public function canonical_filter( $url, $post ) {
		$custom = TF_SEO::get( $post->ID, 'canonical' );
		return $custom ? $custom : $url;
	}

	private function current_url() {
		if ( is_singular() ) {
			return (string) wp_get_canonical_url();
		}
		if ( is_front_page() || is_home() ) {
			return is_home() && get_option( 'page_for_posts' ) ? get_permalink( get_option( 'page_for_posts' ) ) : home_url( '/' );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$link = get_term_link( get_queried_object() );
			return is_wp_error( $link ) ? '' : $link;
		}
		if ( is_post_type_archive() ) {
			return (string) get_post_type_archive_link( get_query_var( 'post_type' ) );
		}
		if ( is_author() ) {
			return get_author_posts_url( get_queried_object_id() );
		}
		return '';
	}

	public function head() {
		$title = $this->current_title();
		$title = '' !== $title ? $title : wp_get_document_title();
		$desc  = $this->current_description();
		$url   = $this->current_url();
		$post  = is_singular() ? get_queried_object() : null;

		echo "\n<!-- Terra Firma SEO -->\n";
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		// Core prints canonical for singular pages; add it for the rest.
		if ( $url && ! is_singular() && ! $this->noindex_here() ) {
			$paged = (int) get_query_var( 'paged' );
			$canon = $paged > 1 ? trailingslashit( $url ) . 'page/' . $paged . '/' : $url;
			echo '<link rel="canonical" href="' . esc_url( $canon ) . '" />' . "\n";
		}

		// Open Graph + X.
		$og_title = $post ? TF_SEO::get( $post->ID, 'og_title' ) : '';
		$og_desc  = $post ? TF_SEO::get( $post->ID, 'og_description' ) : '';
		$image    = $post ? TF_SEO::image_for_post( $post ) : (string) TF_SEO::setting( 'default_image', '' );
		$tags     = array(
			'og:locale'      => get_locale(),
			'og:type'        => $post && 'post' === $post->post_type ? 'article' : 'website',
			'og:title'       => '' !== $og_title ? $og_title : $title,
			'og:description' => '' !== $og_desc ? $og_desc : $desc,
			'og:url'         => $url,
			'og:site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'og:image'       => $image,
		);
		if ( $post && 'post' === $post->post_type ) {
			$tags['article:published_time'] = get_post_time( 'c', true, $post );
			$tags['article:modified_time']  = get_post_modified_time( 'c', true, $post );
		}
		if ( $post && 'product' === $post->post_type && TF_SEO_Schema::woo_enabled() ) {
			$tags = array_merge( $tags, TF_SEO_Schema::woo_og( $post ) );
		}
		foreach ( $tags as $prop => $content ) {
			if ( '' !== (string) $content ) {
				echo '<meta property="' . esc_attr( $prop ) . '" content="' . esc_attr( $content ) . '" />' . "\n";
			}
		}
		echo '<meta name="twitter:card" content="' . ( $image ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
		$x = ltrim( (string) TF_SEO::setting( 'x_handle', '' ), '@' );
		if ( $x ) {
			echo '<meta name="twitter:site" content="@' . esc_attr( $x ) . '" />' . "\n";
		}

		$graph = $this->schema_graph( $title, $desc, $url, $post, $image );
		if ( $graph ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
		}
		echo "<!-- / Terra Firma SEO -->\n";
	}

	/* ------------------------------------------------------------------ */
	/* Schema                                                              */
	/* ------------------------------------------------------------------ */

	private function schema_graph( $title, $desc, $url, $post, $image ) {
		$home   = home_url( '/' );
		$is_org = 'person' !== TF_SEO::setting( 'entity', 'organization' );
		$name   = (string) TF_SEO::setting( 'entity_name', '' );
		$name   = '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$entity = array(
			'@type' => $is_org ? 'Organization' : 'Person',
			'@id'   => $home . '#' . ( $is_org ? 'organization' : 'person' ),
			'name'  => $name,
			'url'   => $home,
		);
		$logo = (string) TF_SEO::setting( 'entity_logo', '' );
		if ( $logo ) {
			$entity[ $is_org ? 'logo' : 'image' ] = array( '@type' => 'ImageObject', 'url' => $logo );
		}
		$same = array_values( array_filter( array_map( 'esc_url_raw', array_map( 'trim', explode( "\n", (string) TF_SEO::setting( 'same_as', '' ) ) ) ) ) );
		if ( $same ) {
			$entity['sameAs'] = $same;
		}
		if ( $is_org ) {
			$entity = TF_SEO_Schema::apply_local( $entity );
		}
		$graph   = array( $entity );
		$graph[] = array(
			'@type'     => 'WebSite',
			'@id'       => $home . '#website',
			'url'       => $home,
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'publisher' => array( '@id' => $entity['@id'] ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			),
		);

		if ( ! $url ) {
			return $graph;
		}
		$page = array(
			'@type'      => is_search() ? 'SearchResultsPage' : ( is_archive() || is_home() ? 'CollectionPage' : 'WebPage' ),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $title,
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( $desc ) {
			$page['description'] = $desc;
		}
		$crumbs = $this->crumbs();
		if ( count( $crumbs ) > 1 ) {
			$items = array();
			foreach ( $crumbs as $i => $c ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1] );
			}
			$graph[]              = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
			$page['breadcrumb']   = array( '@id' => $url . '#breadcrumb' );
		}

		if ( $post ) {
			$type = TF_SEO::get( $post->ID, 'schema_type' );
			if ( 'none' === $type ) {
				return array_slice( $graph, 0, 2 );
			}
			if ( '' === $type ) {
				$type = 'post' === $post->post_type ? 'BlogPosting' : ( 'product' === $post->post_type && TF_SEO_Schema::woo_enabled() ? 'WooProduct' : 'WebPage' );
			}
			$faq = TF_SEO_Schema::faq_node( $post, $url );
			if ( $faq ) {
				$graph[] = $faq;
			}
			if ( 'WooProduct' === $type || ( 'Product' === $type && 'product' === $post->post_type && TF_SEO_Schema::woo_enabled() ) ) {
				$node = TF_SEO_Schema::woo_product( $post, $url, $entity['@id'], $desc, $image );
				if ( $node ) {
					$graph[] = $node;
					$page['@type'] = 'ItemPage';
				}
			} elseif ( in_array( $type, array( 'Service', 'Product', 'SoftwareApplication', 'Event', 'Course', 'VideoObject' ), true ) ) {
				$node = TF_SEO_Schema::typed( $type, $post, $url, $entity['@id'], wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), $desc, $image );
				if ( $node ) {
					$graph[] = $node;
				}
			} elseif ( 'FAQPage' === $type ) {
				// The FAQ node above carries the questions; the page itself stays a WebPage.
				$page['@type'] = 'WebPage';
			} elseif ( in_array( $type, array( 'WebPage', 'AboutPage', 'ContactPage' ), true ) ) {
				$page['@type'] = $type;
			} else {
				$author  = get_userdata( (int) $post->post_author );
				$article = array(
					'@type'            => $type,
					'@id'              => $url . '#article',
					'headline'         => mb_substr( wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), 0, 110 ),
					'datePublished'    => get_post_time( 'c', true, $post ),
					'dateModified'     => get_post_modified_time( 'c', true, $post ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
					'publisher'        => array( '@id' => $entity['@id'] ),
					'author'           => array( '@type' => 'Person', 'name' => $author ? $author->display_name : $name ),
					'inLanguage'       => get_bloginfo( 'language' ),
				);
				if ( $desc ) {
					$article['description'] = $desc;
				}
				if ( $image ) {
					$article['image'] = array( $image );
				}
				$kw = TF_SEO::keywords( $post->ID );
				if ( $kw ) {
					$article['keywords'] = implode( ', ', $kw );
				}
				$graph[] = $article;
			}
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
		}
		$graph[] = $page;
		return $graph;
	}

	/* ------------------------------------------------------------------ */
	/* Breadcrumbs                                                         */
	/* ------------------------------------------------------------------ */

	/** @return array[] List of [label, url]. */
	private function crumbs() {
		$out = array( array( __( 'Home', 'terra-firma' ), home_url( '/' ) ) );
		if ( is_front_page() ) {
			return $out;
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( 'post' === $post->post_type ) {
				$cats = get_the_category( $post->ID );
				if ( $cats ) {
					foreach ( array_reverse( get_ancestors( $cats[0]->term_id, 'category' ) ) as $anc ) {
						$t     = get_term( $anc, 'category' );
						$out[] = array( $t->name, get_term_link( $t ) );
					}
					$out[] = array( $cats[0]->name, get_term_link( $cats[0] ) );
				}
			} elseif ( 'page' !== $post->post_type ) {
				$pto = get_post_type_object( $post->post_type );
				if ( $pto && $pto->has_archive ) {
					$out[] = array( $pto->labels->name, get_post_type_archive_link( $post->post_type ) );
				}
			}
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc ) {
				$out[] = array( wp_specialchars_decode( get_the_title( $anc ), ENT_QUOTES ), get_permalink( $anc ) );
			}
			$out[] = array( wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), get_permalink( $post ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$t = get_queried_object();
			foreach ( array_reverse( get_ancestors( $t->term_id, $t->taxonomy ) ) as $anc ) {
				$a     = get_term( $anc, $t->taxonomy );
				$out[] = array( $a->name, get_term_link( $a ) );
			}
			$out[] = array( $t->name, get_term_link( $t ) );
		} elseif ( is_search() ) {
			/* translators: %s: query */
			$out[] = array( sprintf( __( 'Search: %s', 'terra-firma' ), get_search_query( false ) ), get_search_link() );
		} elseif ( is_home() && get_option( 'page_for_posts' ) ) {
			$out[] = array( get_the_title( get_option( 'page_for_posts' ) ), get_permalink( get_option( 'page_for_posts' ) ) );
		}
		return array_values(
			array_filter(
				$out,
				function ( $c ) {
					return ! is_wp_error( $c[1] );
				}
			)
		);
	}

	public function breadcrumbs_shortcode() {
		$crumbs = $this->crumbs();
		if ( count( $crumbs ) < 2 ) {
			return '';
		}
		$parts = array();
		$last  = count( $crumbs ) - 1;
		foreach ( $crumbs as $i => $c ) {
			$parts[] = $i === $last
				? '<span aria-current="page">' . esc_html( $c[0] ) . '</span>'
				: '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>';
		}
		return '<nav class="tf-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'terra-firma' ) . '">' . implode( ' <span class="tf-bc-sep" aria-hidden="true">›</span> ', $parts ) . '</nav>';
	}

	public function sitemap_args( $args, $post_type ) {
		if ( ! TF_SEO::setting( 'sitemap_exclude_noindex', true ) ) {
			return $args;
		}
		if ( in_array( $post_type, (array) TF_SEO::setting( 'noindex_types', array() ), true ) ) {
			$args['post__in'] = array( 0 );
			return $args;
		}
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array( 'key' => '_tf_seo_noindex', 'compare' => 'NOT EXISTS' ),
		);
		return $args;
	}

	/* ------------------------------------------------------------------ */
	/* Editor meta box                                                     */
	/* ------------------------------------------------------------------ */

	private function types() {
		return array_keys( TF_SEO::post_types() );
	}

	public function meta_box( $post_type ) {
		if ( in_array( $post_type, $this->types(), true ) && current_user_can( 'edit_posts' ) ) {
			add_meta_box( 'tf_seo', __( 'Terra Firma SEO', 'terra-firma' ), array( $this, 'render_box' ), $post_type, 'normal', 'high' );
		}
	}

	public function editor_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, $this->types(), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'tf-seo', TF_URL . 'assets/seo.css', array(), TF_VERSION );
		wp_enqueue_script( 'tf-seo-editor', TF_URL . 'assets/seo-editor.js', array( 'jquery' ), TF_VERSION, true );
		global $post;
		wp_localize_script(
			'tf-seo-editor',
			'TFSEO',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'tf_seo_ai' ),
				'postId'    => $post ? (int) $post->ID : 0,
				'siteName'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'sep'       => (string) TF_SEO::setting( 'separator', '-' ),
				'template'  => $post ? TF_SEO::title_template_for( $post->post_type ) : '%title% %sep% %sitename%',
				'home'      => home_url( '/' ),
				'host'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'score'     => (bool) TF_SEO::setting( 'content_score', true ),
				'ai'        => class_exists( 'TF_Mod_SEO_AI' ) && TF_Mod_SEO_AI::ready(),
				'i18n'      => array(
					'good'      => __( 'Good', 'terra-firma' ),
					'ok'        => __( 'Needs work', 'terra-firma' ),
					'bad'       => __( 'Poor', 'terra-firma' ),
					'thinking'  => __( 'Asking AI…', 'terra-firma' ),
					'use'       => __( 'Use this', 'terra-firma' ),
					'aiError'   => __( 'The AI request failed.', 'terra-firma' ),
				),
			)
		);
	}

	public function render_box( $post ) {
		$v      = TF_SEO::get_all( $post->ID );
		$types  = TF_SEO::schema_types();
		$other  = TF_SEO::other_seo_plugin();
		$ai     = class_exists( 'TF_Mod_SEO_AI' ) && TF_Mod_SEO_AI::ready();
		$score  = (bool) TF_SEO::setting( 'content_score', true );
		wp_nonce_field( 'tf_seo_save', 'tf_seo_nonce' );
		?>
		<div class="tf-seo">
			<?php if ( $other ) : ?>
				<p class="tf-seo-note">
					<?php
					/* translators: %s: plugin */
					echo esc_html( sprintf( __( '%s is active and controls your page tags right now. These fields save, and take over if you deactivate it.', 'terra-firma' ), $other ) );
					?>
				</p>
			<?php endif; ?>
			<div class="tf-seo-top">
				<div class="tf-seo-serp" aria-label="<?php esc_attr_e( 'Search result preview', 'terra-firma' ); ?>">
					<div class="tf-seo-serp-url"></div>
					<div class="tf-seo-serp-title"></div>
					<div class="tf-seo-serp-desc"></div>
				</div>
				<?php if ( $score ) : ?>
					<div class="tf-seo-score" aria-live="polite"><span class="tf-seo-score-n">–</span><span class="tf-seo-score-l"><?php esc_html_e( 'SEO score', 'terra-firma' ); ?></span></div>
				<?php endif; ?>
			</div>

			<div class="tf-seo-tabs" role="tablist">
				<button type="button" class="tf-seo-tab is-active" data-tab="general" role="tab" aria-selected="true"><?php esc_html_e( 'General', 'terra-firma' ); ?></button>
				<?php if ( $score ) : ?>
					<button type="button" class="tf-seo-tab" data-tab="analysis" role="tab" aria-selected="false"><?php esc_html_e( 'Analysis', 'terra-firma' ); ?> <span class="tf-seo-issues"></span></button>
				<?php endif; ?>
				<button type="button" class="tf-seo-tab" data-tab="social" role="tab" aria-selected="false"><?php esc_html_e( 'Social', 'terra-firma' ); ?></button>
				<button type="button" class="tf-seo-tab" data-tab="schema" role="tab" aria-selected="false"><?php esc_html_e( 'Schema & FAQ', 'terra-firma' ); ?></button>
				<button type="button" class="tf-seo-tab" data-tab="advanced" role="tab" aria-selected="false"><?php esc_html_e( 'Advanced', 'terra-firma' ); ?></button>
			</div>

			<div class="tf-seo-pane is-active" data-pane="general">
				<p>
					<label for="tf_seo_kw"><?php esc_html_e( 'Focus keyword', 'terra-firma' ); ?></label>
					<input type="text" id="tf_seo_kw" name="tf_seo[focus_keyword]" value="<?php echo esc_attr( $v['focus_keyword'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'The phrase people would search for', 'terra-firma' ); ?>" aria-describedby="tf_seo_kw_help" />
					<span class="tf-seo-help" id="tf_seo_kw_help"><?php esc_html_e( 'Add up to four related keywords after it, separated by commas. The first one gets the full checks.', 'terra-firma' ); ?></span>
				</p>
				<p>
					<label for="tf_seo_title"><?php esc_html_e( 'SEO title', 'terra-firma' ); ?> <span class="tf-seo-count" data-for="tf_seo_title" data-min="30" data-max="60"></span></label>
					<input type="text" id="tf_seo_title" name="tf_seo[title]" value="<?php echo esc_attr( $v['title'] ); ?>" class="widefat" placeholder="<?php echo esc_attr( TF_SEO::title_template_for( $post->post_type ) ); ?>" />
					<span class="tf-seo-help"><?php echo esc_html__( 'Leave blank to use the template. Variables:', 'terra-firma' ) . ' ' . esc_html( TF_SEO::vars_help() ); ?></span>
				</p>
				<p>
					<label for="tf_seo_desc"><?php esc_html_e( 'Meta description', 'terra-firma' ); ?> <span class="tf-seo-count" data-for="tf_seo_desc" data-min="120" data-max="158"></span></label>
					<textarea id="tf_seo_desc" name="tf_seo[description]" rows="3" class="widefat" placeholder="<?php esc_attr_e( 'A one-or-two sentence pitch that makes people click', 'terra-firma' ); ?>"><?php echo esc_textarea( $v['description'] ); ?></textarea>
				</p>
				<?php if ( $ai ) : ?>
					<div class="tf-seo-ai">
						<button type="button" class="button tf-seo-ai-btn" data-task="suggest"><?php esc_html_e( 'Suggest title & description with AI', 'terra-firma' ); ?></button>
						<button type="button" class="button tf-seo-ai-btn" data-task="review"><?php esc_html_e( 'AI review of this page', 'terra-firma' ); ?></button>
						<div class="tf-seo-ai-out" aria-live="polite"></div>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $score ) : ?>
				<div class="tf-seo-pane" data-pane="analysis">
					<ul class="tf-seo-checks"></ul>
				</div>
			<?php endif; ?>

			<div class="tf-seo-pane" data-pane="social">
				<p>
					<label for="tf_seo_og_title"><?php esc_html_e( 'Social title', 'terra-firma' ); ?></label>
					<input type="text" id="tf_seo_og_title" name="tf_seo[og_title]" value="<?php echo esc_attr( $v['og_title'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Defaults to the SEO title', 'terra-firma' ); ?>" />
				</p>
				<p>
					<label for="tf_seo_og_desc"><?php esc_html_e( 'Social description', 'terra-firma' ); ?></label>
					<textarea id="tf_seo_og_desc" name="tf_seo[og_description]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Defaults to the meta description', 'terra-firma' ); ?>"><?php echo esc_textarea( $v['og_description'] ); ?></textarea>
				</p>
				<p>
					<label for="tf_seo_og_image"><?php esc_html_e( 'Social image', 'terra-firma' ); ?></label>
					<span class="tf-seo-row">
						<input type="url" id="tf_seo_og_image" name="tf_seo[og_image]" value="<?php echo esc_attr( $v['og_image'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Defaults to the featured image', 'terra-firma' ); ?>" />
						<button type="button" class="button tf-seo-pick"><?php esc_html_e( 'Choose', 'terra-firma' ); ?></button>
					</span>
				</p>
			</div>

			<div class="tf-seo-pane" data-pane="advanced">
				<p><label><input type="checkbox" name="tf_seo[noindex]" value="1" <?php checked( $v['noindex'] ); ?> /> <?php esc_html_e( 'Hide this page from search engines (noindex)', 'terra-firma' ); ?></label></p>
				<p><label><input type="checkbox" name="tf_seo[nofollow]" value="1" <?php checked( $v['nofollow'] ); ?> /> <?php esc_html_e( 'Ask search engines not to follow links on this page (nofollow)', 'terra-firma' ); ?></label></p>
				<p>
					<label for="tf_seo_canonical"><?php esc_html_e( 'Canonical URL', 'terra-firma' ); ?></label>
					<input type="url" id="tf_seo_canonical" name="tf_seo[canonical]" value="<?php echo esc_attr( $v['canonical'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Only if this content officially lives at another address', 'terra-firma' ); ?>" />
				</p>
				<?php $links = TF_SEO_Links::get( $post->ID ); ?>
				<?php if ( $links ) : ?>
					<p class="tf-seo-help">
						<?php
						$in = TF_SEO_Links::incoming( $post->ID );
						/* translators: 1: internal links 2: external links */
						echo esc_html( sprintf( __( 'Links on this page: %1$d internal, %2$d external.', 'terra-firma' ), (int) $links['internal'], (int) $links['external'] ) );
						if ( null !== $in ) {
							/* translators: %d: pages */
							echo ' ' . esc_html( sprintf( _n( '%d page links here (as of the last SEO audit).', '%d pages link here (as of the last SEO audit).', $in, 'terra-firma' ), $in ) );
						}
						?>
					</p>
				<?php endif; ?>
			</div>

			<div class="tf-seo-pane" data-pane="schema">
				<?php
				$sd      = TF_SEO::schema_data_for( $post->ID );
				$faq     = TF_SEO::faq( $post->ID );
				$default = 'post' === $post->post_type ? __( 'Blog post', 'terra-firma' ) : ( 'product' === $post->post_type && TF_SEO_Schema::woo_enabled() ? __( 'Product (from WooCommerce)', 'terra-firma' ) : __( 'Web page', 'terra-firma' ) );
				?>
				<p>
					<label for="tf_seo_schema"><?php esc_html_e( 'Schema type', 'terra-firma' ); ?></label>
					<select id="tf_seo_schema" name="tf_seo[schema_type]" class="widefat">
						<?php foreach ( $types as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['schema_type'], $k ); ?>><?php echo esc_html( '' === $k ? $l . ' (' . $default . ')' : $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<div class="tf-seo-details">
					<?php foreach ( TF_SEO::schema_details() as $key => $d ) : ?>
						<p class="tf-seo-detail" data-types="<?php echo esc_attr( implode( ' ', $d[2] ) ); ?>">
							<label for="tf_seo_sd_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $d[0] ); ?></label>
							<input type="<?php echo esc_attr( $d[1] ); ?>" id="tf_seo_sd_<?php echo esc_attr( $key ); ?>" name="tf_seo[schema_data][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $sd[ $key ] ?? '' ); ?>" class="widefat" />
						</p>
					<?php endforeach; ?>
				</div>

				<h4 class="tf-seo-sub"><?php esc_html_e( 'Frequently asked questions', 'terra-firma' ); ?></h4>
				<p class="tf-seo-help"><?php esc_html_e( 'Questions here are added to the page’s schema. Google only uses them when the same questions are visible on the page — tick the box below, or place [tf_faq] where you want them.', 'terra-firma' ); ?></p>
				<div class="tf-seo-faq" data-next="<?php echo (int) count( $faq ); ?>">
					<?php foreach ( $faq as $i => $it ) : ?>
						<div class="tf-seo-faq-item">
							<input type="text" name="tf_seo[faq][<?php echo (int) $i; ?>][q]" value="<?php echo esc_attr( $it['q'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Question', 'terra-firma' ); ?>" aria-label="<?php esc_attr_e( 'Question', 'terra-firma' ); ?>" />
							<textarea name="tf_seo[faq][<?php echo (int) $i; ?>][a]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Answer', 'terra-firma' ); ?>" aria-label="<?php esc_attr_e( 'Answer', 'terra-firma' ); ?>"><?php echo esc_textarea( $it['a'] ); ?></textarea>
							<button type="button" class="button-link tf-seo-faq-del"><?php esc_html_e( 'Remove', 'terra-firma' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button tf-seo-faq-add"><?php esc_html_e( 'Add a question', 'terra-firma' ); ?></button></p>
				<p><label><input type="checkbox" name="tf_seo[schema_data][faq_show]" value="1" <?php checked( ! empty( $sd['faq_show'] ) ); ?> /> <?php esc_html_e( 'Show these questions at the end of the page', 'terra-firma' ); ?></label></p>
				<script>
				( function () {
					var box = document.currentScript.parentNode;
					var sel = box.querySelector( '#tf_seo_schema' );
					function sync() {
						box.querySelectorAll( '.tf-seo-detail' ).forEach( function ( p ) {
							p.hidden = p.getAttribute( 'data-types' ).split( ' ' ).indexOf( sel.value ) === -1;
						} );
					}
					sel.addEventListener( 'change', sync );
					sync();
					var list = box.querySelector( '.tf-seo-faq' );
					box.querySelector( '.tf-seo-faq-add' ).addEventListener( 'click', function () {
						var i = parseInt( list.getAttribute( 'data-next' ), 10 ) || 0;
						list.setAttribute( 'data-next', i + 1 );
						var d = document.createElement( 'div' );
						d.className = 'tf-seo-faq-item';
						d.innerHTML = '<input type="text" class="widefat" name="tf_seo[faq][' + i + '][q]" placeholder="<?php echo esc_js( __( 'Question', 'terra-firma' ) ); ?>" aria-label="<?php echo esc_js( __( 'Question', 'terra-firma' ) ); ?>">' +
							'<textarea class="widefat" rows="2" name="tf_seo[faq][' + i + '][a]" placeholder="<?php echo esc_js( __( 'Answer', 'terra-firma' ) ); ?>" aria-label="<?php echo esc_js( __( 'Answer', 'terra-firma' ) ); ?>"></textarea>' +
							'<button type="button" class="button-link tf-seo-faq-del"><?php echo esc_js( __( 'Remove', 'terra-firma' ) ); ?></button>';
						list.appendChild( d );
						d.querySelector( 'input' ).focus();
					} );
					list.addEventListener( 'click', function ( e ) {
						if ( e.target.classList.contains( 'tf-seo-faq-del' ) ) {
							e.target.parentNode.remove();
						}
					} );
				} )();
				</script>
			</div>
		</div>
		<?php
	}

	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['tf_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_seo_nonce'] ) ), 'tf_seo_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['tf_seo'] ) && is_array( $_POST['tf_seo'] ) ? wp_unslash( $_POST['tf_seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned per field in TF_SEO::set().
		foreach ( array_keys( TF_SEO::fields() ) as $f ) {
			TF_SEO::set( $post_id, $f, isset( $in[ $f ] ) ? $in[ $f ] : '' );
		}
		if ( TF_SEO::setting( 'content_score', true ) ) {
			TF_SEO_Analyzer::for_post( get_post( $post_id ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Post list column                                                    */
	/* ------------------------------------------------------------------ */

	public function list_columns() {
		if ( ! TF_SEO::setting( 'content_score', true ) ) {
			return;
		}
		foreach ( $this->types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'column' ), 10, 2 );
		}
		add_action( 'admin_head-edit.php', array( $this, 'column_css' ) );
	}

	public function add_column( $cols ) {
		$cols['tf_seo'] = __( 'SEO', 'terra-firma' );
		return $cols;
	}

	public function column( $col, $post_id ) {
		if ( 'tf_seo' !== $col ) {
			return;
		}
		$score = get_post_meta( $post_id, '_tf_seo_score', true );
		if ( '' === $score ) {
			$score = TF_SEO_Analyzer::for_post( $post_id )['score'];
		}
		$score = (int) $score;
		$kw    = TF_SEO::get( $post_id, 'focus_keyword' );
		$noidx = TF_SEO::is_noindex( $post_id );
		printf(
			'<span class="tf-seo-pill is-%1$s" title="%3$s">%2$d</span>%4$s',
			esc_attr( TF_SEO_Analyzer::grade( $score ) ),
			(int) $score,
			esc_attr( $kw ? sprintf( /* translators: %s: keyword */ __( 'Focus keyword: %s', 'terra-firma' ), $kw ) : __( 'No focus keyword', 'terra-firma' ) ),
			$noidx ? ' <span class="tf-seo-noindex">' . esc_html__( 'noindex', 'terra-firma' ) . '</span>' : ''
		);
		$links = TF_SEO_Links::get( $post_id );
		if ( $links ) {
			$in = TF_SEO_Links::incoming( $post_id );
			printf(
				'<span class="tf-seo-links" title="%2$s">%1$s</span>',
				esc_html( sprintf( '↗ %d · ⇢ %d', (int) $links['internal'], (int) $links['external'] ) . ( null !== $in ? sprintf( ' · ↙ %d', $in ) : '' ) ),
				esc_attr(
					sprintf( /* translators: 1: internal 2: external */ __( '%1$d internal and %2$d external links on this page.', 'terra-firma' ), (int) $links['internal'], (int) $links['external'] )
					. ( null !== $in ? ' ' . sprintf( /* translators: %d: pages */ __( '%d pages link here.', 'terra-firma' ), $in ) : '' )
				)
			);
		}
	}

	public function column_css() {
		echo '<style>.column-tf_seo{width:84px}.tf-seo-pill{display:inline-block;min-width:30px;padding:2px 8px;border-radius:10px;font-weight:600;text-align:center;font-size:12px}.tf-seo-pill.is-good{background:#E3EEEC;color:#245C59}.tf-seo-pill.is-ok{background:#FCF3E3;color:#7A4708}.tf-seo-pill.is-bad{background:#FBEAE8;color:#8C1D18}.tf-seo-noindex{display:block;font-size:11px;color:#8C1D18}.tf-seo-links{display:block;margin-top:4px;font-size:11px;color:#646970;white-space:nowrap}.column-tf_seo{width:110px}</style>';
	}

	/* ------------------------------------------------------------------ */
	/* Category / tag SEO fields                                           */
	/* ------------------------------------------------------------------ */

	public function term_hooks() {
		foreach ( get_taxonomies( array( 'public' => true, 'show_ui' => true ) ) as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( $this, 'term_fields' ), 20 );
			add_action( "edited_{$tax}", array( $this, 'term_save' ) );
		}
	}

	public function term_fields( $term ) {
		wp_nonce_field( 'tf_seo_term', 'tf_seo_term_nonce' );
		?>
		<tr class="form-field"><th colspan="2"><h2 style="margin:16px 0 0"><?php esc_html_e( 'Terra Firma SEO', 'terra-firma' ); ?></h2></th></tr>
		<tr class="form-field">
			<th scope="row"><label for="tf_seo_term_title"><?php esc_html_e( 'SEO title', 'terra-firma' ); ?></label></th>
			<td><input type="text" id="tf_seo_term_title" name="tf_seo_term[title]" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, '_tf_seo_title', true ) ); ?>" placeholder="<?php echo esc_attr( (string) TF_SEO::setting( 'title_archive', '%term% %page% %sep% %sitename%' ) ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="tf_seo_term_desc"><?php esc_html_e( 'Meta description', 'terra-firma' ); ?></label></th>
			<td><textarea id="tf_seo_term_desc" name="tf_seo_term[description]" rows="3"><?php echo esc_textarea( (string) get_term_meta( $term->term_id, '_tf_seo_desc', true ) ); ?></textarea></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Search engines', 'terra-firma' ); ?></th>
			<td><label><input type="checkbox" name="tf_seo_term[noindex]" value="1" <?php checked( (bool) get_term_meta( $term->term_id, '_tf_seo_noindex', true ) ); ?> /> <?php esc_html_e( 'Hide this archive from search results', 'terra-firma' ); ?></label></td>
		</tr>
		<?php
	}

	public function term_save( $term_id ) {
		if ( ! isset( $_POST['tf_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_seo_term_nonce'] ) ), 'tf_seo_term' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$in = isset( $_POST['tf_seo_term'] ) && is_array( $_POST['tf_seo_term'] ) ? wp_unslash( $_POST['tf_seo_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$map = array(
			'_tf_seo_title'   => sanitize_text_field( $in['title'] ?? '' ),
			'_tf_seo_desc'    => sanitize_textarea_field( $in['description'] ?? '' ),
			'_tf_seo_noindex' => ! empty( $in['noindex'] ) ? '1' : '',
		);
		foreach ( $map as $k => $v ) {
			if ( '' === $v ) {
				delete_term_meta( $term_id, $k );
			} else {
				update_term_meta( $term_id, $k, $v );
			}
		}
	}
}

return new TF_Mod_SEO_Core();
