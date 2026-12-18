<?php

use PHPUnit\Framework\TestCase;
use PostCollection\ExtractedPage;
use PostCollection\Post_Collection;
use PostCollection\SiteConfig\Archive_Is;

require_once __DIR__ . '/../class-post-collection.php';

class Post_Collection_Browser_Extension_Test_Plugin extends Post_Collection {
	public $download_item;
	public $download_url;
	public $download_html;
	public $existing_post_id = null;

	public function __construct() {}

	public function get_required_role() {
		return 'edit_private_posts';
	}

	public function url_to_postid( $url, $user_id ) {
		return $this->existing_post_id;
	}

	public function download( $url, $content = null ) {
		$this->download_url = $url;
		$this->download_html = $content;
		return $this->download_item;
	}
}

class Test_Browser_Extension_Action extends TestCase {
	private $plugin;

	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['wp_test_current_user_caps'] = array(
			'edit_private_posts' => true,
		);
		$GLOBALS['wp_test_posts']             = array();
		$GLOBALS['wp_test_post_meta']         = array();
		$GLOBALS['wp_test_users']             = array();
		$GLOBALS['wp_test_user_options']      = array();

		$this->plugin = new Post_Collection_Browser_Extension_Test_Plugin();
		$this->plugin->register_site_config( new Archive_Is() );
	}

	public function test_my_wordpress_actions_launch_the_persistent_root_with_the_collection() {
		$previous_options = $GLOBALS['wp_test_options'] ?? array();
		try {
			$GLOBALS['wp_test_options']['home'] = 'https://my.wordpress.net/scope:temporary-session';
			$collection = $this->create_collection_term( 93, 'reading', 'Reading' );
			$link = $this->plugin->get_blummy_url( $collection );
			$action = json_decode( rawurldecode( explode( '#add=', $link )[1] ), true );
			$this->assertSame( array(
				'id'       => 'save-to-post-collection-93',
				'name'     => 'Save to Reading',
				'category' => 'Save',
				'url'      => 'https://my.wordpress.net/?myapps-i=post-collection&collection=93&collect-post={current_url}',
				'method'   => 'GET',
			), $action );
			$this->assertSame(
				'void(window.open("https:\/\/my.wordpress.net\/?myapps-i=post-collection&collection=93&collect-post=" + encodeURIComponent(location.href), "_blank", "noopener"))',
				rawurldecode( substr( $this->plugin->get_bookmarklet_href( 'collection', 93 ), strlen( 'javascript:' ) ) )
			);
		} finally {
			$GLOBALS['wp_test_options'] = $previous_options;
		}
	}

	public function test_blummy_saves_an_edited_capture_only_for_the_configured_user_and_collection() {
		$collection = $this->create_collection_term( 93, 'reading', 'Reading' );
		$this->create_collection_term( 94, 'other', 'Other' );
		$this->plugin->download_item = new ExtractedPage( 'https://source.example/post', 'Original', '<p>Article body.</p>' );
		$previous_user = get_current_user_id();
		$previous_post = $_POST;
		try {
			wp_set_current_user( 99 );
			$link = $this->plugin->get_blummy_url( $collection );
			$this->assertStringStartsWith( 'https://blummy.com/#add=', $link );
			$action = json_decode( rawurldecode( explode( '#add=', $link )[1] ), true );
			$this->assertSame( array( 'title', 'tags' ), array_column( $action['inputs'], 'name' ) );
			$this->assertSame( '{page_title}', $action['inputs'][0]['default'] );
			$this->assertSame( '{page_html}', $action['fields']['html'] );
			$this->assertArrayNotHasKey( 'key', $action['fields'] );

			$_POST = $action['fields'];
			$_POST['url']   = 'https://source.example/post';
			$_POST['html']  = '<article>Article body.</article>';
			$_POST['title'] = 'Edited';
			$_POST['tags']  = 'food, travel';
			wp_set_current_user( 98 );
			$this->assertFalse( $this->submit_blummy()['success'] );
			wp_set_current_user( 99 );
			$_POST['collection_id'] = '94';
			$this->assertFalse( $this->submit_blummy()['success'] );
			$this->assertEmpty( $GLOBALS['wp_test_posts'] );

			$_POST['collection_id'] = '93';
			$result = $this->submit_blummy();
			$this->assertTrue( $result['success'] );
			$this->assertStringContainsString( '/post-collection/reading/', $result['url'] );
			$this->assertSame( $_POST['html'], $this->plugin->download_html );
			$post = reset( $GLOBALS['wp_test_posts'] );
			$this->assertSame( 'Edited', $post->post_title );
			$this->assertSame( array( 'food', 'travel' ), $GLOBALS['wp_test_terms'][ $post->ID ][ $this->plugin->get_tag_taxonomy() ] );
		} finally {
			wp_set_current_user( $previous_user );
			$_POST = $previous_post;
		}
	}

	private function submit_blummy() {
		try {
			$this->plugin->ajax_blummy_save();
			$this->fail( 'Expected a JSON response.' );
		} catch ( WP_Test_Json_Response $response ) {
			return $response->data;
		}
	}

	/** @dataProvider submitted_titles */
	public function test_only_unmodified_page_titles_are_replaced( $submitted_title, $expected_title ) {
		$collection = $this->create_collection_term( 91, 'x-posts', 'X posts' );
		$this->plugin->download_item = new ExtractedPage( 'https://source.example/post', 'Writer on X', '<p>Post body.</p>' );
		$this->plugin->download_item->original_title = 'Writer on X: A very long post / X';

		$result = $this->plugin->friends_browser_extension_action_save(
			null,
			$this->create_request( $collection->term_id, array( 'title' => $submitted_title ) ),
			new \WP_User( 99 ),
			array()
		);

		$this->assertFalse( is_wp_error( $result ) );
		$post = reset( $GLOBALS['wp_test_posts'] );
		$this->assertSame( $expected_title, $post->post_title );
	}

	public function submitted_titles() {
		return array(
			array( 'Writer on X: A very long post / X', 'Writer on X' ),
			array( 'My custom title', 'My custom title' ),
		);
	}

	public function test_save_response_reports_collected_post_word_count() {
		$collection = $this->create_collection_term( 1, 'articles', 'Articles' );
		$this->plugin->download_item = new ExtractedPage(
			'https://source.example/post',
			'Source Title',
			'<article><p>One two three.</p><p>Four &amp; five.</p></article>'
		);
		$this->plugin->download_item->author         = 'Source Author';
		$this->plugin->download_item->published_time = '2026-06-29T16:44:13+00:00';

		$result = $this->plugin->friends_browser_extension_action_save(
			null,
			$this->create_request( $collection->term_id ),
			new \WP_User( 99 ),
			array()
		);

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 5, $result['word_count'] );
		$this->assertSame( '5 words', $result['word_count_label'] );
		$this->assertStringContainsString( '5 words', $result['message'] );
		$saved_post = reset( $GLOBALS['wp_test_posts'] );
		$this->assertSame( 'Source Author', get_post_meta( $saved_post->ID, 'author', true ) );
		$this->assertSame( '2026-06-29T16:44:13+00:00', get_post_meta( $saved_post->ID, 'published_time', true ) );
	}

	public function test_existing_url_response_reports_existing_post_word_count() {
		$collection = $this->create_collection_term( 2, 'saved', 'Saved Articles' );
		$post       = new \WP_Post(
			(object) array(
				'ID'           => 42,
				'post_author'  => 99,
				'post_title'   => 'Existing',
				'post_content' => '<p>Already saved words here.</p>',
				'post_status'  => 'private',
				'post_type'    => Post_Collection::CPT,
				'guid'         => 'https://source.example/post',
			)
		);

		$GLOBALS['wp_test_posts'][ $post->ID ] = $post;
		$GLOBALS['wp_test_terms'][ $post->ID ][ Post_Collection::COLLECTION_TAXONOMY ] = array( $collection->term_id );
		$this->plugin->existing_post_id       = $post->ID;
		$this->plugin->download_item = new ExtractedPage(
			'https://source.example/post',
			'Existing',
			'<article><p>Updated article metadata.</p></article>'
		);
		$this->plugin->download_item->author         = 'Updated Source Author';
		$this->plugin->download_item->published_time = '2026-07-01T08:30:00+00:00';

		$result = $this->plugin->friends_browser_extension_action_save(
			null,
			$this->create_request( $collection->term_id ),
			new \WP_User( 99 ),
			array()
		);

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertFalse( $result['created'] );
		$this->assertSame( 4, $result['word_count'] );
		$this->assertSame( '4 words', $result['word_count_label'] );
		$this->assertStringContainsString( 'already in the collection', $result['message'] );
		$this->assertSame( 'Updated Source Author', get_post_meta( $post->ID, 'author', true ) );
		$this->assertSame( '2026-07-01T08:30:00+00:00', get_post_meta( $post->ID, 'published_time', true ) );
	}

	public function test_archive_is_save_uses_original_url_from_posted_html() {
		$collection   = $this->create_collection_term( 3, 'archive-captures', 'Archive Captures' );
		$original_url = 'https://www.nzz.ch/konsequent_himmelwaerts-ld.898962';
		$archive_html = '<html><head><link rel="canonical" href="https://archive.is/2026.08.08-084003/' . $original_url . '"></head>'
			. '<body><input name="q" value="' . $original_url . '"><img src="/MT8fM/photo.webp" srcset="/MT8fM/small.webp 1x, /MT8fM/large.webp 2x"><img currentsourceurl="https://img.example.com/original.webp" src="/MT8fM/cached.webp" srcset="/MT8fM/cached-large.webp 2x"><img currentsourceurl="javascript:alert(1)" src="/MT8fM/other.webp"></body></html>';
		$this->plugin->download_item = new ExtractedPage(
			$original_url,
			'Konsequent himmelwärts',
			'<article><p>Extracted article content.</p></article>'
		);

		$result = $this->plugin->friends_browser_extension_action_save(
			null,
			$this->create_request(
				$collection->term_id,
				array(
					'url'  => 'https://archive.is/MT8fM',
					'html' => $archive_html,
				)
			),
			new \WP_User( 99 ),
			array()
		);

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertTrue( $result['success'] );
		$this->assertSame( $original_url, $this->plugin->download_url );
		$this->assertStringContainsString( 'src="https://archive.is/MT8fM/photo.webp"', $this->plugin->download_html );
		$this->assertStringContainsString( 'srcset="https://archive.is/MT8fM/small.webp 1x, https://archive.is/MT8fM/large.webp 2x"', $this->plugin->download_html );
		$saved_post = reset( $GLOBALS['wp_test_posts'] );
		$this->assertSame( $original_url, $saved_post->guid );
		$this->assertStringContainsString( 'src="https://img.example.com/original.webp"', $this->plugin->download_html );
		$this->assertStringNotContainsString( 'cached-large.webp', $this->plugin->download_html );
		$this->assertStringContainsString( 'src="https://archive.is/MT8fM/other.webp"', $this->plugin->download_html );
	}

	/** @dataProvider wallhop_titles */
	public function test_wallhop_save_uses_publisher_identity_and_preserves_asset_base( $submitted_title, $expected_title ) {
		$this->plugin->register_site_config( new \PostCollection\SiteConfig\Wallhop() );
		$collection = $this->create_collection_term( 3, 'wallhop', 'WallHop' );
		$this->plugin->download_item = new ExtractedPage( 'https://example.com/article', 'An olive harvest in England', '<p>Saved article.</p>' );

		$result = $this->plugin->friends_browser_extension_action_save(
			null,
			$this->create_request( $collection->term_id, array(
				'url' => 'https://wallhop.io/https://example.com/article',
				'html' => '<html><head><title>WallHop | An olive harvest in England</title><meta property="og:title" content="WallHop | An olive harvest in England"><meta name="twitter:title" content="WallHop | An olive harvest in England"></head><body><article><img src="/image.jpg"><p>Saved article.</p></article></body></html>',
				'title' => $submitted_title,
			) ),
			new \WP_User( 99 ),
			array()
		);

		$this->assertFalse( is_wp_error( $result ) );
		$this->assertSame( 'https://example.com/article', $this->plugin->download_url );
		$this->assertStringContainsString( 'src="https://wallhop.io/image.jpg"', $this->plugin->download_html );
		$post = reset( $GLOBALS['wp_test_posts'] );
		$this->assertSame( 'https://example.com/article', $post->guid );
		$this->assertSame( $expected_title, $post->post_title );
		$this->assertStringContainsString( '<title>An olive harvest in England</title>', $this->plugin->download_html );
		$this->assertStringNotContainsString( 'WallHop | ', $this->plugin->download_html );
	}

	public function wallhop_titles() {
		return array(
			'page title' => array( 'WallHop | An olive harvest in England', 'An olive harvest in England' ),
			'edited title' => array( 'My olive harvest notes', 'My olive harvest notes' ),
			'edited title retaining prefix' => array( 'WallHop | My olive harvest notes', 'WallHop | My olive harvest notes' ),
			'no title override' => array( '', 'An olive harvest in England' ),
		);
	}

	public function test_recapture_refreshes_images_without_replacing_saved_text() {
		$post = new \WP_Post( (object) array(
			'ID' => 42,
			'post_content' => '<p>My edited article.</p><img src="https://archive.is/MT8fM/photo.webp" srcset="https://archive.is/MT8fM/large.webp 2x"><img src="https://example.com/local.jpg">',
		) );
		$GLOBALS['wp_test_posts'][42] = $post;
		$html = '<img src="/MT8fM/photo.webp" currentsourceurl="https://img.example.com/original.webp">';
		$method = new \ReflectionMethod( Post_Collection::class, 'refresh_archive_image_urls' );
		$method->setAccessible( true );
		$method->invoke( $this->plugin, 42, $html, 'https://archive.is/MT8fM' );
		$saved = get_post( 42 )->post_content;
		$this->assertStringContainsString( '<p>My edited article.</p>', $saved );
		$this->assertStringContainsString( 'src="https://img.example.com/original.webp"', $saved );
		$this->assertStringContainsString( 'src="https://example.com/local.jpg"', $saved );
		$this->assertStringNotContainsString( 'srcset=', $saved );
	}

	private function create_collection_term( $id, $slug, $name ) {
		$term = new \WP_Term(
			(object) array(
				'term_id'  => $id,
				'name'     => $name,
				'slug'     => $slug,
				'taxonomy' => Post_Collection::COLLECTION_TAXONOMY,
			)
		);

		$GLOBALS['wp_test_registered_terms'][ Post_Collection::COLLECTION_TAXONOMY ][ $id ] = $term;

		return $term;
	}

	private function create_request( $collection_id, $params = array() ) {
		$request = new \WP_REST_Request( 'POST', '/friends/v1/extension/action' );
		$request->set_body_params(
			array_merge(
				array(
					'collection_id' => $collection_id,
					'url'           => 'https://source.example/post',
					'html'          => '<html><body>Fallback page HTML.</body></html>',
					'title'         => 'Browser Page Title',
				),
				$params
			)
		);

		return $request;
	}
}
