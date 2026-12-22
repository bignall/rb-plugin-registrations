<?php
/**
 * Test bootstrap. Uses this plugin's vendor/ when installed, else wp-foundation's next to it.
 *
 * @package RBPluginRegistrations
 */

$autoload = file_exists( dirname( __DIR__ ) . '/vendor/autoload.php' )
	? dirname( __DIR__ ) . '/vendor/autoload.php'
	: dirname( __DIR__, 2 ) . '/wp-foundation/vendor/autoload.php';
require_once $autoload;

define( 'ABSPATH', sys_get_temp_dir() . '/wordpress/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

require_once __DIR__ . '/stubs.php';
require_once dirname( __DIR__ ) . '/src/ContactStore.php';
require_once dirname( __DIR__ ) . '/src/FluentCrmStore.php';
require_once dirname( __DIR__ ) . '/src/RateLimit.php';
require_once dirname( __DIR__ ) . '/src/Endpoint.php';
require_once dirname( __DIR__ ) . '/src/ContactKey.php';
require_once dirname( __DIR__ ) . '/src/SignupEndpoint.php';
require_once dirname( __DIR__ ) . '/src/ConfirmedVisitors.php';
require_once dirname( __DIR__ ) . '/src/ConfirmedChoices.php';
require_once dirname( __DIR__ ) . '/src/WebhookReply.php';
