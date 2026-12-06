<?php
/** Isolated gateway/config regression checks. Run: php tests/local-payment-methods.php */
error_reporting( E_ALL & ~E_DEPRECATED );
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );
$GLOBALS['hooks'] = array();
$GLOBALS['options'] = array();
function add_action( $hook, $callback, ...$args ) { $GLOBALS['hooks'][$hook][] = $callback; }
function add_filter( $hook, $callback, ...$args ) { add_action( $hook, $callback ); }
function apply_filters( $hook, $value, ...$args ) { foreach ( $GLOBALS['hooks'][$hook] ?? array() as $callback ) { $value = $callback( $value, ...$args ); } return $value; }
function __( $s, $domain = '' ) { return $s; }
function translate( $s, $domain = '' ) { return $s; }
function esc_html__( $s, $domain = '' ) { return $s; }
function esc_url( $s ) { return $s; }
function esc_url_raw( $s ) { return $s; }
function esc_html( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_email( $s ) { return $s; }
function sanitize_key( $s ) { return strtolower( $s ); }
function plugin_dir_path( $s ) { return dirname( $s ) . '/'; }
function plugin_basename( $s ) { return basename( $s ); }
function plugins_url( $s, $file = '' ) { return 'https://shop.example/plugins/' . $s; }
function home_url( $s = '/' ) { return 'https://shop.example' . $s; }
function admin_url( $s ) { return home_url( '/wp-admin/' . $s ); }
function add_query_arg( $args, $value, $url = null ) { return $url === null ? $value . '?' . http_build_query( $args ) : $url . '?' . http_build_query( array( $args => $value ) ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function wc_string_to_bool( $s ) { return in_array( strtolower( (string) $s ), array( 'yes', 'true', '1' ), true ); }
function wc_format_decimal( $s, $dp = 2 ) { return number_format( (float) $s, $dp, '.', '' ); }
function is_wp_error( $s ) { return $s instanceof WP_Error; }
function wp_json_encode( $s ) { return json_encode( $s ); }
function absint( $s ) { return abs( (int) $s ); }
function wp_rand( $min, $max ) { return $min; }
function get_current_user_id() { return 0; }
function wp_get_current_user() { return new class { public function exists() { return false; } }; }
function set_transient( ...$args ) {}
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wc_get_endpoint_url( $endpoint, $value, $url ) { return $url . '/' . $endpoint . '/' . $value; }
function wc_get_checkout_url() { return home_url( '/checkout' ); }
function WC() { return new class { public $customer = null; public function api_request_url( $path ) { return home_url( '/wc-api/' . $path ); } }; }
class WP_Error {}
class WC_Payment_Gateway {
 public $settings = array(), $form_fields = array();
 public function init_settings() { $this->settings = get_option( 'woocommerce_' . $this->id . '_settings', array() ); }
 public function get_option( $key, $default = '' ) { return $this->settings[$key] ?? $default; }
}
class WC_Order {
 public $meta = array();
 public $method;
 public function get_meta( $key, $single = true ) { return $this->meta[$key] ?? ''; }
 public function update_meta_data( $key, $value ) { $this->meta[$key] = $value; }
 public function delete_meta_data( $key ) { unset( $this->meta[$key] ); }
 public function save() {}
 public function get_id() { return 123; }
 public function get_total() { return '42.50'; }
 public function get_currency() { return 'PLN'; }
 public function get_items() { return array(); }
 public function get_order_key() { return 'test-order-key'; }
 public function get_payment_method() { return $this->method; }
 public function __call( $name, $args ) { return $name === 'get_billing_country' ? 'PL' : 'test'; }
}
require dirname( __DIR__ ) . '/woo-beyounger-payment.php';
foreach ( $GLOBALS['hooks']['plugins_loaded'] as $callback ) { if ( $callback instanceof Closure ) { $callback(); } }
function check( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
$classes = apply_filters( 'woocommerce_payment_gateways', array() );
$methods = array( 'ideal' => array( 'Ideal', '13' ), 'blik' => array( 'Blik', '15' ), 'payu' => array( 'PayU', '17' ), 'bancomat_pay' => array( 'Bancomat_Pay', '16' ) );
$main = new WC_Gateway_Beyounger();
$payload_method = new ReflectionMethod( WC_Gateway_Beyounger::class, 'build_payment_payload' );
$payload_method->setAccessible( true );
$shipment_method = new ReflectionMethod( Beyounger_Shipment_Sync::class, 'eligible' );
$shipment_method->setAccessible( true );
foreach ( $methods as $key => list( $suffix, $mode ) ) {
 $class = 'WC_Gateway_Beyounger_' . $suffix;
 $id = 'beyounger_' . $key;
 check( in_array( $class, $classes, true ), "$key classic registration" );
 check( woo_beyounger_payment_is_gateway_method( $id ), "$key order recognition" );
 $gateway = new $class();
 check( $gateway->enabled === 'no' && ! $gateway->has_fields, "$key disabled by default with no card fields" );
 foreach ( array( 'enabled', 'channel', 'title', 'description', 'min_order_amount', 'max_order_amount', 'successful_payment_limit', 'successful_payment_limit_standard' ) as $prefix ) {
  check( isset( $main->form_fields[$prefix . '_' . $key] ), "$key admin field $prefix" );
  check( in_array( $prefix . '_' . $key, woo_beyounger_payment_config_update_keys(), true ), "$key sync field $prefix" );
 }
 $config = woo_beyounger_payment_merge_config( array(), array( 'enabled_' . $key => true, 'channel_' . $key => 'standard', 'max_order_amount_' . $key => '125.5' ) );
 check( $config['enabled_' . $key] === 'yes' && $config['max_order_amount_' . $key] === '125.50', "$key sync normalization" );
 $GLOBALS['options']['woocommerce_beyounger_settings'] = $config + array( 'enabled' => 'yes', 'trade_email' => 'merchant@example.test', 'sandbox_api_key' => 'test-only-secret', 'public_base_url' => 'https://shop.example' );
 $gateway = new $class();
 check( $gateway->enabled === 'yes', "$key shared settings enablement" );
 check( $gateway->get_order_amount_limits()['max'] === 125.5, "$key configured amount limit" );
 check( is_file( dirname( __DIR__ ) . '/assets/' . basename( $gateway->get_icon_url() ) ), "$key bundled logo" );
 $order = new WC_Order();
 $order->method = $id;
 check( $shipment_method->invoke( null, $order ), "$key shipment eligibility" );
 $payload = $payload_method->invoke( $gateway, $order );
 check( $payload['method_type'] === $mode && $payload['request_type'] === '1' && $payload['pay_method'] === 'C01', "$key hosted API routing" );
 check( $payload['currency'] === 'PLN' && $payload['billing']['country'] === 'PL', "$key preserves order currency and payer" );
 check( ! isset( $payload['card[token]'] ) && ! isset( $payload['allowed_card_brands'] ), "$key no card data" );
 $expected_sign = hash( 'sha256', 'test-only-secret' . $payload['request_time'] . $payload['trade_email'] . $payload['order_id'] . 'C01' . '42.50' . 'PLN' );
 check( hash_equals( $expected_sign, $payload['sign'] ), "$key API signature" );
 check( $order->meta['_beyounger_payment_method'] === $key && $order->meta['_beyounger_method_type'] === $mode, "$key callback metadata" );
 $export = woo_beyounger_payment_export_config( $GLOBALS['options']['woocommerce_beyounger_settings'] );
 check( $export['enabled_' . $key] === 'yes' && ! isset( $export['sandbox_api_key'] ), "$key non-secret config export" );
 echo "PASS $key: registration, settings, limits, sync, logo, shipment, signed payment payload\n";
}
check( count( $classes ) === 10, 'All ten gateways remain registered' );
echo "PASS all ten gateways registered\n";

check( ! class_exists( 'WC_Gateway_Beyounger_Wero_DE' ) && ! class_exists( 'WC_Gateway_Beyounger_Wero_BE' ), 'Removed Wero gateway classes' );
foreach ( woo_beyounger_payment_config_update_keys() as $key ) { check( strpos( $key, 'wero_' ) === false, 'Removed Wero config key: ' . $key ); }
echo "PASS removed Wero classes and config keys\n";
