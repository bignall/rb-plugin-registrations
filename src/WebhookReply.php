<?php
/**
 * Lets Rosina's other sites read the reply from a FluentCRM webhook.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * The digest form on tipworld.org posts from the visitor's browser straight to a FluentCRM webhook
 * here. The reply says whether the contact is pending or already subscribed, but browsers only let
 * a page read a reply from another site if that site allows it. This allows the listed sites, for
 * the webhook only.
 */
final class WebhookReply {

	/**
	 * Hook in before FluentCRM answers the webhook (init, priority 99).
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'send' ), 1 );
	}

	/**
	 * Send the headers, if the request is for the webhook and from a listed site.
	 */
	public function send(): void {
		foreach ( $this->headers() as $header ) {
			header( $header, false );
		}
	}

	/**
	 * The headers this request needs.
	 *
	 * @return list<string>
	 */
	public function headers(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only compared, and nothing is saved here.
		if ( ! isset( $_GET['fluentcrm'] ) || 'contact' !== ( $_GET['route'] ?? '' ) ) {
			return array();
		}
		// phpcs:enable
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';

		/**
		 * Filters the sites whose pages may read a webhook's reply.
		 *
		 * @param list<string> $origins Origins, such as https://example.com (no path or slash).
		 */
		$allowed = (array) apply_filters( 'rbpr_webhook_origins', array( 'https://tipworld.org' ) );
		return in_array( $origin, $allowed, true )
			? array( 'Access-Control-Allow-Origin: ' . $origin, 'Vary: Origin' )
			: array();
	}
}
