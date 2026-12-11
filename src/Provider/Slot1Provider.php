<?php
/**
 * Static provider class for OpenBridge endpoint slot 1.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider class bound to OpenBridge endpoint slot 1.
 *
 * @since 1.0.0
 */
final class Slot1Provider extends AbstractCompatibleEndpointProvider {

	/**
	 * Slot number.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const SLOT_INDEX = 1;
}
