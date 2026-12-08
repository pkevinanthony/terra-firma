<?php
/**
 * Draws a feed: [tf_feed id="123"], the Social Feed block, and the editor's live preview.
 */

defined( 'ABSPATH' ) || exit;

class TF_Social_Render {

	private static $data = array();

	public static function register_assets() {
		wp_register_style( 'tf-social', TF_URL . 'assets/social.css', array(), TF_VERSION );
		wp_register_script( 'tf-social', TF_URL . 'assets/social.js', array(), TF_VERSION, true );
		if ( function_exists( 'wp_script_add_data' ) ) {
			wp_script_add_data( 'tf-social', 'strategy', 'defer' );
		}
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tf_feed' );
		$id   = (int) $atts['id'];
		if ( ! $id || TF_Social::CPT !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return current_user_can( TF_Social::cap() ) ? '<p><em>' . esc_html__( 'Social feed not found or not published.', 'terra-firma' ) . '</em></p>' : '';
		}
		return self::render( TF_Social::feed( $id ), 'tf-feed-' . $id );
	}

	/** Posts from all the feed's accounts, newest first, without hidden ones. */
	public static function merged( $f, $limit = 0, $keep_hidden = false ) {
		$all = array();
		foreach ( $f['sources'] as $key ) {
			foreach ( TF_Social::posts( $key ) as $p ) {
				if ( 'review' === $p['type'] && (int) $p['rating'] < $f['min_stars'] ) {
					continue;
				}
				$p['hidden'] = in_array( $p['uid'], $f['hidden'], true );
				if ( $p['hidden'] && ! $keep_hidden ) {
					continue;
				}
				$all[] = $p;
			}
		}
		usort(
			$all,
			function ( $a, $b ) {
				return (int) $b['time'] - (int) $a['time'];
			}
		);
		return $limit ? array_slice( $all, 0, $limit ) : $all;
	}

	private static function num( $n ) {
		if ( null === $n ) {
			return '';
		}
		$n = (int) $n;
		if ( $n >= 1000000 ) {
			return round( $n / 1000000, 1 ) . 'M';
		}
		if ( $n >= 10000 ) {
			return round( $n / 1000 ) . 'K';
		}
		if ( $n >= 1000 ) {
			return round( $n / 1000, 1 ) . 'K';
		}
		return (string) $n;
	}

	private static function icon( $name ) {
		$p = array(
			'heart'   => 'M12 21s-7-4.4-9.3-8.6C1 9.2 2.7 5.5 6.2 5.1 8.3 4.9 10 6 12 8c2-2 3.7-3.1 5.8-2.9 3.5.4 5.2 4.1 3.5 7.3C19 16.6 12 21 12 21z',
			'comment' => 'M4 4h16v12H8l-4 4z',
			'eye'     => 'M12 5C6 5 2 12 2 12s4 7 10 7 10-7 10-7-4-7-10-7zm0 11a4 4 0 110-8 4 4 0 010 8z',
			'play'    => 'M8 5v14l11-7z',
			'album'   => 'M7 3h14v14H7zM3 7v14h14',
			'star'    => 'M12 2l3 7 7 .6-5.3 4.7 1.6 7.2L12 17.8 5.7 21.5l1.6-7.2L2 9.6 9 9z',
		);
		return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . esc_attr( $p[ $name ] ?? '' ) . '"/></svg>';
	}

	private static function stars( $n ) {
		$out = '<span class="tf-feed-stars" role="img" aria-label="' . esc_attr( sprintf( /* translators: %d: rating */ __( '%d out of 5 stars', 'terra-firma' ), $n ) ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$out .= '<i class="' . ( $i <= $n ? 'on' : '' ) . '">' . self::icon( 'star' ) . '</i>';
		}
		return $out . '</span>';
	}

	/** Hand-picked posts show their real date only when the network gave one. */
	private static function when( $p ) {
		$t = ! empty( $p['picked'] ) ? (int) ( $p['posted'] ?? 0 ) : (int) $p['time'];
		return $t ? array( $t, wp_date( get_option( 'date_format' ), $t ) ) : array( 0, '' );
	}

	private static function excerpt( $t, $words = 22 ) {
		return wp_trim_words( wp_strip_all_tags( (string) $t ), $words, '…' );
	}

	/**
	 * @param array  $f    Feed settings (TF_Social::clean_feed()).
	 * @param string $dom  Element id.
	 */
	public static function render( $f, $dom = 'tf-feed' ) {
		wp_enqueue_style( 'tf-social' );
		wp_enqueue_script( 'tf-social' );

		if ( empty( $f['sources'] ) ) {
			return current_user_can( TF_Social::cap() ) ? '<div class="tf-feed-empty">' . esc_html__( 'Choose at least one account for this feed.', 'terra-firma' ) . '</div>' : '';
		}
		$pool  = $f['more'] && 'carousel' !== $f['layout'] ? $f['count'] * 4 : $f['count'];
		$posts = self::merged( $f, $pool );
		if ( ! $posts ) {
			return current_user_can( TF_Social::cap() ) ? '<div class="tf-feed-empty">' . esc_html__( 'No posts yet. They appear after the first check, usually within a minute of connecting.', 'terra-firma' ) . '</div>' : '';
		}

		$wide = true;
		foreach ( $posts as $p ) {
			if ( ! in_array( $p['network'], array( 'youtube', 'vimeo' ), true ) || 'short' === $p['type'] ) {
				$wide = false;
				break;
			}
		}
		$style = sprintf( '--tf-cols:%d;--tf-cols-t:%d;--tf-cols-m:%d;--tf-gap:%dpx;--tf-radius:%dpx', $f['cols'][0], $f['cols'][1], $f['cols'][2], $f['gap'], $f['radius'] );
		$cls   = 'tf-feed tf-feed--' . $f['layout'] . ' tf-feed--cap-' . $f['caption'] . ( $wide ? ' tf-feed--wide' : '' );
		$html  = '<div id="' . esc_attr( $dom ) . '" class="' . esc_attr( $cls ) . '" style="' . esc_attr( $style ) . '" data-count="' . (int) $f['count'] . '" data-shop="' . esc_attr( $f['shop_text'] ) . '"' . ( $f['lightbox'] ? ' data-lightbox="1"' : '' ) . ( 'carousel' === $f['layout'] && $f['autoplay'] ? ' data-autoplay="' . (int) $f['autoplay'] . '"' : '' ) . '>';

		// Header: the first account in the feed.
		$acc = TF_Social::account( $f['sources'][0] );
		if ( $f['header'] && $acc && 'links' !== $acc['network'] ) {
			$html .= '<div class="tf-feed-head">';
			if ( $acc['avatar'] ) {
				$html .= '<img class="tf-feed-avatar" src="' . esc_url( $acc['avatar'] ) . '" alt="" width="56" height="56" loading="lazy">';
			}
			$html .= '<div class="tf-feed-who"><strong>' . esc_html( $acc['name'] ? $acc['name'] : $acc['username'] ) . '</strong>';
			if ( $acc['username'] ) {
				$html .= '<span>@' . esc_html( $acc['username'] ) . '</span>';
			} elseif ( 'google' === $acc['network'] && ! empty( $acc['rating'] ) ) {
				$html .= '<span class="tf-feed-score">' . esc_html( number_format_i18n( (float) $acc['rating'], 1 ) ) . ' ' . self::stars( (int) round( (float) $acc['rating'] ) ) . ' ' . esc_html( sprintf( /* translators: %s: number of reviews */ _n( '%s review on Google', '%s reviews on Google', (int) $acc['count'], 'terra-firma' ), number_format_i18n( (int) $acc['count'] ) ) ) . '</span>';
			}
			$html .= '</div>';
			if ( $f['follow'] && $acc['link'] ) {
				$labels = array(
					'instagram' => __( 'Follow on Instagram', 'terra-firma' ),
					'facebook'  => __( 'Follow on Facebook', 'terra-firma' ),
					'youtube'   => __( 'Subscribe on YouTube', 'terra-firma' ),
					'woo'       => __( 'Visit the shop', 'terra-firma' ),
					'google'    => __( 'Review us on Google', 'terra-firma' ),
				);
				if ( 'links' === $acc['network'] ) {
					$labels['links'] = '';
				}
				$href  = 'google' === $acc['network'] && ! empty( $acc['review'] ) ? $acc['review'] : $acc['link'];
				$html .= ( isset( $labels[ $acc['network'] ] ) && '' === $labels[ $acc['network'] ] ) ? '' : '<a class="tf-feed-follow" href="' . esc_url( $href ) . '" target="_blank" rel="noopener">' . esc_html( $labels[ $acc['network'] ] ?? __( 'Follow', 'terra-firma' ) ) . '</a>';
			}
			$html .= '</div>';
		}

		$html  .= '<div class="tf-feed-items">';
		$data   = array();
		$google = false;
		foreach ( $posts as $i => $p ) {
			$img    = $p['thumb'] ? $p['thumb'] : ( $p['image'] ?? '' );
			$shop   = $f['shop'][ $p['uid'] ] ?? '';
			$later  = $i >= $f['count'];
			$review = 'review' === $p['type'];
			$text   = $p['title'] && 'youtube' === $p['network'] ? $p['title'] : $p['text'];
			$data[] = array(
				'face'   => 'google' === $p['network'] ? $img : '',
				'n'      => $p['network'],
				't'      => $p['type'],
				'img'    => $review ? '' : $img,
				'video'  => $p['video'],
				'embed'  => $p['embed'],
				'link'   => $p['link'],
				'title'  => $p['title'] ?? '',
				'text'   => $review ? $p['text'] : wp_strip_all_tags( (string) $p['text'] ),
				'author' => $p['author'],
				'date'   => self::when( $p )[1],
				'rating' => (int) $p['rating'],
				'shop'   => $shop,
			);
			$html .= '<div class="tf-feed-item tf-feed-item--' . esc_attr( $p['network'] . ' tf-feed-item--' . $p['type'] ) . ( $later ? ' is-later' : '' ) . '"' . ( $later ? ' hidden' : '' ) . '>';
			if ( $review ) {
				$html .= '<a class="tf-feed-card" href="' . esc_url( $p['link'] ) . '" data-i="' . (int) $i . '">';
				$html .= self::stars( (int) $p['rating'] );
				$html .= '<p>' . esc_html( self::excerpt( $p['text'], 40 ) ) . '</p>';
				if ( 'google' === $p['network'] ) {
					$google = true;
					$html  .= '<span class="tf-feed-by">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy" width="28" height="28" referrerpolicy="no-referrer">' : '' ) . esc_html( $p['author'] ) . '<small>' . esc_html( wp_date( get_option( 'date_format' ), (int) $p['time'] ) ) . '</small></span>';
					$img    = '';
				} else {
					$html .= '<span class="tf-feed-by">' . esc_html( $p['author'] ) . ( ! empty( $p['verified'] ) ? ' · ' . esc_html__( 'Verified buyer', 'terra-firma' ) : '' ) . '</span>';
				}
				if ( $p['title'] ) {
					$html .= '<span class="tf-feed-product">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy" width="40" height="40">' : '' ) . esc_html( $p['title'] ) . '</span>';
				}
				$html .= '</a>';
			} else {
				$alt   = $text ? self::excerpt( $text, 16 ) : __( 'Post', 'terra-firma' );
				$html .= '<a class="tf-feed-media" href="' . esc_url( $p['link'] ) . '" target="_blank" rel="noopener" data-i="' . (int) $i . '">';
				if ( $img ) {
					$html .= '<img src="' . esc_url( $img ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async">';
				} else {
					$nets  = array(
						'tiktok'    => __( 'TikTok video', 'terra-firma' ),
						'x'         => __( 'Post on X', 'terra-firma' ),
						'threads'   => __( 'Post on Threads', 'terra-firma' ),
						'pinterest' => __( 'Pin on Pinterest', 'terra-firma' ),
					);
					$html .= '<span class="tf-feed-textonly tf-feed-net-' . esc_attr( $p['network'] ) . '">' . esc_html( $text ? self::excerpt( $text, 30 ) : ( $nets[ $p['network'] ] ?? __( 'Open post', 'terra-firma' ) ) ) . '</span>';
				}
				if ( in_array( $p['type'], array( 'video', 'reel', 'short' ), true ) ) {
					$html .= '<span class="tf-feed-badge">' . self::icon( 'play' ) . '</span>';
				} elseif ( 'album' === $p['type'] ) {
					$html .= '<span class="tf-feed-badge">' . self::icon( 'album' ) . '</span>';
				}
				if ( 'hover' === $f['caption'] ) {
					$html .= '<span class="tf-feed-over">';
					if ( $f['stats'] ) {
						$html .= self::stats( $p );
					}
					if ( $text ) {
						$html .= '<span class="tf-feed-cap">' . esc_html( self::excerpt( $text, 18 ) ) . '</span>';
					}
					$html .= '</span>';
				}
				$html .= '</a>';
				if ( 'below' === $f['caption'] || 'list' === $f['layout'] ) {
					$html .= '<div class="tf-feed-below">';
					if ( $text && ( $img || 'list' === $f['layout'] ) ) {
						$html .= '<p>' . esc_html( self::excerpt( $text, 'list' === $f['layout'] ? 50 : 22 ) ) . '</p>';
					}
					$when  = self::when( $p );
					$html .= '<div class="tf-feed-meta">' . ( $when[0] ? '<time datetime="' . esc_attr( gmdate( 'c', $when[0] ) ) . '">' . esc_html( $when[1] ) . '</time>' : '' ) . ( $f['stats'] ? self::stats( $p ) : '' ) . '</div>';
					$html .= '</div>';
				}
				if ( $shop ) {
					$html .= '<a class="tf-feed-shop" href="' . esc_url( $shop ) . '">' . esc_html( $f['shop_text'] ) . '</a>';
				}
			}
			$html .= '</div>';
		}
		$html .= '</div>';
		if ( $google ) {
			$html .= '<p class="tf-feed-attr">' . esc_html__( 'Reviews from Google', 'terra-firma' ) . '</p>';
		}

		if ( 'carousel' === $f['layout'] ) {
			$html .= '<button type="button" class="tf-feed-nav tf-feed-prev" aria-label="' . esc_attr__( 'Previous', 'terra-firma' ) . '">‹</button><button type="button" class="tf-feed-nav tf-feed-next" aria-label="' . esc_attr__( 'Next', 'terra-firma' ) . '">›</button>';
		} elseif ( $f['more'] && count( $posts ) > $f['count'] ) {
			$html .= '<div class="tf-feed-more-wrap"><button type="button" class="tf-feed-more">' . esc_html__( 'Load more', 'terra-firma' ) . '</button></div>';
		}
		$html .= '<script type="application/json" class="tf-feed-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
		$html .= '</div>';
		return $html;
	}

	private static function stats( $p ) {
		$out = '';
		if ( null !== $p['likes'] ) {
			$out .= '<span>' . self::icon( 'heart' ) . esc_html( self::num( $p['likes'] ) ) . '</span>';
		}
		if ( null !== $p['comments'] ) {
			$out .= '<span>' . self::icon( 'comment' ) . esc_html( self::num( $p['comments'] ) ) . '</span>';
		}
		if ( null !== $p['views'] ) {
			$out .= '<span>' . self::icon( 'eye' ) . esc_html( self::num( $p['views'] ) ) . '</span>';
		}
		return $out ? '<span class="tf-feed-stats">' . $out . '</span>' : '';
	}

	/** Block editor: "Social Feed". */
	public static function block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'tf-feed-block', '', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), TF_VERSION, true );
		$feeds = array( array( 'value' => 0, 'label' => __( '— Choose a feed —', 'terra-firma' ) ) );
		if ( is_admin() ) {
			foreach ( get_posts( array( 'post_type' => TF_Social::CPT, 'numberposts' => 200, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
				$feeds[] = array( 'value' => $p->ID, 'label' => $p->post_title );
			}
		}
		$t = wp_json_encode( __( 'Social Feed', 'terra-firma' ) );
		wp_add_inline_script(
			'tf-feed-block',
			'(function(b,e,c,be,ssr){var el=e.createElement,o=' . wp_json_encode( $feeds ) . ';function pick(p){return el(c.SelectControl,{label:' . wp_json_encode( __( 'Which feed', 'terra-firma' ) ) . ',value:p.attributes.id,options:o,onChange:function(v){p.setAttributes({id:parseInt(v,10)||0});}});}'
			. 'b.registerBlockType("terra-firma/feed",{apiVersion:2,title:' . $t . ',description:' . wp_json_encode( __( 'Instagram, Facebook, YouTube or review posts, from a feed made under Terra Firma › Social Feeds.', 'terra-firma' ) ) . ',icon:"instagram",category:"embed",supports:{align:["wide","full"],html:false},attributes:{id:{type:"number",default:0}},'
			. 'edit:function(p){var bp=be.useBlockProps();return el("div",bp,el(be.InspectorControls,null,el(c.PanelBody,{title:' . $t . '},pick(p))),p.attributes.id?el(ssr,{block:"terra-firma/feed",attributes:p.attributes}):el(c.Placeholder,{icon:"instagram",label:' . $t . ',instructions:' . wp_json_encode( __( 'Pick a feed to show. Make feeds under Terra Firma › Social Feeds.', 'terra-firma' ) ) . '},pick(p)));},save:function(){return null;}});})(wp.blocks,wp.element,wp.components,wp.blockEditor,wp.serverSideRender);'
		);
		register_block_type(
			'terra-firma/feed',
			array(
				'api_version'     => 2,
				'editor_script'   => 'tf-feed-block',
				'editor_style'    => 'tf-social',
				'attributes'      => array( 'id' => array( 'type' => 'number', 'default' => 0 ) ),
				'render_callback' => function ( $atts ) {
					return self::shortcode( array( 'id' => (int) ( $atts['id'] ?? 0 ) ) );
				},
			)
		);
	}
}
