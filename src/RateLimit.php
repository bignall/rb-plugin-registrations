<?php
/**
 * Counts requests against a limit.
 *
 * @package RBPluginRegistrations
 */

declare(strict_types=1);

namespace RBPluginRegistrations;

/**
 * Transient-based counters shared by the public endpoints.
 */
final class RateLimit {

	/**
	 * Count a request against a limit.
	 *
	 * @param string $key    Counter key.
	 * @param int    $limit  Requests allowed in the window.
	 * @param int    $window Window in seconds.
	 * @return bool Whether this request is within the limit.
	 */
	public static function allow( string $key, int $limit, int $window ): bool {
		$name  = 'rbpr_rate_' . $key;
		$count = (int) get_transient( $name );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $name, $count + 1, $window );
		return true;
	}
}
