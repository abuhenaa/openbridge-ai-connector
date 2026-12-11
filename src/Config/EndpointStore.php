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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistence and validation layer for the 5 OpenBridge endpoint slots.
 *
 * Stores endpoint metadata in a single non-autoloaded option (`openbridge_endpoints`),
 * while storing API keys exclusively in WordPress 7.0's native connector option
 * (`connectors_ai_{sanitized_id}_api_key`) so Settings -> Connectors stays 100% synced.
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
	 * Return all saved endpoint configurations keyed by slot number (1..5).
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
	 * @param int $slot Slot number (1..5).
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
	 * Validate and save an endpoint into a slot (1..5).
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $slot  Slot number (1-5).
	 * @param array<string, mixed> $input Raw endpoint data.
	 * @return EndpointConfig Saved configuration.
	 * @throws InvalidArgumentException On invalid slot, ID, or URL.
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

		if ( in_array( $id, self::RESERVED_IDS, true ) ) {
			throw new InvalidArgumentException(
				sprintf(
					/* translators: %s: reserved connector ID */
					esc_html__( 'Provider ID "%s" is reserved by WordPress core. Please choose a different ID.', 'openbridge-ai-connector' ),
					esc_html( $id )
				)
			);
		}

		foreach ( $existing as $other_slot => $other_config ) {
			if ( $other_slot !== $slot && $other_config->id === $id ) {
				throw new InvalidArgumentException(
					sprintf(
						/* translators: %s: duplicate provider ID */
						esc_html__( 'Provider ID "%s" is already used by another endpoint slot.', 'openbridge-ai-connector' ),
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

		// If the provider ID was renamed, migrate any DB-stored API key cleanly.
		if ( null !== $previous && $previous->id !== $config->id ) {
			$old_opt = $previous->get_api_key_option_name();
			$new_opt = $config->get_api_key_option_name();
			$old_key = get_option( $old_opt, '' );
			if ( is_string( $old_key ) && '' !== $old_key && '' === (string) get_option( $new_opt, '' ) ) {
				update_option( $new_opt, $old_key, false );
			}
			delete_option( $old_opt );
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
	 * Remove an endpoint slot and clean up its cached models and DB-stored key.
	 *
	 * @since 1.0.0
	 *
	 * @param int  $slot           Slot number (1..5).
	 * @param bool $delete_api_key Whether to also delete the DB-stored API key option.
	 * @return bool True if deleted, false if not found.
	 */
	public static function delete_slot( int $slot, bool $delete_api_key = true ): bool {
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
			if ( $delete_api_key ) {
				delete_option( $existing->get_api_key_option_name() );
			}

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
	 * Resolve API key source ('env' | 'constant' | 'database' | 'none') and masked preview.
	 *
	 * @since 1.0.0
	 *
	 * @param EndpointConfig $config Endpoint configuration.
	 * @return array{source: string, masked: string, has_key: bool, option_name: string, env_name: string}
	 */
	public static function get_api_key_status( EndpointConfig $config ): array {
		$option_name = $config->get_api_key_option_name();
		$env_name    = $config->get_api_key_env_name();

		$env_value = getenv( $env_name );
		if ( false !== $env_value && '' !== $env_value ) {
			return array(
				'source'      => 'env',
				'masked'      => self::mask_key( (string) $env_value ),
				'has_key'     => true,
				'option_name' => $option_name,
				'env_name'    => $env_name,
			);
		}

		if ( defined( $env_name ) ) {
			$const_value = constant( $env_name );
			if ( is_string( $const_value ) && '' !== $const_value ) {
				return array(
					'source'      => 'constant',
					'masked'      => self::mask_key( $const_value ),
					'has_key'     => true,
					'option_name' => $option_name,
					'env_name'    => $env_name,
				);
			}
		}

		$db_value = get_option( $option_name, '' );
		if ( is_string( $db_value ) && '' !== $db_value ) {
			return array(
				'source'      => 'database',
				'masked'      => self::mask_key( $db_value ),
				'has_key'     => true,
				'option_name' => $option_name,
				'env_name'    => $env_name,
			);
		}

		return array(
			'source'      => 'none',
			'masked'      => '',
			'has_key'     => false,
			'option_name' => $option_name,
			'env_name'    => $env_name,
		);
	}

	/**
	 * Resolve the actual raw API key for server-side requests (never exposed to browser).
	 *
	 * @since 1.0.0
	 *
	 * @param EndpointConfig $config Endpoint configuration.
	 * @return string Raw API key or empty string.
	 */
	public static function resolve_api_key( EndpointConfig $config ): string {
		$env_name  = $config->get_api_key_env_name();
		$env_value = getenv( $env_name );
		if ( false !== $env_value && '' !== $env_value ) {
			return (string) $env_value;
		}

		if ( defined( $env_name ) ) {
			$const_value = constant( $env_name );
			if ( is_string( $const_value ) && '' !== $const_value ) {
				return $const_value;
			}
		}

		$db_value = get_option( $config->get_api_key_option_name(), '' );
		return is_string( $db_value ) ? $db_value : '';
	}

	/**
	 * Mask a secret key, preserving at most the last 4 characters.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Secret API key.
	 * @return string Masked key string.
	 */
	public static function mask_key( string $key ): string {
		$len = strlen( $key );
		if ( $len <= 4 ) {
			return str_repeat( "\u{2022}", $len );
		}

		return str_repeat( "\u{2022}", min( $len - 4, 16 ) ) . substr( $key, -4 );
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
