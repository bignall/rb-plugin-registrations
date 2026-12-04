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
 * Registering means agreeing to occasional emails about the plugins, and the form says so. The
 * marketing box asks for more: regular tips and news.
 *
 * - Every registrant gets the tags "Plugin registered" and "Plugin: {slug}". Ticking the box
 *   also adds "Plugin news requested".
 * - A new contact is "pending" and gets FluentCRM's double opt-in email, which doubles as
 *   "confirm your registration". So does an existing transactional or unsubscribed contact.
 * - Lists are only joined once the contact is subscribed: the "Plugin registered" list for
 *   everyone, and "Plugin news" too if they asked for it. Joining a list starts that list's
 *   email sequence, so nobody gets one before confirming.
 * - An existing subscriber is never downgraded and joins the lists straight away. Someone who
 *   bounced, complained or was marked as spam is never moved back to pending.
 */
final class FluentCrmStore implements ContactStore {

	/**
	 * Statuses a registration may move to pending. FluentCRM then asks the person to confirm by
	 * email, so nobody is subscribed without confirming.
	 */
	private const CAN_REQUEST_OPTIN = array( 'transactional', 'unsubscribed' );

	/**
	 * FluentCRM's hooks for a contact becoming subscribed, e.g. by confirming the double opt-in.
	 * Older versions use the first name, newer ones the second. Joining a list twice does nothing.
	 */
	public const CONFIRMED_HOOKS = array(
		'fluentcrm_subscriber_status_to_subscribed',
		'fluent_crm/subscriber_status_to_subscribed',
	);

	/**
	 * Hook into FluentCRM so confirmed registrants join their lists.
	 */
	public function register(): void {
		foreach ( self::CONFIRMED_HOOKS as $hook ) {
			add_action( $hook, array( $this, 'confirmed' ), 10, 1 );
		}
	}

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

		$tags = array( self::registeredTag(), 'Plugin: ' . $registration['plugin'] );
		if ( $registration['marketing'] ) {
			$tags[] = self::newsRequestedTag();
		}

		$data = array(
			'email'  => $registration['email'],
			'source' => 'plugin-registration',
			'tags'   => $tags,
		);

		// Keep the names an existing contact already has.
		foreach ( array( 'first_name', 'last_name' ) as $field ) {
			if ( '' !== $registration[ $field ] && ( ! $existing || '' === (string) $existing->{$field} ) ) {
				$data[ $field ] = $registration[ $field ];
			}
		}

		if ( ! $existing ) {
			$data['status'] = 'pending';
		} elseif ( 'subscribed' === $existing->status ) {
			$data['lists'] = self::lists( $registration['marketing'] || self::hasTag( $existing, self::newsRequestedTag() ) );
		}

		$contact = $contacts->createOrUpdate( $data );
		if ( ! $contact ) {
			return false;
		}

		if ( in_array( $contact->status, self::CAN_REQUEST_OPTIN, true ) ) {
			$contact = $contact->updateStatus( 'pending' );
		}
		if ( 'pending' === $contact->status ) {
			$contact->sendDoubleOptinEmail();
		}

		return true;
	}

	/**
	 * A contact became subscribed: if they registered, add them to their lists.
	 *
	 * @param object $contact FluentCRM subscriber.
	 */
	public function confirmed( $contact ): void {
		if ( ! is_object( $contact ) || ! $this->available() || ! self::hasTag( $contact, self::registeredTag() ) ) {
			return;
		}

		FluentCrmApi( 'contacts' )->createOrUpdate(
			array(
				'email' => (string) $contact->email,
				'lists' => self::lists( self::hasTag( $contact, self::newsRequestedTag() ) ),
			)
		);
	}

	/**
	 * Lists a subscribed registrant belongs on.
	 *
	 * @param bool $news Whether they asked for tips and news.
	 * @return string[] List titles.
	 */
	private static function lists( bool $news ): array {
		return $news ? array( self::registeredList(), self::marketingList() ) : array( self::registeredList() );
	}

	/**
	 * Whether a contact has a tag, by title.
	 *
	 * @param object $contact FluentCRM subscriber.
	 * @param string $title   Tag title.
	 */
	private static function hasTag( $contact, string $title ): bool {
		foreach ( $contact->tags ?? array() as $tag ) {
			if ( isset( $tag->title ) && $title === $tag->title ) {
				return true;
			}
		}
		return false;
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
	 * Tag that remembers a registrant ticked the box, until they confirm and join the list.
	 */
	public static function newsRequestedTag(): string {
		/**
		 * Filters the tag for registrants who ticked the marketing box.
		 *
		 * @param string $tag Tag title.
		 */
		return (string) apply_filters( 'rbpr_news_requested_tag', 'Plugin news requested' );
	}

	/**
	 * List every subscribed registrant joins. Its sequence is the welcome emails.
	 */
	public static function registeredList(): string {
		/**
		 * Filters the list every subscribed registrant joins.
		 *
		 * @param string $list List title.
		 */
		return (string) apply_filters( 'rbpr_registered_list', 'Plugin registered' );
	}

	/**
	 * List people join when they tick the marketing box and confirm.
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
