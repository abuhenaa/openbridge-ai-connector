<?php
/**
 * Registers enabled OpenBridge endpoint slots with WordPress 7.0's AI Client registry.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Provider;

use OpenBridgeAiConnector\Config\EndpointStore;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\ProviderRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps configured slots (1..5, extensible via `openbridge_slot_classes`) to their
 * concrete Provider classes and registers them with WordPress 7.0's AI Client.
 *
 * @since 1.0.0
 */
final class ProviderRegistrar {

	/**
	 * Map of default slot numbers to static provider class names.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, class-string<AbstractCompatibleEndpointProvider>>
	 */
	private const SLOT_CLASSES = array(
		1 => Slot1Provider::class,
		2 => Slot2Provider::class,
		3 => Slot3Provider::class,
		4 => Slot4Provider::class,
		5 => Slot5Provider::class,
	);

	/**
	 * Return the static provider class map (extensible by Pro addons).
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, class-string>
	 */
	public static function get_slot_classes(): array {
		/**
		 * Filters the map of OpenBridge slot indices to provider class names.
		 *
		 * Pro addons can register additional static slot provider classes here
		 * alongside raising `openbridge_max_slots`.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, class-string> $slot_classes Map of slot index => provider class name.
		 */
		$filtered = apply_filters( 'openbridge_slot_classes', self::SLOT_CLASSES );

		return is_array( $filtered ) ? $filtered : self::SLOT_CLASSES;
	}

	/**
	 * Return the static provider class name for a slot index.
	 *
	 * @since 1.0.0
	 *
	 * @param int $slot Slot index.
	 * @return class-string|null Class name or null if out of range.
	 */
	public static function get_slot_class( int $slot ): ?string {
		$classes = self::get_slot_classes();
		return isset( $classes[ $slot ] ) && is_string( $classes[ $slot ] ) ? $classes[ $slot ] : null;
	}

	/**
	 * Register all enabled endpoint slots into the provided (or default) AI Client registry.
	 *
	 * Runs on `init` at priority 5, before WordPress core runs `_wp_connectors_init()`
	 * and `_wp_connectors_pass_default_keys_to_ai_client()`.
	 *
	 * @since 1.0.0
	 *
	 * @param ProviderRegistry|null $registry Optional registry instance (defaults to AiClient::defaultRegistry()).
	 * @return void
	 */
	public static function register_all( ?ProviderRegistry $registry = null ): void {
		if ( null === $registry ) {
			if ( ! class_exists( AiClient::class ) ) {
				return;
			}
			$registry = AiClient::defaultRegistry();
		}

		foreach ( EndpointStore::enabled() as $slot => $config ) {
			$provider_class = self::get_slot_class( $slot );
			if ( null === $provider_class ) {
				continue;
			}

			if ( $registry->hasProvider( $config->id ) || $registry->hasProvider( $provider_class ) ) {
				continue;
			}

			$registry->registerProvider( $provider_class );
		}

		/**
		 * Fires after OpenBridge registers enabled providers into the AI Client registry.
		 *
		 * Pro addons can use this hook to attach custom failover routers, request
		 * telemetry/cost-tracking HTTP transporters, or additional providers.
		 *
		 * @since 1.0.0
		 *
		 * @param ProviderRegistry $registry WordPress AI Client provider registry.
		 */
		do_action( 'openbridge_providers_registered', $registry );
	}
}
