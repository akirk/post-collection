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

	/** Remove WallHop branding without changing a title the user has edited. */
	public function prepare_capture( $content, $title = '' ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return array( $content, $title );
		}

		if ( preg_match( '#<title\b[^>]*>(.*?)</title\s*>#is', $content, $match ) ) {
			$page_title = wp_strip_all_tags( trim( sanitize_text_field( html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
			if ( $title === $page_title ) {
				$title = $this->remove_title_prefix( $title );
			}
		}

		$content = preg_replace( '#(<title\b[^>]*>)\s*WallHop \|\s*#i', '$1', $content );
		$processor = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag( 'META' ) ) {
			$property = strtolower( (string) $processor->get_attribute( 'property' ) );
			$name = strtolower( (string) $processor->get_attribute( 'name' ) );
			if ( 'og:title' === $property || 'twitter:title' === $name || 'twitter:title' === $property ) {
				$value = $processor->get_attribute( 'content' );
				if ( is_string( $value ) ) {
					$processor->set_attribute( 'content', $this->remove_title_prefix( $value ) );
				}
			}
		}

		return array( $processor->get_updated_html(), $title );
	}

	private function remove_title_prefix( $title ) {
		return preg_replace( '/^WallHop \|\s*/i', '', $title );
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
