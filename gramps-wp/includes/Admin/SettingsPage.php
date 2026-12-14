<?php
/**
 * Settings → connection to Gramps Web (or import mode), URLs, cache and privacy.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Admin;

use GrampsWP\Api\ApiException;
use GrampsWP\Api\Client;
use GrampsWP\Data\CachedSource;
use GrampsWP\Front\Router;
use GrampsWP\Plugin;
use GrampsWP\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'after_save' ), 10, 2 );
		add_action( 'wp_ajax_gramps_wp_test', array( $this, 'ajax_test' ) );
	}

	public function register_setting(): void {
		register_setting(
			'gramps_wp',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => static fn( $input ) => Settings::sanitize( is_array( $input ) ? $input : array(), Settings::all() ),
			)
		);
	}

	/**
	 * @param mixed $old
	 * @param mixed $new
	 */
	public function after_save( $old, $new ): void {
		$old = is_array( $old ) ? $old : array();
		foreach ( array( 'api_url', 'api_username', 'api_password', 'edit_username', 'edit_password' ) as $key ) {
			if ( ( $old[ $key ] ?? '' ) !== ( $new[ $key ] ?? '' ) ) {
				Client::forget_tokens();
				break;
			}
		}
		if ( ( $old['base_slug'] ?? '' ) !== ( $new['base_slug'] ?? '' ) ) {
			Router::schedule_flush();
		}
		CachedSource::flush();
	}

	public function ajax_test(): void {
		check_ajax_referer( 'gramps_wp_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'gramps-wp' ) ), 403 );
		}
		$messages = array();
		try {
			// Saving the settings forgets the stored tokens, so these requests log in with the
			// saved passwords. Otherwise they reuse the tokens: Gramps Web limits how often one can log in.
			$info       = Plugin::instance()->web_source()->server_info();
			$messages[] = sprintf(
				/* translators: 1: tree name, 2: number of people */
				__( 'Connected to the tree "%1$s" with %2$s people.', 'gramps-wp' ),
				$info['tree'],
				number_format_i18n( $info['people'] )
			);
			if ( Plugin::instance()->web_source()->reader_role() > 0 ) {
				$messages[] = __( 'Warning: the reading account can see records marked private in Gramps. Give it the Guest role in Gramps Web, so private people, families and events never reach WordPress.', 'gramps-wp' );
			}
			if ( '' !== (string) Settings::get( 'edit_username' ) ) {
				Plugin::instance()->editor_source()->server_info();
				$messages[] = __( 'The editor account can log in too.', 'gramps-wp' );
			}
		} catch ( ApiException $e ) {
			$messages[] = $e->admin_message();
			wp_send_json_error( array( 'message' => implode( ' ', $messages ) ) );
		}
		wp_send_json_success( array( 'message' => implode( ' ', $messages ) ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = Settings::all();
		$name = static fn( string $key ): string => esc_attr( Settings::OPTION . '[' . $key . ']' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Family tree settings', 'gramps-wp' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'gramps_wp' ); ?>

				<h2><?php esc_html_e( 'Where the tree comes from', 'gramps-wp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Source', 'gramps-wp' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo $name( 'mode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="api" <?php checked( $s['mode'], 'api' ); ?>> <?php esc_html_e( 'A Gramps Web server (always up to date; editing possible)', 'gramps-wp' ); ?></label><br>
								<label><input type="radio" name="<?php echo $name( 'mode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="import" <?php checked( $s['mode'], 'import' ); ?>> <?php esc_html_e( 'A file exported from Gramps (Gramps XML or GEDCOM), uploaded on the Import page; read-only', 'gramps-wp' ); ?></label>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Gramps Web', 'gramps-wp' ); ?></h2>
				<p><?php esc_html_e( 'Pages for visitors are read with the first account. Give it the Guest role: Gramps Web then hides records marked private before they reach WordPress. (Members and higher roles can see private records.)', 'gramps-wp' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="gwp-url"><?php esc_html_e( 'Server address', 'gramps-wp' ); ?></label></th>
						<td><input id="gwp-url" class="regular-text" type="url" name="<?php echo $name( 'api_url' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $s['api_url'] ); ?>" placeholder="https://gramps.example.com"></td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-user"><?php esc_html_e( 'Reading account', 'gramps-wp' ); ?></label></th>
						<td>
							<input id="gwp-user" type="text" autocomplete="off" name="<?php echo $name( 'api_username' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $s['api_username'] ); ?>" placeholder="<?php esc_attr_e( 'User name', 'gramps-wp' ); ?>">
							<input type="password" autocomplete="new-password" name="<?php echo $name( 'api_password' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="" placeholder="<?php echo '' !== $s['api_password'] ? esc_attr__( 'Saved – type to change', 'gramps-wp' ) : ''; ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-edit-user"><?php esc_html_e( 'Editing account (optional)', 'gramps-wp' ); ?></label></th>
						<td>
							<input id="gwp-edit-user" type="text" autocomplete="off" name="<?php echo $name( 'edit_username' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $s['edit_username'] ); ?>" placeholder="<?php esc_attr_e( 'User name', 'gramps-wp' ); ?>">
							<input type="password" autocomplete="new-password" name="<?php echo $name( 'edit_password' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="" placeholder="<?php echo '' !== $s['edit_password'] ? esc_attr__( 'Saved – type to change', 'gramps-wp' ) : ''; ?>">
							<p class="description"><?php esc_html_e( 'A Gramps Web user with the Editor role or higher. When set, WordPress users with the "gramps_edit" capability (administrators) can change people under Family tree → People.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"></th>
						<td>
							<button type="button" class="button" id="gwp-test" data-nonce="<?php echo esc_attr( wp_create_nonce( 'gramps_wp_test' ) ); ?>"><?php esc_html_e( 'Test connection', 'gramps-wp' ); ?></button>
							<span id="gwp-test-result" role="status" style="margin-left:.5em"></span>
							<p class="description"><?php esc_html_e( 'Tests the saved settings: save first.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Pages', 'gramps-wp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="gwp-slug"><?php esc_html_e( 'Address of the tree', 'gramps-wp' ); ?></label></th>
						<td>
							<code><?php echo esc_html( home_url( '/' ) ); ?></code><input id="gwp-slug" type="text" name="<?php echo $name( 'base_slug' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $s['base_slug'] ); ?>"><code>/</code>
							<p class="description"><a href="<?php echo esc_url( Router::url() ); ?>"><?php esc_html_e( 'Open the tree', 'gramps-wp' ); ?></a></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-home"><?php esc_html_e( 'Start with person', 'gramps-wp' ); ?></label></th>
						<td>
							<input id="gwp-home" type="text" name="<?php echo $name( 'home_person' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $s['home_person'] ); ?>" placeholder="I0001">
							<p class="description"><?php esc_html_e( 'Gramps ID of the person the tree address opens. Leave empty to open the search page and surname list.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-gens"><?php esc_html_e( 'Generations in charts', 'gramps-wp' ); ?></label></th>
						<td><input id="gwp-gens" type="number" min="2" max="6" name="<?php echo $name( 'tree_generations' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( (string) $s['tree_generations'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-ttl"><?php esc_html_e( 'Keep pages for', 'gramps-wp' ); ?></label></th>
						<td>
							<input id="gwp-ttl" type="number" min="0" step="60" name="<?php echo $name( 'cache_ttl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( (string) $s['cache_ttl'] ); ?>"> <?php esc_html_e( 'seconds', 'gramps-wp' ); ?>
							<p class="description"><?php esc_html_e( 'How long answers from Gramps Web are reused before asking the server again. 0 turns caching off. Saving this page or editing a person clears the cache.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Privacy', 'gramps-wp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="gwp-living"><?php esc_html_e( 'Treat as living', 'gramps-wp' ); ?></label></th>
						<td>
							<?php
							printf(
								/* translators: %s: number input */
								esc_html__( 'People without a death record who were born less than %s years ago.', 'gramps-wp' ),
								'<input id="gwp-living" type="number" min="1" max="150" style="width:5em" name="' . $name( 'living_years' ) . '" value="' . esc_attr( (string) $s['living_years'] ) . '">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							);
							?>
							<p class="description"><?php esc_html_e( 'Visitors see them as "Living" plus their surname, without dates, places, events or notes. People without any dates count as living. Logged-in users with the "gramps_view_living" capability (administrators and editors) see everything.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		document.getElementById( 'gwp-test' ).addEventListener( 'click', function () {
			var out = document.getElementById( 'gwp-test-result' );
			out.textContent = <?php echo wp_json_encode( __( 'Testing…', 'gramps-wp' ) ); ?>;
			var body = new FormData();
			body.append( 'action', 'gramps_wp_test' );
			body.append( '_ajax_nonce', this.dataset.nonce );
			fetch( ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( r ) {
					out.textContent = ( r.success ? '✓ ' : '✗ ' ) + ( r.data && r.data.message ? r.data.message : '' );
				} )
				.catch( function () { out.textContent = '✗'; } );
		} );
		</script>
		<?php
	}
}
