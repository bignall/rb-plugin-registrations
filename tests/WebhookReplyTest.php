<?php
/**
 * Tests for which pages may read a webhook's reply.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use RBPluginRegistrations\WebhookReply;

final class WebhookReplyTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			array(
				'sanitize_text_field' => static fn ( $s ) => trim( strip_tags( (string) $s ) ),
				'wp_unslash'          => static fn ( $s ) => $s,
			)
		);
	}

	protected function tearDown(): void {
		$_GET = array();
		unset( $_SERVER['HTTP_ORIGIN'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	private function headers( array $get, ?string $origin ): array {
		$_GET = $get;
		if ( null !== $origin ) {
			$_SERVER['HTTP_ORIGIN'] = $origin;
		}
		return ( new WebhookReply() )->headers();
	}

	public function test_tipworld_may_read_the_webhook_reply(): void {
		$this->assertSame(
			array( 'Access-Control-Allow-Origin: https://tipworld.org', 'Vary: Origin' ),
			$this->headers( array( 'fluentcrm' => '1', 'route' => 'contact' ), 'https://tipworld.org' )
		);
	}

	/**
	 * @dataProvider others
	 */
	public function test_nothing_else_is_allowed( array $get, ?string $origin ): void {
		$this->assertSame( array(), $this->headers( $get, $origin ) );
	}

	public static function others(): array {
		$webhook = array( 'fluentcrm' => '1', 'route' => 'contact' );
		return array(
			'another site'      => array( $webhook, 'https://evil.example' ),
			'a lookalike'       => array( $webhook, 'https://tipworld.org.evil.example' ),
			'not https'         => array( $webhook, 'http://tipworld.org' ),
			'no origin'         => array( $webhook, null ),
			'another route'     => array( array( 'fluentcrm' => '1', 'route' => 'unsubscribe' ), 'https://tipworld.org' ),
			'route as an array' => array( array( 'fluentcrm' => '1', 'route' => array( 'contact' ) ), 'https://tipworld.org' ),
			'an ordinary page'  => array( array(), 'https://tipworld.org' ),
		);
	}
}
