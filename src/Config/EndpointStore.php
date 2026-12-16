<?php
/**
 * Persistence and validation repository for OpenBridge endpoint slots.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Config;

use InvalidArgumentException;
use WordPress\AiClient\AiClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistence and validation layer for the 5 OpenBridge endpoint slots.
 *
 * Stores endpoint routing metadata exclusively in a single non-autoloaded option
 * (`openbridge_endpoints`). API credentials are managed solely by WordPress 7.0
 * Core via Settings -> Connectors and are never read, written, or deleted here.
 *
 * @since 1.0.0
 */
final class EndpointStore {

	/**
	 * WordPress option name holding saved endpoint slot metadata.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const OPTION_NAME = 'openbridge_endpoints';

	/**
	 * Default maximum number of simultaneous OpenAI-compatible endpoint slots.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public const MAX_SLOTS = 5;

	/**
	 * Core WordPress connector/provider IDs that must never be hijacked.
	 *
	 * @since 1.0.0
	 *
	 * @var list<string>
	 */
	private const RESERVED_IDS = array(
		'openai',
		'anthropic',
		'google',
		'akismet',
	);

	/**
	 * Return the active maximum slot limit (filterable by extensions).
	 *
	 * @since 1.0.0
	 *
	 * @return int Maximum slot count (minimum 1).
	 */
	public static function get_max_slots(): int {
		/**
		 * Filters the maximum number of simultaneous OpenBridge endpoint slots.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max_slots Default maximum slots (5).
		 */
		$filtered = (int) apply_filters( 'openbridge_max_slots', self::MAX_SLOTS );
		return max( 1, $filtered );
	}

	/**
	 * Return all saved endpoint configurations keyed by slot number (1..N).
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, EndpointConfig>
	 */
	public static function all(): array {
		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$max_slots = self::get_max_slots();
		$configs   = array();
		foreach ( $raw as $slot => $data ) {
			$slot_num = (int) $slot;
			if ( $slot_num < 1 || $slot_num > $max_slots || ! is_array( $data ) ) {
				continue;
			}
			$data['slot'] = $slot_num;
			$config       = EndpointConfig::from_array( $data );
			if ( '' !== $config->id && '' !== $config->base_url ) {
				$configs[ $slot_num ] = $config;
			}
		}

		ksort( $configs );
		return $configs;
	}

	/**
	 * Return only enabled endpoint configurations keyed by slot number.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, EndpointConfig>
	 */
	public static function enabled(): array {
		return array_filter(
			self::all(),
			static fn( EndpointConfig $config ): bool => $config->enabled
		);
	}

	/**
	 * Retrieve a single slot's configuration.
	 *
	 * @since 1.0.0
	 *
	 * @param int $slot Slot number (1..N).
	 * @return EndpointConfig|null Configuration or null if empty.
	 */
	public static function get_slot( int $slot ): ?EndpointConfig {
		if ( $slot < 1 || $slot > self::get_max_slots() ) {
			return null;
		}
		$all = self::all();
		return $all[ $slot ] ?? null;
	}

	/**
	 * Find an endpoint configuration by its provider ID.
	 *
	 * @since 1.0.0
	 *
	 * @param string $provider_id Provider slug ID.
	 * @return EndpointConfig|null Matching configuration or null.
	 */
	public static function find_by_id( string $provider_id ): ?EndpointConfig {
		foreach ( self::all() as $config ) {
			if ( $config->id === $provider_id ) {
				return $config;
			}
		}
		return null;
	}

	/**
	 * Validate and save an endpoint into a slot (1..N).
	 *
	 * Enforces normalized ID uniqueness (treating hyphens and underscores as
	 * equivalent) across all OpenBridge slots, core reserved IDs, and any other
	 * registered WordPress connectors or AI Client providers.
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $slot  Slot number (1..N).
	 * @param array<string, mixed> $input Raw endpoint data.
	 * @return EndpointConfig Saved configuration.
	 * @throws InvalidArgumentException On invalid slot, colliding ID, or invalid URL.
	 */
	public static function save_slot( int $slot, array $input ): EndpointConfig {
		$max_slots = self::get_max_slots();
		if ( $slot < 1 || $slot > $max_slots ) {
			throw new InvalidArgumentException(
				sprintf(
					/* translators: %d: maximum slot count */
					esc_html__( 'Endpoint slot must be between 1 and %d.', 'openbridge-ai-connector' ),
					(int) $max_slots
				)
			);
		}

		$existing = self::all();
		$previous = $existing[ $slot ] ?? null;

		$preset_key = sanitize_key( (string) ( $input['preset'] ?? 'custom' ) );
		if ( null === PresetCatalog::get( $preset_key ) ) {
			$preset_key = 'custom';
		}

		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			throw new InvalidArgumentException( esc_html__( 'Endpoint name is required.', 'openbridge-ai-connector' ) );
		}

		$raw_id = trim( (string) ( $input['id'] ?? '' ) );
		if ( '' === $raw_id ) {
			$raw_id = sanitize_title( $name );
		}
		$id = strtolower( (string) preg_replace( '/[^a-z0-9_-]+/i', '-', $raw_id ) );
		$id = trim( $id, '-_' );

		if ( '' === $id || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,47}$/', $id ) ) {
			throw new InvalidArgumentException(
				esc_html__( 'Provider ID must contain only lowercase letters, numbers, hyphens, and underscores.', 'openbridge-ai-connector' )
			);
		}

		$normalized_id = self::normalize_id( $id );

		if ( in_array( $normalized_id, self::RESERVED_IDS, true ) ) {
			throw new InvalidArgumentException(
				sprintf(
					/* translators: %s: reserved connector ID */
					esc_html__( 'Provider ID "%s" is reserved by WordPress core. Please choose a different ID.', 'openbridge-ai-connector' ),
					esc_html( $id )
				)
			);
		}

		foreach ( $existing as $other_slot => $other_config ) {
			if ( $other_slot !== $slot && $other_config->get_normalized_id() === $normalized_id ) {
				throw new InvalidArgumentException(
					sprintf(
						/* translators: %s: duplicate provider ID */
						esc_html__( 'Provider ID "%s" conflicts with another OpenBridge endpoint slot (hyphens and underscores are treated as equivalent).', 'openbridge-ai-connector' ),
						esc_html( $id )
					)
				);
			}
		}

		$own_ids = array();
		foreach ( $existing as $owned_config ) {
			$own_ids[ $owned_config->get_normalized_id() ] = true;
		}

		foreach ( self::get_external_connector_ids() as $external_id ) {
			$ext_normalized = self::normalize_id( $external_id );
			if ( isset( $own_ids[ $ext_normalized ] ) ) {
				continue;
			}
			if ( $ext_normalized === $normalized_id ) {
				throw new InvalidArgumentException(
					sprintf(
						/* translators: %s: conflicting external connector ID */
						esc_html__( 'Provider ID "%s" is already registered by another WordPress connector or AI provider. Please choose a different ID.', 'openbridge-ai-connector' ),
						esc_html( $id )
					)
				);
			}
		}

		$provider_type = 'server' === ( $input['provider_type'] ?? 'cloud' ) ? 'server' : 'cloud';
		$base_url      = self::validate_base_url( (string) ( $input['base_url'] ?? '' ), $provider_type );

		$description = sanitize_text_field( (string) ( $input['description'] ?? '' ) );
		if ( '' === $description ) {
			$description = sprintf(
				/* translators: %s: endpoint name */
				__( 'OpenAI-compatible AI endpoint (%s).', 'openbridge-ai-connector' ),
				$name
			);
		}

		$credentials_url = trim( (string) ( $input['credentials_url'] ?? '' ) );
		if ( '' !== $credentials_url ) {
			$credentials_url = esc_url_raw( $credentials_url, array( 'https', 'http' ) );
		}

		$requires_api_key = ! array_key_exists( 'requires_api_key', $input ) || (bool) $input['requires_api_key'];
		$supports_vision  = ! array_key_exists( 'supports_vision', $input ) || (bool) $input['supports_vision'];
		$enabled          = ! array_key_exists( 'enabled', $input ) || (bool) $input['enabled'];

		$manual_raw    = isset( $input['manual_models'] ) && is_array( $input['manual_models'] )
			? $input['manual_models']
			: array();
		$manual_models = array(
			'text'      => EndpointConfig::normalize_model_list( $manual_raw['text'] ?? array() ),
			'image'     => EndpointConfig::normalize_model_list( $manual_raw['image'] ?? array() ),
			'embedding' => EndpointConfig::normalize_model_list( $manual_raw['embedding'] ?? array() ),
		);

		$config = new EndpointConfig(
			$slot,
			$id,
			$name,
			$description,
			$preset_key,
			$base_url,
			$provider_type,
			$requires_api_key,
			$supports_vision,
			$credentials_url,
			$manual_models,
			$enabled
		);

		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$raw[ $slot ] = $config->to_array();
		update_option( self::OPTION_NAME, $raw, false );

		if ( null !== $previous && $previous->id !== $config->id ) {
			self::clear_model_cache( $previous->id );
		}

		self::clear_model_cache( $config->id );

		/**
		 * Fires after an OpenBridge endpoint slot is saved.
		 *
		 * @since 1.0.0
		 *
		 * @param EndpointConfig $config Saved endpoint configuration.
		 * @param int            $slot   Slot number.
		 */
		do_action( 'openbridge_endpoint_saved', $config, $slot );

		return $config;
	}

	/**
	 * Remove an endpoint slot and clear its cached model transient.
	 *
	 * Does not modify or delete WordPress Core connector credential options.
	 *
	 * @since 1.0.0
	 *
	 * @param int $slot Slot number (1..N).
	 * @return bool True if deleted, false if not found.
	 */
	public static function delete_slot( int $slot ): bool {
		if ( $slot < 1 || $slot > self::get_max_slots() ) {
			return false;
		}

		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) || ! isset( $raw[ $slot ] ) ) {
			return false;
		}

		$existing = self::get_slot( $slot );
		unset( $raw[ $slot ] );
		update_option( self::OPTION_NAME, $raw, false );

		if ( null !== $existing ) {
			self::clear_model_cache( $existing->id );

			/**
			 * Fires after an OpenBridge endpoint slot is deleted.
			 *
			 * @since 1.0.0
			 *
			 * @param int            $slot     Deleted slot number.
			 * @param EndpointConfig $existing Deleted endpoint configuration.
			 */
			do_action( 'openbridge_endpoint_deleted', $slot, $existing );
		}

		return true;
	}

	/**
	 * Validate and normalize an endpoint base URL.
	 *
	 * Cloud endpoints require HTTPS; local/self-hosted server endpoints may use HTTP or HTTPS.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw_url       Raw user-provided base URL.
	 * @param string $provider_type Either 'cloud' or 'server'.
	 * @return string Normalized base URL without trailing slash.
	 * @throws InvalidArgumentException On invalid URL or disallowed scheme.
	 */
	public static function validate_base_url( string $raw_url, string $provider_type ): string {
		$url = rtrim( trim( $raw_url ), '/' );
		if ( '' === $url ) {
			throw new InvalidArgumentException( esc_html__( 'API Base URL is required.', 'openbridge-ai-connector' ) );
		}

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			throw new InvalidArgumentException(
				esc_html__( 'Please enter a valid API Base URL (for example, https://tokenharbor.ai/v1).', 'openbridge-ai-connector' )
			);
		}

		$scheme = strtolower( (string) $parsed['scheme'] );
		if ( 'cloud' === $provider_type && 'https' !== $scheme ) {
			throw new InvalidArgumentException(
				esc_html__( 'Cloud endpoints must use https://. Switch Endpoint Type to "Local / Self-Hosted Server" if connecting over http://.', 'openbridge-ai-connector' )
			);
		}

		if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
			throw new InvalidArgumentException( esc_html__( 'API Base URL must start with https:// or http://.', 'openbridge-ai-connector' ) );
		}

		$sanitized = esc_url_raw( $url, array( 'https', 'http' ) );
		if ( '' === $sanitized ) {
			throw new InvalidArgumentException( esc_html__( 'API Base URL contains invalid characters.', 'openbridge-ai-connector' ) );
		}

		return rtrim( $sanitized, '/' );
	}

	/**
	 * Normalize a provider/connector ID to match WordPress Core's option-name normalization.
	 *
	 * @since 1.0.0
	 *
	 * @param string $id Provider or connector ID.
	 * @return string Normalized lowercase ID with hyphens converted to underscores.
	 */
	public static function normalize_id( string $id ): string {
		return str_replace( '-', '_', strtolower( trim( $id ) ) );
	}

	/**
	 * Collect all currently registered WordPress connector and AI Client provider IDs.
	 *
	 * @since 1.0.0
	 *
	 * @return list<string>
	 */
	private static function get_external_connector_ids(): array {
		$ids = array();

		if ( function_exists( 'wp_get_connectors' ) ) {
			$connectors = wp_get_connectors();
			if ( is_array( $connectors ) ) {
				foreach ( array_keys( $connectors ) as $connector_id ) {
					if ( is_string( $connector_id ) && '' !== $connector_id ) {
						$ids[ $connector_id ] = true;
					}
				}
			}
		}

		if ( class_exists( AiClient::class ) ) {
			try {
				foreach ( AiClient::defaultRegistry()->getRegisteredProviderIds() as $provider_id ) {
					if ( is_string( $provider_id ) && '' !== $provider_id ) {
						$ids[ $provider_id ] = true;
					}
				}
			} catch ( \Throwable $e ) {
				// Ignore registry lookup errors during early bootstrap or isolated tests.
				unset( $e );
			}
		}

		return array_keys( $ids );
	}

	/**
	 * Clear cached models for a given provider ID.
	 *
	 * @since 1.0.0
	 *
	 * @param string $provider_id Provider slug ID.
	 * @return void
	 */
	public static function clear_model_cache( string $provider_id ): void {
		delete_transient( 'openbridge_models_' . md5( $provider_id ) );
	}
}
