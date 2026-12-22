<?php
/**
 * Tells a site's confirmation page which lists the person joined.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * After someone confirms, FluentCRM sends them to the page set for their tag. When that is one of
 * the sign-up sites' confirmation pages, this adds `?joined=newsletter`, `?joined=marketing` or
 * `?joined=newsletter,marketing`, so the page can show only what they asked for. It also adds a
 * `key`, so they can join extra lists there without typing their email again.
 */
final class ConfirmedChoices {

	/**
	 * Hook into FluentCRM, after FluentCRM Pro has picked the page for the contact's tag.
	 */
	public function register(): void {
		add_filter( 'fluent_crm/double_optin_options', array( $this, 'options' ), 99, 2 );
	}

	/**
	 * Add the choices to the redirect address.
	 *
	 * @param mixed $config     Double opt-in settings, with the redirect already chosen.
	 * @param mixed $subscriber FluentCRM subscriber.
	 * @return mixed
	 */
	public function options( $config, $subscriber ) {
		if ( ! is_array( $config ) || ! is_object( $subscriber ) || 'redirect' !== ( $config['after_confirmation_type'] ?? '' ) ) {
			return $config;
		}
		$url  = (string) ( $config['after_conf_redirect_url'] ?? '' );
		$page = rtrim( (string) strtok( $url, '?#' ), '/' );
		foreach ( SignupEndpoint::sites() as $site ) {
			if ( empty( $site['confirmed_page'] ) || rtrim( $site['confirmed_page'], '/' ) !== $page ) {
				continue;
			}
			$titles = array();
			foreach ( $subscriber->lists ?? array() as $list ) {
				$titles[] = $list->title ?? '';
			}
			$joined = array_keys( array_intersect( array( 'newsletter' => $site['list'], 'marketing' => $site['marketing_list'] ), $titles ) );
			if ( $joined ) {
				$url = add_query_arg( 'joined', implode( ',', $joined ), $url );
			}
			if ( ! empty( $subscriber->id ) ) {
				$url = add_query_arg( 'key', ContactKey::make( (int) $subscriber->id ), $url );
			}
			$config['after_conf_redirect_url'] = $url;
			return $config;
		}
		return $config;
	}
}
