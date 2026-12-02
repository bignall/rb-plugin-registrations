<?php
/**
 * Plugin Name:       RB Plugin Registrations
 * Description:       Receives free registrations from RB Creative Solutions plugins and adds them to FluentCRM, with double opt-in for marketing email.
 * Version:           0.1.0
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
require_once __DIR__ . '/src/Endpoint.php';

add_action(
	'rest_api_init',
	static function (): void {
		( new Endpoint( new FluentCrmStore() ) )->register();
	}
);
