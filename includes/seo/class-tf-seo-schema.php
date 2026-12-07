<?php
/**
 * Extra structured data: local business, WooCommerce products, FAQs and the
 * typed nodes (service, product, software, event, course, video).
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Schema {

	/** LocalBusiness subtypes offered in settings. */
	public static function business_types() {
		return array(
			'LocalBusiness'               => __( 'Local business (general)', 'terra-firma' ),
			'ProfessionalService'         => __( 'Professional service', 'terra-firma' ),
			'Store'                       => __( 'Shop or store', 'terra-firma' ),
			'Restaurant'                  => __( 'Restaurant', 'terra-firma' ),
			'CafeOrCoffeeShop'            => __( 'Café or coffee shop', 'terra-firma' ),
			'MedicalBusiness'             => __( 'Medical practice', 'terra-firma' ),
			'Dentist'                     => __( 'Dentist', 'terra-firma' ),
			'LegalService'                => __( 'Legal service', 'terra-firma' ),
			'FinancialService'            => __( 'Financial service', 'terra-firma' ),
			'RealEstateAgent'             => __( 'Real estate agent', 'terra-firma' ),
			'HomeAndConstructionBusiness' => __( 'Home services or construction', 'terra-firma' ),
			'AutomotiveBusiness'          => __( 'Automotive business', 'terra-firma' ),
			'HealthAndBeautyBusiness'     => __( 'Health and beauty', 'terra-firma' ),
			'LodgingBusiness'             => __( 'Hotel or lodging', 'terra-firma' ),
			'SportsActivityLocation'      => __( 'Gym or sports venue', 'terra-firma' ),
			'ChildCare'                   => __( 'Child care', 'terra-firma' ),
			'NonprofitOrganization'       => __( 'Nonprofit (not a storefront)', 'terra-firma' ),
		);
	}

	private static function s( $key, $default = '' ) {
		return trim( (string) TF_SEO::setting( $key, $default ) );
	}

	public static function local_enabled() {
		return (bool) TF_SEO::setting( 'local_enabled', false ) && 'person' !== TF_SEO::setting( 'entity', 'organization' );
	}

	/** Postal address node from settings (or null). */
	public static function address() {
		$a = array_filter(
			array(
				'streetAddress'   => self::s( 'local_street' ),
				'addressLocality' => self::s( 'local_city' ),
				'addressRegion'   => self::s( 'local_region' ),
				'postalCode'      => self::s( 'local_postcode' ),
				'addressCountry'  => self::s( 'local_country' ),
			),
			'strlen'
		);
		return $a ? array( '@type' => 'PostalAddress' ) + $a : null;
	}

	/**
	 * Parse opening hours, one rule per line: "Mo-Fr 09:00-17:00", "Sa 10:00-14:00".
	 *
	 * @return array OpeningHoursSpecification nodes.
	 */
	public static function hours() {
		$days = array( 'mo' => 'Monday', 'tu' => 'Tuesday', 'we' => 'Wednesday', 'th' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'su' => 'Sunday' );
		$keys = array_keys( $days );
		$out  = array();
		foreach ( preg_split( '/\r\n|\r|\n/', self::s( 'local_hours' ) ) as $line ) {
			if ( ! preg_match( '/^\s*([a-z]{2})(?:\s*-\s*([a-z]{2}))?(?:\s*,\s*[a-z]{2})*\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\s*$/i', $line, $m ) ) {
				continue;
			}
			$from = array_search( strtolower( $m[1] ), $keys, true );
			$to   = '' !== $m[2] ? array_search( strtolower( $m[2] ), $keys, true ) : $from;
			if ( false === $from || false === $to ) {
				continue;
			}
			$list = array();
			for ( $i = $from; ; $i = ( $i + 1 ) % 7 ) {
				$list[] = $days[ $keys[ $i ] ];
				if ( $i === $to || count( $list ) > 7 ) {
					break;
				}
			}
			// Extra single days listed with commas ("Mo,We,Fr 09:00-12:00").
			if ( preg_match_all( '/,\s*([a-z]{2})/i', $line, $more ) ) {
				foreach ( $more[1] as $d ) {
					if ( isset( $days[ strtolower( $d ) ] ) ) {
						$list[] = $days[ strtolower( $d ) ];
					}
				}
			}
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( array_unique( $list ) ),
				'opens'     => str_pad( $m[3], 5, '0', STR_PAD_LEFT ),
				'closes'    => str_pad( $m[4], 5, '0', STR_PAD_LEFT ),
			);
		}
		return $out;
	}

	/** Turn the site's Organization node into a local business. */
	public static function apply_local( $entity ) {
		if ( ! self::local_enabled() ) {
			return $entity;
		}
		$type = self::s( 'local_type', 'LocalBusiness' );
		$type = array_key_exists( $type, self::business_types() ) ? $type : 'LocalBusiness';
		if ( 'NonprofitOrganization' === $type ) {
			$entity['@type'] = array( 'Organization', 'NGO' );
		} else {
			$entity['@type'] = array( 'Organization', $type );
		}
		$addr = self::address();
		if ( $addr ) {
			$entity['address'] = $addr;
		}
		foreach ( array( 'telephone' => 'local_phone', 'email' => 'local_email', 'priceRange' => 'local_price' ) as $prop => $key ) {
			if ( '' !== self::s( $key ) ) {
				$entity[ $prop ] = self::s( $key );
			}
		}
		$lat = self::s( 'local_lat' );
		$lng = self::s( 'local_lng' );
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			$entity['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng );
		}
		$hours = self::hours();
		if ( $hours && 'NonprofitOrganization' !== $type ) {
			$entity['openingHoursSpecification'] = $hours;
		}
		if ( empty( $entity['logo'] ) && ! empty( $entity['image'] ) ) {
			$entity['logo'] = $entity['image'];
		}
		if ( ! empty( $entity['logo'] ) ) {
			$entity['image'] = $entity['logo'];
		}
		return $entity;
	}

	/** [tf_business_info] — visible address, phone and hours (helps Google match the schema). */
	public static function business_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'show' => 'address,phone,email,hours' ), $atts, 'tf_business_info' );
		$show = array_map( 'trim', explode( ',', strtolower( $atts['show'] ) ) );
		$out  = array();
		$addr = self::address();
		if ( $addr && in_array( 'address', $show, true ) ) {
			$line2 = trim( implode( ' ', array_filter( array( $addr['addressLocality'] ?? '', $addr['addressRegion'] ?? '', $addr['postalCode'] ?? '' ) ) ) );
			$out[] = '<div class="tf-biz-address">' . esc_html( $addr['streetAddress'] ?? '' ) . ( $line2 ? '<br>' . esc_html( $line2 ) : '' ) . ( ! empty( $addr['addressCountry'] ) ? '<br>' . esc_html( $addr['addressCountry'] ) : '' ) . '</div>';
		}
		if ( self::s( 'local_phone' ) && in_array( 'phone', $show, true ) ) {
			$out[] = '<div class="tf-biz-phone"><a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', self::s( 'local_phone' ) ) ) . '">' . esc_html( self::s( 'local_phone' ) ) . '</a></div>';
		}
		if ( self::s( 'local_email' ) && in_array( 'email', $show, true ) ) {
			$out[] = '<div class="tf-biz-email"><a href="mailto:' . esc_attr( antispambot( self::s( 'local_email' ) ) ) . '">' . esc_html( antispambot( self::s( 'local_email' ) ) ) . '</a></div>';
		}
		if ( in_array( 'hours', $show, true ) ) {
			$hours = self::hours();
			if ( $hours ) {
				$rows = '';
				foreach ( $hours as $h ) {
					$d     = $h['dayOfWeek'];
					$label = count( $d ) > 2 ? self::day( $d[0] ) . '–' . self::day( end( $d ) ) : implode( ', ', array_map( array( __CLASS__, 'day' ), $d ) );
					$rows .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( self::time( $h['opens'] ) . ' – ' . self::time( $h['closes'] ) ) . '</td></tr>';
				}
				$out[] = '<table class="tf-biz-hours"><caption class="screen-reader-text">' . esc_html__( 'Opening hours', 'terra-firma' ) . '</caption>' . $rows . '</table>';
			}
		}
		return $out ? '<div class="tf-business-info">' . implode( '', $out ) . '</div>' : '';
	}

	public static function day( $english ) {
		global $wp_locale;
		$map = array( 'Sunday' => 0, 'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6 );
		return $wp_locale ? $wp_locale->get_weekday( $map[ $english ] ) : $english;
	}

	private static function time( $hm ) {
		$t = strtotime( '2000-01-01 ' . $hm );
		return $t ? wp_date( (string) get_option( 'time_format', 'g:i a' ), $t, new DateTimeZone( 'UTC' ) ) : $hm;
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce                                                         */
	/* ------------------------------------------------------------------ */

	public static function woo_enabled() {
		return function_exists( 'wc_get_product' ) && (bool) TF_SEO::setting( 'woo_schema', true );
	}

	/** Stop WooCommerce printing its own product JSON-LD so there is one clean graph. */
	public static function quiet_woocommerce() {
		if ( ! self::woo_enabled() || ! function_exists( 'WC' ) || ! WC()->structured_data ) {
			return;
		}
		remove_action( 'wp_footer', array( WC()->structured_data, 'output_structured_data' ), 10 );
		remove_action( 'woocommerce_single_product_summary', array( WC()->structured_data, 'generate_product_data' ), 60 );
	}

	private static function availability( $product ) {
		if ( $product->is_on_backorder() ) {
			return 'https://schema.org/BackOrder';
		}
		return $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
	}

	private static function brand( $product ) {
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = get_the_terms( $product->get_id(), $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					return $terms[0]->name;
				}
			}
		}
		$attr = $product->get_attribute( 'brand' );
		return $attr ? $attr : self::s( 'woo_brand' );
	}

	/** Product node for a WooCommerce product. */
	public static function woo_product( $post, $url, $entity_id, $desc, $image ) {
		$product = wc_get_product( $post );
		if ( ! $product ) {
			return null;
		}
		$node = array(
			'@type'            => 'Product',
			'@id'              => $url . '#product',
			'name'             => wp_strip_all_tags( $product->get_name() ),
			'url'              => $url,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);
		$d = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
		$d = '' !== trim( wp_strip_all_tags( (string) $d ) ) ? TF_SEO::trim_text( $d, 5000 ) : $desc;
		if ( $d ) {
			$node['description'] = $d;
		}
		$imgs = array();
		if ( $product->get_image_id() ) {
			$imgs[] = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
		}
		foreach ( array_slice( $product->get_gallery_image_ids(), 0, 5 ) as $gid ) {
			$imgs[] = wp_get_attachment_image_url( $gid, 'full' );
		}
		$imgs = array_values( array_filter( $imgs ) );
		if ( ! $imgs && $image ) {
			$imgs = array( $image );
		}
		if ( $imgs ) {
			$node['image'] = $imgs;
		}
		if ( $product->get_sku() ) {
			$node['sku'] = $product->get_sku();
		}
		$gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		if ( '' !== $gtin && ctype_digit( $gtin ) ) {
			$node['gtin'] = $gtin;
		}
		$brand = self::brand( $product );
		if ( $brand ) {
			$node['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		}

		$currency = get_woocommerce_currency();
		$until    = gmdate( 'Y-12-31', strtotime( '+1 year' ) );
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$vals   = array_filter( array_map( 'floatval', (array) ( $prices['price'] ?? array() ) ) );
			if ( $vals ) {
				$node['offers'] = array(
					'@type'         => 'AggregateOffer',
					'lowPrice'      => wc_format_decimal( min( $vals ), wc_get_price_decimals() ),
					'highPrice'     => wc_format_decimal( max( $vals ), wc_get_price_decimals() ),
					'offerCount'    => count( $vals ),
					'priceCurrency' => $currency,
					'availability'  => self::availability( $product ),
					'url'           => $url,
				);
			}
		} elseif ( '' !== (string) $product->get_price() ) {
			$offer = array(
				'@type'           => 'Offer',
				'price'           => wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() ),
				'priceCurrency'   => $currency,
				'priceValidUntil' => $product->is_on_sale() && $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d' ) : $until,
				'availability'    => self::availability( $product ),
				'itemCondition'   => 'https://schema.org/NewCondition',
				'url'             => $url,
				'seller'          => array( '@id' => $entity_id ),
			);
			$node['offers'] = $offer;
		}

		if ( $product->get_review_count() > 0 && wc_review_ratings_enabled() ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $product->get_average_rating(),
				'reviewCount' => (int) $product->get_review_count(),
				'bestRating'  => '5',
				'worstRating' => '1',
			);
			$reviews = get_comments( array( 'post_id' => $product->get_id(), 'status' => 'approve', 'type' => 'review', 'number' => 5 ) );
			$list    = array();
			foreach ( $reviews as $r ) {
				$rating = (int) get_comment_meta( $r->comment_ID, 'rating', true );
				if ( $rating < 1 ) {
					continue;
				}
				$list[] = array(
					'@type'         => 'Review',
					'reviewRating'  => array( '@type' => 'Rating', 'ratingValue' => (string) $rating, 'bestRating' => '5', 'worstRating' => '1' ),
					'author'        => array( '@type' => 'Person', 'name' => $r->comment_author ),
					'reviewBody'    => wp_strip_all_tags( $r->comment_content ),
					'datePublished' => mysql2date( 'c', $r->comment_date_gmt ),
				);
			}
			if ( $list ) {
				$node['review'] = $list;
			}
		}
		return $node;
	}

	/** Open Graph product tags. */
	public static function woo_og( $post ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post ) : null;
		if ( ! $product ) {
			return array();
		}
		$tags = array( 'og:type' => 'product' );
		if ( '' !== (string) $product->get_price() ) {
			$tags['product:price:amount']   = wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() );
			$tags['product:price:currency'] = get_woocommerce_currency();
		}
		$tags['product:availability'] = $product->is_in_stock() ? 'in stock' : 'out of stock';
		if ( $product->get_sku() ) {
			$tags['product:retailer_item_id'] = $product->get_sku();
		}
		return $tags;
	}

	/* ------------------------------------------------------------------ */
	/* FAQ                                                                 */
	/* ------------------------------------------------------------------ */

	public static function faq_node( $post, $url ) {
		$items = TF_SEO::faq( $post->ID );
		if ( ! $items ) {
			return null;
		}
		return array(
			'@type'      => 'FAQPage',
			'@id'        => $url . '#faq',
			'isPartOf'   => array( '@id' => $url . '#webpage' ),
			'mainEntity' => array_map(
				function ( $it ) {
					return array(
						'@type'          => 'Question',
						'name'           => $it['q'],
						'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_kses( $it['a'], array( 'a' => array( 'href' => true ), 'br' => array(), 'p' => array(), 'strong' => array(), 'em' => array(), 'ul' => array(), 'ol' => array(), 'li' => array() ) ) ),
					);
				},
				$items
			),
		);
	}

	/** Visible FAQ list: [tf_faq] or appended to the content when the page asks for it. */
	public static function faq_html( $post_id ) {
		$items = TF_SEO::faq( $post_id );
		if ( ! $items ) {
			return '';
		}
		$html = '<div class="tf-faq">';
		foreach ( $items as $it ) {
			$html .= '<details class="tf-faq-item"><summary class="tf-faq-q">' . esc_html( $it['q'] ) . '</summary><div class="tf-faq-a">' . wpautop( wp_kses_post( $it['a'] ) ) . '</div></details>';
		}
		return $html . '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Typed nodes                                                         */
	/* ------------------------------------------------------------------ */

	private static function offer( $d, $url ) {
		if ( ! isset( $d['price'] ) || '' === $d['price'] ) {
			return null;
		}
		$price = preg_replace( '/[^\d.]/', '', str_replace( ',', '.', $d['price'] ) );
		return array(
			'@type'         => 'Offer',
			'price'         => '' === $price ? '0' : $price,
			'priceCurrency' => strtoupper( $d['currency'] ?? '' ) ? strtoupper( $d['currency'] ) : ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD' ),
			'url'           => $url,
			'availability'  => 'https://schema.org/InStock',
		);
	}

	private static function youtube_id( $url ) {
		return preg_match( '#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{11})#', (string) $url, $m ) ? $m[1] : '';
	}

	/** First YouTube link or embed in the content. */
	private static function first_video( $post ) {
		return preg_match( '#https?://(?:www\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)[A-Za-z0-9_-]{11}#', (string) $post->post_content, $m ) ? $m[0] : '';
	}

	/**
	 * Node for Service, Product, SoftwareApplication, Event, Course or VideoObject.
	 */
	public static function typed( $type, $post, $url, $entity_id, $name, $desc, $image ) {
		$d    = TF_SEO::schema_data_for( $post->ID );
		$node = array(
			'@type'            => $type,
			'@id'              => $url . '#' . strtolower( $type ),
			'name'             => $name,
			'url'              => $url,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);
		if ( $desc ) {
			$node['description'] = $desc;
		}
		if ( $image ) {
			$node['image'] = $image;
		}
		$offer = self::offer( $d, $url );
		switch ( $type ) {
			case 'Service':
				$node['provider'] = array( '@id' => $entity_id );
				if ( ! empty( $d['area'] ) ) {
					$node['areaServed'] = $d['area'];
				}
				if ( $offer ) {
					$node['offers'] = $offer;
				}
				break;
			case 'Product':
				if ( ! empty( $d['brand'] ) ) {
					$node['brand'] = array( '@type' => 'Brand', 'name' => $d['brand'] );
				}
				if ( ! empty( $d['sku'] ) ) {
					$node['sku'] = $d['sku'];
				}
				if ( $offer ) {
					$node['offers'] = $offer;
				}
				break;
			case 'SoftwareApplication':
				$node['applicationCategory'] = ! empty( $d['category'] ) ? $d['category'] : 'BusinessApplication';
				$node['operatingSystem']     = ! empty( $d['os'] ) ? $d['os'] : 'Web';
				$node['offers']              = $offer ? $offer : array( '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD' );
				$node['publisher']           = array( '@id' => $entity_id );
				break;
			case 'Event':
				if ( empty( $d['start'] ) ) {
					return null; // Google requires a start date.
				}
				$tz                = wp_timezone();
				$node['startDate'] = ( new DateTime( $d['start'], $tz ) )->format( 'c' );
				if ( ! empty( $d['end'] ) ) {
					$node['endDate'] = ( new DateTime( $d['end'], $tz ) )->format( 'c' );
				}
				$loc    = trim( (string) ( $d['location'] ?? '' ) );
				$online = '' === $loc || 'online' === strtolower( $loc );
				$node['eventAttendanceMode'] = $online ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode';
				$node['eventStatus']         = 'https://schema.org/EventScheduled';
				$node['location']            = $online ? array( '@type' => 'VirtualLocation', 'url' => $url ) : array( '@type' => 'Place', 'name' => $loc, 'address' => $loc );
				$node['organizer']           = array( '@id' => $entity_id );
				if ( $offer ) {
					$offer['validFrom'] = get_post_time( 'c', true, $post );
					$node['offers']     = $offer;
				}
				break;
			case 'Course':
				$node['provider'] = ! empty( $d['provider'] ) ? array( '@type' => 'Organization', 'name' => $d['provider'] ) : array( '@id' => $entity_id );
				if ( $offer ) {
					$node['offers'] = $offer + array( 'category' => 'Paid' );
				}
				break;
			case 'VideoObject':
				$video = ! empty( $d['video_url'] ) ? $d['video_url'] : self::first_video( $post );
				if ( ! $video ) {
					return null;
				}
				$yt = self::youtube_id( $video );
				if ( $yt ) {
					$node['embedUrl']     = 'https://www.youtube.com/embed/' . $yt;
					$node['thumbnailUrl'] = $image ? $image : 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg';
				} else {
					$node['contentUrl']   = $video;
					$node['thumbnailUrl'] = $image;
				}
				unset( $node['image'] );
				$node['uploadDate'] = ! empty( $d['video_date'] ) ? $d['video_date'] : get_post_time( 'c', true, $post );
				if ( empty( $node['description'] ) ) {
					$node['description'] = $name;
				}
				break;
		}
		return $node;
	}
}
