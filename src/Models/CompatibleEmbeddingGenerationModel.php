<?php
/**
 * OpenAI-compatible embedding generation model.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Models;

use OpenBridgeAiConnector\Config\EndpointConfig;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Embedding;
use WordPress\AiClient\Results\DTO\EmbeddingResult;
use WordPress\AiClient\Results\DTO\TokenUsage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI-compatible embedding generation model targeting `{base_url}/embeddings`.
 *
 * @since 1.0.0
 */
final class CompatibleEmbeddingGenerationModel extends AbstractApiBasedModel implements EmbeddingGenerationModelInterface {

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
	 * @param ModelMetadata    $metadata          Model metadata.
	 * @param ProviderMetadata $provider_metadata Provider metadata.
	 * @param EndpointConfig   $config            Endpoint configuration DTO.
	 */
	public function __construct( ModelMetadata $metadata, ProviderMetadata $provider_metadata, EndpointConfig $config ) {
		parent::__construct( $metadata, $provider_metadata );
		$this->config = $config;
	}

	/**
	 * Generate embeddings via `POST {base_url}/embeddings`.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, MessagePart> $input Inputs to generate embeddings for.
	 * @return EmbeddingResult Parsed embedding vectors and usage stats.
	 */
	public function generateEmbeddingResult( array $input ): EmbeddingResult { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by EmbeddingGenerationModelInterface.
		$params  = $this->prepare_params( $input );
		$headers = array( 'Content-Type' => 'application/json' );

		/**
		 * Filters outbound HTTP headers for an OpenBridge embedding request.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string|list<string>> $headers   Request headers.
		 * @param EndpointConfig                     $config    Endpoint configuration.
		 * @param string                             $operation Operation slug ('embedding').
		 */
		$filtered_headers = apply_filters( 'openbridge_request_headers', $headers, $this->config, 'embedding' );
		$final_headers    = is_array( $filtered_headers ) ? $filtered_headers : $headers;

		/**
		 * Filters outbound JSON body parameters for an OpenBridge embedding request.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $params    Request body parameters.
		 * @param EndpointConfig       $config    Endpoint configuration.
		 * @param string               $operation Operation slug ('embedding').
		 */
		$filtered_params = apply_filters( 'openbridge_request_params', $params, $this->config, 'embedding' );
		$final_params    = is_array( $filtered_params ) ? $filtered_params : $params;

		$request = new Request(
			HttpMethodEnum::POST(),
			$this->config->base_url . '/embeddings',
			$final_headers,
			$final_params,
			$this->getRequestOptions()
		);

		$request  = $this->getRequestAuthentication()->authenticateRequest( $request );
		$response = $this->getHttpTransporter()->send( $request );
		ResponseUtil::throwIfNotSuccessful( $response );

		return $this->parse_response( $response );
	}

	/**
	 * Prepare OpenAI-compatible embeddings request body parameters.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, MessagePart> $input List of text MessagePart inputs.
	 * @return array<string, mixed> Serialized request body parameters.
	 * @throws InvalidArgumentException On invalid or empty input or conflicting custom option.
	 */
	private function prepare_params( array $input ): array {
		if ( ! array_is_list( $input ) || empty( $input ) ) {
			throw new InvalidArgumentException( 'Embedding input must be a non-empty list of MessagePart instances.' );
		}

		$texts = array();
		foreach ( $input as $index => $part ) {
			if ( ! $part instanceof MessagePart || ! $part->getType()->isText() ) {
				throw new InvalidArgumentException(
					sprintf( 'Embedding input at index %d must be a text MessagePart.', (int) $index )
				);
			}
			$text = $part->getText();
			if ( null === $text || '' === trim( $text ) ) {
				throw new InvalidArgumentException(
					sprintf( 'Embedding input at index %d must contain non-empty text.', (int) $index )
				);
			}
			$texts[] = $text;
		}

		$params = array(
			'model' => $this->metadata()->getId(),
			'input' => $texts,
		);

		$dimensions = $this->getConfig()->getDimensions();
		if ( null !== $dimensions ) {
			$params['dimensions'] = $dimensions;
		}

		foreach ( $this->getConfig()->getCustomOptions() as $key => $value ) {
			if ( isset( $params[ $key ] ) ) {
				throw new InvalidArgumentException(
					sprintf( 'The custom option "%s" conflicts with an existing parameter.', esc_html( (string) $key ) )
				);
			}
			$params[ $key ] = $value;
		}

		return $params;
	}

	/**
	 * Parse an OpenAI-compatible embeddings JSON response into an EmbeddingResult DTO.
	 *
	 * @since 1.0.0
	 *
	 * @param Response $response HTTP response from `/embeddings`.
	 * @return EmbeddingResult
	 * @throws ResponseException If response data is missing or malformed.
	 */
	private function parse_response( Response $response ): EmbeddingResult {
		$data = $response->getData();
		if ( ! is_array( $data ) || empty( $data['data'] ) || ! is_array( $data['data'] ) || ! array_is_list( $data['data'] ) ) {
			throw ResponseException::fromMissingData( esc_html( $this->providerMetadata()->getName() ), 'data' );
		}

		$embeddings = array();
		foreach ( $data['data'] as $index => $item ) {
			if ( ! is_array( $item ) || ! isset( $item['embedding'] ) || ! is_array( $item['embedding'] ) ) {
				$field_path = 'data[' . (int) $index . '].embedding';
				throw ResponseException::fromInvalidData(
					esc_html( $this->providerMetadata()->getName() ),
					esc_html( $field_path ),
					'Expected a numeric embedding vector array.'
				);
			}

			$vector       = array_values( array_map( 'floatval', $item['embedding'] ) );
			$embeddings[] = new Embedding( $vector, count( $vector ) );
		}

		$usage       = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();
		$prompt_toks = (int) ( $usage['prompt_tokens'] ?? 0 );
		$total_toks  = (int) ( $usage['total_tokens'] ?? $prompt_toks );
		$token_usage = new TokenUsage( $prompt_toks, 0, $total_toks );

		$additional = $data;
		unset( $additional['id'], $additional['data'], $additional['usage'] );

		return new EmbeddingResult(
			isset( $data['id'] ) && is_string( $data['id'] ) ? $data['id'] : '',
			$embeddings,
			count( $embeddings[0]->getValues() ),
			$token_usage,
			$this->providerMetadata(),
			$this->metadata(),
			$additional
		);
	}
}
