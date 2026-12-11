<?php
/**
 * SSRF-safe local host HTTP allowlist for explicitly configured self-hosted servers.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Http;

use OpenBridgeAiConnector\Config\EndpointStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SSRF-safe allowlist for explicitly configured local/self-hosted server endpoints.
 *
 * WordPress's `wp_safe_remote_request()` blocks localhost, 127.0.0.1, and private
 * network hosts by default. This guard allows outbound requests ONLY when the
 * target scheme + host + port exactly match an enabled `server` endpoint saved
 * by a site administrator.
 *
 * @since 1.0.0
 */
final class LocalHostGuard {

	/**
	 * Register the scoped WordPress HTTP host filter.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'http_request_host_is_external', array( self::class, 'allow_configured_local_servers' ), 10, 3 );
	}

	/**
	 * Allow a local host ONLY if it matches a configured `server`-type endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $is_external Existing determination.
	 * @param string $host        Target host name.
	 * @param string $url         Full request URL.
	 * @return bool True if host is permitted.
	 */
	public static function allow_configured_local_servers( bool $is_external, string $host, string $url ): bool {
		if ( $is_external ) {
			return true;
		}

		$target = self::extract_origin( $url );
		if ( null === $target ) {
			return false;
		}

		foreach ( EndpointStore::enabled() as $config ) {
			if ( 'server' !== $config->provider_type ) {
				continue;
			}

			$allowed = self::extract_origin( $config->base_url );
			if ( null !== $allowed && $allowed === $target ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extract normalized `scheme://host:port` origin from a URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url URL to parse.
	 * @return string|null Normalized origin or null if invalid.
	 */
	public static function extract_origin( string $url ): ?string {
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			return null;
		}

		$scheme = strtolower( (string) $parsed['scheme'] );
		$host   = strtolower( (string) $parsed['host'] );
		$port   = isset( $parsed['port'] )
			? (int) $parsed['port']
			: ( 'https' === $scheme ? 443 : 80 );

		return "{$scheme}://{$host}:{$port}";
	}
}
