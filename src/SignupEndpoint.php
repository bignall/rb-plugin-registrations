<?php
/**
 * Newsletter sign-ups from Rosina's other sites.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `POST /wp-json/rb-registrations/v1/signup`
 *
 * Called by a site's server, not by the visitor's browser. Adds the person to that site's list and
 * answers with what happened, so the site can show the right message:
 *
 * - `pending`: FluentCRM is asking them to confirm by email.
 * - `confirmed`: they had already confirmed for another list, so no email is sent and they're on.
 * - `blocked`: the address bounced, complained or was marked as spam. Nothing was changed.
 */
final class SignupEndpoint {

	private const PER_IP_PER_HOUR = 60;

	private const PER_EMAIL_PER_DAY = 5;

	private const MAX_NAME_LENGTH = 100;

	/** Statuses FluentCRM must never email again. */
	private const BLOCKED = array( 'bounced', 'complained', 'spammed' );

	/**
	 * Register the route.
	 */
	public function register(): void {
		register_rest_route(
			Endpoint::NAMESPACE,
			'/signup',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Sites that may send sign-ups, and where theirs go.
	 *
	 * @return array<string, array{name: string, tag: string, list: string, marketing_list: string, confirmed_page: string}>
	 */
	public static function sites(): array {
		$sites = array(
			'rosinabignall' => array(
				'name'           => 'RosinaBignall.com',
				'tag'            => 'RosinaBignall.com',
				'list'           => 'Newsletter',
				'marketing_list' => 'Marketing',
				'confirmed_page' => 'https://rosinabignall.com/email-confirmed/',
			),
		);

		/**
		 * Filters the sites that may send sign-ups.
		 *
		 * @param array<string, array<string, string>> $sites Sites by key.
		 */
		return (array) apply_filters( 'rbpr_signup_sites', $sites );
	}

	/**
	 * Extra lists people can tick on a site's confirmation page. Each has the list and tag its own
	 * sign-up form uses, so they get the same emails either way.
	 *
	 * @return array<string, array{list: string, tag: string}>
	 */
	public static function extras(): array {
		$extras = array(
			'pulse-question'   => array( 'list' => 'Pulse Question Daily', 'tag' => 'PulseQuestion.com' ),
			'cats'             => array( 'list' => 'Cats TipWorld Daily', 'tag' => 'Cats TipWorld' ),
			'dogs'             => array( 'list' => 'Dogs TipWorld Daily', 'tag' => 'Dogs TipWorld' ),
			'affiliate'        => array( 'list' => 'Affiliate TipWorld Daily', 'tag' => 'Affiliate TipWorld' ),
			'marketing-tips'   => array( 'list' => 'Marketing TipWorld Daily', 'tag' => 'Marketing TipWorld' ),
			'digest'           => array( 'list' => 'TipWorld Weekly Digest', 'tag' => 'TipWorld.org' ),
			'power-niches'     => array( 'list' => 'Power Niches Course', 'tag' => 'Power Niches Enrolled' ),
			'five-a-day'       => array( 'list' => '$5 A Day Course', 'tag' => '$5 A Day Enrolled' ),
			'honest-affiliate' => array( 'list' => 'Honest Affiliate Course', 'tag' => 'Honest Affiliate Enrolled' ),
			'welcome-list'     => array( 'list' => 'Welcome List Course', 'tag' => 'Welcome List Enrolled' ),
		);

		/**
		 * Filters the extra lists.
		 *
		 * @param array<string, array<string, string>> $extras Lists by key.
		 */
		return (array) apply_filters( 'rbpr_signup_extras', $extras );
	}

	/**
	 * Handle a sign-up.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( WP_REST_Request $request ) {
		if ( ! function_exists( 'FluentCrmApi' ) ) {
			return new WP_Error( 'unavailable', 'Sign-ups are not being accepted right now.', array( 'status' => 503 ) );
		}

		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		if ( is_string( $params['key'] ?? null ) && '' !== $params['key'] ) {
			$id      = ContactKey::contactId( $params['key'] );
			$contact = $id ? FluentCrmApi( 'contacts' )->getContact( $id ) : null;
			if ( ! $contact ) {
				return new WP_Error( 'expired_key', 'That link has expired.', array( 'status' => 403 ) );
			}
			$params['email'] = (string) $contact->email;
		}
		$email = is_string( $params['email'] ?? null ) ? sanitize_email( $params['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', 'A valid email address is required.', array( 'status' => 400 ) );
		}
		$site = self::sites()[ is_string( $params['site'] ?? null ) ? $params['site'] : '' ] ?? null;
		if ( null === $site ) {
			return new WP_Error( 'unknown_site', 'Unknown site.', array( 'status' => 400 ) );
		}

		// Every sign-up joins the newsletter unless the site says otherwise. Only a real JSON true
		// counts as consent to marketing.
		$lists = array();
		if ( false !== ( $params['newsletter'] ?? true ) ) {
			$lists[] = $site['list'];
		}
		if ( true === ( $params['marketing'] ?? false ) ) {
			$lists[] = $site['marketing_list'];
		}
		$tags = array( $site['tag'] );
		foreach ( array_intersect_key( self::extras(), array_flip( array_filter( (array) ( $params['extras'] ?? array() ), 'is_string' ) ) ) as $extra ) {
			$lists[] = $extra['list'];
			$tags[]  = $extra['tag'];
		}
		if ( ! $lists ) {
			return new WP_Error( 'no_list', 'Choose at least one list.', array( 'status' => 400 ) );
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! RateLimit::allow( 'signup_ip_' . md5( $ip ), self::PER_IP_PER_HOUR, HOUR_IN_SECONDS )
			|| ! RateLimit::allow( 'signup_email_' . md5( strtolower( $email ) ), self::PER_EMAIL_PER_DAY, DAY_IN_SECONDS ) ) {
			return new WP_Error( 'rate_limited', 'Too many sign-ups. Please try again later.', array( 'status' => 429 ) );
		}

		$name = is_string( $params['name'] ?? null ) ? sanitize_text_field( $params['name'] ) : '';
		$status = $this->save( $email, mb_substr( $name, 0, self::MAX_NAME_LENGTH ), $site, $lists, $tags );
		if ( null === $status ) {
			return new WP_Error( 'not_saved', 'The sign-up could not be saved.', array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'status' => $status ), 200 );
	}

	/**
	 * Add the person to the lists they chose.
	 *
	 * @param string                $email Email address.
	 * @param string                $name  Full name, or ''.
	 * @param array<string, string> $site  Site settings.
	 * @param string[]              $lists List titles.
	 * @param string[]              $tags  Tag titles.
	 * @return string|null pending, confirmed or blocked; null if it wasn't saved.
	 */
	private function save( string $email, string $name, array $site, array $lists, array $tags ): ?string {
		$contacts = FluentCrmApi( 'contacts' );
		$existing = $contacts->getContact( $email );
		if ( $existing && in_array( $existing->status, self::BLOCKED, true ) ) {
			return 'blocked';
		}

		$confirmed = $existing && 'subscribed' === $existing->status;
		if ( $existing && ! $confirmed ) {
			// Unsubscribed or transactional: they're asking again, so they confirm again.
			$existing->updateStatus( 'pending' );
		}

		$data = array(
			'email' => $email,
			'tags'  => $tags,
			'lists' => $lists,
		);
		if ( ! $existing ) {
			$data['status'] = 'pending';
			$data['source'] = $site['name'];
		}
		if ( ! $confirmed ) {
			// The confirmation email names this site.
			$data['custom_values'] = array( 'signup_site' => $site['name'] );
		}
		// Keep the name an existing contact already has.
		if ( '' !== $name && ( ! $existing || '' === trim( $existing->first_name . $existing->last_name ) ) ) {
			$parts              = explode( ' ', $name, 2 );
			$data['first_name'] = $parts[0];
			$data['last_name']  = trim( $parts[1] ?? '' );
		}

		$contact = $contacts->createOrUpdate( $data );
		if ( ! $contact ) {
			return null;
		}
		if ( 'subscribed' === $contact->status ) {
			return 'confirmed';
		}
		$contact->sendDoubleOptinEmail();
		return 'pending';
	}
}
