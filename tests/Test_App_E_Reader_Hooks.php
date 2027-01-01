<?php

use PHPUnit\Framework\TestCase;
use PostCollection\Article_Notes;
use PostCollection\Post_Collection;
use PostCollection\Post_Collection_App;

require_once __DIR__ . '/../class-post-collection.php';
require_once __DIR__ . '/../class-post-collection-app.php';
require_once __DIR__ . '/../includes/class-article-notes.php';

class Post_Collection_E_Reader_Test_Plugin extends Post_Collection {
	private $notes;

	public function __construct() {
		$this->notes = new Article_Notes( $this );
	}

	public function get_article_notes() {
		return $this->notes;
	}
}

/**
 * The extension points an e-reader plugin hooks into, and the post lists it
 * builds an ePub from.
 */
class Test_App_E_Reader_Hooks extends TestCase {
	private function get_app() {
		$reflection = new ReflectionClass( Post_Collection_App::class );
		$app        = $reflection->newInstanceWithoutConstructor();

		$property = $reflection->getProperty( 'post_collection' );
		$property->setAccessible( true );
		$property->setValue( $app, new Post_Collection_E_Reader_Test_Plugin() );

		return $app;
	}

	protected function setUp(): void {
		$GLOBALS['wp_test_current_user_caps'] = array();
		$GLOBALS['wp_test_actions']           = array();
		$GLOBALS['wp_test_filters']           = array();
		$GLOBALS['wp_test_posts']             = array();
		$GLOBALS['wp_test_post_meta']         = array();
		$GLOBALS['wp_test_terms']             = array();
		$GLOBALS['wp_test_registered_terms']  = array();
		$GLOBALS['wp_test_term_meta']         = array();
	}

	private function create_collection( $name, $published = true ) {
		$created = wp_insert_term( $name, Post_Collection::COLLECTION_TAXONOMY );
		$term    = get_term( $created['term_id'], Post_Collection::COLLECTION_TAXONOMY );
		if ( $published ) {
			update_term_meta( $term->term_id, 'friends_publish_post_collection', true );
		}

		return $term;
	}

	private function create_article( $title, $collection, $status = 'publish' ) {
		$post_id = wp_insert_post(
			array(
				'post_type'   => Post_Collection::CPT,
				'post_title'  => $title,
				'post_status' => $status,
			)
		);

		wp_set_object_terms( $post_id, $collection->term_id, Post_Collection::COLLECTION_TAXONOMY );

		return get_post( $post_id );
	}

	/**
	 * Run a handler that answers with wp_send_json and return what it sent.
	 *
	 * @param callable $handler The handler.
	 * @return array The decoded response.
	 */
	private function capture_json( $handler ) {
		try {
			call_user_func( $handler );
		} catch ( WP_Test_Json_Response $response ) {
			return $response->data;
		}

		$this->fail( 'The handler did not answer.' );
	}

	private function mark_read( $app, $post, $status ) {
		$app->get_post_collection()->get_article_notes()->save_note( $post->ID, $status );
	}

	public function test_e_reader_metadata_uses_original_article_and_leaves_other_posts_alone() {
		$plugin = new Post_Collection_E_Reader_Test_Plugin();
		$collection = $this->create_collection( 'Reading List' );
		$post = $this->create_article( 'Article', $collection );
		$post->guid = 'https://original.example/article/';
		update_post_meta( $post->ID, 'author', 'Alexander Aidun' );
		$this->assertSame( $post->guid, $plugin->filter_e_reader_post_url( 'https://local.example/', $post ) );
		$this->assertSame( 'Alexander Aidun', $plugin->filter_e_reader_post_author_name( 'Owner', $post ) );
		delete_post_meta( $post->ID, 'author' );
		$this->assertSame( 'original.example', $plugin->filter_e_reader_post_author_name( 'Owner', $post ) );
		update_post_meta( $post->ID, 'url', 'https://canonical.example/article/' );
		$this->assertSame( 'https://canonical.example/article/', $plugin->filter_e_reader_post_url( 'https://local.example/', $post ) );
		$post->post_type = 'post';
		$this->assertSame( 'https://local.example/', $plugin->filter_e_reader_post_url( 'https://local.example/', $post ) );
		$this->assertSame( 'Owner', $plugin->filter_e_reader_post_author_name( 'Owner', $post ) );
	}

	public function test_display_author_uses_the_stored_article_author() {
		$app = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post = $this->create_article( 'Article', $collection );

		$this->assertSame( '', $app->get_post_display_author( $post ) );
		update_post_meta( $post->ID, 'author', 'Alexander Aidun' );
		$this->assertSame( 'Alexander Aidun', $app->get_post_display_author( $post ) );
	}

	public function test_unread_posts_leave_out_what_has_been_read() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );

		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );

		$untouched = $this->create_article( 'Untouched', $collection );
		$unread    = $this->create_article( 'Marked unread', $collection );
		$read      = $this->create_article( 'Read', $collection );
		$skipped   = $this->create_article( 'Skipped', $collection );

		$this->mark_read( $app, $unread, Article_Notes::STATUS_UNREAD );
		$this->mark_read( $app, $read, Article_Notes::STATUS_READ );
		$this->mark_read( $app, $skipped, Article_Notes::STATUS_SKIPPED );

		$ids = wp_list_pluck( $app->get_unread_posts( $collection ), 'ID' );

		$this->assertContains( $untouched->ID, $ids );
		$this->assertContains( $unread->ID, $ids );
		$this->assertNotContains( $read->ID, $ids );
		$this->assertNotContains( $skipped->ID, $ids );
	}

	public function test_query_app_posts_is_restricted_to_one_collection() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );

		$app     = $this->get_app();
		$reading = $this->create_collection( 'Reading List' );
		$links   = $this->create_collection( 'Bookmarks' );

		$in_reading = $this->create_article( 'In the reading list', $reading );
		$in_links   = $this->create_article( 'A bookmark', $links );

		$ids = wp_list_pluck( $app->query_app_posts( $reading ), 'ID' );

		$this->assertSame( array( $in_reading->ID ), $ids );

		$all = wp_list_pluck( $app->query_app_posts(), 'ID' );

		$this->assertContains( $in_reading->ID, $all );
		$this->assertContains( $in_links->ID, $all );
	}

	public function test_display_date_prefers_original_article_date() {
		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post       = $this->create_article( 'An article', $collection );

		update_post_meta( $post->ID, 'published_time', '2026-06-29T16:44:13+00:00' );

		$display_date = $app->get_post_display_date( $post );

		$this->assertTrue( $display_date['is_original'] );
		$this->assertSame( '2026-06-29T16:44:13+00:00', $display_date['datetime'] );
		$this->assertSame( 'Original article date', $display_date['title'] );
		$this->assertSame( 'June 29, 2026', $display_date['label'] );
	}

	public function test_a_visitor_only_sees_published_posts_in_published_collections() {
		$app       = $this->get_app();
		$published = $this->create_collection( 'Published' );
		$hidden    = $this->create_collection( 'Hidden', false );

		$public  = $this->create_article( 'Public', $published );
		$private = $this->create_article( 'Private', $published, 'private' );
		$this->create_article( 'Out of sight', $hidden );

		$ids = wp_list_pluck( $app->query_app_posts(), 'ID' );

		$this->assertSame( array( $public->ID ), $ids );

		// An integration that has verified a download password of its own asks
		// for everything, the way the e-reader download URL does.
		$ids = wp_list_pluck( $app->query_app_posts( null, array( 'post_collection_include_private' => true ) ), 'ID' );

		$this->assertContains( $private->ID, $ids );
		$this->assertCount( 3, $ids );
	}

	public function test_a_visitor_gets_no_actions_and_no_checkboxes() {
		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post       = $this->create_article( 'An article', $collection );

		$this->assertFalse( $app->has_item_actions() );
		$this->assertFalse( $app->has_selection_actions() );

		ob_start();
		$app->render_item_actions( $post, 'links' );
		$app->render_item_select( $post, 'links' );
		$app->render_selection_bar( 'collection', $collection );
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	public function test_the_owner_can_act_on_a_selection_without_any_integration() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );

		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post       = $this->create_article( 'An article', $collection );

		// Setting the reading status of a batch is the app's own doing, so the
		// checkboxes are there whether or not a plugin adds actions.
		$this->assertFalse( $app->has_item_actions() );
		$this->assertTrue( $app->has_selection_actions() );

		ob_start();
		$app->render_item_select( $post, 'links' );
		$app->render_selection_bar( 'collection', $collection );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'data-pc-select-item', $output );
		foreach ( array_keys( $app->get_article_statuses() ) as $status ) {
			$this->assertStringContainsString( 'data-pc-bulk-status="' . $status . '"', $output );
		}
	}

	public function test_bulk_move_replaces_collection_only_for_selected_articles() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );
		$app = $this->get_app();
		$source = $this->create_collection( 'Source' );
		$target = $this->create_collection( 'Target' );
		$first = $this->create_article( 'First', $source );
		$second = $this->create_article( 'Second', $source );
		$untouched = $this->create_article( 'Untouched', $source );
		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'post-collection-bulk-move' ),
			'collection_id' => $target->term_id,
			'post_ids' => array( $first->ID, $second->ID, $first->ID, 99999 ),
		);
		$result = $this->capture_json( array( $app, 'wp_ajax_bulk_move' ) );
		$this->assertTrue( $result['success'] );
		$this->assertSame( array( $first->ID, $second->ID ), $result['data']['moved_ids'] );
		$this->assertTrue( has_term( $target->term_id, Post_Collection::COLLECTION_TAXONOMY, $first ) );
		$this->assertFalse( has_term( $source->term_id, Post_Collection::COLLECTION_TAXONOMY, $first ) );
		$this->assertTrue( has_term( $source->term_id, Post_Collection::COLLECTION_TAXONOMY, $untouched ) );
		$_POST = array();
	}

	public function test_bulk_move_rejects_unauthorized_and_invalid_requests() {
		$app = $this->get_app();
		$source = $this->create_collection( 'Source' );
		$post = $this->create_article( 'Article', $source );
		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'post-collection-bulk-move' ),
			'collection_id' => $source->term_id,
			'post_ids' => array( $post->ID ),
		);
		$this->assertFalse( $this->capture_json( array( $app, 'wp_ajax_bulk_move' ) )['success'] );
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );
		$_POST['_wpnonce'] = 'invalid';
		$this->assertFalse( $this->capture_json( array( $app, 'wp_ajax_bulk_move' ) )['success'] );
		$_POST['_wpnonce'] = wp_create_nonce( 'post-collection-bulk-move' );
		$_POST['collection_id'] = 99999;
		$this->assertFalse( $this->capture_json( array( $app, 'wp_ajax_bulk_move' ) )['success'] );
		$this->assertTrue( has_term( $source->term_id, Post_Collection::COLLECTION_TAXONOMY, $post ) );
		$_POST = array();
	}

	public function test_a_batch_takes_the_reading_status() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );

		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$first      = $this->create_article( 'First', $collection );
		$second     = $this->create_article( 'Second', $collection );
		$untouched  = $this->create_article( 'Untouched', $collection );

		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'post-collection-bulk-read-status' ),
			'status'   => Article_Notes::STATUS_READ,
			'post_ids' => array( $first->ID, $second->ID ),
		);

		$result = $this->capture_json( array( $app, 'wp_ajax_bulk_read_status' ) );

		$this->assertTrue( $result['success'] );
		$this->assertCount( 2, $result['data']['items'] );
		$this->assertSame( Article_Notes::STATUS_READ, $app->get_article_note_status( $first ) );
		$this->assertSame( Article_Notes::STATUS_READ, $app->get_article_note_status( $second ) );
		$this->assertSame( Article_Notes::STATUS_UNREAD, $app->get_article_note_status( $untouched ) );

		$_POST = array();
	}

	public function test_a_batch_needs_a_nonce_and_a_real_status() {
		$GLOBALS['wp_test_current_user_caps'] = array( 'edit_private_posts' => true );

		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post       = $this->create_article( 'An article', $collection );

		$_POST = array(
			'status'   => Article_Notes::STATUS_READ,
			'post_ids' => array( $post->ID ),
		);
		$result = $this->capture_json( array( $app, 'wp_ajax_bulk_read_status' ) );
		$this->assertFalse( $result['success'] );

		$_POST = array(
			'_wpnonce' => wp_create_nonce( 'post-collection-bulk-read-status' ),
			'status'   => 'devoured',
			'post_ids' => array( $post->ID ),
		);
		$result = $this->capture_json( array( $app, 'wp_ajax_bulk_read_status' ) );
		$this->assertFalse( $result['success'] );

		$this->assertSame( Article_Notes::STATUS_UNREAD, $app->get_article_note_status( $post ) );

		$_POST = array();
	}

	public function test_an_integration_gets_its_actions_and_the_selection_rendered() {
		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );
		$post       = $this->create_article( 'An article', $collection );

		add_action(
			'post_collection_app_item_actions',
			function ( $item, $context ) {
				echo '<button>' . esc_html( $context . ':' . $item->ID ) . '</button>';
			},
			10,
			2
		);
		add_action(
			'post_collection_app_selection_actions',
			function ( $context, $term ) {
				echo '<button>' . esc_html( $context . ':' . $term->name ) . '</button>';
			},
			10,
			2
		);

		$this->assertTrue( $app->has_item_actions() );
		$this->assertTrue( $app->has_selection_actions() );

		ob_start();
		$app->render_item_actions( $post, 'links' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'links:' . $post->ID, $output );

		ob_start();
		$app->render_item_select( $post, 'links' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'data-pc-select-item="links"', $output );
		$this->assertStringContainsString( 'value="' . $post->ID . '"', $output );

		ob_start();
		$app->render_selection_bar( 'collection', $collection );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'data-pc-selection-bar', $output );
		$this->assertStringContainsString( 'collection:Reading List', $output );
	}

	public function test_the_app_request_hook_carries_the_collection() {
		$app        = $this->get_app();
		$collection = $this->create_collection( 'Reading List' );

		$seen = array();
		add_action(
			'post_collection_app_request',
			function ( $requested_app, $requested_collection ) use ( &$seen ) {
				$seen[] = $requested_collection;
			},
			10,
			2
		);

		$_SERVER['REQUEST_URI']              = '/post-collection/' . $collection->slug . '/';
		$GLOBALS['wp_test_query_vars']       = array( 'wp_app_request' => $collection->slug );

		$app->fire_app_request( 'other-app' );
		$this->assertSame( array(), $seen );

		$app->fire_app_request( 'post-collection' );
		$this->assertCount( 1, $seen );
		$this->assertInstanceOf( WP_Term::class, $seen[0] );
		$this->assertSame( $collection->term_id, $seen[0]->term_id );

		// A URL outside the app leaves everyone alone.
		$_SERVER['REQUEST_URI'] = '/blog/';
		$app->fire_app_request();

		$this->assertCount( 1, $seen );
	}
}
