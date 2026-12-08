<?php
/** Exercise request capture, redirect persistence and gateway traffic classification. */
define( 'ABSPATH', __DIR__ );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'HOUR_IN_SECONDS', 3600 );
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function add_action( ...$args ) {}
function get_option( $key, $default = false ) { return array( 'utm_whitelist' => $GLOBALS['rules'] ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function is_ssl() { return false; }
class WC_Payment_Gateway {
	public $settings = array();
	public function get_option( $key, $default = '' ) { return $this->settings[ $key ] ?? $default; }
}
require dirname( __DIR__ ) . '/woo-beyounger-payment.php';
require dirname( __DIR__ ) . '/includes/class-wc-gateway-beyounger.php';

function check( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
$gateway = ( new ReflectionClass( 'WC_Gateway_Beyounger' ) )->newInstanceWithoutConstructor();
$match = new ReflectionMethod( $gateway, 'matches_utm_whitelist' );
$match->setAccessible( true );
$type = new ReflectionMethod( $gateway, 'get_customer_type_flag' );
$type->setAccessible( true );
$cases = array(
	array( '', false ),
	array( 'coupon', false ),
	array( 'coupon=', false ),
	array( 'coupon=0', true ),
	array( 'coupon=false', true ),
	array( 'coupon=anything', true ),
	array( 'coupon=%3Cb%3E', true ),
	array( 'coupon=%20', true ),
	array( 'coupon[]=anything', false ),
	array( 'coupon=anything&utm_source=blocked', true ),
	array( 'utm_source=google', true ),
	array( 'coupon=&utm_source=google', true ),
	array( 'utm_source=blocked', false ),
);
foreach ( $cases as list( $query, $expected ) ) {
	$_COOKIE = array();
	parse_str( $query, $_GET );
	$GLOBALS['rules'] = 'google';
	$gateway->settings = array( 'utm_whitelist' => 'google', 'channel_card' => 'standard' );
	check( $match->invoke( $gateway ) === $expected, 'Request classification: ' . $query );
	check( $type->invoke( $gateway, false ) === ( $expected ? '0' : '2' ), 'Customer type: ' . $query );
	woo_beyounger_payment_capture_utm();
	$_GET = array(); // The next checkout request no longer includes the landing query.
	check( $match->invoke( $gateway ) === $expected, 'Checkout persistence: ' . $query );
}
$_COOKIE = array();
$_GET = array( 'coupon' => '0' );
$GLOBALS['rules'] = '';
$gateway->settings = array();
woo_beyounger_payment_capture_utm();
$_GET = array();
check( $match->invoke( $gateway ), 'Coupon must work without configured whitelist rules' );
$_GET = array( 'utm_source' => 'blocked' );
woo_beyounger_payment_capture_utm();
$_GET = array();
check( ! $match->invoke( $gateway ), 'New non-whitelisted traffic replaces the previous coupon context' );
echo "Coupon traffic checks passed (13 request/persistence cases and empty whitelist/replacement checks).\n";
