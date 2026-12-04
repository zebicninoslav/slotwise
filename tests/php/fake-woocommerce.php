<?php
// Just enough WooCommerce to test the payment flow: orders, fee lines,
// meta, status changes and the status-changed action.

$GLOBALS['sw_orders'] = array();

class WC_Order_Item_Fee {
	public $props = array();
	public function __call( $name, $args ) {
		$this->props[ substr( $name, 4 ) ] = $args[0];
	}
}

class Fake_WC_Order {
	public $id;
	public $status = 'pending';
	public $props  = array();
	public $meta   = array();
	public $items  = array();
	public $notes  = array();
	public $total  = 0;
	public function __construct( $id ) { $this->id = $id; }
	public function __call( $name, $args ) {
		if ( 0 === strpos( $name, 'set_' ) ) {
			$this->props[ substr( $name, 4 ) ] = $args[0];
		}
	}
	public function get_id() { return $this->id; }
	public function get_total() { return $this->total; }
	public function add_item( $item ) { $this->items[] = $item; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function calculate_totals( $tax ) { $this->total = array_sum( array_map( fn( $i ) => (float) $i->props['total'], $this->items ) ); }
	public function set_status( $s ) { $this->status = $s; }
	public function save() {}
	public function has_status( $s ) { return in_array( $this->status, (array) $s, true ); }
	public function add_order_note( $n ) { $this->notes[] = $n; }
	public function get_checkout_payment_url() { return 'https://example.test/checkout/order-pay/' . $this->id . '/?key=wc_order_x'; }
	public function get_edit_order_url() { return 'https://example.test/wp-admin/post.php?post=' . $this->id; }
	public function update_status( $to, $note = '' ) {
		$from         = $this->status;
		$this->status = $to;
		do_action( 'woocommerce_order_status_changed', $this->id, $from, $to, $this );
	}
}

function wc_create_order( $args ) {
	$id                           = 500 + count( $GLOBALS['sw_orders'] );
	$GLOBALS['sw_orders'][ $id ] = new Fake_WC_Order( $id );
	return $GLOBALS['sw_orders'][ $id ];
}
function wc_get_order( $id ) { return $GLOBALS['sw_orders'][ $id ] ?? false; }
function get_woocommerce_currency() { return 'EUR'; }
