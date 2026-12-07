<?php
/**
 * "Table rate" shipping method: the cost comes from a small table based on
 * the package's weight, number of items or subtotal.
 */

defined( 'ABSPATH' ) || exit;

class TF_Shipping_Table extends WC_Shipping_Method {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'tf_table_rate';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Table rate (Terra Firma)', 'terra-firma' );
		$this->method_description = __( 'Charge by weight, number of items or order subtotal using a simple table.', 'terra-firma' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init();
	}

	public function init() {
		$this->instance_form_fields = array(
			'title'      => array(
				'title'   => __( 'Name shown to customers', 'terra-firma' ),
				'type'    => 'text',
				'default' => __( 'Shipping', 'terra-firma' ),
			),
			'basis'      => array(
				'title'   => __( 'Cost depends on', 'terra-firma' ),
				'type'    => 'select',
				'default' => 'weight',
				'options' => array(
					'weight'   => __( 'Total weight', 'terra-firma' ),
					'items'    => __( 'Number of items', 'terra-firma' ),
					'subtotal' => __( 'Order subtotal', 'terra-firma' ),
				),
			),
			'table'      => array(
				'title'       => __( 'Rates', 'terra-firma' ),
				'type'        => 'textarea',
				'default'     => "1 = 5\n5 = 10\n* = 20",
				'description' => __( 'One line per band: “up to = cost”. Use * for “anything above”. Example: “2 = 4.99” means up to 2 (kg, items or currency) costs 4.99.', 'terra-firma' ),
				'css'         => 'min-height:110px;font-family:monospace',
			),
			'per_item'   => array(
				'title'   => __( 'Plus, per item', 'terra-firma' ),
				'type'    => 'price',
				'default' => '',
			),
			'tax_status' => array(
				'title'   => __( 'Tax status', 'terra-firma' ),
				'type'    => 'select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'terra-firma' ),
					'none'    => _x( 'None', 'Tax status', 'terra-firma' ),
				),
			),
		);
		$this->title      = $this->get_option( 'title' );
		$this->tax_status = $this->get_option( 'tax_status' );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/** Parsed bands: list of array( limit|null, cost ), ascending. */
	private function bands() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $this->get_option( 'table' ) ) as $line ) {
			if ( ! preg_match( '/^\s*(\*|[0-9.,]+)\s*[=:]\s*([0-9.,]+)\s*$/', $line, $m ) ) {
				continue;
			}
			$out[] = array( '*' === $m[1] ? null : (float) wc_format_decimal( $m[1] ), (float) wc_format_decimal( $m[2] ) );
		}
		usort(
			$out,
			function ( $a, $b ) {
				if ( null === $a[0] ) {
					return 1;
				}
				if ( null === $b[0] ) {
					return -1;
				}
				return $a[0] <=> $b[0];
			}
		);
		return $out;
	}

	public function calculate_shipping( $package = array() ) {
		$weight = 0.0;
		$items  = 0;
		$sub    = 0.0;
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$p = $item['data'] ?? null;
			if ( ! $p instanceof WC_Product || ! $p->needs_shipping() ) {
				continue;
			}
			$weight += (float) $p->get_weight() * (int) $item['quantity'];
			$items  += (int) $item['quantity'];
			$sub    += (float) ( $item['line_total'] ?? 0 );
		}
		$basis = $this->get_option( 'basis', 'weight' );
		$value = 'items' === $basis ? $items : ( 'subtotal' === $basis ? $sub : $weight );
		$cost  = null;
		foreach ( $this->bands() as $band ) {
			if ( null === $band[0] || $value <= $band[0] ) {
				$cost = $band[1];
				break;
			}
		}
		if ( null === $cost ) {
			return; // Nothing in the table covers this package: don't offer the method.
		}
		$cost += (float) wc_format_decimal( (string) $this->get_option( 'per_item', '' ) ) * $items;
		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $this->title,
				'cost'    => $cost,
				'package' => $package,
			)
		);
	}
}
