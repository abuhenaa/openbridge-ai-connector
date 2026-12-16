<?php
/**
 * Uninstall handler for OpenBridge — Connector for OpenAI-Compatible AI.
 *
 * Removes saved OpenBridge endpoint configurations and cached model transients.
 * WordPress Core connector credentials in Settings -> Connectors are intentionally
 * left untouched so no external or user-managed connector keys are affected.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$openbridge_endpoints = get_option( 'openbridge_endpoints', array() );

if ( is_array( $openbridge_endpoints ) ) {
	foreach ( $openbridge_endpoints as $openbridge_item ) {
		if ( ! is_array( $openbridge_item ) || empty( $openbridge_item['id'] ) || ! is_string( $openbridge_item['id'] ) ) {
			continue;
		}

		$openbridge_id = strtolower( (string) preg_replace( '/[^a-z0-9_-]+/i', '-', $openbridge_item['id'] ) );
		$openbridge_id = trim( $openbridge_id, '-_' );

		if ( '' !== $openbridge_id ) {
			delete_transient( 'openbridge_models_' . md5( $openbridge_id ) );
		}
	}
}

delete_option( 'openbridge_endpoints' );
