<?php
/**
 * Edit or add a person in Gramps Web from WP admin.
 *
 * Only the fields that were changed in the form are sent, so everything else in the
 * Gramps record (citations, attributes, other events, ...) stays as it is.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Admin;

use GrampsWP\Api\ApiException;
use GrampsWP\Data\CachedSource;
use GrampsWP\Front\Router;
use GrampsWP\Model\Person;
use GrampsWP\Plugin;
use GrampsWP\Tree;

defined( 'ABSPATH' ) || exit;

final class PersonEditor {

	public const LIST_SLUG = 'gramps-wp-people';
	public const EDIT_SLUG = 'gramps-wp-person';

	private const FIELDS = array( 'given', 'surname', 'gender', 'birth_date', 'death_date' );

	public function register(): void {
		add_action( 'admin_post_gramps_wp_save_person', array( $this, 'save' ) );
	}

	public function render_list(): void {
		if ( ! current_user_can( 'gramps_edit' ) ) {
			return;
		}
		$table = new PeopleListTable();
		try {
			$table->prepare_items();
		} catch ( ApiException $e ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $e->admin_message() ) . '</p></div>';
		}
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'People', 'gramps-wp' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::EDIT_SLUG ) ); ?>"><?php esc_html_e( 'Add person', 'gramps-wp' ); ?></a>
			<hr class="wp-header-end">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::LIST_SLUG ); ?>">
				<?php $table->search_box( __( 'Search people', 'gramps-wp' ), 'gwp-people' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	public function render_form(): void {
		if ( ! current_user_can( 'gramps_edit' ) ) {
			return;
		}
		$id     = Tree::clean_id( sanitize_text_field( wp_unslash( $_GET['id'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$person = null;
		if ( '' !== $id ) {
			try {
				// Read without cache, so the form starts from what is in Gramps right now.
				$person = Plugin::instance()->editor_source()->get_person( $id );
			} catch ( ApiException $e ) {
				echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html( $e->admin_message() ) . '</p></div></div>';
				return;
			}
			if ( ! $person ) {
				echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'There is no such person.', 'gramps-wp' ) . '</p></div></div>';
				return;
			}
		}
		$values = self::form_values( $person );
		?>
		<div class="wrap">
			<h1>
				<?php
				echo $person
					/* translators: %s: person name */
					? esc_html( sprintf( __( 'Edit %s', 'gramps-wp' ), $person->name() ) )
					: esc_html__( 'Add person', 'gramps-wp' );
				?>
			</h1>
			<?php if ( $person ) : ?>
				<p><a href="<?php echo esc_url( Router::person_url( $person->gramps_id ) ); ?>"><?php esc_html_e( 'View on the site', 'gramps-wp' ); ?></a> · <?php echo esc_html( $person->gramps_id ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gramps_wp_save_person">
				<input type="hidden" name="handle" value="<?php echo esc_attr( $person->handle ?? '' ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( $person->gramps_id ?? '' ); ?>">
				<?php foreach ( self::FIELDS as $field ) : ?>
					<input type="hidden" name="original[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $values[ $field ] ); ?>">
				<?php endforeach; ?>
				<?php wp_nonce_field( 'gramps_wp_save_person' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="gwp-given"><?php esc_html_e( 'Given names', 'gramps-wp' ); ?></label></th>
						<td><input class="regular-text" id="gwp-given" name="given" value="<?php echo esc_attr( $values['given'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-surname"><?php esc_html_e( 'Surname', 'gramps-wp' ); ?></label></th>
						<td>
							<?php if ( $person && ! $person->simple_surname ) : ?>
								<input class="regular-text" id="gwp-surname" value="<?php echo esc_attr( $values['surname'] ); ?>" readonly>
								<input type="hidden" name="surname" value="<?php echo esc_attr( $values['surname'] ); ?>">
								<p class="description"><?php esc_html_e( 'This person\'s surname has several parts. Change it in Gramps Web.', 'gramps-wp' ); ?></p>
							<?php else : ?>
								<input class="regular-text" id="gwp-surname" name="surname" value="<?php echo esc_attr( $values['surname'] ); ?>">
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-gender"><?php esc_html_e( 'Sex', 'gramps-wp' ); ?></label></th>
						<td>
							<select id="gwp-gender" name="gender">
								<option value="M" <?php selected( $values['gender'], 'M' ); ?>><?php esc_html_e( 'Male', 'gramps-wp' ); ?></option>
								<option value="F" <?php selected( $values['gender'], 'F' ); ?>><?php esc_html_e( 'Female', 'gramps-wp' ); ?></option>
								<option value="U" <?php selected( $values['gender'], 'U' ); ?>><?php esc_html_e( 'Unknown', 'gramps-wp' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-birth"><?php esc_html_e( 'Birth date', 'gramps-wp' ); ?></label></th>
						<td><input id="gwp-birth" name="birth_date" value="<?php echo esc_attr( $values['birth_date'] ); ?>" placeholder="YYYY-MM-DD"></td>
					</tr>
					<tr>
						<th scope="row"><label for="gwp-death"><?php esc_html_e( 'Death date', 'gramps-wp' ); ?></label></th>
						<td>
							<input id="gwp-death" name="death_date" value="<?php echo esc_attr( $values['death_date'] ); ?>" placeholder="YYYY-MM-DD">
							<p class="description"><?php esc_html_e( 'Write dates as YYYY, YYYY-MM or YYYY-MM-DD. Dates like "about 1850" can be changed in Gramps; leave them as they are here and they are kept. Places are edited in Gramps.', 'gramps-wp' ); ?></p>
						</td>
					</tr>
					<?php if ( ! $person ) : ?>
						<tr>
							<th scope="row"><label for="gwp-family"><?php esc_html_e( 'Child of family', 'gramps-wp' ); ?></label></th>
							<td>
								<input id="gwp-family" name="parent_family" value="" placeholder="F0001">
								<p class="description"><?php esc_html_e( 'Optional: Gramps ID of the parents\' family.', 'gramps-wp' ); ?></p>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="gwp-note"><?php esc_html_e( 'Add a note', 'gramps-wp' ); ?></label></th>
						<td><textarea class="large-text" rows="4" id="gwp-note" name="add_note"></textarea></td>
					</tr>
				</table>
				<?php submit_button( $person ? __( 'Save changes', 'gramps-wp' ) : __( 'Add person', 'gramps-wp' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function save(): void {
		if ( ! current_user_can( 'gramps_edit' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'gramps-wp' ), 403 );
		}
		check_admin_referer( 'gramps_wp_save_person' );

		$handle   = sanitize_text_field( wp_unslash( $_POST['handle'] ?? '' ) );
		$id       = Tree::clean_id( sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ) );
		$original = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['original'] ?? array() ) );
		$values   = array();
		foreach ( self::FIELDS as $field ) {
			$values[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) );
		}
		if ( ! in_array( $values['gender'], array( 'M', 'F', 'U' ), true ) ) {
			$values['gender'] = 'U';
		}
		$note   = sanitize_textarea_field( wp_unslash( $_POST['add_note'] ?? '' ) );
		$source = Plugin::instance()->editor_source();

		try {
			if ( '' !== $handle ) {
				$changes = self::changed( $values, $original );
				if ( '' !== $note ) {
					$changes['add_note'] = $note;
				}
				if ( $changes ) {
					$source->update_person( $handle, $changes );
					CachedSource::flush();
					Admin::flash( __( 'Saved in Gramps.', 'gramps-wp' ) );
				} else {
					Admin::flash( __( 'Nothing was changed.', 'gramps-wp' ) );
				}
			} else {
				$fields = $values + array(
					'add_note'      => $note,
					'parent_family' => Tree::clean_id( sanitize_text_field( wp_unslash( $_POST['parent_family'] ?? '' ) ) ),
				);
				$id     = $source->create_person( $fields );
				CachedSource::flush();
				/* translators: %s: Gramps ID of the new person */
				Admin::flash( sprintf( __( 'Added %s to Gramps.', 'gramps-wp' ), $id ) );
			}
		} catch ( ApiException $e ) {
			Admin::flash( $e->admin_message(), 'error' );
		} catch ( \InvalidArgumentException $e ) {
			Admin::flash( $e->getMessage(), 'error' );
		}

		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'page' => self::EDIT_SLUG,
						'id'   => $id,
					)
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * @return array<string,string>
	 */
	private static function form_values( ?Person $person ): array {
		return array(
			'given'      => $person->given ?? '',
			'surname'    => $person->surname ?? '',
			'gender'     => $person->gender ?? 'U',
			'birth_date' => ( 'Birth' === $person?->birth?->type ) ? $person->birth->date : '',
			'death_date' => ( 'Death' === $person?->death?->type ) ? $person->death->date : '',
		);
	}

	/**
	 * The fields whose value differs from what the form started with.
	 *
	 * @param array<string,string> $values
	 * @param array<string,string> $original
	 * @return array<string,string>
	 */
	public static function changed( array $values, array $original ): array {
		$changes = array();
		foreach ( $values as $field => $value ) {
			if ( ( $original[ $field ] ?? '' ) !== $value ) {
				$changes[ $field ] = $value;
			}
		}
		return $changes;
	}
}
