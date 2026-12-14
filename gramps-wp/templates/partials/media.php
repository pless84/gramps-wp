<?php
/**
 * A person's photos and documents. Images open a larger version; other files download.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\Media[] $media
 */

use GrampsWP\Front\MediaProxy;

defined( 'ABSPATH' ) || exit;
?>
<ul class="gwp-media">
	<?php foreach ( $media as $gwp_item ) : ?>
		<li class="gwp-media-item">
			<?php if ( $gwp_item->is_image() ) : ?>
				<a href="<?php echo esc_url( MediaProxy::url( $gwp_item, 'large' ) ); ?>">
					<img src="<?php echo esc_url( MediaProxy::url( $gwp_item, 'thumb' ) ); ?>" alt="<?php echo esc_attr( $gwp_item->description ); ?>" loading="lazy" decoding="async">
				</a>
			<?php else : ?>
				<a class="gwp-media-file" href="<?php echo esc_url( MediaProxy::url( $gwp_item, 'file' ) ); ?>" download>
					<?php echo esc_html( '' !== $gwp_item->description ? $gwp_item->description : $gwp_item->gramps_id ); ?>
				</a>
			<?php endif; ?>
			<?php if ( '' !== $gwp_item->description && $gwp_item->is_image() ) : ?>
				<span class="gwp-media-caption"><?php echo esc_html( $gwp_item->description ); ?></span>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
