<?php
/**
 * Base AI Client provider class for OpenBridge endpoint slots.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Provider;

use OpenBridgeAiConnector\Authentication\OptionalApiKeyAuthentication;
use OpenBridgeAiConnector\Config\EndpointConfig;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Metadata\CompatibleModelMetadataDirectory;
use OpenBridgeAiConnector\Models\CompatibleEmbeddingGenerationModel;
use OpenBridgeAiConnector\Models\CompatibleImageGenerationModel;
use OpenBridgeAiConnector\Models\CompatibleTextGenerationModel;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Contracts\WithRequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared implementation for each static OpenBridge endpoint slot provider.
 *
 * Each concrete subclass (`Slot1Provider` .. `Slot5Provider`) defines a unique
 * `SLOT_INDEX`, allowing up to 5 independent OpenAI-compatible endpoints to be
 * registered simultaneously in `ProviderRegistry` without dynamic code generation.
 *
 * @since 1.0.0
 */
abstract class AbstractCompatibleEndpointProvider extends AbstractApiProvider {

	/**
	 * Slot index (1..5) overridden by each concrete slot class.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	protected const SLOT_INDEX = 1;

	/**
	 * Retrieve the EndpointConfig assigned to this provider slot.
	 *
	 * @since 1.0.0
	 *
	 * @return EndpointConfig Endpoint configuration for this slot.
	 * @throws RuntimeException If the slot is not configured.
	 */
	public static function get_endpoint_config(): EndpointConfig {
		$config = EndpointStore::get_slot( static::SLOT_INDEX );
		if ( null === $config ) {
			throw new RuntimeException(
				sprintf( 'OpenBridge endpoint slot %d is not configured.', (int) static::SLOT_INDEX )
			);
		}

		return $config;
	}

	/**
	 * Return the base URL for this provider slot.
	 *
	 * @since 1.0.0
	 *
	 * @return string Normalized API base URL.
	 */
	protected static function baseUrl(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractApiProvider.
		return static::get_endpoint_config()->base_url;
	}

	/**
	 * Instantiate a text, image, or embedding model for the requested metadata.
	 *
	 * @since 1.0.0
	 *
	 * @param ModelMetadata    $model_metadata    Model metadata.
	 * @param ProviderMetadata $provider_metadata Provider metadata.
	 * @return ModelInterface Concrete model implementation.
	 * @throws RuntimeException If no supported capability matches.
	 */
	protected static function createModel( // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractProvider.
		ModelMetadata $model_metadata,
		ProviderMetadata $provider_metadata
	): ModelInterface {
		$config       = static::get_endpoint_config();
		$capabilities = $model_metadata->getSupportedCapabilities();
		$model        = null;

		foreach ( $capabilities as $capability ) {
			if ( $capability->isTextGeneration() ) {
				$model = new CompatibleTextGenerationModel( $model_metadata, $provider_metadata, $config );
				break;
			}
			if ( $capability->isImageGeneration() ) {
				$model = new CompatibleImageGenerationModel( $model_metadata, $provider_metadata, $config );
				break;
			}
			if (
				$capability->isEmbeddingGeneration() &&
				interface_exists( EmbeddingGenerationModelInterface::class )
			) {
				$model = new CompatibleEmbeddingGenerationModel( $model_metadata, $provider_metadata, $config );
				break;
			}
		}

		if ( null === $model ) {
			throw new RuntimeException(
				'Unsupported model capabilities: ' . esc_html( implode( ', ', $capabilities ) )
			);
		}

		// Pre-attach optional auth for keyless local servers (e.g., Ollama / LM Studio).
		if ( ! $config->requires_api_key && $model instanceof WithRequestAuthenticationInterface ) {
			$model->setRequestAuthentication(
				new OptionalApiKeyAuthentication( EndpointStore::resolve_api_key( $config ) )
			);
		}

		return $model;
	}

	/**
	 * Build WordPress AI Client provider metadata from the slot's saved configuration.
	 *
	 * @since 1.0.0
	 *
	 * @return ProviderMetadata Provider metadata DTO.
	 */
	protected static function createProviderMetadata(): ProviderMetadata { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractProvider.
		$config = static::get_endpoint_config();
		$type   = 'server' === $config->provider_type
			? ProviderTypeEnum::server()
			: ProviderTypeEnum::cloud();

		$auth_method = $config->requires_api_key
			? RequestAuthenticationMethod::apiKey()
			: null;

		$logo_path = defined( 'OPENBRIDGE_AI_CONNECTOR_DIR' )
			? OPENBRIDGE_AI_CONNECTOR_DIR . 'assets/logo.svg'
			: null;

		if ( is_string( $logo_path ) && ! file_exists( $logo_path ) ) {
			$logo_path = null;
		}

		return new ProviderMetadata(
			$config->id,
			$config->name,
			$type,
			'' !== $config->credentials_url ? $config->credentials_url : null,
			$auth_method,
			'' !== $config->description ? $config->description : null,
			$logo_path
		);
	}

	/**
	 * Create availability checker backed by this slot's model metadata directory.
	 *
	 * @since 1.0.0
	 *
	 * @return ProviderAvailabilityInterface Provider availability checker.
	 */
	protected static function createProviderAvailability(): ProviderAvailabilityInterface { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractProvider.
		return new ListModelsApiBasedProviderAvailability(
			static::modelMetadataDirectory()
		);
	}

	/**
	 * Create model metadata directory for this slot.
	 *
	 * @since 1.0.0
	 *
	 * @return ModelMetadataDirectoryInterface Model metadata directory.
	 */
	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractProvider.
		$config    = static::get_endpoint_config();
		$directory = new CompatibleModelMetadataDirectory( $config );

		if ( ! $config->requires_api_key ) {
			$directory->setRequestAuthentication(
				new OptionalApiKeyAuthentication( EndpointStore::resolve_api_key( $config ) )
			);
		}

		return $directory;
	}
}
