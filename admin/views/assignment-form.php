<?php
/**
 * Assignment create/edit form.
 *
 * @package Advercio\EditorialTools
 *
 * @var array|null $assignment
 * @var string     $default_deadline
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Settings;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_a = $assignment ?? array(
	'id'              => 0,
	'title'           => '',
	'description'     => '',
	'instructions'    => '',
	'priority'        => Settings::get( 'default_priority', 'normal' ),
	'assignee_id'     => 0,
	'reporter_id'     => 0,
	'editor_id'       => get_current_user_id(),
	'category_id'     => 0,
	'deadline'        => null,
	'word_count'      => (int) Settings::get( 'default_word_count', 600 ),
	'reference_links' => array(),
	'attachments'     => array(),
	'post_id'         => 0,
);
if ( ! $assignment ) {
	if ( '' !== $default_deadline ) {
		$aet_deadline_value = $default_deadline . 'T17:00';
	} else {
		$aet_days           = (int) Settings::get( 'default_deadline_days', 3 );
		$aet_deadline_value = $aet_days > 0 ? Util::input_value( gmdate( Util::DB_FORMAT, time() + $aet_days * DAY_IN_SECONDS ) ) : '';
	}
} else {
	$aet_deadline_value = Util::input_value( $aet_a['deadline'] );
}
$aet_articles = get_posts(
	array(
		'post_type'      => Workflow::post_types(),
		'post_status'    => array( 'draft', 'pending', 'future', 'publish' ),
		'posts_per_page' => 100,
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	)
);
?>
<form class="aet-form aet-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php Admin::form_fields( 'aet_assignment_save' ); ?>
	<input type="hidden" name="id" value="<?php echo (int) $aet_a['id']; ?>">

	<div class="aet-form__grid">
		<p class="aet-field aet-field--full">
			<label for="aet-title"><?php esc_html_e( 'Assignment title', 'advercio-editorial-tools' ); ?> <span class="required">*</span></label>
			<input id="aet-title" type="text" name="title" class="regular-text" required maxlength="255" value="<?php echo esc_attr( $aet_a['title'] ); ?>">
		</p>

		<p class="aet-field">
			<label for="aet-reporter"><?php esc_html_e( 'Reporter profile', 'advercio-editorial-tools' ); ?></label>
			<select id="aet-reporter" name="reporter_id">
				<option value="0"><?php esc_html_e( '— None —', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Reporters::options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $aet_a['reporter_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="description"><?php esc_html_e( 'If the profile is linked to a WordPress user and no assignee is chosen, that user is assigned.', 'advercio-editorial-tools' ); ?></span>
		</p>

		<p class="aet-field">
			<label for="aet-assignee"><?php esc_html_e( 'Assign to (WordPress user)', 'advercio-editorial-tools' ); ?></label>
			<select id="aet-assignee" name="assignee_id">
				<option value="0"><?php esc_html_e( '— Unassigned —', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Admin::user_options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $aet_a['assignee_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="aet-field">
			<label for="aet-editor"><?php esc_html_e( 'Responsible editor', 'advercio-editorial-tools' ); ?></label>
			<select id="aet-editor" name="editor_id">
				<?php foreach ( Admin::user_options( 'aet_review_articles' ) as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $aet_a['editor_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="aet-field">
			<label for="aet-category"><?php esc_html_e( 'Target category', 'advercio-editorial-tools' ); ?></label>
			<?php
			wp_dropdown_categories(
				array(
					'name'              => 'category_id',
					'id'                => 'aet-category',
					'show_option_none'  => __( '— None —', 'advercio-editorial-tools' ),
					'option_none_value' => '0',
					'selected'          => (int) $aet_a['category_id'],
					'hide_empty'        => false,
					'hierarchical'      => true,
				)
			);
			?>
		</p>

		<p class="aet-field">
			<label for="aet-priority"><?php esc_html_e( 'Priority', 'advercio-editorial-tools' ); ?></label>
			<select id="aet-priority" name="priority">
				<?php foreach ( Assignments::priorities() as $aet_key => $aet_label ) : ?>
					<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $aet_a['priority'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="aet-field">
			<label for="aet-deadline"><?php esc_html_e( 'Deadline', 'advercio-editorial-tools' ); ?></label>
			<input id="aet-deadline" type="datetime-local" name="deadline" value="<?php echo esc_attr( $aet_deadline_value ); ?>">
			<span class="description">
				<?php
				/* translators: %s: timezone. */
				printf( esc_html__( 'Site time (%s).', 'advercio-editorial-tools' ), esc_html( wp_timezone_string() ) );
				?>
			</span>
		</p>

		<p class="aet-field">
			<label for="aet-words"><?php esc_html_e( 'Expected word count', 'advercio-editorial-tools' ); ?></label>
			<input id="aet-words" type="number" min="0" max="100000" step="50" name="word_count" value="<?php echo (int) $aet_a['word_count']; ?>">
		</p>

		<p class="aet-field">
			<label for="aet-post"><?php esc_html_e( 'Linked WordPress article', 'advercio-editorial-tools' ); ?></label>
			<select id="aet-post" name="post_id">
				<option value="0"><?php esc_html_e( '— None (reporter can start one) —', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( $aet_articles as $aet_post ) : ?>
					<option value="<?php echo (int) $aet_post->ID; ?>" <?php selected( $aet_a['post_id'], $aet_post->ID ); ?>><?php echo esc_html( get_the_title( $aet_post ) ? get_the_title( $aet_post ) : '#' . $aet_post->ID ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<div class="aet-field aet-field--full">
			<label for="aet-description"><?php esc_html_e( 'Assignment description', 'advercio-editorial-tools' ); ?></label>
			<textarea id="aet-description" name="description" rows="5" class="large-text"><?php echo esc_textarea( (string) $aet_a['description'] ); ?></textarea>
		</div>

		<div class="aet-field aet-field--full">
			<label for="aet-instructions"><?php esc_html_e( 'Editorial instructions', 'advercio-editorial-tools' ); ?></label>
			<textarea id="aet-instructions" name="instructions" rows="5" class="large-text"><?php echo esc_textarea( (string) $aet_a['instructions'] ); ?></textarea>
		</div>

		<div class="aet-field">
			<label for="aet-links"><?php esc_html_e( 'Reference links (one per line)', 'advercio-editorial-tools' ); ?></label>
			<textarea id="aet-links" name="reference_links" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", (array) $aet_a['reference_links'] ) ); ?></textarea>
		</div>

		<div class="aet-field">
			<label><?php esc_html_e( 'Supporting documents', 'advercio-editorial-tools' ); ?></label>
			<input type="hidden" name="attachments" id="aet-attachments" value="<?php echo esc_attr( implode( ',', (array) $aet_a['attachments'] ) ); ?>">
			<ul class="aet-attachments" id="aet-attachment-list">
				<?php foreach ( (array) $aet_a['attachments'] as $aet_att ) : ?>
					<li data-id="<?php echo (int) $aet_att; ?>"><a href="<?php echo esc_url( (string) wp_get_attachment_url( (int) $aet_att ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_the_title( (int) $aet_att ) ); ?></a> <button type="button" class="button-link aet-remove-attachment"><?php esc_html_e( 'Remove', 'advercio-editorial-tools' ); ?></button></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( current_user_can( 'upload_files' ) ) : ?>
				<button type="button" class="button" id="aet-add-attachment"><?php esc_html_e( 'Add from Media Library', 'advercio-editorial-tools' ); ?></button>
				<span class="description"><?php esc_html_e( 'Files are uploaded through the WordPress Media Library, which enforces allowed file types.', 'advercio-editorial-tools' ); ?></span>
			<?php endif; ?>
		</div>
	</div>

	<p class="submit">
		<button type="submit" class="button button-primary button-large"><?php echo $aet_a['id'] ? esc_html__( 'Save changes', 'advercio-editorial-tools' ) : esc_html__( 'Create assignment', 'advercio-editorial-tools' ); ?></button>
		<a class="button button-large" href="<?php echo esc_url( $aet_a['id'] ? Assignments::url( (int) $aet_a['id'] ) : admin_url( 'admin.php?page=aet-assignments' ) ); ?>"><?php esc_html_e( 'Cancel', 'advercio-editorial-tools' ); ?></a>
	</p>
</form>
