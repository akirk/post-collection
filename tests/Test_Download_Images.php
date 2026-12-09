<?php

use PHPUnit\Framework\TestCase;
use PostCollection\Post_Collection;

require_once __DIR__ . '/../class-post-collection.php';

class Test_Download_Images extends TestCase {
	private $plugin;

	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['wp_test_actions']                        = array();
		$GLOBALS['wp_test_filters']                        = array();
		$GLOBALS['wp_test_current_user_caps']              = array(
			'edit_private_posts' => true,
		);
		$GLOBALS['wp_test_posts']                          = array();
		$GLOBALS['wp_test_post_meta']                      = array();
		$GLOBALS['wp_test_users']                          = array();
		$GLOBALS['wp_test_download_url_responses']         = array();
		$GLOBALS['wp_test_download_url_callback']          = null;
		$GLOBALS['wp_test_media_handle_sideload_callback'] = null;
		$GLOBALS['wp_test_deleted_files']                  = array();
		$GLOBALS['wp_test_attachment_urls']                = array();
		$_POST                                             = array();
		$_REQUEST                                          = array();

		$this->plugin = new Post_Collection();
	}

	protected function tearDown(): void {
		$GLOBALS['wp_test_download_url_callback']          = null;
		$GLOBALS['wp_test_media_handle_sideload_callback'] = null;
		$_POST                                             = array();
		$_REQUEST                                          = array();
		parent::tearDown();
	}

	public function test_download_images_sideloads_external_images_and_returns_success() {
		$post = new \WP_Post(
			(object) array(
				'ID'           => 42,
				'post_author'  => 1,
				'post_title'   => 'Article With Images',
				'post_content' => '<p><img src="https://cdn.example.org/photo.jpg" srcset="https://cdn.example.org/photo.jpg 1x" alt="Remote" /> <img src="https://example.com/local.png" alt="Local" /></p>',
				'post_status'  => 'private',
				'post_type'    => Post_Collection::CPT,
			)
		);
		$GLOBALS['wp_test_posts'][42] = $post;

		$downloaded_urls = array();
		$GLOBALS['wp_test_download_url_callback'] = function ( $url ) use ( &$downloaded_urls ) {
			$downloaded_urls[] = $url;
			return '/tmp/downloaded-photo.jpg';
		};

		$GLOBALS['wp_test_media_handle_sideload_callback'] = function ( $file_array, $post_id ) {
			$this->assertSame( 'photo.jpg', $file_array['name'] );
			$this->assertSame( '/tmp/downloaded-photo.jpg', $file_array['tmp_name'] );
			$this->assertSame( 42, $post_id );
			return 900;
		};
		$GLOBALS['wp_test_attachment_urls'][900] = 'https://example.com/wp-content/uploads/photo.jpg';

		$_POST['id']             = '42';
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( Post_Collection::AJAX_NONCE );

		$response = $this->invoke_download_images();

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( 'https://cdn.example.org/photo.jpg' ), $downloaded_urls );
		$this->assertSame( array( '/tmp/downloaded-photo.jpg' ), $GLOBALS['wp_test_deleted_files'] );
		$this->assertSame( 'Article With Images', $response['data']['post_title'] );
		$this->assertStringContainsString( 'src="https://example.com/wp-content/uploads/photo.jpg"', $response['data']['post_content'] );
		$this->assertStringContainsString( 'srcset="https://example.com/wp-content/uploads/photo.jpg 1x"', $response['data']['post_content'] );
		$this->assertStringContainsString( 'src="https://example.com/local.png"', $response['data']['post_content'] );
		$this->assertTrue( (bool) get_post_meta( 42, 'images-downloaded', true ) );
	}

	public function test_download_images_skips_non_http_and_failed_downloads_gracefully() {
		$post = new \WP_Post(
			(object) array(
				'ID'           => 43,
				'post_author'  => 1,
				'post_title'   => 'Edge Cases',
				'post_content' => '<p><img src="data:image/png;base64,AAAA" alt="Data" /> <img src="/relative.png" alt="Relative" /> <img src="https://broken.example.org/missing.png" alt="Broken" /> <img src="https://broken.example.org/bad-sideload.png" alt="Bad Sideload" /></p>',
				'post_status'  => 'private',
				'post_type'    => Post_Collection::CPT,
			)
		);
		$GLOBALS['wp_test_posts'][43] = $post;

		$downloaded_urls = array();
		$GLOBALS['wp_test_download_url_callback'] = function ( $url ) use ( &$downloaded_urls ) {
			$downloaded_urls[] = $url;
			if ( false !== strpos( $url, 'missing.png' ) ) {
				return new \WP_Error( 'http_404', 'Not found.' );
			}
			return '/tmp/bad-sideload.png';
		};

		$sideload_calls = 0;
		$GLOBALS['wp_test_media_handle_sideload_callback'] = function () use ( &$sideload_calls ) {
			++$sideload_calls;
			return new \WP_Error( 'sideload_failed', 'Invalid image.' );
		};

		$_POST['id']             = '43';
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( Post_Collection::AJAX_NONCE );

		$response = $this->invoke_download_images();

		$this->assertTrue( $response['success'] );
		$this->assertSame(
			array(
				'https://broken.example.org/missing.png',
				'https://broken.example.org/bad-sideload.png',
			),
			$downloaded_urls
		);
		$this->assertSame( 1, $sideload_calls );
		$this->assertSame( array( '/tmp/bad-sideload.png' ), $GLOBALS['wp_test_deleted_files'] );
		$this->assertStringContainsString( 'src="https://broken.example.org/missing.png"', $response['data']['post_content'] );
		$this->assertStringContainsString( 'src="https://broken.example.org/bad-sideload.png"', $response['data']['post_content'] );
	}

	private function invoke_download_images() {
		try {
			$this->plugin->wp_ajax_download_images();
		} catch ( \WP_Test_Json_Response $response ) {
			return $response->data;
		}

		$this->fail( 'Expected wp_ajax_download_images() to return a JSON response.' );
	}
}
