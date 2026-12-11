<?php
/**
 * Plugin Name:       OpenBridge — Connector for OpenAI-Compatible AI
 * Plugin URI:        https://wordpress.org/plugins/openbridge-ai-connector/
 * Description:       Connect up to 5 simultaneous OpenAI-compatible AI endpoints (Token Harbor, OpenRouter, Groq, DeepSeek, Together AI, Ollama, LM Studio, or any custom /v1 API) to WordPress Connectors and the WP AI Client.
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Version:           1.0.0
 * Author:            Abu Hena
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openbridge-ai-connector
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

use OpenBridgeAiConnector\Admin\SettingsPage;
use OpenBridgeAiConnector\Api\EndpointsController;
use OpenBridgeAiConnector\Http\LocalHostGuard;
use OpenBridgeAiConnector\Provider\ProviderRegistrar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPENBRIDGE_AI_CONNECTOR_VERSION', '1.0.0' );
define( 'OPENBRIDGE_AI_CONNECTOR_FILE', __FILE__ );
define( 'OPENBRIDGE_AI_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPENBRIDGE_AI_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );

require_once OPENBRIDGE_AI_CONNECTOR_DIR . 'src/autoload.php';

/**
 * Bootstrap OpenBridge AI Connector hooks.
 *
 * @since 1.0.0
 *
 * @return void
 */
function openbridge_ai_connector_bootstrap(): void {
	LocalHostGuard::register();
	SettingsPage::register();

	add_action( 'init', 'openbridge_ai_connector_register_providers', 5 );
	add_action( 'rest_api_init', 'openbridge_ai_connector_register_rest_routes' );
	add_filter(
		'plugin_action_links_' . plugin_basename( OPENBRIDGE_AI_CONNECTOR_FILE ),
		'openbridge_ai_connector_plugin_action_links'
	);
}
add_action( 'plugins_loaded', 'openbridge_ai_connector_bootstrap' );

/**
 * Register enabled OpenBridge endpoint slots with WordPress 7.0's AI Client.
 *
 * Runs at `init` priority 5 so WordPress core's `_wp_connectors_init()` and
 * `_wp_register_default_connector_settings()` auto-discover each provider.
 *
 * @since 1.0.0
 *
 * @return void
 */
function openbridge_ai_connector_register_providers(): void {
	ProviderRegistrar::register_all();
}

/**
 * Register OpenBridge admin REST routes.
 *
 * @since 1.0.0
 *
 * @return void
 */
function openbridge_ai_connector_register_rest_routes(): void {
	$controller = new EndpointsController();
	$controller->register_routes();
}

/**
 * Add quick action links on the Plugins screen.
 *
 * @since 1.0.0
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function openbridge_ai_connector_plugin_action_links( array $links ): array {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'options-general.php?page=' . SettingsPage::PAGE_SLUG ) ),
		esc_html__( 'Configure Endpoints', 'openbridge-ai-connector' )
	);

	array_unshift( $links, $settings_link );
	return $links;
}
