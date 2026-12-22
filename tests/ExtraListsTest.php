<?php
/**
 * Extra lists and contact key tests.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use FakeContact;
use FakeContacts;
use PHPUnit\Framework\TestCase;
use RBPluginRegistrations\ConfirmedChoices;
use RBPluginRegistrations\ContactKey;
use RBPluginRegistrations\SignupEndpoint;
use WP_REST_Request;

final class ExtraListsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
		Functions\stubs(
			array(
				'sanitize_email'      => static fn ( $s ) => trim( (string) $s ),
				'sanitize_text_field' => static fn ( $s ) => trim( strip_tags( (string) $s ) ),
				'is_email'            => static fn ( $s ) => false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : false,
				'wp_unslash'          => static fn ( $s ) => $s,
				'wp_salt'             => 'salty',
				'get_transient'       => false,
				'set_transient'       => true,
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function send( FakeContacts $contacts, array $body ) {
		Functions\when( 'FluentCrmApi' )->justReturn( $contacts );
		return ( new SignupEndpoint() )->handle( new WP_REST_Request( $body + array( 'site' => 'rosinabignall', 'newsletter' => false ) ) );
	}

	public function test_key_and_extras_join_only_the_ticked_lists(): void {
		$contact        = new FakeContact( 'subscribed', 'Rosie' );
		$contact->email = 'rosa@example.com';
		$contacts       = new FakeContacts( $contact );
		$reply          = $this->send( $contacts, array( 'key' => ContactKey::make( 7 ), 'email' => 'someone@else.example', 'extras' => array( 'cats', 'five-a-day', 'made-up', array( 'x' ) ) ) );
		self::assertSame( array( 'status' => 'confirmed' ), $reply->data );
		self::assertSame( 'rosa@example.com', $contacts->saved[0]['email'] );
		self::assertSame( array( 'Cats TipWorld Daily', '$5 A Day Course' ), $contacts->saved[0]['lists'] );
		self::assertSame( array( 'RosinaBignall.com', 'Cats TipWorld', '$5 A Day Enrolled' ), $contacts->saved[0]['tags'] );
		self::assertSame( array(), $contact->doubleOptins );
	}

	public function test_new_email_still_has_to_confirm(): void {
		$contacts = new FakeContacts();
		self::assertSame( array( 'status' => 'pending' ), $this->send( $contacts, array( 'email' => 'new@example.com', 'extras' => array( 'dogs' ) ) )->data );
		self::assertSame( 'pending', $contacts->saved[0]['status'] );
	}

	public function test_only_unknown_extras_is_refused(): void {
		$contacts = new FakeContacts();
		self::assertSame( 'no_list', $this->send( $contacts, array( 'email' => 'a@example.com', 'extras' => array( 'nope' ) ) )->get_error_code() );
		self::assertSame( array(), $contacts->saved );
	}

	public function test_wrong_or_old_keys_are_refused(): void {
		$key  = ContactKey::make( 7 );
		$sign = static fn ( $data ) => $data . '.' . hash_hmac( 'sha256', 'rbpr-contact-key|' . $data, 'salty' );
		self::assertSame( 7, ContactKey::contactId( $key ) );
		self::assertSame( 7, ContactKey::contactId( $sign( '7.' . ( time() + 5 ) ) ) );
		foreach ( array( '8' . substr( $key, 1 ), $key . "\n", 'x', $sign( '7.' . ( time() - 5 ) ) ) as $bad ) {
			self::assertSame( 0, ContactKey::contactId( $bad ) );
			$contacts = new FakeContacts( new FakeContact( 'subscribed' ) );
			self::assertSame( 'expired_key', $this->send( $contacts, array( 'key' => $bad, 'email' => 'a@example.com', 'extras' => array( 'cats' ) ) )->get_error_code() );
			self::assertSame( array(), $contacts->saved );
		}
	}

	public function test_confirmation_page_gets_a_working_key(): void {
		Functions\when( 'add_query_arg' )->alias( static fn ( $k, $v, $url ) => $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . "$k=$v" );
		$config = array( 'after_confirmation_type' => 'redirect', 'after_conf_redirect_url' => 'https://rosinabignall.com/email-confirmed/' );
		$url    = ( new ConfirmedChoices() )->options( $config, (object) array( 'id' => '42', 'lists' => array( (object) array( 'title' => 'Marketing' ) ) ) )['after_conf_redirect_url'];
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
		self::assertSame( 'marketing', $query['joined'] );
		self::assertSame( 42, ContactKey::contactId( $query['key'] ) );
	}
}
