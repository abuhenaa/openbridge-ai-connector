<?php
/**
 * Curated presets for OpenAI-compatible AI endpoints.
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
 * Curated one-click presets for popular OpenAI-compatible cloud gateways and local servers.
 *
 * @since 1.0.0
 */
final class PresetCatalog {

	/**
	 * Return all built-in presets keyed by preset slug.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$presets = array(
			'token-harbor' => array(
				'key'              => 'token-harbor',
				'id'               => 'token-harbor',
				'name'             => 'Token Harbor',
				'description'      => __( 'Multi-model AI gateway via Token Harbor OpenAI-compatible API.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://tokenharbor.ai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://tokenharbor.ai',
				'key_placeholder'  => 'thk_live_...',
			),
			'openrouter'   => array(
				'key'              => 'openrouter',
				'id'               => 'openrouter',
				'name'             => 'OpenRouter',
				'description'      => __( 'Unified API for hundreds of models through OpenRouter.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://openrouter.ai/api/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://openrouter.ai/keys', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Help link for API key setup in Settings -> Connectors.
				'key_placeholder'  => 'sk-or-v1-...',
			),
			'groq'         => array(
				'key'              => 'groq',
				'id'               => 'groq',
				'name'             => 'Groq',
				'description'      => __( 'Ultra-fast inference on Llama, Mixtral, and open-weight models via Groq.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://api.groq.com/openai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://console.groq.com/keys',
				'key_placeholder'  => 'gsk_...',
			),
			'deepseek'     => array(
				'key'              => 'deepseek',
				'id'               => 'deepseek',
				'name'             => 'DeepSeek',
				'description'      => __( 'DeepSeek chat and reasoning models via OpenAI-compatible API.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://api.deepseek.com/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => false,
				'credentials_url'  => 'https://platform.deepseek.com/api_keys',
				'key_placeholder'  => 'sk-...',
			),
			'together'     => array(
				'key'              => 'together',
				'id'               => 'together',
				'name'             => 'Together AI',
				'description'      => __( 'Open-source text, vision, image, and embedding models via Together AI.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://api.together.xyz/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://api.together.xyz/settings/api-keys', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Help link for API key setup in Settings -> Connectors.
				'key_placeholder'  => 'tgp_v1_...',
			),
			'fireworks'    => array(
				'key'              => 'fireworks',
				'id'               => 'fireworks',
				'name'             => 'Fireworks AI',
				'description'      => __( 'Fast serverless inference for open models via Fireworks AI.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://api.fireworks.ai/inference/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://fireworks.ai/account/api-keys',
				'key_placeholder'  => 'fw_...',
			),
			'xai'          => array(
				'key'              => 'xai',
				'id'               => 'xai',
				'name'             => 'xAI (Grok)',
				'description'      => __( 'Grok text, vision, and image models via xAI OpenAI-compatible API.', 'openbridge-ai-connector' ),
				'base_url'         => 'https://api.x.ai/v1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Preset URL registered with the WordPress AI Client.
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => 'https://console.x.ai/',
				'key_placeholder'  => 'xai-...',
			),
			'ollama'       => array(
				'key'              => 'ollama',
				'id'               => 'ollama-local',
				'name'             => 'Ollama (Local)',
				'description'      => __( 'Self-hosted local models running on Ollama.', 'openbridge-ai-connector' ),
				'base_url'         => 'http://localhost:11434/v1',
				'provider_type'    => 'server',
				'requires_api_key' => false,
				'supports_vision'  => true,
				'credentials_url'  => 'https://ollama.com',
				'key_placeholder'  => __( 'Optional for local Ollama', 'openbridge-ai-connector' ),
			),
			'lm-studio'    => array(
				'key'              => 'lm-studio',
				'id'               => 'lm-studio',
				'name'             => 'LM Studio (Local)',
				'description'      => __( 'Self-hosted local models running on LM Studio.', 'openbridge-ai-connector' ),
				'base_url'         => 'http://127.0.0.1:1234/v1',
				'provider_type'    => 'server',
				'requires_api_key' => false,
				'supports_vision'  => true,
				'credentials_url'  => 'https://lmstudio.ai',
				'key_placeholder'  => __( 'Optional for local LM Studio', 'openbridge-ai-connector' ),
			),
			'custom'       => array(
				'key'              => 'custom',
				'id'               => '',
				'name'             => '',
				'description'      => __( 'Custom OpenAI-compatible AI endpoint.', 'openbridge-ai-connector' ),
				'base_url'         => '',
				'provider_type'    => 'cloud',
				'requires_api_key' => true,
				'supports_vision'  => true,
				'credentials_url'  => '',
				'key_placeholder'  => 'sk-...',
			),
		);

		/**
		 * Filters the curated presets available in the OpenBridge endpoint editor.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, mixed>> $presets Presets keyed by slug.
		 */
		$filtered = apply_filters( 'openbridge_presets', $presets );

		return is_array( $filtered ) ? $filtered : $presets;
	}

	/**
	 * Fetch a single preset definition by key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Preset key.
	 * @return array<string, mixed>|null Preset array or null if unknown.
	 */
	public static function get( string $key ): ?array {
		$all = self::all();
		return $all[ $key ] ?? null;
	}
}
