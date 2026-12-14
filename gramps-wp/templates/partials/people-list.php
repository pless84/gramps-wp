<?php
/**
 * A list of people with a pager.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\SearchResult $result
 * @var callable                      $page_url int page → URL.
 */

use GrampsWP\Front\Html;

defined( 'ABSPATH' ) || exit;
?>
<ul class="gwp-people-list">
	<?php foreach ( $result->people as $gwp_person ) : ?>
		<li><?php echo Html::person_link( $gwp_person ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
	<?php endforeach; ?>
</ul>
<?php
echo Html::pager( $result->page, $result->pages(), $page_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
