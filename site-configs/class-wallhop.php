<?php
/**
 * Preserve the publisher URL when saving a WallHop page.
 *
 * @package Post_Collection
 */
namespace PostCollection\SiteConfig;

defined( 'ABSPATH' ) || exit;

class Wallhop extends SiteConfig {
	public function is_url_supported( $url ) {
		return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), array( 'wallhop.io', 'www.wallhop.io' ), true );
	}

	public function download( $url ) {
		return new \WP_Error( 'wallhop-download-not-supported', __( 'WallHop URLs are handled by the default downloader.', 'post-collection' ) );
	}

	public function get_source_url( $url, $content = null ) {
		if ( ! $this->is_url_supported( $url ) || ! preg_match( '#^https?://[^/]+/(https?://.+)$#i', $url, $matches ) ) {
			return '';
		}

		$source_url = $matches[1];
		if ( ! wp_parse_url( $source_url, PHP_URL_HOST ) || $this->is_url_supported( $source_url ) ) {
			return '';
		}

		return esc_url_raw( $source_url );
	}
}
