<?php
/** Run the payment integration harness with a simulated cashier. */
require __DIR__ . '/customer-ip-payment.php';

function woo_beyounger_payment_sanitize_config_value( $key, $value ) { return $value; }

function verify_checkout( $condition, $description ) {
	if ( ! $condition ) {
		throw new RuntimeException( $description );
	}
}

foreach ( array(
	'xxx.jorivane.com'    => 'jorivane.com',
	'xxx.aaa.com'         => 'aaa.com',
	'aaa.com'             => 'aaa.com',
	'a.b.shop.co.uk'      => 'shop.co.uk',
	'shop.tenant.github.io' => 'tenant.github.io',
	'a.b.c.ck'            => 'b.c.ck',
	'store.www.ck'        => 'www.ck',
	'co.uk'               => '',
	'localhost'           => '',
	'127.0.0.1'           => '',
) as $domain => $expected ) {
	$site = 'https://' . $domain . '/shop';
	foreach ( array( true, false ) as $sandbox ) {
		$origin = $expected ? ( $sandbox ? 'https://cashier-sandbox.' : 'https://cashier.' ) . $expected : '';
		verify_checkout( $origin === Beyounger_Transaction_Host::automatic( $sandbox ), $domain );
	}
}
foreach ( array( 'http://aaa.com', 'https://aaa.com/a', 'https://aaa.com?b', 'https://user@aaa.com', 'https://127.0.0.1', 'https://bad..com' ) as $invalid ) {
	verify_checkout( '' === Beyounger_Transaction_Host::normalize( $invalid ), $invalid );
}

$site = 'https://store.aaa.com';
$simulate_redirect = true;
$card = ( new ReflectionClass( 'WC_Gateway_Beyounger' ) )->newInstanceWithoutConstructor();
$card->settings = array( 'min_order_amount_card' => '', 'max_order_amount_card' => '', 'successful_payment_limit_card' => '' );
ob_start();
$card->payment_fields();
verify_checkout( 'description' === ob_get_clean(), 'Hosted checkout should only render the description' );

function checkout_request( $method, $origin ) {
	global $requests, $last_url, $order;
	$requests = array();
	$order = new WC_Order();
	$result = $method->process_payment( 123 );
	verify_checkout( 'success' === $result['result'] && 'https://pay.example.test/start' === $result['redirect'] && 'pending' === $order->status, 'Redirect and pending status' );
	verify_checkout( $last_url === $origin . '/gateway/payment/transaction', $last_url );
	return $requests[0];
}

$_POST = array();
$body = checkout_request( $card, 'https://cashier-sandbox.aaa.com' );
verify_checkout( '1' === $body['request_type'] && '1' === $body['method_type'] && ! isset( $body['card[token]'] ), 'Default hosted card' );
verify_checkout( $body['sign'] === hash( 'sha256', $body['request_time'] . $body['trade_email'] . $body['order_id'] . 'C0110.00USD' ), 'Hosted signature' );
$card->settings['environment'] = 'live';
$_POST = array( 'beyounger_card_order_id' => 'WCT20260101123456ABCDEFGH', 'beyounger_card_token' => 'fake' );
$body = checkout_request( $card, 'https://cashier.aaa.com' );
verify_checkout( ! isset( $body['card[token]'] ) && 'WC123A' === substr( $body['order_id'], 0, 6 ), 'Ignore stale iframe fields' );
$card->settings['live_host'] = 'https://Custom.aaa.com/';
$card->settings['sandbox_host'] = 'https://test.aaa.com';
checkout_request( $card, 'https://custom.aaa.com' );
$gateway->settings['sandbox_host'] = $card->settings['sandbox_host'];
checkout_request( $gateway, 'https://test.aaa.com' );
$card->settings['live_host'] = '';
$card->settings['card_payment_mode'] = 'iframe';
$body = checkout_request( $card, 'https://cashier.aaa.com' );
verify_checkout( '3' === $body['request_type'] && 'fake' === $body['card[token]'] && $_POST['beyounger_card_order_id'] === $body['order_id'] && isset( $body['allowed_card_brands'] ), 'Token checkout' );
$_POST = array();
verify_checkout( 'failure' === $card->process_payment( 123 )['result'], 'Token required' );
$post = new ReflectionMethod( $card, 'post_to_beyounger' );
$post->setAccessible( true );
$post->invoke( $card, '/payment/refund', array( 'customer' => array( 'ip' => '' ) ) );
verify_checkout( 'https://cashier.beyounger.com/gateway/payment/refund' === $last_url, 'Refund endpoint unchanged' );
echo "PASS: hosted and iframe payments, domain rules, overrides, PayPal and refund routing\n";
