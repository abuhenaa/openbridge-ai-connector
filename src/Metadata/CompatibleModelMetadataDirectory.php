<?php
/**
 * Model metadata discovery & classification for OpenAI-compatible endpoints.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Metadata;

use OpenBridgeAiConnector\Config\EndpointConfig;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Model metadata discovery & classification for any OpenAI-compatible endpoint.
 *
 * Queries `GET {base_url}/models`, classifies models into text/vision, image, and
 * embedding capabilities, restricts each capability exclusively to user-pinned
 * manual models when provided, and isolates per-slot cache keys automatically.
 *
 * @since 1.0.0
 */
final class CompatibleModelMetadataDirectory extends AbstractOpenAiCompatibleModelMetadataDirectory {

	/**
	 * Regex matching embedding model IDs.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const EMBEDDING_PATTERN = '/(?:^|[\/\-_:])(?:text-embedding|embedding|embed|bge-|e5-|gte-|mxbai-embed|nomic-embed|snowflake-arctic-embed)/i';

	/**
	 * Regex matching image generation model IDs.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const IMAGE_PATTERN = '/(?:^|[\/\-_:])(?:dall-e|gpt-image|imagen|flux|sdxl|stable-diffusion|ideogram|recraft|playground-v|midjourney|grok-2-image)/i';

	/**
	 * Regex matching audio/moderation/legacy models excluded from chat/image/embedding discovery.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const EXCLUDE_PATTERN = '/(?:^|[\/\-_:])(?:whisper|tts-|moderation|omni-moderation|realtime|transcribe|audio-preview|babbage-002|davinci-002)/i';

	/**
	 * Endpoint slot configuration.
	 *
	 * @since 1.0.0
	 *
	 * @var EndpointConfig
	 */
	private EndpointConfig $config;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param EndpointConfig $config Endpoint configuration DTO.
	 */
	public function __construct( EndpointConfig $config ) {
		$this->config = $config;
	}

	/**
	 * Classify a model ID into 'embedding', 'image', 'text', or 'unsupported'.
	 *
	 * @since 1.0.0
	 *
	 * @param string $model_id Remote model identifier.
	 * @return string One of 'embedding', 'image', 'text', or 'unsupported'.
	 */
	public static function classify_model_id( string $model_id ): string {
		$id = trim( $model_id );
		if ( '' === $id ) {
			return 'unsupported';
		}

		if ( preg_match( self::EMBEDDING_PATTERN, $id ) ) {
			return 'embedding';
		}

		if ( preg_match( self::IMAGE_PATTERN, $id ) ) {
			return 'image';
		}

		if ( preg_match( self::EXCLUDE_PATTERN, $id ) ) {
			return 'unsupported';
		}

		return 'text';
	}

	/**
	 * Return a unique, config-fingerprinted cache key per endpoint slot.
	 *
	 * Prevents cross-slot cache collisions across the 5 provider slots and
	 * invalidates WordPress's 24-hour AI Client cache immediately whenever the
	 * endpoint URL, vision toggle, or pinned model list changes.
	 *
	 * @since 1.0.0
	 *
	 * @return string Cache key prefix.
	 */
	protected function getBaseCacheKey(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractApiBasedModelMetadataDirectory.
		$manual_json = wp_json_encode( $this->config->manual_models );
		$fingerprint = md5(
			self::class
			. '|' . $this->config->slot
			. '|' . $this->config->id
			. '|' . $this->config->base_url
			. '|' . ( $this->config->supports_vision ? '1' : '0' )
			. '|' . ( is_string( $manual_json ) ? $manual_json : '' )
		);

		return 'ai_client_' . AiClient::VERSION . '_' . $fingerprint;
	}

	/**
	 * Query the endpoint's `/models` list live (uncached and unpinned) using the
	 * authentication and HTTP transporter already injected by the WordPress AI Client.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, ModelMetadata> Map of discovered model ID to ModelMetadata.
	 * @throws ResponseException On HTTP or invalid response payload errors.
	 * @throws ClientException   On HTTP client/auth errors.
	 */
	public function discover_live_models(): array {
		return parent::sendListModelsRequest();
	}

	/**
	 * Fetch models from `/models` and apply per-capability manual model pinning.
	 *
	 * When an administrator specifies pinned/allowed model IDs for a capability
	 * (text, image, or embedding), that capability is restricted exclusively to
	 * those pinned models (in the exact order entered) while `/models` is still
	 * queried to verify API credentials (401/403 always fail).
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, ModelMetadata> Map of model ID to ModelMetadata.
	 * @throws ResponseException On HTTP authentication or API error when no manual fallback applies.
	 * @throws ClientException   On HTTP client error (including 401/403 authentication failures).
	 */
	protected function sendListModelsRequest(): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractOpenAiCompatibleModelMetadataDirectory.
		$discovered = array();

		try {
			$discovered = parent::sendListModelsRequest();
		} catch ( ResponseException $e ) {
			$status = $e->getCode();
			// Never mask authentication or permission failures (401/403).
			if ( 401 === $status || 403 === $status || ! $this->config->has_manual_models() ) {
				throw $e;
			}
		} catch ( ClientException $e ) {
			$status = $e->getCode();
			if ( 401 === $status || 403 === $status || ! $this->config->has_manual_models() ) {
				throw $e;
			}
		}

		$result = $this->apply_manual_pinning( $discovered );

		/**
		 * Filters the final map of models exposed by an OpenBridge endpoint slot.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, ModelMetadata> $result Map of model ID to ModelMetadata.
		 * @param EndpointConfig               $config Endpoint slot configuration.
		 */
		$filtered = apply_filters( 'openbridge_discovered_models', $result, $this->config );

		return is_array( $filtered ) ? $filtered : $result;
	}

	/**
	 * Create an HTTP request relative to the configured endpoint base URL.
	 *
	 * @since 1.0.0
	 *
	 * @param HttpMethodEnum                     $method  HTTP method.
	 * @param string                             $path    Relative endpoint path.
	 * @param array<string, string|list<string>> $headers Request headers.
	 * @param string|array<string, mixed>|null   $data    Optional request payload.
	 * @return Request Outbound request DTO.
	 */
	protected function createRequest( // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractOpenAiCompatibleModelMetadataDirectory.
		HttpMethodEnum $method,
		string $path,
		array $headers = array(),
		$data = null
	): Request {
		/**
		 * Filters outbound HTTP headers for an OpenBridge endpoint request.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string|list<string>> $headers   Request headers.
		 * @param EndpointConfig                     $config    Endpoint configuration.
		 * @param string                             $operation Operation slug ('models', 'text', 'image', 'embedding').
		 */
		$filtered_headers = apply_filters( 'openbridge_request_headers', $headers, $this->config, 'models' );
		$final_headers    = is_array( $filtered_headers ) ? $filtered_headers : $headers;
		$url              = $this->config->base_url . '/' . ltrim( $path, '/' );

		return new Request(
			$method,
			$url,
			$final_headers,
			$data
		);
	}

	/**
	 * Parse the `/models` JSON response into ModelMetadata objects.
	 *
	 * @since 1.0.0
	 *
	 * @param Response $response HTTP response from `/models`.
	 * @return list<ModelMetadata> Parsed model metadata entries.
	 * @throws ResponseException If the response lacks a valid models array.
	 */
	protected function parseResponseToModelMetadataList( Response $response ): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractOpenAiCompatibleModelMetadataDirectory.
		$body = $response->getData();
		$rows = array();

		if ( is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ) {
			$rows = $body['data'];
		} elseif ( is_array( $body ) && array_is_list( $body ) ) {
			$rows = $body;
		} else {
			throw ResponseException::fromMissingData( esc_html( $this->config->name ), 'data' );
		}

		$models = array();
		$seen   = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) || ! is_string( $row['id'] ) ) {
				continue;
			}

			$model_id = trim( $row['id'] );
			if ( '' === $model_id || isset( $seen[ $model_id ] ) ) {
				continue;
			}
			$seen[ $model_id ] = true;

			$display_name = ( isset( $row['name'] ) && is_string( $row['name'] ) && '' !== trim( $row['name'] ) )
				? trim( $row['name'] )
				: $model_id;

			$kind = self::classify_model_id( $model_id );
			if ( 'unsupported' === $kind ) {
				continue;
			}

			$models[] = $this->build_model_metadata( $model_id, $display_name, $kind );
		}

		return $models;
	}

	/**
	 * Apply per-capability manual pinning on top of discovered models.
	 *
	 * If a capability ('text', 'image', or 'embedding') has manual model IDs configured,
	 * only those pinned models are exposed for that capability (in user-specified order).
	 * Capabilities without manual models keep their auto-discovered models.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, ModelMetadata> $discovered Auto-discovered models from `/models`.
	 * @return array<string, ModelMetadata> Final model map.
	 */
	private function apply_manual_pinning( array $discovered ): array {
		if ( ! $this->config->has_manual_models() ) {
			return $discovered;
		}

		$pinned_text      = ! empty( $this->config->manual_models['text'] );
		$pinned_image     = ! empty( $this->config->manual_models['image'] );
		$pinned_embedding = ! empty( $this->config->manual_models['embedding'] );

		// Put pinned models FIRST so default model selection prefers them in user order.
		$final = $this->build_manual_models();

		foreach ( $discovered as $model_id => $metadata ) {
			if ( isset( $final[ $model_id ] ) ) {
				continue;
			}

			$is_text      = false;
			$is_image     = false;
			$is_embedding = false;

			foreach ( $metadata->getSupportedCapabilities() as $capability ) {
				if ( $capability->isTextGeneration() ) {
					$is_text = true;
				}
				if ( $capability->isImageGeneration() ) {
					$is_image = true;
				}
				if ( $capability->isEmbeddingGeneration() ) {
					$is_embedding = true;
				}
			}

			if ( ( $is_text && $pinned_text ) || ( $is_image && $pinned_image ) || ( $is_embedding && $pinned_embedding ) ) {
				continue;
			}

			$final[ $model_id ] = $metadata;
		}

		return $final;
	}

	/**
	 * Build metadata entries for user-pinned manual models.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, ModelMetadata>
	 */
	private function build_manual_models(): array {
		$map = array();

		foreach ( array( 'text', 'image', 'embedding' ) as $kind ) {
			$ids = $this->config->manual_models[ $kind ] ?? array();
			foreach ( $ids as $model_id ) {
				$map[ $model_id ] = $this->build_model_metadata( $model_id, $model_id, $kind );
			}
		}

		return $map;
	}

	/**
	 * Create a ModelMetadata DTO with appropriate capabilities and options.
	 *
	 * @since 1.0.0
	 *
	 * @param string $model_id     Model identifier.
	 * @param string $display_name Model display label.
	 * @param string $kind         One of 'text', 'image', or 'embedding'.
	 * @return ModelMetadata
	 */
	private function build_model_metadata( string $model_id, string $display_name, string $kind ): ModelMetadata {
		if ( 'embedding' === $kind ) {
			return new ModelMetadata(
				$model_id,
				$display_name,
				array( CapabilityEnum::embeddingGeneration() ),
				array(
					new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
					new SupportedOption( OptionEnum::dimensions() ),
					new SupportedOption( OptionEnum::customOptions() ),
				)
			);
		}

		if ( 'image' === $kind ) {
			return new ModelMetadata(
				$model_id,
				$display_name,
				array( CapabilityEnum::imageGeneration() ),
				array(
					new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
					new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::image() ) ) ),
					new SupportedOption( OptionEnum::candidateCount() ),
					new SupportedOption(
						OptionEnum::outputMimeType(),
						array( 'image/png', 'image/jpeg', 'image/webp' )
					),
					new SupportedOption(
						OptionEnum::outputFileType(),
						array( FileTypeEnum::inline(), FileTypeEnum::remote() )
					),
					new SupportedOption(
						OptionEnum::outputMediaOrientation(),
						array(
							MediaOrientationEnum::square(),
							MediaOrientationEnum::landscape(),
							MediaOrientationEnum::portrait(),
						)
					),
					new SupportedOption( OptionEnum::outputMediaAspectRatio(), array( '1:1', '3:2', '2:3', '16:9', '9:16' ) ),
					new SupportedOption( OptionEnum::customOptions() ),
				)
			);
		}

		$input_modalities = array( array( ModalityEnum::text() ) );
		if ( $this->config->supports_vision ) {
			$input_modalities[] = array( ModalityEnum::text(), ModalityEnum::image() );
		}

		return new ModelMetadata(
			$model_id,
			$display_name,
			array(
				CapabilityEnum::textGeneration(),
				CapabilityEnum::chatHistory(),
			),
			array(
				new SupportedOption( OptionEnum::systemInstruction() ),
				new SupportedOption( OptionEnum::candidateCount() ),
				new SupportedOption( OptionEnum::maxTokens() ),
				new SupportedOption( OptionEnum::temperature() ),
				new SupportedOption( OptionEnum::topP() ),
				new SupportedOption( OptionEnum::stopSequences() ),
				new SupportedOption( OptionEnum::presencePenalty() ),
				new SupportedOption( OptionEnum::frequencyPenalty() ),
				new SupportedOption( OptionEnum::outputMimeType(), array( 'text/plain', 'application/json' ) ),
				new SupportedOption( OptionEnum::outputSchema() ),
				new SupportedOption( OptionEnum::functionDeclarations() ),
				new SupportedOption( OptionEnum::inputModalities(), $input_modalities ),
				new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
				new SupportedOption( OptionEnum::customOptions() ),
			)
		);
	}
}
