<?php
/**
 * OpenAI-compatible text & vision generation model.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Models;

use OpenBridgeAiConnector\Config\EndpointConfig;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI-compatible text & vision generation model targeting `{base_url}/chat/completions`.
 *
 * @since 1.0.0
 */
final class CompatibleTextGenerationModel extends AbstractOpenAiCompatibleTextGenerationModel {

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
	 * Create an HTTP request targeting `{base_url}/{path}` with Pro-extensible headers and params.
	 *
	 * @since 1.0.0
	 *
	 * @param HttpMethodEnum                     $method  HTTP method.
	 * @param string                             $path    Relative endpoint path.
	 * @param array<string, string|list<string>> $headers HTTP request headers.
	 * @param string|array<string, mixed>|null   $data    Optional request body.
	 * @return Request Outbound HTTP request DTO.
	 */
	protected function createRequest( // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by AbstractOpenAiCompatibleTextGenerationModel.
		HttpMethodEnum $method,
		string $path,
		array $headers = array(),
		$data = null
	): Request {
		/**
		 * Filters outbound HTTP headers for an OpenBridge text generation request.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string|list<string>> $headers   Request headers.
		 * @param EndpointConfig                     $config    Endpoint configuration.
		 * @param string                             $operation Operation slug ('text').
		 */
		$filtered_headers = apply_filters( 'openbridge_request_headers', $headers, $this->config, 'text' );
		$final_headers    = is_array( $filtered_headers ) ? $filtered_headers : $headers;

		if ( is_array( $data ) ) {
			/**
			 * Filters outbound JSON body parameters for an OpenBridge text generation request.
			 *
			 * @since 1.0.0
			 *
			 * @param array<string, mixed> $data      Request body parameters.
			 * @param EndpointConfig       $config    Endpoint configuration.
			 * @param string               $operation Operation slug ('text').
			 */
			$filtered_data = apply_filters( 'openbridge_request_params', $data, $this->config, 'text' );
			if ( is_array( $filtered_data ) ) {
				$data = $filtered_data;
			}
		}

		return new Request(
			$method,
			$this->config->base_url . '/' . ltrim( $path, '/' ),
			$final_headers,
			$data,
			$this->getRequestOptions()
		);
	}
}
