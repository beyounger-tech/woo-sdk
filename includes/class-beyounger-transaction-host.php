<?php
/** HTTPS origins for payment creation only. */
defined( 'ABSPATH' ) || exit;

final class Beyounger_Transaction_Host {
	public static function normalize( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '~^https://([a-z0-9.-]+)/?$~D', $value, $matches ) || ! self::valid_domain( $matches[1] ) ) {
			return '';
		}
		return 'https://' . $matches[1];
	}

	private static function valid_domain( $domain ) {
		return preg_match( '/\.[a-z][a-z0-9-]*$/D', $domain )
			&& filter_var( $domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
	}

	public static function automatic( $sandbox ) {
		static $domains = array();
		$host = strtolower( rtrim( (string) parse_url( home_url( '/' ), PHP_URL_HOST ), '.' ) );
		if ( ! isset( $domains[ $host ] ) ) {
			$domains[ $host ] = self::registrable_domain( $host );
		}
		return $domains[ $host ] ? ( $sandbox ? 'https://cashier-sandbox.' : 'https://cashier.' ) . $domains[ $host ] : '';
	}

	/** Match the longest public or private suffix, including wildcard and exception rules. */
	private static function registrable_domain( $host ) {
		if ( ! self::valid_domain( $host ) ) {
			return '';
		}
		$file = __DIR__ . '/public-suffix-list.dat';
		$rules = is_readable( $file ) ? file_get_contents( $file ) : '';
		if ( ! $rules ) {
			return '';
		}
		$rules  = str_replace( "\r", '', $rules );
		$labels = explode( '.', $host );
		$last   = count( $labels ) - 1;
		for ( $i = 0; $i < $last; ++$i ) {
			$suffix = implode( '.', array_slice( $labels, $i ) );
			if ( false !== strpos( $rules, "\n!" . $suffix . "\n" ) ) {
				return $suffix;
			}
			$wildcard = '*.' . implode( '.', array_slice( $labels, $i + 1 ) );
			if ( false !== strpos( $rules, "\n" . $suffix . "\n" ) || false !== strpos( $rules, "\n" . $wildcard . "\n" ) ) {
				return $i ? $labels[ $i - 1 ] . '.' . $suffix : '';
			}
		}
		return $labels[ $last - 1 ] . '.' . $labels[ $last ];
	}
}
