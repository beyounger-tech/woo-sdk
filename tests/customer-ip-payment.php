<?php
/** Exercise actual gateway payment/payload code with WC/HTTP doubles, no network. */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WOO_BEYOUNGER_PAYMENT_VERSION', '1.0.18' );
class WC_Payment_Gateway {
	public $settings = array();
	public function payment_fields() { echo 'description'; }
	public function get_option( $key, $default = '' ) { return $this->settings[ $key ] ?? $default; }
}
class WC_Order {
	public $ip = '';
	public $status = '';
	public function is_paid() { return false; }
	public function update_status( $status, $message ) { $this->status = $status; }
	public $saved_ip = null;
	public function needs_payment() { return true; }
	public function get_billing_phone() { return '123456789'; }
	public function get_customer_ip_address() { return $this->ip; }
	public function set_customer_ip_address( $ip ) { $this->ip = $ip; }
	public function save() { $this->saved_ip = $this->ip; }
	public function get_total() { return 10; }
	public function get_currency() { return 'USD'; }
	public function get_items() { return array(); }
	public function get_id() { return 123; }
	public function get_order_key() { return 'test-key'; }
	public function get_billing_email() { return 'test@example.test'; }
	public function get_meta( $key, $single ) { return ''; }
	public function update_meta_data( $key, $value ) {}
	public function delete_meta_data( $key ) {}
	public function __call( $method, $args ) {
		if ( 0 === strpos( $method, 'get_billing_' ) ) { return ''; }
		throw new RuntimeException( 'Unexpected order method: ' . $method );
	}
}
function wc_get_order( $id ) { return $GLOBALS['order']; }
function __( $text, $domain ) { return $text; }
function wc_add_notice( $text, $type ) { $GLOBALS['notices'][] = $text; }
function wc_get_logger() { return new class { public function log( $level, $message, $context ) {} }; }
function get_current_user_id() { return 0; }
function wp_get_current_user() { return false; }
function WC() { return new class {
	public $customer = null;
	public $session = null;
	public function api_request_url( $endpoint ) { return 'https://example.test/' . $endpoint; }
}; }
function absint( $value ) { return abs( (int) $value ); }
function wp_rand( $min, $max ) { return $min; }
function wc_format_decimal( $value, $places ) { return number_format( $value, $places, '.', '' ); }
function apply_filters( $name, $value, ...$args ) { return $value; }
function sanitize_text_field( $value ) { return $value; }
function sanitize_email( $value ) { return $value; }
function esc_url_raw( $value ) { return $value; }
function home_url( $path ) { return ( $GLOBALS['site'] ?? 'https://example.test' ) . $path; }
function wc_get_checkout_url() { return 'https://example.test/checkout/'; }
function wc_get_endpoint_url( $endpoint, $id, $url ) { return $url . $endpoint . '/' . $id; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function set_transient( $key, $value, $expires ) {}
function wp_unslash( $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }
function wp_remote_retrieve_response_code( $response ) { return 200; }
class PaymentIntercepted extends RuntimeException {}
function wp_remote_post( $url, $args ) {
	$GLOBALS['requests'][] = $args['body'];
	if ( '' !== $args['body']['customer']['ip'] && $GLOBALS['order']->saved_ip !== $args['body']['customer']['ip'] ) {
		throw new RuntimeException( 'Customer IP was not saved before HTTP request' );
	}
	$GLOBALS['last_url'] = $url;
	if ( ! empty( $GLOBALS['simulate_redirect'] ) ) {
		return array( 'body' => json_encode( array( 'code' => '200', 'data' => array( 'pay_url' => 'https://pay.example.test/start' ) ) ) );
	}
	throw new PaymentIntercepted();
}
require_once dirname( __DIR__ ) . '/includes/class-wc-gateway-beyounger.php';

$gateway = ( new ReflectionClass( 'WC_Gateway_Beyounger_PayPal' ) )->newInstanceWithoutConstructor();
$gateway->settings = array( 'min_order_amount_paypal' => '', 'max_order_amount_paypal' => '', 'successful_payment_limit_paypal' => '' );
$cases = array(
	array( '', array( 'REMOTE_ADDR' => '8.8.8.8' ), '8.8.8.8' ),
	array( '9.9.9.9', array( 'REMOTE_ADDR' => '8.8.8.8' ), '9.9.9.9' ),
	array( '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ), '8.8.8.8' ),
	array( '', array( 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 8.8.8.8' ), '' ),
	array( '', array( 'REMOTE_ADDR' => '10.0.0.2' ), '' ),
	array( '', array( 'REMOTE_ADDR' => '8.8.8.8', 'HTTP_CF_CONNECTING_IP' => '9.9.9.9' ), '' ),
	array( '', array( 'REMOTE_ADDR' => '9.9.9.9', 'SERVER_ADDR' => '9.9.9.9' ), '' ),
	array( '', array(), '' ),
	array( '10.0.0.1', array( 'REMOTE_ADDR' => '10.0.0.2' ), '' ),
	array( '173.245.48.1', array( 'REMOTE_ADDR' => '173.245.48.1' ), '' ),
);
foreach ( $cases as $index => $case ) {
	list( $saved, $_SERVER, $expected ) = $case;
	$GLOBALS['order'] = new WC_Order();
	$GLOBALS['order']->ip = $saved;
	$GLOBALS['requests'] = array();
	$GLOBALS['notices'] = array();
	try {
		$gateway->process_payment( 123 );
		throw new RuntimeException( 'Payment did not reach the API: ' . $index );
	} catch ( PaymentIntercepted $exception ) {
		$saved_expected = '' !== $expected ? $expected : $saved;
		if ( count( $GLOBALS['requests'] ) !== 1 || $GLOBALS['requests'][0]['customer']['ip'] !== $expected || $GLOBALS['order']->saved_ip !== $saved_expected || $GLOBALS['notices'] ) {
			throw new RuntimeException( 'Wrong payment IP: ' . $index );
		}
	}
}
echo 'PASS: ' . count( $cases ) . " payment integration checks (HTTP intercepted, no network)\n";
