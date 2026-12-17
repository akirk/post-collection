<?php

use PHPUnit\Framework\TestCase;
use PostCollection\SiteConfig\Wallhop;

require_once __DIR__ . '/../site-configs/class-wallhop.php';

class Test_Wallhop_Site_Config extends TestCase {
	/** @dataProvider source_urls */
	public function test_resolves_publisher_url( $url, $expected ) {
		$this->assertSame( $expected, ( new Wallhop() )->get_source_url( $url ) );
	}

	public function source_urls() {
		return array(
			'captured FT article' => array( 'https://wallhop.io/https://www.ft.com/content/534dc788-c4c5-4c9e-955c-afc022a756f9', 'https://www.ft.com/content/534dc788-c4c5-4c9e-955c-afc022a756f9' ),
			'publisher query and fragment' => array( 'https://www.wallhop.io/https://example.com/article?a=1&b=2#section', 'https://example.com/article?a=1&b=2#section' ),
			'other host' => array( 'https://wallhop.io.example.com/https://example.com/article', '' ),
			'landing page' => array( 'https://wallhop.io/', '' ),
			'non HTTP source' => array( 'https://wallhop.io/javascript:alert(1)', '' ),
			'nested wrapper' => array( 'https://wallhop.io/https://wallhop.io/https://example.com/article', '' ),
		);
	}
}
