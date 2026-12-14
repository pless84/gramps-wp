<?php
/**
 * Page wrapper for tree pages. Works with classic themes (header.php/footer.php)
 * and block themes (header/footer template parts).
 *
 * Available: $gramps_title (plain text), $gramps_html (already escaped HTML).
 *
 * @package GrampsWP
 */

defined( 'ABSPATH' ) || exit;

if ( wp_is_block_theme() ) :
	$gwp_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
	$gwp_footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php
	// Block themes get their <title> from the block template, which these pages don't use.
	if ( ! current_theme_supports( 'title-tag' ) ) {
		echo '<title>' . wp_get_document_title() . '</title>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the title is escaped (see Router).
	}
	wp_head();
	?>
</head>
<body <?php body_class( 'gramps-wp-page' ); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php echo $gwp_header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<main class="wp-block-group is-layout-constrained gwp-main">
		<h1 class="wp-block-post-title"><?php echo esc_html( $gramps_title ); ?></h1>
		<?php echo $gramps_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</main>
	<?php echo $gwp_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
else :
	get_header();
	?>
<main id="primary" class="site-main gwp-main">
	<article class="page type-page">
		<header class="entry-header"><h1 class="entry-title"><?php echo esc_html( $gramps_title ); ?></h1></header>
		<div class="entry-content">
			<?php echo $gramps_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	</article>
</main>
	<?php
	get_footer();
endif;
