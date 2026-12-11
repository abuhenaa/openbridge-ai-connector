<?php
/**
 * Request authentication adapter for optional Bearer API keys.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Authentication;

use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request authentication adapter for OpenAI-compatible servers where an API key is optional.
 *
 * Adds a Bearer Authorization header only when a non-empty key is configured,
 * allowing keyless local servers (such as Ollama and LM Studio) to work seamlessly.
 *
 * @since 1.0.0
 */
final class OptionalApiKeyAuthentication implements RequestAuthenticationInterface {

	/**
	 * Optional trimmed API key.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key Optional API key value.
	 */
	public function __construct( string $api_key = '' ) {
		$this->api_key = trim( $api_key );
	}

	/**
	 * Authenticate an outbound HTTP request if a key is present.
	 *
	 * @since 1.0.0
	 *
	 * @param Request $request Outbound AI Client HTTP request.
	 * @return Request Authenticated (or unmodified) request.
	 */
	public function authenticateRequest( Request $request ): Request { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by RequestAuthenticationInterface.
		if ( '' === $this->api_key ) {
			return $request;
		}

		return $request->withHeader( 'Authorization', 'Bearer ' . $this->api_key );
	}

	/**
	 * Return JSON schema describing the optional API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> JSON schema definition.
	 */
	public static function getJsonSchema(): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Required by WithJsonSchemaInterface.
		return array(
			'type'       => 'object',
			'properties' => array(
				'apiKey' => array(
					'type'        => 'string',
					'title'       => 'API Key',
					'description' => 'Optional API key for local or self-hosted OpenAI-compatible servers.',
				),
			),
		);
	}
}
