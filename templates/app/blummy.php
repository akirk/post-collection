<?php
/**
 * Browser extension setup for the current collection.
 *
 * @package Post_Collection
 */

defined( 'ABSPATH' ) || exit;

$post_collection_blummy_url = $app->get_post_collection()->get_blummy_url( $collection );
if ( $post_collection_blummy_url ) :
	?>
	<p><?php esc_html_e( 'Use Blummy to save the current page to this collection. You can edit the title and add tags before saving. Stay signed in to this site in the same browser.', 'post-collection' ); ?></p>
	<a class="pc-button" href="<?php echo esc_url( $post_collection_blummy_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add to Blummy', 'post-collection' ); ?></a>
<?php endif; ?>
