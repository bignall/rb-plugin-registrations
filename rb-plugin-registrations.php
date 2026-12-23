<?php
/**
 * Plugin Name:       RB Plugin Registrations
 * Description:       Receives free registrations from RB Creative Solutions plugins, and newsletter sign-ups from Rosina's other sites, and adds them to FluentCRM. Registrants confirm by email, then join the lists that start their email sequences.
 * Version:           0.4.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            RB Creative Solutions
 * License:           GPL-2.0-or-later
 * Text Domain:       rb-plugin-registrations
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/ContactStore.php';
require_once __DIR__ . '/src/FluentCrmStore.php';
require_once __DIR__ . '/src/RateLimit.php';
require_once __DIR__ . '/src/Endpoint.php';
require_once __DIR__ . '/src/ContactKey.php';
require_once __DIR__ . '/src/SignupEndpoint.php';
require_once __DIR__ . '/src/ConfirmedVisitors.php';
require_once __DIR__ . '/src/ConfirmedChoices.php';
require_once __DIR__ . '/src/WebhookReply.php';

$rbpr_store = new FluentCrmStore();
$rbpr_store->register();
( new ConfirmedVisitors() )->register();
( new ConfirmedChoices() )->register();
( new WebhookReply() )->register();

add_action(
	'rest_api_init',
	static function () use ( $rbpr_store ): void {
		( new Endpoint( $rbpr_store ) )->register();
		( new SignupEndpoint() )->register();
	}
);
