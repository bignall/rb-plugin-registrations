<?php
/**
 * Endpoint and FluentCRM store tests.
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
use RBPluginRegistrations\ContactStore;
use RBPluginRegistrations\Endpoint;
use RBPluginRegistrations\FluentCrmStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class RegistrationTest extends TestCase {

	private array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->transients       = array();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';

		Functions\stubs(
			array(
				'sanitize_email'      => static fn ( $s ) => trim( (string) $s ),
				'sanitize_key'        => static fn ( $s ) => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $s ) ),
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

	private function body( array $overrides = array() ): array {
		return array_merge(
			array(
				'email'          => 'rosa@example.com',
				'name'           => 'Rosa Bee',
				'marketing'      => false,
				'plugin'         => 'where-to-buy',
				'plugin_version' => '0.12.0',
				'site_url'       => 'https://example.org',
			),
			$overrides
		);
	}

	private function endpoint( ?ContactStore $store = null ): Endpoint {
		return new Endpoint( $store ?? new MemoryStore() );
	}

	// Endpoint.

	public function test_valid_registration_is_saved(): void {
		$store    = new MemoryStore();
		$response = $this->endpoint( $store )->handle( new WP_REST_Request( $this->body() ) );

		self::assertInstanceOf( WP_REST_Response::class, $response );
		self::assertSame( 201, $response->get_status() );
		self::assertSame(
			array(
				'email'      => 'rosa@example.com',
				'first_name' => 'Rosa',
				'last_name'  => 'Bee',
				'marketing'  => false,
				'plugin'     => 'where-to-buy',
			),
			$store->saved[0]
		);
	}

	public function test_bignall_rs_plugins_and_their_old_names_may_register(): void {
		foreach ( array( 'bignall-recommendation-shelf', 'bignall-recommendation-shelf-affiliate-tools', 'bignall-recommendation-shelf-templates', 'where-to-buy', 'where-to-buy-templates' ) as $plugin ) {
			$result = $this->endpoint()->check( $this->body( array( 'plugin' => $plugin ) ) );
			self::assertIsArray( $result, $plugin );
			self::assertSame( $plugin, $result['plugin'] );
		}
	}

	public function test_pulse_question_companion_may_register(): void {
		$result = $this->endpoint()->check( $this->body( array( 'plugin' => 'pulse-question-companion' ) ) );
		self::assertIsArray( $result );
		self::assertSame( 'pulse-question-companion', $result['plugin'] );
	}

	public function test_rejects_bad_input(): void {
		$cases = array(
			'invalid_body'   => 'not json',
			'invalid_email'  => $this->body( array( 'email' => 'nope' ) ),
			'unknown_plugin' => $this->body( array( 'plugin' => 'someone-elses-plugin' ) ),
		);
		foreach ( $cases as $code => $body ) {
			$result = $this->endpoint()->handle( new WP_REST_Request( $body ) );
			self::assertInstanceOf( WP_Error::class, $result, $code );
			self::assertSame( $code, $result->get_error_code() );
			self::assertSame( 400, $result->get_error_data()['status'] );
		}
	}

	public function test_only_a_real_true_counts_as_marketing_consent(): void {
		foreach ( array( '1', 'true', 1, 'yes' ) as $notTrue ) {
			self::assertFalse( $this->endpoint()->check( $this->body( array( 'marketing' => $notTrue ) ) )['marketing'] );
		}
		self::assertTrue( $this->endpoint()->check( $this->body( array( 'marketing' => true ) ) )['marketing'] );
	}

	public function test_rate_limits_each_email(): void {
		$endpoint = $this->endpoint();
		for ( $i = 0; $i < 5; $i++ ) {
			self::assertInstanceOf( WP_REST_Response::class, $endpoint->handle( new WP_REST_Request( $this->body() ) ) );
		}
		$result = $endpoint->handle( new WP_REST_Request( $this->body() ) );
		self::assertSame( 'rate_limited', $result->get_error_code() );
		self::assertSame( 429, $result->get_error_data()['status'] );

		self::assertInstanceOf( WP_REST_Response::class, $endpoint->handle( new WP_REST_Request( $this->body( array( 'email' => 'other@example.com' ) ) ) ) );
	}

	public function test_unavailable_store_and_failed_save(): void {
		self::assertSame( 503, $this->endpoint( new MemoryStore( available: false ) )->handle( new WP_REST_Request( $this->body() ) )->get_error_data()['status'] );
		self::assertSame( 500, $this->endpoint( new MemoryStore( result: false ) )->handle( new WP_REST_Request( $this->body() ) )->get_error_data()['status'] );
	}

	// FluentCRM store.

	private function crm( ?FakeContact $existing = null ): FakeContacts {
		$contacts = new FakeContacts( $existing );
		Functions\when( 'FluentCrmApi' )->justReturn( $contacts );
		return $contacts;
	}

	private function registration( bool $marketing ): array {
		return array(
			'email'      => 'rosa@example.com',
			'first_name' => 'Rosa',
			'last_name'  => 'Bee',
			'marketing'  => $marketing,
			'plugin'     => 'where-to-buy',
		);
	}

	public function test_new_contact_is_pending_on_no_list_and_asked_to_confirm(): void {
		foreach ( array( false, true ) as $marketing ) {
			$contact = new FakeContact( 'pending' );
			$crm     = $this->crmMaking( $contact );

			( new FluentCrmStore() )->save( $this->registration( $marketing ) );

			$data = $crm->saved[0];
			self::assertSame( 'pending', $data['status'] );
			self::assertArrayNotHasKey( 'lists', $data, 'Lists wait until they confirm.' );
			self::assertSame( 'Rosa', $data['first_name'] );
			self::assertSame( array( 'pending' ), $contact->doubleOptins );
			self::assertSame(
				$marketing ? array( 'Plugin registered', 'Plugin: where-to-buy', 'Plugin news requested' ) : array( 'Plugin registered', 'Plugin: where-to-buy' ),
				$data['tags']
			);
		}
	}

	public function test_subscriber_joins_lists_now_and_is_never_downgraded_or_re_asked(): void {
		$contact = new FakeContact( 'subscribed', 'Rosina' );
		$crm     = $this->crm( $contact );

		( new FluentCrmStore() )->save( $this->registration( false ) );
		( new FluentCrmStore() )->save( $this->registration( true ) );

		self::assertArrayNotHasKey( 'status', $crm->saved[0] );
		self::assertArrayNotHasKey( 'first_name', $crm->saved[0], 'An existing name is kept.' );
		self::assertSame( array( 'Plugin registered' ), $crm->saved[0]['lists'] );
		self::assertSame( array( 'Plugin registered', 'Plugin news' ), $crm->saved[1]['lists'] );
		self::assertSame( 'subscribed', $contact->status );
		self::assertSame( array(), $contact->doubleOptins );
	}

	public function test_transactional_or_unsubscribed_contact_is_asked_to_confirm(): void {
		foreach ( array( 'transactional', 'unsubscribed' ) as $status ) {
			foreach ( array( false, true ) as $marketing ) {
				$contact = new FakeContact( $status );
				$crm     = $this->crm( $contact );

				( new FluentCrmStore() )->save( $this->registration( $marketing ) );

				self::assertSame( 'pending', $contact->status, $status );
				self::assertSame( array( 'pending' ), $contact->doubleOptins, $status );
				self::assertArrayNotHasKey( 'lists', $crm->saved[0], $status );
			}
		}
	}

	public function test_bounced_or_complained_contact_is_left_alone(): void {
		foreach ( array( 'bounced', 'complained', 'spammed' ) as $status ) {
			$contact = new FakeContact( $status );
			$crm     = $this->crm( $contact );

			( new FluentCrmStore() )->save( $this->registration( true ) );

			self::assertSame( $status, $contact->status );
			self::assertSame( array(), $contact->doubleOptins );
			self::assertArrayNotHasKey( 'lists', $crm->saved[0] );
		}
	}

	public function test_confirming_joins_the_lists_they_asked_for(): void {
		$cases = array(
			'registered only' => array( array( 'Plugin registered', 'Plugin: where-to-buy' ), array( 'Plugin registered' ) ),
			'asked for news'  => array( array( 'Plugin registered', 'Plugin news requested' ), array( 'Plugin registered', 'Plugin news' ) ),
		);
		foreach ( $cases as $name => [ $tags, $lists ] ) {
			$crm = $this->crm();
			( new FluentCrmStore() )->confirmed( new FakeContact( 'subscribed', '', '', $tags ) );

			self::assertSame( array( 'email' => 'rosa@example.com', 'lists' => $lists ), $crm->saved[0], $name );
		}
	}

	public function test_confirming_without_registering_changes_nothing(): void {
		$crm = $this->crm();
		( new FluentCrmStore() )->confirmed( new FakeContact( 'subscribed', '', '', array( 'Newsletter' ) ) );
		( new FluentCrmStore() )->confirmed( null );

		self::assertSame( array(), $crm->saved );
	}

	public function test_listens_for_both_confirmation_hooks(): void {
		$store = new FluentCrmStore();
		$store->register();
		foreach ( FluentCrmStore::CONFIRMED_HOOKS as $hook ) {
			self::assertSame( 10, has_action( $hook, array( $store, 'confirmed' ) ), $hook );
		}
	}

	private function crmMaking( FakeContact $contact ): FakeContacts {
		$log = new FakeContacts();
		Functions\when( 'FluentCrmApi' )->justReturn(
			new class( $contact, $log ) extends FakeContacts {
				public function __construct( private FakeContact $made, private FakeContacts $log ) {}
				public function createOrUpdate( array $data ) {
					$this->log->saved[] = $data;
					return $this->made;
				}
			}
		);
		return $log;
	}
}

/**
 * Keeps registrations in memory.
 */
final class MemoryStore implements ContactStore {

	public array $saved = array();

	public function __construct( private bool $available = true, private bool $result = true ) {}

	public function available(): bool {
		return $this->available;
	}

	public function save( array $registration ): bool {
		$this->saved[] = $registration;
		return $this->result;
	}
}
