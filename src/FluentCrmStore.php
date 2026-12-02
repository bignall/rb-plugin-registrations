<?php
/**
 * Saves registrations in FluentCRM.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * Adds or updates the FluentCRM contact for a registration.
 *
 * - Every registrant gets the tags "Plugin registered" and "Plugin: {slug}".
 * - A new contact who didn't tick the marketing box is "transactional": they can get the
 *   registration perks (welcome, setup guide) but are on no marketing list.
 * - Ticking the box adds them to the "Plugin news" list as "pending" and sends FluentCRM's
 *   double opt-in email. They become "subscribed" only when they confirm.
 * - An existing subscriber is never downgraded, and someone who bounced, complained or was
 *   marked as spam is never moved back to pending.
 */
final class FluentCrmStore implements ContactStore {

	/**
	 * Statuses a fresh, ticked marketing box may move to pending. FluentCRM then asks the person
	 * to confirm by email, so nobody is subscribed without confirming.
	 */
	private const CAN_REQUEST_OPTIN = array( 'transactional', 'unsubscribed' );

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return function_exists( 'FluentCrmApi' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array{email: string, first_name: string, last_name: string, marketing: bool, plugin: string} $registration Checked registration.
	 */
	public function save( array $registration ): bool {
		$contacts = FluentCrmApi( 'contacts' );
		$existing = $contacts->getContact( $registration['email'] );

		$data = array(
			'email'  => $registration['email'],
			'source' => 'plugin-registration',
			'tags'   => array( self::registeredTag(), 'Plugin: ' . $registration['plugin'] ),
		);

		// Keep the names an existing contact already has.
		foreach ( array( 'first_name', 'last_name' ) as $field ) {
			if ( '' !== $registration[ $field ] && ( ! $existing || '' === (string) $existing->{$field} ) ) {
				$data[ $field ] = $registration[ $field ];
			}
		}

		if ( ! $existing ) {
			$data['status'] = $registration['marketing'] ? 'pending' : 'transactional';
		}
		if ( $registration['marketing'] ) {
			$data['lists'] = array( self::marketingList() );
		}

		$contact = $contacts->createOrUpdate( $data );
		if ( ! $contact ) {
			return false;
		}

		if ( $registration['marketing'] ) {
			if ( in_array( $contact->status, self::CAN_REQUEST_OPTIN, true ) ) {
				$contact = $contact->updateStatus( 'pending' );
			}
			if ( 'pending' === $contact->status ) {
				$contact->sendDoubleOptinEmail();
			}
		}

		return true;
	}

	/**
	 * Tag every registrant gets.
	 */
	public static function registeredTag(): string {
		/**
		 * Filters the tag every registrant gets.
		 *
		 * @param string $tag Tag title.
		 */
		return (string) apply_filters( 'rbpr_registered_tag', 'Plugin registered' );
	}

	/**
	 * List people join when they tick the marketing box.
	 */
	public static function marketingList(): string {
		/**
		 * Filters the list people join when they tick the marketing box.
		 *
		 * @param string $list List title.
		 */
		return (string) apply_filters( 'rbpr_marketing_list', 'Plugin news' );
	}
}
