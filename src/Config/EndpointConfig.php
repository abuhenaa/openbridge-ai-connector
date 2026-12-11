<?php
/**
 * Immutable configuration DTO for an OpenBridge AI endpoint slot.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable configuration DTO for a single OpenAI-compatible AI endpoint slot.
 *
 * @since 1.0.0
 */
final class EndpointConfig {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param int                                                                     $slot             Slot number (1-5).
	 * @param string                                                                  $id               Unique lowercase provider ID.
	 * @param string                                                                  $name             Human-readable connector display name.
	 * @param string                                                                  $description      Short description shown in Settings -> Connectors.
	 * @param string                                                                  $preset           Preset slug or 'custom'.
	 * @param string                                                                  $base_url         Normalized API base URL without trailing slash.
	 * @param string                                                                  $provider_type    Either 'cloud' or 'server'.
	 * @param bool                                                                    $requires_api_key Whether requests require an API key.
	 * @param bool                                                                    $supports_vision  Whether text models advertise image input modality.
	 * @param string                                                                  $credentials_url  Optional URL where users manage API keys.
	 * @param array{text: list<string>, image: list<string>, embedding: list<string>} $manual_models    Optional explicit model lists.
	 * @param bool                                                                    $enabled          Whether this slot is actively registered.
	 */
	public function __construct(
		public readonly int $slot,
		public readonly string $id,
		public readonly string $name,
		public readonly string $description,
		public readonly string $preset,
		public readonly string $base_url,
		public readonly string $provider_type,
		public readonly bool $requires_api_key,
		public readonly bool $supports_vision,
		public readonly string $credentials_url,
		public readonly array $manual_models,
		public readonly bool $enabled
	) {}

	/**
	 * Return the WordPress 7.0 native Connectors option name for this endpoint's API key.
	 *
	 * @since 1.0.0
	 *
	 * @return string Option name.
	 */
	public function get_api_key_option_name(): string {
		$sanitized = str_replace( '-', '_', $this->id );
		return "connectors_ai_{$sanitized}_api_key";
	}

	/**
	 * Return the WordPress 7.0 native environment variable / PHP constant name for this endpoint's API key.
	 *
	 * @since 1.0.0
	 *
	 * @return string Constant / environment variable name.
	 */
	public function get_api_key_env_name(): string {
		$sanitized = str_replace( '-', '_', $this->id );
		return strtoupper( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $sanitized ) ) . '_API_KEY';
	}

	/**
	 * Whether this endpoint defines any manual/pinned model IDs.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True when at least one manual model ID is configured.
	 */
	public function has_manual_models(): bool {
		return ! empty( $this->manual_models['text'] )
			|| ! empty( $this->manual_models['image'] )
			|| ! empty( $this->manual_models['embedding'] );
	}

	/**
	 * Serialize to a plain array for storage or REST responses.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'slot'             => $this->slot,
			'id'               => $this->id,
			'name'             => $this->name,
			'description'      => $this->description,
			'preset'           => $this->preset,
			'base_url'         => $this->base_url,
			'provider_type'    => $this->provider_type,
			'requires_api_key' => $this->requires_api_key,
			'supports_vision'  => $this->supports_vision,
			'credentials_url'  => $this->credentials_url,
			'manual_models'    => $this->manual_models,
			'enabled'          => $this->enabled,
		);
	}

	/**
	 * Hydrate an EndpointConfig from stored array data.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data Stored endpoint array.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$manual = isset( $data['manual_models'] ) && is_array( $data['manual_models'] )
			? $data['manual_models']
			: array();

		return new self(
			(int) ( $data['slot'] ?? 1 ),
			(string) ( $data['id'] ?? '' ),
			(string) ( $data['name'] ?? '' ),
			(string) ( $data['description'] ?? '' ),
			(string) ( $data['preset'] ?? 'custom' ),
			rtrim( (string) ( $data['base_url'] ?? '' ), '/' ),
			'server' === ( $data['provider_type'] ?? 'cloud' ) ? 'server' : 'cloud',
			! array_key_exists( 'requires_api_key', $data ) || (bool) $data['requires_api_key'],
			! array_key_exists( 'supports_vision', $data ) || (bool) $data['supports_vision'],
			(string) ( $data['credentials_url'] ?? '' ),
			array(
				'text'      => self::normalize_model_list( $manual['text'] ?? array() ),
				'image'     => self::normalize_model_list( $manual['image'] ?? array() ),
				'embedding' => self::normalize_model_list( $manual['embedding'] ?? array() ),
			),
			! array_key_exists( 'enabled', $data ) || (bool) $data['enabled']
		);
	}

	/**
	 * Normalize a model list into a clean list of unique non-empty strings.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw Raw array or comma/newline-separated string.
	 * @return list<string>
	 */
	public static function normalize_model_list( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$split = preg_split( '/[\r\n,]+/', $raw );
			$raw   = is_array( $split ) ? $split : array();
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$trimmed = trim( (string) $item );
			if ( '' !== $trimmed && ! in_array( $trimmed, $clean, true ) ) {
				$clean[] = $trimmed;
			}
		}

		return $clean;
	}
}
