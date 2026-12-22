<?php
/**
 * Confirmation page choices tests.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use RBPluginRegistrations\ConfirmedChoices;

final class ConfirmedChoicesTest extends TestCase {

	private const PAGE = 'https://rosinabignall.com/email-confirmed/';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'add_query_arg' )->alias( static fn ( $k, $v, $url ) => $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . "$k=$v" );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function url( array $lists, string $url = self::PAGE, string $type = 'redirect' ): string {
		$subscriber = (object) array( 'lists' => array_map( static fn ( $t ) => (object) array( 'title' => $t ), $lists ) );
		$config     = array( 'after_confirmation_type' => $type, 'after_conf_redirect_url' => $url );
		return ( new ConfirmedChoices() )->options( $config, $subscriber )['after_conf_redirect_url'];
	}

	public function test_page_is_told_which_lists_they_joined(): void {
		self::assertSame( self::PAGE . '?joined=newsletter', $this->url( array( 'Newsletter' ) ) );
		self::assertSame( self::PAGE . '?joined=marketing', $this->url( array( 'Marketing', 'Dogs TipWorld Daily' ) ) );
		self::assertSame( self::PAGE . '?joined=newsletter,marketing', $this->url( array( 'Marketing', 'Newsletter' ) ) );
	}

	public function test_everything_else_is_left_alone(): void {
		self::assertSame( self::PAGE, $this->url( array() ) );
		self::assertSame( self::PAGE, $this->url( array( 'Newsletter' ), self::PAGE, 'message' ) );
		$other = 'https://cats.tipworld.org/email-confirmed/';
		self::assertSame( $other, $this->url( array( 'Newsletter', 'Marketing' ), $other ) );
	}

	public function test_odd_input_is_returned_unchanged(): void {
		self::assertNull( ( new ConfirmedChoices() )->options( null, null ) );
	}
}
