<?php
/**
 * Public reporter profile card. Themes can replace the whole output with the
 * `aet_reporter_profile_html` filter or add markup via the
 * `aet_reporter_profile_before` / `aet_reporter_profile_after` actions.
 *
 * Never includes the phone number.
 *
 * @package Advercio\EditorialTools
 *
 * @var array     $data
 * @var string    $bio_html
 * @var WP_Post[] $articles
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Reporters;
?>
<div class="aet-profile">
	<div class="aet-profile__header">
		<?php if ( $data['photo_id'] ) : ?>
			<?php
			echo wp_get_attachment_image(
				(int) $data['photo_id'],
				'thumbnail',
				false,
				array(
					'class' => 'aet-profile__photo',
					'alt'   => esc_attr( $data['name'] ),
				)
			);
			?>
		<?php endif; ?>
		<div>
			<?php if ( '' !== $data['designation'] ) : ?>
				<p class="aet-profile__designation"><?php echo esc_html( $data['designation'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $data['department'] ) : ?>
				<p class="aet-profile__department"><?php echo esc_html( $data['department'] ); ?></p>
			<?php endif; ?>
			<?php if ( $data['social'] || '' !== $data['email'] ) : ?>
				<ul class="aet-profile__links">
					<?php foreach ( $data['social'] as $aet_net => $aet_url ) : ?>
						<li><a href="<?php echo esc_url( $aet_url ); ?>" rel="me noopener" target="_blank"><?php echo esc_html( Reporters::social_networks()[ $aet_net ] ?? $aet_net ); ?></a></li>
					<?php endforeach; ?>
					<?php if ( '' !== $data['email'] ) : ?>
						<li><a href="<?php echo esc_url( 'mailto:' . antispambot( $data['email'] ) ); ?>"><?php echo esc_html( antispambot( $data['email'] ) ); ?></a></li>
					<?php endif; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( '' !== trim( $bio_html ) ) : ?>
		<div class="aet-profile__bio"><?php echo wp_kses_post( $bio_html ); ?></div>
	<?php endif; ?>
	<?php if ( '' !== $data['areas'] ) : ?>
		<p class="aet-profile__areas"><strong><?php esc_html_e( 'Reports on:', 'advercio-editorial-tools' ); ?></strong> <?php echo esc_html( $data['areas'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $data['experience'] ) : ?>
		<div class="aet-profile__experience"><h3><?php esc_html_e( 'Experience', 'advercio-editorial-tools' ); ?></h3><?php echo wp_kses_post( wpautop( esc_html( $data['experience'] ) ) ); ?></div>
	<?php endif; ?>
	<?php if ( $articles ) : ?>
		<div class="aet-profile__articles">
			<h3><?php esc_html_e( 'Latest articles', 'advercio-editorial-tools' ); ?></h3>
			<ul>
				<?php foreach ( $articles as $aet_article ) : ?>
					<li><a href="<?php echo esc_url( (string) get_permalink( $aet_article ) ); ?>"><?php echo esc_html( get_the_title( $aet_article ) ); ?></a> <time datetime="<?php echo esc_attr( (string) get_the_date( 'c', $aet_article ) ); ?>"><?php echo esc_html( (string) get_the_date( '', $aet_article ) ); ?></time></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
</div>
