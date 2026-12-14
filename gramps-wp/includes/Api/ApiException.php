<?php
/**
 * A failed request to the Gramps Web server.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Api;

defined( 'ABSPATH' ) || exit;

final class ApiException extends \RuntimeException {

	public function __construct( string $message, public readonly int $status = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found -- adds the $status property.
		parent::__construct( $message, $status );
	}

	/** A message that is safe to show to an administrator. */
	public function admin_message(): string {
		return match ( true ) {
			401 === $this->status => __( 'Gramps Web refused the user name or password.', 'gramps-wp' ),
			403 === $this->status => __( 'The Gramps Web user is not allowed to do this. Editing needs a user with the Editor role or higher.', 'gramps-wp' ),
			409 === $this->status => __( 'Someone changed this record in Gramps at the same time. Reload and try again.', 'gramps-wp' ),
			$this->status >= 300 && $this->status < 400 => __( 'Gramps Web answered with a redirect. Enter the address it redirects to (for example with https://) in the plugin settings.', 'gramps-wp' ),
			429 === $this->status => __( 'Gramps Web received too many requests (it limits how often one can log in). Wait a minute and try again.', 'gramps-wp' ),
			default               => $this->getMessage(),
		};
	}
}
