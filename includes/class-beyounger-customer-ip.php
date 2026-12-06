<?php
/**
 * Resolve customer addresses without trusting arbitrary forwarding headers.
 *
 * @package WooBeyoungerPayment
 */

defined( 'ABSPATH' ) || exit;

class Beyounger_Customer_IP {

	// Official https://www.cloudflare.com/ips-v4/ and /ips-v6/, checked 2026-12-06.
	private const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32',
		'2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Prefer the saved order address; otherwise resolve the current payment request.
	 * Proxy ranges and header selection must match the site's network configuration.
	 *
	 * @param string $saved Saved order IP.
	 * @param array  $server PHP request server variables.
	 * @param string $proxy_ranges Trusted proxy IPs/CIDRs, separated by whitespace or commas.
	 * @param string $header Header overwritten/appended by the trusted proxy.
	 * @return string Valid public customer IP, or an empty string.
	 */
	public static function resolve( $saved, array $server, $proxy_ranges = '', $header = 'auto' ) {
		$ranges = preg_split( '/[\s,]+/', trim( (string) $proxy_ranges ), -1, PREG_SPLIT_NO_EMPTY );
		$ranges = array_merge( self::CLOUDFLARE_RANGES, $ranges );
		$saved  = self::normalize( $saved );
		if ( self::is_customer( $saved, $server, $ranges ) ) {
			return $saved;
		}

		$peer = self::normalize( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '' );
		if ( '' === $peer ) {
			return '';
		}

		if ( self::is_trusted( $peer, $ranges ) ) {
			if ( 'auto' === $header ) {
				$header = self::is_trusted( $peer, self::CLOUDFLARE_RANGES ) ? 'HTTP_CF_CONNECTING_IP' : 'HTTP_X_FORWARDED_FOR';
			}
			if ( ! in_array( $header, array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP' ), true ) ) {
				return '';
			}
			$value = isset( $server[ $header ] ) && is_string( $server[ $header ] ) ? $server[ $header ] : '';
			if ( '' === $value || strlen( $value ) > 4096 ) {
				return '';
			}
			if ( 'HTTP_X_FORWARDED_FOR' !== $header ) {
				$ip = self::normalize( $value );
				// Cloudflare Pseudo IPv4 overwrite mode preserves the actual IPv6 here.
				if ( 'HTTP_CF_CONNECTING_IP' === $header && '' !== $ip && self::is_trusted( $ip, array( '240.0.0.0/4' ) ) && isset( $server['HTTP_CF_CONNECTING_IPV6'] ) ) {
					$ip = self::normalize( $server['HTTP_CF_CONNECTING_IPV6'] );
					if ( false === strpos( $ip, ':' ) ) {
						return '';
					}
				}
				return self::is_customer( $ip, $server, $ranges ) ? $ip : '';
			}

			// Walk from the nearest proxy: never accept an arbitrary leftmost value.
			$chain = explode( ',', $value );
			foreach ( array_reverse( $chain ) as $hop ) {
				$ip = self::normalize( $hop );
				if ( '' === $ip ) {
					return '';
				}
				if ( self::is_trusted( $ip, $ranges ) ) {
					continue;
				}
				return self::is_customer( $ip, $server, $ranges ) ? $ip : '';
			}
			return '';
		}

		// Forwarding metadata without a configured trust boundary is ambiguous.
		foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_FORWARDED' ) as $key ) {
			if ( ! empty( $server[ $key ] ) ) {
				return '';
			}
		}
		return self::is_customer( $peer, $server, $ranges ) ? $peer : '';
	}

	private static function normalize( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( ! filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		// Treat IPv4-mapped IPv6 as IPv4 so private and proxy checks cannot be bypassed.
		$packed = inet_pton( $value );
		if ( 16 === strlen( $packed ) && substr( $packed, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
			return inet_ntop( substr( $packed, 12 ) );
		}
		return inet_ntop( $packed );
	}

	private static function is_customer( $ip, array $server, array $ranges ) {
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		// PHP's private/reserved flags alone allow some non-global ranges.
		if ( self::is_trusted( $ip, array( '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20' ) ) ) {
			return false;
		}
		if ( false !== strpos( $ip, ':' ) && ! self::is_trusted( $ip, array( '2000::/3' ) ) ) {
			return false;
		}
		$server_ip = self::normalize( isset( $server['SERVER_ADDR'] ) ? $server['SERVER_ADDR'] : '' );
		return $ip !== $server_ip && ! self::is_trusted( $ip, $ranges );
	}

	private static function is_trusted( $ip, array $ranges ) {
		foreach ( $ranges as $range ) {
			$parts   = explode( '/', $range, 2 );
			$network = self::normalize( $parts[0] );
			if ( '' === $network ) {
				continue;
			}
			$address = inet_pton( $ip );
			$subnet  = inet_pton( $network );
			if ( strlen( $address ) !== strlen( $subnet ) ) {
				continue;
			}
			$bits = strlen( $address ) * 8;
			if ( isset( $parts[1] ) && ( ! ctype_digit( $parts[1] ) || (int) $parts[1] < 1 || (int) $parts[1] > $bits ) ) {
				continue;
			}
			$prefix = isset( $parts[1] ) ? (int) $parts[1] : $bits;
			$bytes  = intdiv( $prefix, 8 );
			$rest   = $prefix % 8;
			if ( substr( $address, 0, $bytes ) === substr( $subnet, 0, $bytes ) &&
				( 0 === $rest || ( ord( $address[ $bytes ] ) & ( 255 << ( 8 - $rest ) ) ) === ( ord( $subnet[ $bytes ] ) & ( 255 << ( 8 - $rest ) ) ) ) ) {
				return true;
			}
		}
		return false;
	}
}
