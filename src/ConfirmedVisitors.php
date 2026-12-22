<?php
/**
 * Course sign-ups from people who already confirmed their email.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * FluentCRM doesn't send its confirmation email to someone who is already subscribed, so a form
 * saying "click the link in your email" leaves them waiting. This sends them to the page they would
 * have reached by confirming: the one set for the form's tag under FluentCRM's double opt-in
 * settings (tag-based redirect).
 */
final class ConfirmedVisitors {

	/**
	 * Hook into Fluent Forms.
	 */
	public function register(): void {
		add_filter( 'fluentform/form_submission_confirmation', array( $this, 'confirmation' ), 20, 3 );
	}

	/**
	 * Swap the "check your email" message for the confirmation page.
	 *
	 * @param mixed  $confirmation Fluent Forms confirmation settings.
	 * @param mixed  $data         Submitted fields.
	 * @param object $form         Form.
	 * @return mixed
	 */
	public function confirmation( $confirmation, $data, $form ) {
		if ( ! is_array( $confirmation ) || ! is_array( $data ) || ! function_exists( 'FluentCrmApi' ) || ! function_exists( 'fluentcrm_get_option' ) ) {
			return $confirmation;
		}
		foreach ( $this->feeds( (int) ( $form->id ?? 0 ) ) as $feed ) {
			$email = $data[ $feed['email'] ?? '' ] ?? '';
			if ( empty( $feed['enabled'] ) || empty( $feed['double_opt_in'] ) || ! is_string( $email ) || ! is_email( $email ) ) {
				continue;
			}
			$url = $this->confirmedUrl( $feed );
			if ( '' === $url ) {
				continue;
			}
			$contact = FluentCrmApi( 'contacts' )->getContact( $email );
			if ( $contact && 'subscribed' === $contact->status ) {
				$confirmation['redirectTo'] = 'customUrl';
				$confirmation['customUrl']  = $url;
				return $confirmation;
			}
		}
		return $confirmation;
	}

	/**
	 * A form's FluentCRM feeds.
	 *
	 * @param int $form_id Form ID.
	 * @return list<array<string, mixed>>
	 */
	private function feeds( int $form_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fluent Forms' own table; one small read per submission.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key = 'fluentcrm_feeds'", $form_id ) );
		return array_values( array_filter( array_map( static fn ( $row ) => json_decode( (string) $row, true ), (array) $rows ), 'is_array' ) );
	}

	/**
	 * The confirmation page for the tags a feed applies, or ''.
	 *
	 * @param array<string, mixed> $feed Feed.
	 */
	private function confirmedUrl( array $feed ): string {
		$settings = fluentcrm_get_option( 'double_optin_settings', array() );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['tag_based_redirect'] ?? '' ) ) {
			return '';
		}
		$tags = array_map( 'intval', array_merge( (array) ( $feed['tag_ids'] ?? array() ), array_column( (array) ( $feed['tag_routers'] ?? array() ), 'input_value' ) ) );
		foreach ( (array) ( $settings['tag_redirects'] ?? array() ) as $redirect ) {
			if ( array_intersect( $tags, array_map( 'intval', (array) ( $redirect['field_key'] ?? array() ) ) ) ) {
				return (string) ( $redirect['field_value'] ?? '' );
			}
		}
		return '';
	}
}
