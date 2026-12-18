<?php
/**
 * Plugin Name: Post Collection
 * Plugin URI: https://wpapps.kirk.at/apps/post-collection/
 * Description: Save articles from around the web, extract readable content, organize them into collections, and review them with notes in WordPress.
 * Version: 2.0.0+efafe114633d
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Alex Kirk
 * Author URI: https://alex.kirk.at/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: post-collection
 * Domain Path: /languages
 *
 * @package Post_Collection
 */

namespace PostCollection;

/**
 * This file contains the main plugin functionality.
 */

defined( 'ABSPATH' ) || exit;
define( 'POST_COLLECTION_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'POST_COLLECTION_PLUGIN_FILE', plugin_dir_path( __FILE__ ) . '/' . basename( __FILE__ ) );
define( 'POST_COLLECTION_VERSION', '2.0.0' );

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/class-user.php';
require_once __DIR__ . '/class-user-query.php';
require_once __DIR__ . '/class-post-collection.php';
require_once __DIR__ . '/class-post-collection-abilities.php';
require_once __DIR__ . '/class-post-collection-app.php';
require_once __DIR__ . '/class-extracted-page.php';
require_once __DIR__ . '/site-configs/class-site-config.php';
require_once __DIR__ . '/site-configs/class-jina.php';
require_once __DIR__ . '/site-configs/class-cloudflare-protected.php';
require_once __DIR__ . '/site-configs/class-youtube.php';
require_once __DIR__ . '/site-configs/class-archive-is.php';
require_once __DIR__ . '/site-configs/class-wallhop.php';
require_once __DIR__ . '/site-configs/class-x.php';
require_once __DIR__ . '/includes/class-article-notes.php';

add_filter( 'post_collection_active', '__return_true' );

function load_post_collection( $friends = null ) {
	if ( doing_action( 'init' ) && did_action( 'friends_loaded' ) ) {
		return;
	}

	if ( ! $friends instanceof \Friends\Friends ) {
		$friends = null;
	}

	$post_collection = new Post_Collection( $friends );
	$post_collection->register_site_config( new SiteConfig\Archive_Is() );
	$post_collection->register_site_config( new SiteConfig\Wallhop() );
	$post_collection->register_site_config( new SiteConfig\Youtube() );
	$post_collection->register_site_config( new SiteConfig\X() );
}

add_action( 'friends_loaded', __NAMESPACE__ . '\load_post_collection' );
add_action( 'init', __NAMESPACE__ . '\load_post_collection' );

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\Post_Collection', 'activate_plugin' ) );
add_action( 'activate_blog', array( __NAMESPACE__ . '\Post_Collection', 'activate_plugin' ) );
add_action( 'wp_initialize_site', array( __NAMESPACE__ . '\Post_Collection', 'activate_for_blog' ) );
