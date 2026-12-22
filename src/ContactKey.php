<?php
/**
 * Signed keys that stand in for a contact's email address.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * The confirmation page gets a key in its address, so the person can join more lists without typing
 * their email again, and the address itself never shows in the URL. A key only works for sign-ups,
 * and only for two days.
 */
final class ContactKey {

	private const LIFETIME = 2 * 86400;

	/**
	 * Make a key for a contact.
	 *
	 * @param int $id FluentCRM contact ID.
	 */
	public static function make( int $id ): string {
		$data = $id . '.' . ( time() + self::LIFETIME );
		return $data . '.' . self::sign( $data );
	}

	/**
	 * The contact ID a key was made for, or 0 if it's wrong or too old.
	 *
	 * @param string $key Key.
	 */
	public static function contactId( string $key ): int {
		if ( ! preg_match( '/^(\d{1,18}\.(\d{1,12}))\.([0-9a-f]{64})$/D', $key, $m ) || ! hash_equals( self::sign( $m[1] ), $m[3] ) || (int) $m[2] < time() ) {
			return 0;
		}
		return (int) $m[1];
	}

	/**
	 * Sign a key's contents.
	 *
	 * @param string $data Contact ID and expiry.
	 */
	private static function sign( string $data ): string {
		return hash_hmac( 'sha256', 'rbpr-contact-key|' . $data, wp_salt( 'auth' ) );
	}
}
