<?php
/**
 * Reporter profile details meta box.
 *
 * @package Advercio\EditorialTools
 *
 * @var array   $data
 * @var bool    $can_see_private
 * @var array   $users
 * @var WP_Post $post
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Reporters;
?>
<div class="aet-form__grid aet-reporter-box">
	<p class="aet-field">
		<label for="aet-r-user"><?php esc_html_e( 'Linked WordPress user', 'advercio-editorial-tools' ); ?></label>
		<select id="aet-r-user" name="aet_reporter[user_id]">
			<option value="0"><?php esc_html_e( '— None (external contributor) —', 'advercio-editorial-tools' ); ?></option>
			<?php foreach ( $users as $aet_u ) : ?>
				<option value="<?php echo (int) $aet_u->ID; ?>" <?php selected( (int) $data['user_id'], (int) $aet_u->ID ); ?>><?php echo esc_html( $aet_u->display_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="description"><?php esc_html_e( 'Linking lets this reporter receive assignments and notifications.', 'advercio-editorial-tools' ); ?></span>
	</p>
	<p class="aet-field">
		<label for="aet-r-designation"><?php esc_html_e( 'Designation', 'advercio-editorial-tools' ); ?></label>
		<input id="aet-r-designation" type="text" name="aet_reporter[designation]" value="<?php echo esc_attr( $data['designation'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Senior Correspondent', 'advercio-editorial-tools' ); ?>">
	</p>
	<p class="aet-field">
		<label for="aet-r-department"><?php esc_html_e( 'Department', 'advercio-editorial-tools' ); ?></label>
		<input id="aet-r-department" type="text" name="aet_reporter[department]" value="<?php echo esc_attr( $data['department'] ); ?>" list="aet-departments">
		<datalist id="aet-departments">
			<?php foreach ( Reporters::departments() as $aet_dep ) : ?>
				<option value="<?php echo esc_attr( $aet_dep ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
	</p>
	<p class="aet-field">
		<label for="aet-r-areas"><?php esc_html_e( 'Areas of reporting', 'advercio-editorial-tools' ); ?></label>
		<input id="aet-r-areas" type="text" name="aet_reporter[areas]" value="<?php echo esc_attr( $data['areas'] ); ?>" placeholder="<?php esc_attr_e( 'Politics, Courts, Health', 'advercio-editorial-tools' ); ?>">
	</p>
	<p class="aet-field">
		<label for="aet-r-visibility"><?php esc_html_e( 'Profile visibility', 'advercio-editorial-tools' ); ?></label>
		<select id="aet-r-visibility" name="aet_reporter[visibility]">
			<option value="public" <?php selected( $data['visibility'], 'public' ); ?>><?php esc_html_e( 'Public profile page', 'advercio-editorial-tools' ); ?></option>
			<option value="private" <?php selected( $data['visibility'], 'private' ); ?>><?php esc_html_e( 'Private (newsroom only)', 'advercio-editorial-tools' ); ?></option>
		</select>
	</p>
	<?php if ( $can_see_private ) : ?>
		<p class="aet-field">
			<label for="aet-r-email"><?php esc_html_e( 'Email', 'advercio-editorial-tools' ); ?> <span class="aet-badge aet-badge--private"><?php esc_html_e( 'Restricted', 'advercio-editorial-tools' ); ?></span></label>
			<input id="aet-r-email" type="email" name="aet_reporter[email]" value="<?php echo esc_attr( $data['email'] ); ?>" autocomplete="off">
		</p>
		<p class="aet-field">
			<label for="aet-r-phone"><?php esc_html_e( 'Phone number', 'advercio-editorial-tools' ); ?> <span class="aet-badge aet-badge--private"><?php esc_html_e( 'Restricted', 'advercio-editorial-tools' ); ?></span></label>
			<input id="aet-r-phone" type="tel" name="aet_reporter[phone]" value="<?php echo esc_attr( $data['phone'] ); ?>" autocomplete="off">
			<span class="description"><?php esc_html_e( 'Never shown publicly. Visible only to users allowed to view private contact details.', 'advercio-editorial-tools' ); ?></span>
		</p>
	<?php else : ?>
		<p class="aet-field aet-field--full description"><?php esc_html_e( 'Contact details are restricted to authorised administrators.', 'advercio-editorial-tools' ); ?></p>
	<?php endif; ?>
	<p class="aet-field aet-field--full">
		<label for="aet-r-experience"><?php esc_html_e( 'Professional experience', 'advercio-editorial-tools' ); ?></label>
		<textarea id="aet-r-experience" name="aet_reporter[experience]" rows="4" class="large-text"><?php echo esc_textarea( $data['experience'] ); ?></textarea>
	</p>
	<fieldset class="aet-field aet-field--full">
		<legend><?php esc_html_e( 'Social media links', 'advercio-editorial-tools' ); ?></legend>
		<div class="aet-form__grid">
			<?php foreach ( Reporters::social_networks() as $aet_key => $aet_label ) : ?>
				<p class="aet-field">
					<label for="aet-r-social-<?php echo esc_attr( $aet_key ); ?>"><?php echo esc_html( $aet_label ); ?></label>
					<input id="aet-r-social-<?php echo esc_attr( $aet_key ); ?>" type="url" name="aet_reporter[social][<?php echo esc_attr( $aet_key ); ?>]" value="<?php echo esc_attr( $data['social'][ $aet_key ] ?? '' ); ?>" placeholder="https://">
				</p>
			<?php endforeach; ?>
		</div>
	</fieldset>
	<p class="aet-field aet-field--full description">
		<?php esc_html_e( 'Use the main editor for the biography and “Featured image” for the profile photograph.', 'advercio-editorial-tools' ); ?>
		<?php if ( 'publish' === $post->post_status ) : ?>
			<?php
			/* translators: %d: count. */
			echo esc_html( sprintf( _n( '%d published article credited.', '%d published articles credited.', Reporters::count_articles( (int) $post->ID ), 'advercio-editorial-tools' ), Reporters::count_articles( (int) $post->ID ) ) );
			?>
		<?php endif; ?>
	</p>
</div>
