<?php
/**
 * Browser extension setup for the current collection.
 *
 * @package Post_Collection
 */

defined( 'ABSPATH' ) || exit;

$post_collection_blummy_url = $app->get_post_collection()->get_blummy_url( $collection );
$post_collection_blummy_unavailable = defined( 'PLAYGROUND_AUTO_LOGIN_AS_USER' )
	|| preg_match( '/(?:^|\.)(?:wpsandbox\.wordpress\.net|playground\.wordpress\.net|my\.wordpress\.net)$/i', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
if ( $post_collection_blummy_url ) :
	?>
	<p><?php
		printf(
			/* translators: %s: linked blummy name. */
			esc_html__( 'You can use %s, a browser extension, to send a page from the web to your collection.', 'post-collection' ),
			'<a href="https://blummy.com/" target="_blank" rel="noopener noreferrer">blummy</a>'
		);
	?></p>
	<?php if ( $post_collection_blummy_unavailable ) : ?>
		<p><?php esc_html_e( 'This Playground runs inside your browser, and its sandbox address is tied to the current session. A temporary Playground also does not keep your collections after the session ends.', 'post-collection' ); ?></p>
		<p><?php esc_html_e( 'my.wordpress.net keeps your collections in this browser, but saving from blummy is not supported there yet. For now, use Post Collection on a hosted WordPress site to connect blummy, or import page links here.', 'post-collection' ); ?></p>
	<?php else : ?>
		<p><?php
			printf(
				/* translators: %s: collection save action name. */
				esc_html__( 'Use the button below to add the action to blummy. Then, when you are on a post you want to collect, choose “%s” in blummy. You can edit the title and add tags before saving. Stay signed in to WordPress in the same browser.', 'post-collection' ),
				esc_html( sprintf( __( 'Save to %s', 'post-collection' ), $collection->name ) )
			);
		?></p>
		<p><a class="pc-button" href="<?php echo esc_url( $post_collection_blummy_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add to Blummy', 'post-collection' ); ?></a></p>
	<?php endif; ?>
<?php endif; ?>
