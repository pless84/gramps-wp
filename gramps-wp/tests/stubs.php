<?php
/**
 * Minimal stand-ins for WordPress functions used by the classes under unit test.
 * Options and transients live in globals so tests can inspect and reset them.
 *
 * @package GrampsWP
 */

$GLOBALS['gwp_test_options']    = array();
$GLOBALS['gwp_test_transients'] = array();
$GLOBALS['gwp_test_http']       = array(); // Queue of fake responses for wp_remote_request.
$GLOBALS['gwp_test_requests']   = array(); // Requests that were sent.

function __( $text, $domain = null ) { return $text; }
function _x( $text, $context, $domain = null ) { return $text; }
function _n( $single, $plural, $n, $domain = null ) { return 1 === $n ? $single : $plural; }
function esc_html__( $text, $domain = null ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_salt( $scheme = 'auth' ) { return 'test-salt'; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

function get_option( $name, $default = false ) { return $GLOBALS['gwp_test_options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['gwp_test_options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['gwp_test_options'][ $name ] ); return true; }
function get_transient( $name ) { return $GLOBALS['gwp_test_transients'][ $name ] ?? false; }
function set_transient( $name, $value, $ttl = 0 ) { $GLOBALS['gwp_test_transients'][ $name ] = $value; return true; }
function delete_transient( $name ) { unset( $GLOBALS['gwp_test_transients'][ $name ] ); return true; }

function add_query_arg( array $args, string $url ) {
	$pairs = array();
	foreach ( $args as $k => $v ) {
		$pairs[] = $k . '=' . $v;
	}
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . implode( '&', $pairs );
}

function wp_remote_request( $url, $args ) {
	$GLOBALS['gwp_test_requests'][] = array( 'url' => $url ) + $args;
	$next                           = array_shift( $GLOBALS['gwp_test_http'] );
	if ( null === $next ) {
		throw new RuntimeException( 'Unexpected HTTP request: ' . $url );
	}
	return $next;
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? $r['response']['code'] : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $name ) { return is_array( $r ) ? ( $r['headers'][ strtolower( $name ) ] ?? '' ) : ''; }

class WP_Error {
	public function __construct( public $code = '', public $message = '' ) {}
	public function get_error_message() { return $this->message; }
}
