<?php
/** Run with: php tests/customer-ip.php. No network or WordPress installation needed. */
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/includes/class-beyounger-customer-ip.php';

$passed = 0;
function check_ip( $name, $expected, $saved, $server ) {
	global $passed;
	$actual = Beyounger_Customer_IP::resolve( $saved, $server );
	if ( $expected !== $actual ) {
		throw new RuntimeException( $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
	++$passed;
}

check_ip( 'preserve saved IP', '8.8.8.8', '8.8.8.8', array( 'REMOTE_ADDR' => '1.1.1.1' ) );
check_ip( 'direct fallback', '8.8.8.8', '', array( 'REMOTE_ADDR' => '8.8.8.8', 'SERVER_ADDR' => '9.9.9.9' ) );
check_ip( 'invalid saved fallback', '8.8.8.8', 'garbage', array( 'REMOTE_ADDR' => '8.8.8.8' ) );
check_ip( 'private saved fallback', '8.8.8.8', '10.0.0.1', array( 'REMOTE_ADDR' => '8.8.8.8' ) );
check_ip( 'IPv6', '2001:4860:4860::8888', '', array( 'REMOTE_ADDR' => '2001:4860:4860::8888' ) );
check_ip( 'canonical IPv6', '2001:4860:4860::8888', '2001:4860:4860:0:0:0:0:8888', array() );
check_ip( 'mapped public', '8.8.8.8', '', array( 'REMOTE_ADDR' => '::ffff:8.8.8.8' ) );
foreach ( array( '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.0.1', '169.254.1.2', '100.64.0.1', '0.0.0.0', '224.0.0.1', '203.0.113.1', '::1', 'fc00::1', 'fe80::1', 'ff02::1', '2001:db8::1', '::ffff:10.0.0.1' ) as $ip ) {
	check_ip( 'non-global ' . $ip, '', '', array( 'REMOTE_ADDR' => $ip ) );
}
check_ip( 'server address', '', '', array( 'REMOTE_ADDR' => '9.9.9.9', 'SERVER_ADDR' => '9.9.9.9' ) );
check_ip( 'saved server replaced', '8.8.8.8', '9.9.9.9', array( 'REMOTE_ADDR' => '8.8.8.8', 'SERVER_ADDR' => '9.9.9.9' ) );
check_ip( 'missing peer', '', '', array() );
check_ip( 'malformed peer', '', '', array( 'REMOTE_ADDR' => '8.8.8.8, 1.1.1.1' ) );
foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_FORWARDED' ) as $key ) {
	check_ip( 'untrusted header ' . $key, '', '', array( 'REMOTE_ADDR' => '8.8.8.8', $key => '1.1.1.1' ) );
}
check_ip( 'Cloudflare automatic IPv4 edge', '8.8.8.8', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ) );
check_ip( 'Cloudflare automatic IPv6 edge', '8.8.8.8', '', array( 'REMOTE_ADDR' => '2606:4700::1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ) );
check_ip( 'Cloudflare edge never a customer', '', '173.245.48.1', array( 'REMOTE_ADDR' => '173.245.48.1' ) );
check_ip( 'Cloudflare spoof rejected', '', '', array( 'REMOTE_ADDR' => '9.9.9.9', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ) );
check_ip( 'Cloudflare pseudo IPv4 uses actual IPv6', '2001:4860:4860::8888', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '240.1.2.3', 'HTTP_CF_CONNECTING_IPV6' => '2001:4860:4860::8888' ) );
check_ip( 'Cloudflare ignores unsolicited IPv6 header', '8.8.8.8', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8', 'HTTP_CF_CONNECTING_IPV6' => '2001:4860:4860::8888' ) );
check_ip( 'unknown private proxy', '', '', array( 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8' ) );
check_ip( 'unknown public proxy', '', '', array( 'REMOTE_ADDR' => '9.9.9.9', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8' ) );
check_ip( 'Cloudflare missing client header', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8' ) );
check_ip( 'Cloudflare malformed header', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => 'garbage' ) );
check_ip( 'Cloudflare list rejected', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8, 9.9.9.9' ) );
check_ip( 'Cloudflare array rejected', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => array( '8.8.8.8' ) ) );
check_ip( 'Cloudflare private client rejected', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '10.0.0.1' ) );
check_ip( 'Cloudflare saved proxy replaced', '8.8.8.8', '173.245.48.1', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8' ) );
check_ip( 'Cloudflare XFF spoof ignored', '8.8.8.8', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9' ) );
check_ip( 'Cloudflare pseudo IPv4 missing IPv6', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '240.1.2.3' ) );
check_ip( 'Cloudflare pseudo IPv4 invalid IPv6', '', '', array( 'REMOTE_ADDR' => '173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '240.1.2.3', 'HTTP_CF_CONNECTING_IPV6' => '8.8.8.8' ) );
echo "PASS: $passed customer IP checks\n";
