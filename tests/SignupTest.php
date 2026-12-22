<?php
/**
 * Newsletter sign-up and already-confirmed visitor tests.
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
use RBPluginRegistrations\ConfirmedVisitors;
use RBPluginRegistrations\SignupEndpoint;
use WP_Error;
use WP_REST_Request;

final class SignupTest extends TestCase {

	private array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->transients       = array();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
		Functions\stubs(
			array(
				'sanitize_email'      => static fn ( $s ) => trim( (string) $s ),
				'sanitize_text_field' => static fn ( $s ) => trim( strip_tags( (string) $s ) ),
				'is_email'            => static fn ( $s ) => false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : false,
				'wp_unslash'          => static fn ( $s ) => $s,
			)
		);
		Functions\when( 'get_transient' )->alias( fn ( $k ) => $this->transients[ $k ] ?? false );
		Functions\when( 'set_transient' )->alias(
			function ( $k, $v ): bool {
				$this->transients[ $k ] = $v;
				return true;
			}
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function send( FakeContacts $contacts, array $overrides = array() ) {
		Functions\when( 'FluentCrmApi' )->justReturn( $contacts );
		$body = array_merge( array( 'email' => 'rosa@example.com', 'name' => 'Rosa Lee', 'site' => 'rosinabignall', 'marketing' => false ), $overrides );
		return ( new SignupEndpoint() )->handle( new WP_REST_Request( $body ) );
	}

	public function test_new_person_is_pending_on_the_newsletter_only(): void {
		$contacts = new FakeContacts();
		self::assertSame( array( 'status' => 'pending' ), $this->send( $contacts )->data );
		$saved = $contacts->saved[0];
		self::assertSame( 'pending', $saved['status'] );
		self::assertSame( array( 'Newsletter' ), $saved['lists'] );
		self::assertSame( array( 'RosinaBignall.com' ), $saved['tags'] );
		self::assertSame( 'Rosa', $saved['first_name'] );
		self::assertSame( 'Lee', $saved['last_name'] );
		self::assertSame( array( 'signup_site' => 'RosinaBignall.com' ), $saved['custom_values'] );
	}

	public function test_only_a_real_true_joins_marketing(): void {
		$contacts = new FakeContacts();
		$this->send( $contacts, array( 'marketing' => true ) );
		self::assertSame( array( 'Newsletter', 'Marketing' ), $contacts->saved[0]['lists'] );
		$contacts = new FakeContacts();
		$this->send( $contacts, array( 'marketing' => 'true' ) );
		self::assertSame( array( 'Newsletter' ), $contacts->saved[0]['lists'] );
	}

	public function test_marketing_only_skips_the_newsletter(): void {
		$contacts = new FakeContacts();
		self::assertSame( array( 'status' => 'pending' ), $this->send( $contacts, array( 'newsletter' => false, 'marketing' => true ) )->data );
		self::assertSame( array( 'Marketing' ), $contacts->saved[0]['lists'] );
	}

	public function test_no_list_chosen_saves_nothing(): void {
		$contacts = new FakeContacts();
		self::assertSame( 'no_list', $this->send( $contacts, array( 'newsletter' => false ) )->get_error_code() );
		self::assertSame( array(), $contacts->saved );
	}

	public function test_confirmed_person_joins_without_an_email(): void {
		$contact  = new FakeContact( 'subscribed', 'Rosie' );
		$contacts = new FakeContacts( $contact );
		self::assertSame( array( 'status' => 'confirmed' ), $this->send( $contacts )->data );
		self::assertSame( array(), $contact->doubleOptins );
		self::assertSame( array( 'email', 'tags', 'lists' ), array_keys( $contacts->saved[0] ) );
	}

	public function test_unconfirmed_and_unsubscribed_people_confirm_again(): void {
		foreach ( array( 'pending', 'unsubscribed', 'transactional' ) as $status ) {
			$contact = new FakeContact( $status );
			self::assertSame( array( 'status' => 'pending' ), $this->send( new FakeContacts( $contact ) )->data, $status );
			self::assertSame( array( 'pending' ), $contact->doubleOptins, $status );
		}
	}

	public function test_blocked_person_is_left_alone(): void {
		foreach ( array( 'bounced', 'complained', 'spammed' ) as $status ) {
			$contact  = new FakeContact( $status );
			$contacts = new FakeContacts( $contact );
			self::assertSame( array( 'status' => 'blocked' ), $this->send( $contacts )->data );
			self::assertSame( $status, $contact->status );
			self::assertSame( array(), $contacts->saved );
		}
	}

	public function test_bad_requests_and_limits(): void {
		self::assertSame( 'invalid_email', $this->send( new FakeContacts(), array( 'email' => 'nope' ) )->get_error_code() );
		self::assertSame( 'unknown_site', $this->send( new FakeContacts(), array( 'site' => 'elsewhere' ) )->get_error_code() );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->send( new FakeContacts() );
		}
		$sixth = $this->send( new FakeContacts() );
		self::assertInstanceOf( WP_Error::class, $sixth );
		self::assertSame( 'rate_limited', $sixth->get_error_code() );
	}

	private function courseConfirmation( ?FakeContact $contact, string $email = 'rosa@example.com' ): array {
		Functions\when( 'FluentCrmApi' )->justReturn( new FakeContacts( $contact ) );
		Functions\when( 'fluentcrm_get_option' )->justReturn(
			array(
				'tag_based_redirect' => 'yes',
				'tag_redirects'      => array(
					array( 'field_key' => array( 4 ), 'field_value' => 'https://other.example/' ),
					array( 'field_key' => array( '7' ), 'field_value' => 'https://site.example/welcome/' ),
				),
			)
		);
		$GLOBALS['wpdb'] = new class() {
			public string $prefix = 'wp_';
			public function prepare( $sql ) { return $sql; }
			public function get_col( $sql ) {
				return array( '{"email":"email","enabled":true,"double_opt_in":true,"tag_ids":[],"tag_routers":[{"input_value":"10"},{"input_value":"7"}]}' );
			}
		};
		return ( new ConfirmedVisitors() )->confirmation( array( 'redirectTo' => 'samePage', 'messageToShow' => 'Check your email' ), array( 'email' => $email ), (object) array( 'id' => 4 ) );
	}

	public function test_confirmed_course_visitor_goes_to_the_welcome_page(): void {
		$result = $this->courseConfirmation( new FakeContact( 'subscribed' ) );
		self::assertSame( 'customUrl', $result['redirectTo'] );
		self::assertSame( 'https://site.example/welcome/', $result['customUrl'] );
	}

	public function test_other_course_visitors_still_see_check_your_email(): void {
		self::assertSame( 'samePage', $this->courseConfirmation( new FakeContact( 'pending' ) )['redirectTo'] );
		self::assertSame( 'samePage', $this->courseConfirmation( null )['redirectTo'] );
		self::assertSame( 'samePage', $this->courseConfirmation( new FakeContact( 'subscribed' ), 'nope' )['redirectTo'] );
	}
}
