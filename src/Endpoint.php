<?php
/**
 * The registration endpoint.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `POST /wp-json/rb-registrations/v1/register`
 *
 * Takes the JSON that wp-foundation's `RemoteRegistrationHandler` sends. It is public, so every
 * request is treated as untrusted: the email must be valid, the plugin must be one of ours, and
 * each sending site and each email address is rate-limited. Nobody is added to a marketing list
 * without confirming by email.
 */
final class Endpoint {

	public const NAMESPACE = 'rb-registrations/v1';

	private const MAX_NAME_LENGTH = 100;

	/** Requests one sending server may make in an hour. */
	private const PER_IP_PER_HOUR = 20;

	/** Registrations one email address may make in a day. */
	private const PER_EMAIL_PER_DAY = 5;

	/**
	 * Constructor.
	 *
	 * @param ContactStore $store Where registrations are saved.
	 */
	public function __construct( private ContactStore $store ) {}

	/**
	 * Register the route.
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Plugin slugs allowed to register.
	 *
	 * @return list<string>
	 */
	public static function allowedPlugins(): array {
		$slugs = array(
			'bignall-recommendation-shelf',
			'bignall-recommendation-shelf-affiliate-tools',
			'bignall-recommendation-shelf-templates',
			'where-to-buy', // Before Recommendation Shelf 0.15.0.
			'where-to-buy-affiliate-tools',
			'where-to-buy-pro', // Before 0.4.0 of Where to Buy Affiliate Tools.
			'where-to-buy-templates',
			'offer-link-cloaker',
			'aff-link-cloaker', // Before Offer Link Cloaker 0.5.0.
			'todo-hub',
			'pulse-question',
			'pulse-question-companion',
			'rb-site-kit',
			'ad-network',
		);

		/**
		 * Filters the plugin slugs allowed to register. Add a plugin's slug here when it starts
		 * offering registration, including after a rename.
		 *
		 * @param list<string> $slugs Slugs.
		 */
		return array_values( (array) apply_filters( 'rbpr_allowed_plugins', $slugs ) );
	}

	/**
	 * Handle a registration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( WP_REST_Request $request ) {
		if ( ! $this->store->available() ) {
			return new WP_Error( 'unavailable', 'Registrations are not being accepted right now.', array( 'status' => 503 ) );
		}

		$registration = $this->check( $request->get_json_params() );
		if ( $registration instanceof WP_Error ) {
			return $registration;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! $this->allow( 'ip_' . md5( $ip ), self::PER_IP_PER_HOUR, HOUR_IN_SECONDS )
			|| ! $this->allow( 'email_' . md5( strtolower( $registration['email'] ) ), self::PER_EMAIL_PER_DAY, DAY_IN_SECONDS ) ) {
			return new WP_Error( 'rate_limited', 'Too many registrations. Please try again later.', array( 'status' => 429 ) );
		}

		if ( ! $this->store->save( $registration ) ) {
			return new WP_Error( 'not_saved', 'The registration could not be saved.', array( 'status' => 500 ) );
		}

		/**
		 * Fires after a registration is saved.
		 *
		 * @param array<string, mixed> $registration Checked registration.
		 */
		do_action( 'rbpr_registered', $registration );

		return new WP_REST_Response( array( 'registered' => true ), 201 );
	}

	/**
	 * Check and clean the posted fields.
	 *
	 * @param mixed $params Decoded JSON body.
	 * @return array{email: string, first_name: string, last_name: string, marketing: bool, plugin: string}|WP_Error
	 */
	public function check( $params ) {
		if ( ! is_array( $params ) ) {
			return new WP_Error( 'invalid_body', 'Send the registration as JSON.', array( 'status' => 400 ) );
		}

		$email = isset( $params['email'] ) && is_string( $params['email'] ) ? sanitize_email( $params['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', 'A valid email address is required.', array( 'status' => 400 ) );
		}

		$plugin = isset( $params['plugin'] ) && is_string( $params['plugin'] ) ? sanitize_key( $params['plugin'] ) : '';
		if ( ! in_array( $plugin, self::allowedPlugins(), true ) ) {
			return new WP_Error( 'unknown_plugin', 'Unknown plugin.', array( 'status' => 400 ) );
		}

		$name  = isset( $params['name'] ) && is_string( $params['name'] ) ? sanitize_text_field( $params['name'] ) : '';
		$name  = mb_substr( $name, 0, self::MAX_NAME_LENGTH );
		$parts = '' !== $name ? explode( ' ', $name, 2 ) : array( '' );

		return array(
			'email'      => $email,
			'first_name' => $parts[0],
			'last_name'  => trim( $parts[1] ?? '' ),
			// Only a real JSON true counts as consent.
			'marketing'  => true === ( $params['marketing'] ?? false ),
			'plugin'     => $plugin,
		);
	}

	/**
	 * Count a request against a limit.
	 *
	 * @param string $key    Counter key.
	 * @param int    $limit  Requests allowed in the window.
	 * @param int    $window Window in seconds.
	 * @return bool Whether this request is within the limit.
	 */
	private function allow( string $key, int $limit, int $window ): bool {
		$name  = 'rbpr_rate_' . $key;
		$count = (int) get_transient( $name );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $name, $count + 1, $window );
		return true;
	}
}
