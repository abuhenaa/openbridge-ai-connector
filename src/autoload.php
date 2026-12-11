<?php
/**
 * PSR-4 autoloader for OpenBridge AI Connector.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'OpenBridgeAiConnector\\';
		$length = strlen( $prefix );

		if ( strncmp( $prefix, $class_name, $length ) !== 0 ) {
			return;
		}

		$relative = substr( $class_name, $length );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
