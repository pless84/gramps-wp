<?php
/**
 * Import → upload a Gramps XML (.gramps) or GEDCOM (.ged) file into the plugin's own tables.
 *
 * The uploaded file is read from PHP's temporary upload folder and never copied into
 * wp-content/uploads, so the tree doesn't end up as a public download.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Admin;

use GrampsWP\Import\Importer;
use GrampsWP\Settings;

defined( 'ABSPATH' ) || exit;

final class ImportPage {

	public const SLUG = 'gramps-wp-import';

	private const LAST_IMPORT = 'gramps_wp_last_import';

	public function register(): void {
		add_action( 'admin_post_gramps_wp_import', array( $this, 'handle' ) );
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'gramps-wp' ), 403 );
		}
		check_admin_referer( 'gramps_wp_import' );

		$file = $_FILES['gramps_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			Admin::flash( self::upload_error( (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ), 'error' );
			$this->back();
		}
		$filename = sanitize_file_name( wp_unslash( (string) $file['name'] ) );
		$format   = Importer::detect_format( $filename );
		if ( null === $format ) {
			Admin::flash( __( 'Choose a .gramps, .xml or .ged file.', 'gramps-wp' ), 'error' );
			$this->back();
		}

		try {
			$counts = Importer::run( (string) $file['tmp_name'], $format );
		} catch ( \Throwable $e ) {
			Admin::flash( $e->getMessage(), 'error' );
			$this->back();
		}

		update_option(
			self::LAST_IMPORT,
			array(
				'file'   => $filename,
				'time'   => time(),
				'counts' => $counts,
			),
			false
		);
		$message = sprintf(
			/* translators: 1: number of people, 2: number of families, 3: file name */
			__( 'Imported %1$s people and %2$s families from %3$s.', 'gramps-wp' ),
			number_format_i18n( (int) ( $counts['people'] ?? 0 ) ),
			number_format_i18n( (int) ( $counts['families'] ?? 0 ) ),
			$filename
		);
		if ( Settings::is_api_mode() ) {
			$message .= ' ' . __( 'The site still shows the Gramps Web tree: switch the source to "A file" in the settings to show this import.', 'gramps-wp' );
		}
		Admin::flash( $message );
		$this->back();
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$last = get_option( self::LAST_IMPORT );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import a family tree', 'gramps-wp' ); ?></h1>
			<p><?php esc_html_e( 'For sites without a Gramps Web server. In Gramps, use Family Trees → Export and choose "Gramps XML" (best) or "GEDCOM". Importing replaces the previously imported tree. Imported data can\'t be edited here: make changes in Gramps and import again.', 'gramps-wp' ); ?></p>
			<?php if ( is_array( $last ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: file name, 2: date, 3: number of people */
						esc_html__( 'Last import: %1$s on %2$s (%3$s people).', 'gramps-wp' ),
						'<strong>' . esc_html( (string) $last['file'] ) . '</strong>',
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ) ),
						esc_html( number_format_i18n( (int) ( $last['counts']['people'] ?? 0 ) ) )
					);
					?>
				</p>
			<?php endif; ?>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gramps_wp_import">
				<?php wp_nonce_field( 'gramps_wp_import' ); ?>
				<p>
					<label for="gwp-file"><?php esc_html_e( 'File', 'gramps-wp' ); ?></label><br>
					<input type="file" id="gwp-file" name="gramps_file" accept=".gramps,.xml,.ged" required>
				</p>
				<p class="description">
					<?php
					/* translators: %s: maximum upload size such as 64 MB */
					echo esc_html( sprintf( __( 'Largest file this server accepts: %s. For bigger trees use WP-CLI: wp gramps import <file>', 'gramps-wp' ), size_format( wp_max_upload_size() ) ) );
					?>
				</p>
				<?php submit_button( __( 'Import', 'gramps-wp' ) ); ?>
			</form>
		</div>
		<?php
	}

	private static function upload_error( int $code ): string {
		return match ( $code ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'The file is larger than this server accepts.', 'gramps-wp' ),
			UPLOAD_ERR_NO_FILE                        => __( 'Choose a file to import.', 'gramps-wp' ),
			default                                    => __( 'The upload failed. Please try again.', 'gramps-wp' ),
		};
	}

	private function back(): never {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}
}
