<?php
/**
 * Lays out WooCommerce invoices and packing slips with TF_PDF.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tf-pdf.php';

class TF_Invoice_PDF {

	/** @var array Settings: shop_name, shop_address, logo, tax_id, footer, accent, paper, show_sku, invoice_title, slip_title. */
	private $s;

	/** @var TF_PDF */
	private $pdf;

	private $m = 40; // Page margin.
	private $y = 0;

	/** Pages where each document starts, for "Page x of y" per document. */
	private $docs = array();

	public function __construct( $settings ) {
		$this->s   = wp_parse_args(
			$settings,
			array(
				'shop_name'     => get_bloginfo( 'name' ),
				'shop_address'  => '',
				'logo'          => '',
				'tax_id'        => '',
				'footer'        => '',
				'accent'        => '#1f3a2e',
				'paper'         => 'A4',
				'show_sku'      => true,
				'invoice_title' => __( 'Invoice', 'terra-firma' ),
				'slip_title'    => __( 'Packing slip', 'terra-firma' ),
				'credit_title'  => __( 'Credit note', 'terra-firma' ),
				'credit_number' => null, // callable( WC_Order ) => credit note number.
				'number'        => null, // callable( WC_Order ) => invoice number.
				'date'          => null, // callable( WC_Order ) => invoice date (timestamp).
			)
		);
		$this->pdf = new TF_PDF( $this->s['paper'] );
	}

	/**
	 * Render orders into one PDF.
	 *
	 * @param WC_Order[] $orders
	 * @param string     $type invoice|slip
	 * @return string PDF bytes.
	 */
	public function render( $orders, $type = 'invoice' ) {
		foreach ( $orders as $order ) {
			$this->docs[] = $this->pdf->page_count();
			$this->document( $order, $type );
		}
		$this->footers();
		return $this->pdf->output( $this->title_for( $type ) );
	}

	/* ---------------- Helpers ---------------- */

	private function title_for( $type ) {
		return 'invoice' === $type ? $this->s['invoice_title'] : ( 'credit' === $type ? $this->s['credit_title'] : $this->s['slip_title'] );
	}

	private static function plain( $html ) {
		$t = wp_strip_all_tags( (string) $html );
		$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/[ \t]+/', ' ', $t ) );
	}

	private function money( $amount, $order ) {
		return self::plain( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) );
	}

	private function bottom() {
		return $this->pdf->height() - 70;
	}

	private function need( $space, $order, $type ) {
		if ( $this->y + $space > $this->bottom() ) {
			$this->pdf->add_page();
			$this->y = $this->m + 10;
			$this->table_head( $type );
		}
	}

	private function logo_bytes() {
		$url = (string) $this->s['logo'];
		if ( '' === $url ) {
			return '';
		}
		// Read local uploads straight from disk.
		$id = attachment_url_to_postid( $url );
		if ( $id ) {
			$file = get_attached_file( $id );
			if ( $file && is_readable( $file ) ) {
				return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		$res = wp_safe_remote_get( $url, array( 'timeout' => 8 ) );
		return is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
	}

	/* ---------------- Layout ---------------- */

	private function document( $order, $type ) {
		$pdf = $this->pdf;
		$pdf->add_page();
		$m      = $this->m;
		$right  = $pdf->width() - $m;
		$accent = $this->s['accent'];

		// Shop identity, top left.
		$y    = $m;
		$logo = $this->logo_bytes();
		$h    = $logo ? $pdf->image( $logo, $m, $y, 170, 60 ) : 0;
		if ( $h ) {
			$y += $h + 12;
		} else {
			$pdf->text( $m, $y + 16, $this->s['shop_name'], 16, true, $accent );
			$y += 26;
		}
		foreach ( preg_split( '/\r\n|\r|\n/', trim( (string) $this->s['shop_address'] ) ) as $line ) {
			if ( '' !== trim( $line ) ) {
				$pdf->text( $m, $y + 9, $line, 9, false, '#555555' );
				$y += 12;
			}
		}
		if ( '' !== (string) $this->s['tax_id'] ) {
			$pdf->text( $m, $y + 9, $this->s['tax_id'], 9, false, '#555555' );
			$y += 12;
		}

		// Title and details, top right.
		$title = $this->title_for( $type );
		$pdf->text( $right, $m + 20, function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $title ) : strtoupper( $title ), 20, true, $accent, 'right' );
		$rows = array();
		if ( 'invoice' === $type && is_callable( $this->s['number'] ) ) {
			$rows[ __( 'Invoice number', 'terra-firma' ) ] = (string) call_user_func( $this->s['number'], $order );
			$ts = is_callable( $this->s['date'] ) ? (int) call_user_func( $this->s['date'], $order ) : 0;
			if ( $ts ) {
				$rows[ __( 'Invoice date', 'terra-firma' ) ] = wp_date( get_option( 'date_format' ), $ts );
			}
		}
		if ( 'credit' === $type ) {
			if ( is_callable( $this->s['credit_number'] ) ) {
				$rows[ __( 'Credit note number', 'terra-firma' ) ] = (string) call_user_func( $this->s['credit_number'], $order );
			}
			$refunds = $order->get_refunds();
			$last    = $refunds ? reset( $refunds ) : null;
			if ( $last && $last->get_date_created() ) {
				$rows[ __( 'Credit note date', 'terra-firma' ) ] = wc_format_datetime( $last->get_date_created() );
			}
			$inv = (string) $order->get_meta( '_tf_invoice_number' );
			if ( '' !== $inv ) {
				$rows[ __( 'For invoice', 'terra-firma' ) ] = $inv;
			}
		}
		$rows[ __( 'Order number', 'terra-firma' ) ] = $order->get_order_number();
		if ( $order->get_date_created() ) {
			$rows[ __( 'Order date', 'terra-firma' ) ] = wc_format_datetime( $order->get_date_created() );
		}
		if ( 'invoice' === $type && $order->get_payment_method_title() ) {
			$rows[ __( 'Payment method', 'terra-firma' ) ] = $order->get_payment_method_title();
		}
		if ( 'slip' === $type && $order->get_shipping_method() ) {
			$rows[ __( 'Shipping method', 'terra-firma' ) ] = $order->get_shipping_method();
		}
		$ry = $m + 40;
		foreach ( $rows as $label => $value ) {
			$pdf->text( $right - 130, $ry, $label, 9, false, '#666666', 'right' );
			$pdf->text( $right, $ry, self::plain( $value ), 9, true, '#111111', 'right' );
			$ry += 13;
		}

		// Addresses.
		$this->y = max( $y, $ry ) + 18;
		$colw    = ( $pdf->width() - 2 * $m - 20 ) / 2;
		$billing = self::plain( str_replace( array( '<br/>', '<br>', '<br />' ), "\n", (string) $order->get_formatted_billing_address() ) );
		$ship    = $order->has_shipping_address() ? self::plain( str_replace( array( '<br/>', '<br>', '<br />' ), "\n", (string) $order->get_formatted_shipping_address() ) ) : '';
		$vat     = (string) $order->get_meta( '_billing_vat_number' );
		$vat     = '' !== $vat ? $vat : (string) $order->get_meta( '_wc_other/terra-firma/vat-number' );
		$blocks  = in_array( $type, array( 'invoice', 'credit' ), true )
			? array( __( 'Bill to', 'terra-firma' ) => $billing . ( $order->get_billing_email() ? "\n" . $order->get_billing_email() : '' ) . ( $order->get_billing_phone() ? "\n" . $order->get_billing_phone() : '' ) . ( '' !== $vat ? "\n" . __( 'VAT number', 'terra-firma' ) . ': ' . $vat : '' ) )
			: array();
		if ( '' !== $ship ) {
			$blocks[ __( 'Ship to', 'terra-firma' ) ] = $ship;
		} elseif ( 'slip' === $type ) {
			$blocks[ __( 'Ship to', 'terra-firma' ) ] = $billing . ( $order->get_billing_phone() ? "\n" . $order->get_billing_phone() : '' );
		}
		$x    = $m;
		$maxy = $this->y;
		foreach ( $blocks as $label => $text ) {
			$pdf->text( $x, $this->y, function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $label ) : strtoupper( $label ), 8, true, $accent );
			$end  = $pdf->paragraph( $x, $this->y + 14, $text, $colw, 10, false, '#111111', 1.3 );
			$maxy = max( $maxy, $end );
			$x   += $colw + 20;
		}
		$this->y = $maxy + 16;

		if ( 'credit' === $type ) {
			$this->table_head( 'invoice' );
			$this->credit_body( $order );
		} else {
			$this->table_head( $type );
			$this->items( $order, $type );
			if ( 'invoice' === $type ) {
				$this->totals( $order );
			}
		}

		// Customer note.
		$note = trim( (string) $order->get_customer_note() );
		if ( '' !== $note ) {
			$this->need( 40, $order, 'none' );
			$this->y += 10;
			$pdf->text( $m, $this->y, __( 'Note from the customer', 'terra-firma' ), 9, true, $accent );
			$this->y = $pdf->paragraph( $m, $this->y + 14, $note, $pdf->width() - 2 * $m, 9, false, '#333333' );
		}
	}

	/** Refunded lines and amounts. */
	private function credit_body( $order ) {
		$pdf   = $this->pdf;
		$c     = $this->cols( 'invoice' );
		$right = $pdf->width() - $this->m - 8;
		foreach ( array_reverse( $order->get_refunds() ) as $refund ) {
			$lines = array();
			foreach ( $refund->get_items() as $item ) {
				$lines[] = array( $item->get_name(), abs( (int) $item->get_quantity() ), abs( (float) $item->get_total() + (float) $item->get_total_tax() ) );
			}
			foreach ( $refund->get_items( array( 'shipping', 'fee' ) ) as $item ) {
				$lines[] = array( $item->get_name(), '', abs( (float) $item->get_total() + (float) $item->get_total_tax() ) );
			}
			if ( ! $lines ) {
				$reason  = trim( (string) $refund->get_reason() );
				$lines[] = array( '' !== $reason ? __( 'Refund', 'terra-firma' ) . ': ' . $reason : __( 'Refund', 'terra-firma' ), '', abs( (float) $refund->get_amount() ) );
			}
			foreach ( $lines as $l ) {
				$name = $pdf->wrap( $l[0], $c['namew'], 10 );
				$this->need( 8 + count( $name ) * 13, $order, 'invoice' );
				$y = $this->y + 16;
				foreach ( $name as $i => $line ) {
					$pdf->text( $c['name'], $y, $line, 10, false, '#111111' );
					if ( 0 === $i ) {
						$pdf->text( $c['qty'], $y, (string) $l[1], 10, false, '#111111', 'right' );
						$pdf->text( $c['total'], $y, '-' . $this->money( $l[2], $order ), 10, false, '#111111', 'right' );
					}
					$y += 13;
				}
				$this->y = $y - 4;
				$pdf->line( $this->m, $this->y, $pdf->width() - $this->m, $this->y, 0.5, '#dddddd' );
			}
		}
		$this->need( 40, $order, 'none' );
		$this->y += 10;
		$pdf->line( $right - 220, $this->y + 2, $right + 8, $this->y + 2, 1, $this->s['accent'] );
		$this->y += 6;
		$pdf->text( $right - 120, $this->y + 12, __( 'Total credited', 'terra-firma' ), 11, true, '#333333', 'right' );
		$pdf->text( $right, $this->y + 12, '-' . $this->money( $order->get_total_refunded(), $order ), 11, true, '#111111', 'right' );
		$this->y += 28;
	}

	private function cols( $type ) {
		$r = $this->pdf->width() - $this->m;
		if ( 'invoice' === $type ) {
			return array(
				'name'  => $this->m + 8,
				'qty'   => $r - 170,
				'price' => $r - 85,
				'total' => $r - 8,
				'namew' => $r - 170 - 40 - $this->m - 8,
			);
		}
		return array(
			'name'  => $this->m + 8,
			'sku'   => $r - 150,
			'qty'   => $r - 8,
			'namew' => $r - 150 - 20 - $this->m - 8,
		);
	}

	private function table_head( $type ) {
		if ( 'none' === $type ) {
			return;
		}
		$pdf = $this->pdf;
		$c   = $this->cols( $type );
		$pdf->rect( $this->m, $this->y, $pdf->width() - 2 * $this->m, 20, $this->s['accent'] );
		$base = $this->y + 13.5;
		$pdf->text( $c['name'], $base, __( 'Product', 'terra-firma' ), 9, true, '#ffffff' );
		if ( 'invoice' === $type ) {
			$pdf->text( $c['qty'], $base, __( 'Qty', 'terra-firma' ), 9, true, '#ffffff', 'right' );
			$pdf->text( $c['price'], $base, __( 'Price', 'terra-firma' ), 9, true, '#ffffff', 'right' );
			$pdf->text( $c['total'], $base, __( 'Total', 'terra-firma' ), 9, true, '#ffffff', 'right' );
		} else {
			$pdf->text( $c['sku'], $base, __( 'SKU', 'terra-firma' ), 9, true, '#ffffff' );
			$pdf->text( $c['qty'], $base, __( 'Qty', 'terra-firma' ), 9, true, '#ffffff', 'right' );
		}
		$this->y += 20;
	}

	private function items( $order, $type ) {
		$pdf = $this->pdf;
		$c   = $this->cols( $type );
		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			$name    = $pdf->wrap( $item->get_name(), $c['namew'], 10, false );
			$meta    = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $md ) {
				$meta[] = self::plain( $md->display_key ) . ': ' . self::plain( $md->display_value );
			}
			$sku = $product ? (string) $product->get_sku() : '';
			if ( 'invoice' === $type && $this->s['show_sku'] && '' !== $sku ) {
				$meta[] = __( 'SKU', 'terra-firma' ) . ': ' . $sku;
			}
			$meta_lines = array();
			foreach ( $meta as $line ) {
				$meta_lines = array_merge( $meta_lines, $pdf->wrap( $line, $c['namew'], 8, false ) );
			}
			$height = 8 + count( $name ) * 13 + count( $meta_lines ) * 10 + 6;
			$this->need( $height, $order, $type );

			$y = $this->y + 16;
			foreach ( $name as $i => $line ) {
				$pdf->text( $c['name'], $y, $line, 10, false, '#111111' );
				if ( 0 === $i ) {
					$qty      = $item->get_quantity();
					$refunded = $order->get_qty_refunded_for_item( $item->get_id() );
					$qtxt     = $refunded ? $qty . ' (' . $refunded . ')' : (string) $qty;
					if ( 'invoice' === $type ) {
						$pdf->text( $c['qty'], $y, $qtxt, 10, false, '#111111', 'right' );
						$pdf->text( $c['price'], $y, $this->money( $order->get_item_subtotal( $item, false, true ), $order ), 10, false, '#111111', 'right' );
						$pdf->text( $c['total'], $y, $this->money( $item->get_subtotal(), $order ), 10, false, '#111111', 'right' );
					} else {
						$pdf->text( $c['sku'], $y, $sku, 9, false, '#333333' );
						$pdf->text( $c['qty'], $y, $qtxt, 10, true, '#111111', 'right' );
					}
				}
				$y += 13;
			}
			foreach ( $meta_lines as $line ) {
				$pdf->text( $c['name'], $y - 2, $line, 8, false, '#666666' );
				$y += 10;
			}
			$this->y = $y - 4;
			$pdf->line( $this->m, $this->y, $pdf->width() - $this->m, $this->y, 0.5, '#dddddd' );
		}
		$this->y += 10;
	}

	private function totals( $order ) {
		$pdf   = $this->pdf;
		$right = $pdf->width() - $this->m - 8;
		$rows  = $order->get_order_item_totals( get_option( 'woocommerce_tax_display_cart' ) );
		$this->need( 18 * count( $rows ) + 10, $order, 'none' );
		$last = count( $rows ) - 1;
		$i    = 0;
		foreach ( $rows as $key => $row ) {
			if ( 'payment_method' === $key ) {
				++$i;
				continue;
			}
			$is_total = 'order_total' === $key;
			if ( $is_total ) {
				$pdf->line( $right - 220, $this->y + 2, $right + 8, $this->y + 2, 1, $this->s['accent'] );
				$this->y += 6;
			}
			$label = rtrim( self::plain( $row['label'] ), ':' );
			$value = self::plain( $row['value'] );
			$pdf->text( $right - 120, $this->y + 12, $label, $is_total ? 11 : 9.5, $is_total, '#333333', 'right' );
			$vlines = $pdf->wrap( $value, 150, $is_total ? 11 : 9.5, $is_total );
			foreach ( $vlines as $j => $vl ) {
				$pdf->text( $right, $this->y + 12 + $j * 12, $vl, $is_total ? 11 : 9.5, $is_total, '#111111', 'right' );
			}
			$this->y += 16 + ( count( $vlines ) - 1 ) * 12;
			++$i;
		}
		unset( $last );
		$this->y += 10;
	}

	private function footers() {
		$pdf   = $this->pdf;
		$total = $pdf->page_count();
		$text  = trim( (string) $this->s['footer'] );
		$docs  = $this->docs;
		$docs[] = $total;
		for ( $d = 0; $d < count( $docs ) - 1; $d++ ) {
			$first = $docs[ $d ];
			$count = $docs[ $d + 1 ] - $first;
			for ( $p = 0; $p < $count; $p++ ) {
				$pdf->set_page( $first + $p );
				$y = $pdf->height() - 45;
				$pdf->line( $this->m, $y - 12, $pdf->width() - $this->m, $y - 12, 0.5, '#dddddd' );
				if ( '' !== $text ) {
					$pdf->paragraph( $this->m, $y, $text, $pdf->width() - 2 * $this->m - 70, 8, false, '#777777', 1.3 );
				}
				if ( $count > 1 ) {
					/* translators: 1: page, 2: pages */
					$pdf->text( $pdf->width() - $this->m, $y, sprintf( __( 'Page %1$d of %2$d', 'terra-firma' ), $p + 1, $count ), 8, false, '#777777', 'right' );
				}
			}
		}
	}
}
