<?php
/**
 * HTTP client for the Gramps Web API: logs in, keeps the tokens, retries once after a 401.
 *
 * The access token (short-lived) is kept in a transient. The refresh token is kept
 * encrypted in an option, so a new access token can be fetched without the password.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Api;

use GrampsWP\Crypto;

defined( 'ABSPATH' ) || exit;

class Client {

	private const ACCESS_TTL = 10 * MINUTE_IN_SECONDS; // Gramps Web access tokens last 15 minutes.

	private string $access_transient;
	private string $refresh_option;

	/**
	 * @param string $slot Which stored login this client uses: 'read' or 'edit'.
	 */
	public function __construct(
		private string $base_url,
		private string $username,
		private string $password,
		string $slot = 'read',
	) {
		$this->base_url         = untrailingslashit( $base_url );
		$this->access_transient = 'gramps_wp_access_' . $slot;
		$this->refresh_option   = 'gramps_wp_refresh_' . $slot;
	}

	public function is_configured(): bool {
		return '' !== $this->base_url && '' !== $this->username;
	}

	/**
	 * Send a request and return the decoded JSON body and the X-Total-Count header.
	 *
	 * @param array<string,mixed>|null $query
	 * @param mixed                    $body  JSON-encoded when not null.
	 * @return array{0:mixed,1:int} [body, total]
	 * @throws ApiException On a network error or a non-2xx answer.
	 */
	public function request( string $method, string $path, ?array $query = null, mixed $body = null ): array {
		if ( ! $this->is_configured() ) {
			throw new ApiException( __( 'The Gramps Web connection is not set up yet.', 'gramps-wp' ) );
		}
		$response = $this->send( $method, $path, $query, $body, $this->access_token() );
		if ( 401 === wp_remote_retrieve_response_code( $response ) ) {
			// The token expired or was revoked: get a new one and try once more.
			delete_transient( $this->access_transient );
			$response = $this->send( $method, $path, $query, $body, $this->access_token() );
		}
		return $this->decode( $response );
	}

	/** Forget the stored tokens of every slot (after the connection settings change). */
	public static function forget_tokens(): void {
		foreach ( array( 'read', 'edit' ) as $slot ) {
			delete_transient( 'gramps_wp_access_' . $slot );
			delete_option( 'gramps_wp_refresh_' . $slot );
		}
	}

	private function access_token(): string {
		$token = get_transient( $this->access_transient );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}

		$refresh = Crypto::decrypt( (string) get_option( $this->refresh_option, '' ) );
		if ( '' !== $refresh ) {
			$response = $this->send( 'POST', '/api/token/refresh/', null, null, $refresh );
			if ( 200 === wp_remote_retrieve_response_code( $response ) ) {
				[ $data ] = $this->decode( $response );
				if ( ! empty( $data['access_token'] ) ) {
					set_transient( $this->access_transient, $data['access_token'], self::ACCESS_TTL );
					return $data['access_token'];
				}
			}
			delete_option( $this->refresh_option );
		}

		[ $data ] = $this->decode(
			$this->send(
				'POST',
				'/api/token/',
				null,
				array(
					'username' => $this->username,
					'password' => $this->password,
				),
				null
			)
		);
		if ( empty( $data['access_token'] ) ) {
			throw new ApiException( __( 'Gramps Web did not return an access token.', 'gramps-wp' ) );
		}
		set_transient( $this->access_transient, $data['access_token'], self::ACCESS_TTL );
		if ( ! empty( $data['refresh_token'] ) ) {
			update_option( $this->refresh_option, Crypto::encrypt( $data['refresh_token'] ), false );
		}
		return $data['access_token'];
	}

	/**
	 * @param array<string,mixed>|null $query
	 * @return array<string,mixed>|\WP_Error
	 */
	protected function send( string $method, string $path, ?array $query, mixed $body, ?string $token ): array|\WP_Error {
		$url = $this->base_url . $path;
		if ( $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), $url );
		}
		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			// Don't follow redirects: they would carry the Authorization header to another address.
			'redirection' => 0,
			'headers'     => array( 'Accept' => 'application/json' ),
		);
		if ( null !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		return wp_remote_request( $url, $args );
	}

	/**
	 * @param array<string,mixed>|\WP_Error $response
	 * @return array{0:mixed,1:int}
	 * @throws ApiException
	 */
	private function decode( array|\WP_Error $response ): array {
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			throw new ApiException( sprintf( __( 'Could not reach Gramps Web: %s', 'gramps-wp' ), $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 ) {
			$detail = is_array( $data ) ? (string) ( $data['error']['message'] ?? $data['message'] ?? '' ) : '';
			/* translators: 1: HTTP status code, 2: error message from the server */
			throw new ApiException( trim( sprintf( __( 'Gramps Web answered %1$d. %2$s', 'gramps-wp' ), $status, $detail ) ), $status );
		}
		$total = (int) wp_remote_retrieve_header( $response, 'x-total-count' );
		return array( $data, $total );
	}
}
