<?php
/**
 * Public WordPress action and filter hook constants for OpenBridge extensions.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stable extension hook registry for Pro addons and third-party integrations.
 *
 * @since 1.0.0
 */
final class Hooks {

	/**
	 * Filter: Maximum number of simultaneous endpoint slots.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const MAX_SLOTS = 'openbridge_max_slots';

	/**
	 * Filter: Map of slot numbers to concrete provider class names.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const SLOT_CLASSES = 'openbridge_slot_classes';

	/**
	 * Filter: Curated one-click provider presets shown in the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PRESETS = 'openbridge_presets';

	/**
	 * Filter: Outbound HTTP request headers for an OpenBridge endpoint call.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const REQUEST_HEADERS = 'openbridge_request_headers';

	/**
	 * Filter: Outbound JSON body parameters for text, image, or embedding calls.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const REQUEST_PARAMS = 'openbridge_request_params';

	/**
	 * Filter: Final map of ModelMetadata objects exposed by an endpoint slot.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const DISCOVERED_MODELS = 'openbridge_discovered_models';

	/**
	 * Action: Fired after an endpoint slot is saved.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ENDPOINT_SAVED = 'openbridge_endpoint_saved';

	/**
	 * Action: Fired after an endpoint slot is deleted.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ENDPOINT_DELETED = 'openbridge_endpoint_deleted';

	/**
	 * Action: Fired after OpenBridge registers enabled providers in ProviderRegistry.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PROVIDERS_REGISTERED = 'openbridge_providers_registered';
}
