<?php
/**
 * Where registrations are saved.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * Saves a checked registration as a contact.
 */
interface ContactStore {

	/**
	 * Whether the store can be used right now (e.g. FluentCRM is active).
	 */
	public function available(): bool;

	/**
	 * Save a registration.
	 *
	 * @param array{email: string, first_name: string, last_name: string, marketing: bool, plugin: string} $registration Checked registration.
	 * @return bool Whether it was saved.
	 */
	public function save( array $registration ): bool;
}
