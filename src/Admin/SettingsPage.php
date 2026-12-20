<?php
/**
 * WordPress Admin Settings Page for OpenBridge AI Connector.
 *
 * @package OpenBridgeAiConnector
 * @since   1.0.0
 */

declare(strict_types=1);

namespace OpenBridgeAiConnector\Admin;

use OpenBridgeAiConnector\Api\EndpointsController;
use OpenBridgeAiConnector\Config\EndpointStore;
use OpenBridgeAiConnector\Config\PresetCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Settings -> OpenBridge AI admin screen and enqueues native assets.
 *
 * @since 1.0.0
 */
final class SettingsPage {

	/**
	 * Admin page slug.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE_SLUG = 'openbridge-ai-connector';

	/**
	 * Hook suffix returned by `add_options_page()`.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private static string $hook_suffix = '';

	/**
	 * Register WordPress admin hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Register submenu under Settings -> OpenBridge AI.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		self::$hook_suffix = (string) add_options_page(
			__( 'OpenBridge AI — OpenAI-Compatible Endpoints', 'openbridge-ai-connector' ),
			__( 'OpenBridge AI', 'openbridge-ai-connector' ),
			'manage_options',
			self::PAGE_SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Enqueue styles and scripts strictly on the OpenBridge settings screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( '' === self::$hook_suffix || $hook !== self::$hook_suffix ) {
			return;
		}

		$active_tab = self::get_active_tab();

		wp_enqueue_style(
			'openbridge-ai-connector-admin',
			OPENBRIDGE_AI_CONNECTOR_URL . 'assets/admin.css',
			array(),
			OPENBRIDGE_AI_CONNECTOR_VERSION
		);

		if ( 'endpoints' === $active_tab ) {
			wp_enqueue_script(
				'openbridge-ai-connector-admin',
				OPENBRIDGE_AI_CONNECTOR_URL . 'assets/admin.js',
				array( 'wp-api-fetch', 'wp-i18n' ),
				OPENBRIDGE_AI_CONNECTOR_VERSION,
				true
			);

			$endpoints = array();
			foreach ( EndpointStore::all() as $config ) {
				$endpoints[] = EndpointsController::format_endpoint_for_response( $config );
			}

			wp_localize_script(
				'openbridge-ai-connector-admin',
				'openbridgeAdminData',
				array(
					'restPath'      => '/openbridge-ai-connector/v1/endpoints',
					'maxSlots'      => EndpointStore::get_max_slots(),
					'connectorsUrl' => admin_url( 'options-connectors.php' ),
					'presets'       => array_values( PresetCatalog::all() ),
					'endpoints'     => $endpoints,
				)
			);
		}

		/**
		 * Fires after OpenBridge enqueues assets on the Settings -> OpenBridge AI screen.
		 *
		 * @since 1.0.1
		 *
		 * @param string $active_tab Currently selected admin tab slug.
		 * @param string $hook       Current WordPress admin page hook suffix.
		 */
		do_action( 'openbridge_admin_enqueue_scripts', $active_tab, $hook );
	}

	/**
	 * Return registered tabs for the Settings -> OpenBridge AI screen.
	 *
	 * @since 1.0.1
	 *
	 * @return array<string, string> Map of tab slug => translated label.
	 */
	public static function get_admin_tabs(): array {
		$default_tabs = array(
			'endpoints' => __( 'Endpoints', 'openbridge-ai-connector' ),
		);

		/**
		 * Filters the tabs registered on the Settings -> OpenBridge AI screen.
		 *
		 * @since 1.0.1
		 *
		 * @param array<string, string> $tabs Map of tab slug => label.
		 */
		$filtered = apply_filters( 'openbridge_admin_tabs', $default_tabs );
		if ( ! is_array( $filtered ) || empty( $filtered ) ) {
			return $default_tabs;
		}

		$tabs = array();
		foreach ( $filtered as $slug => $label ) {
			$clean_slug = sanitize_key( (string) $slug );
			if ( '' !== $clean_slug && is_string( $label ) && '' !== $label ) {
				$tabs[ $clean_slug ] = $label;
			}
		}

		if ( ! isset( $tabs['endpoints'] ) ) {
			$tabs = array_merge( $default_tabs, $tabs );
		}

		return $tabs;
	}

	/**
	 * Return the active tab slug validated against registered tabs.
	 *
	 * @since 1.0.1
	 *
	 * @return string Active tab slug.
	 */
	public static function get_active_tab(): string {
		$tabs = self::get_admin_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation tab selection.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'endpoints';

		return isset( $tabs[ $requested ] ) ? $requested : 'endpoints';
	}

	/**
	 * Render the admin page mount container.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'openbridge-ai-connector' ) );
		}

		$tabs       = self::get_admin_tabs();
		$active_tab = self::get_active_tab();
		$max_slots  = EndpointStore::get_max_slots();
		?>
		<div class="wrap openbridge-wrap">
			<div class="openbridge-header">
				<div>
					<h1><?php esc_html_e( 'OpenBridge AI Connector', 'openbridge-ai-connector' ); ?></h1>
					<p class="openbridge-subtitle">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: maximum number of simultaneous AI endpoint slots */
								__( 'Connect up to %d simultaneous OpenAI-compatible AI providers (Token Harbor, OpenRouter, Groq, DeepSeek, Together, Ollama, LM Studio, or any custom /v1 API) directly to WordPress Connectors and the WP AI Client.', 'openbridge-ai-connector' ),
								$max_slots
							)
						);
						?>
					</p>
				</div>
				<div class="openbridge-header-actions">
					<a class="button" href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>">
						<?php esc_html_e( 'Open Settings → Connectors', 'openbridge-ai-connector' ); ?>
					</a>
					<?php if ( 'endpoints' === $active_tab ) : ?>
						<button type="button" class="button button-primary" id="openbridge-add-btn">
							<?php esc_html_e( '+ Add Endpoint', 'openbridge-ai-connector' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( count( $tabs ) > 1 ) : ?>
				<nav class="nav-tab-wrapper openbridge-nav-tabs" aria-label="<?php esc_attr_e( 'OpenBridge sections', 'openbridge-ai-connector' ); ?>">
					<?php foreach ( $tabs as $tab_slug => $tab_label ) : ?>
						<?php
						$tab_url = add_query_arg(
							array(
								'page' => self::PAGE_SLUG,
								'tab'  => $tab_slug,
							),
							admin_url( 'options-general.php' )
						);
						?>
						<a
							href="<?php echo esc_url( $tab_url ); ?>"
							class="nav-tab <?php echo $active_tab === $tab_slug ? 'nav-tab-active' : ''; ?>"
						>
							<?php echo esc_html( $tab_label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php
			if ( 'endpoints' !== $active_tab ) {
				/**
				 * Fires to render content for an extension-registered admin tab.
				 *
				 * @since 1.0.1
				 *
				 * @param string $active_tab Active tab slug.
				 */
				do_action( 'openbridge_admin_render_tab', $active_tab );
				echo '</div>';
				return;
			}
			?>

			<div id="openbridge-notice" class="openbridge-notice" role="status" aria-live="polite" hidden></div>

			<div class="openbridge-layout">
				<section class="openbridge-panel" aria-labelledby="openbridge-slots-heading">
					<div class="openbridge-panel-head">
						<h2 id="openbridge-slots-heading"><?php esc_html_e( 'Configured Endpoints', 'openbridge-ai-connector' ); ?></h2>
						<span id="openbridge-slot-counter" class="openbridge-muted"></span>
					</div>
					<div id="openbridge-endpoint-list" class="openbridge-endpoint-list">
						<p class="openbridge-muted"><?php esc_html_e( 'Loading endpoints…', 'openbridge-ai-connector' ); ?></p>
					</div>
				</section>

				<section class="openbridge-panel openbridge-editor" id="openbridge-editor-panel" aria-labelledby="openbridge-editor-heading" hidden>
					<div class="openbridge-panel-head">
						<h2 id="openbridge-editor-heading"><?php esc_html_e( 'Configure Endpoint', 'openbridge-ai-connector' ); ?></h2>
						<button type="button" class="button-link" id="openbridge-close-editor">
							<?php esc_html_e( 'Close', 'openbridge-ai-connector' ); ?>
						</button>
					</div>

					<form id="openbridge-endpoint-form" novalidate>
						<input type="hidden" id="openbridge-slot" name="slot" value="1" />

						<div class="openbridge-field">
							<label class="openbridge-label"><?php esc_html_e( 'Quick Preset', 'openbridge-ai-connector' ); ?></label>
							<div id="openbridge-presets" class="openbridge-preset-grid"></div>
						</div>

						<div class="openbridge-grid-2">
							<div class="openbridge-field">
								<label for="openbridge-name" class="openbridge-label"><?php esc_html_e( 'Display Name', 'openbridge-ai-connector' ); ?> *</label>
								<input type="text" id="openbridge-name" class="regular-text" required placeholder="Token Harbor" />
							</div>

							<div class="openbridge-field">
								<label for="openbridge-id" class="openbridge-label"><?php esc_html_e( 'Connector ID (Slug)', 'openbridge-ai-connector' ); ?> *</label>
								<input type="text" id="openbridge-id" class="regular-text code" required placeholder="token-harbor" pattern="[a-z0-9_-]+" />
								<p class="description"><?php esc_html_e( 'Lowercase letters, numbers, hyphens, underscores. Used by WP AI Client & env var naming.', 'openbridge-ai-connector' ); ?></p>
							</div>
						</div>

						<div class="openbridge-field">
							<label for="openbridge-base-url" class="openbridge-label"><?php esc_html_e( 'API Base URL', 'openbridge-ai-connector' ); ?> *</label>
							<input type="url" id="openbridge-base-url" class="large-text code" required placeholder="https://tokenharbor.ai/v1" />
							<p class="description"><?php esc_html_e( 'Include /v1 (no trailing slash). Cloud endpoints must use https://; local servers may use http://.', 'openbridge-ai-connector' ); ?></p>
						</div>

						<div class="openbridge-grid-2">
							<div class="openbridge-field">
								<label for="openbridge-provider-type" class="openbridge-label"><?php esc_html_e( 'Endpoint Type', 'openbridge-ai-connector' ); ?></label>
								<select id="openbridge-provider-type">
									<option value="cloud"><?php esc_html_e( 'Cloud API (HTTPS required)', 'openbridge-ai-connector' ); ?></option>
									<option value="server"><?php esc_html_e( 'Local / Self-Hosted Server (HTTP allowed)', 'openbridge-ai-connector' ); ?></option>
								</select>
							</div>

							<div class="openbridge-field">
								<label for="openbridge-credentials-url" class="openbridge-label"><?php esc_html_e( 'API Keys Help URL (Optional)', 'openbridge-ai-connector' ); ?></label>
								<input type="url" id="openbridge-credentials-url" class="regular-text code" placeholder="https://tokenharbor.ai" />
							</div>
						</div>

						<div class="openbridge-field">
							<label for="openbridge-description" class="openbridge-label"><?php esc_html_e( 'Description', 'openbridge-ai-connector' ); ?></label>
							<input type="text" id="openbridge-description" class="large-text" placeholder="<?php esc_attr_e( 'Shown under the connector title in Settings → Connectors.', 'openbridge-ai-connector' ); ?>" />
						</div>

						<div class="openbridge-field openbridge-checkboxes">
							<label>
								<input type="checkbox" id="openbridge-requires-api-key" checked />
								<?php esc_html_e( 'Requires API key (uncheck for keyless local Ollama / LM Studio)', 'openbridge-ai-connector' ); ?>
							</label>
							<label>
								<input type="checkbox" id="openbridge-supports-vision" checked />
								<?php esc_html_e( 'Advertise Vision (image input) capability on chat models', 'openbridge-ai-connector' ); ?>
							</label>
							<label>
								<input type="checkbox" id="openbridge-enabled" checked />
								<?php esc_html_e( 'Enabled (register in WordPress Connectors & AI Client)', 'openbridge-ai-connector' ); ?>
							</label>
						</div>

						<div class="openbridge-field openbridge-credentials-box" id="openbridge-api-key-wrap">
							<div class="openbridge-credentials-head">
								<strong><?php esc_html_e( 'API Credentials (Managed by WordPress Core)', 'openbridge-ai-connector' ); ?></strong>
								<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>">
									<?php esc_html_e( 'Manage API Key in Settings → Connectors', 'openbridge-ai-connector' ); ?>
								</a>
							</div>
							<p class="description" id="openbridge-api-key-help">
								<?php esc_html_e( 'Save this endpoint first, then enter and manage its API key natively in Settings → Connectors (or via its {CONNECTOR_ID}_API_KEY environment variable / PHP constant). OpenBridge never reads or stores raw connector API keys.', 'openbridge-ai-connector' ); ?>
							</p>
							<div class="openbridge-test-key-wrap">
								<label for="openbridge-test-api-key" class="openbridge-label"><?php esc_html_e( 'One-Time Test API Key (Optional — Never Saved)', 'openbridge-ai-connector' ); ?></label>
								<input type="password" id="openbridge-test-api-key" class="regular-text code" autocomplete="off" placeholder="thk_live_..." />
								<p class="description">
									<?php esc_html_e( 'Leave blank to test an already-connected endpoint through the WordPress AI Client, or paste a temporary key to test a new URL before saving.', 'openbridge-ai-connector' ); ?>
								</p>
							</div>
						</div>

						<details class="openbridge-advanced" id="openbridge-models-details">
							<summary><?php esc_html_e( 'Allowed / Pinned Model IDs (Restrict WordPress to specific models or fallback if /v1/models is unavailable)', 'openbridge-ai-connector' ); ?></summary>
							<div class="openbridge-advanced-body">
								<p class="description" style="margin-top:0;margin-bottom:12px;">
									<?php esc_html_e( 'When filled, WordPress will ONLY expose those models for that capability (in the order listed) — ideal for Token Harbor Passes or controlling which models AI Workspace can call. Leave blank to auto-discover all models from /v1/models.', 'openbridge-ai-connector' ); ?>
								</p>
								<div class="openbridge-field">
									<label for="openbridge-manual-text" class="openbridge-label"><?php esc_html_e( 'Allowed Text / Chat Model IDs (comma or newline separated)', 'openbridge-ai-connector' ); ?></label>
									<textarea id="openbridge-manual-text" rows="2" class="large-text code" placeholder="deepseek-v4-flash, gpt-4o-mini"></textarea>
								</div>
								<div class="openbridge-field">
									<label for="openbridge-manual-image" class="openbridge-label"><?php esc_html_e( 'Allowed Image Generation Model IDs', 'openbridge-ai-connector' ); ?></label>
									<textarea id="openbridge-manual-image" rows="2" class="large-text code" placeholder="gpt-image-1, flux-schnell"></textarea>
								</div>
								<div class="openbridge-field">
									<label for="openbridge-manual-embedding" class="openbridge-label"><?php esc_html_e( 'Allowed Embedding Model IDs', 'openbridge-ai-connector' ); ?></label>
									<textarea id="openbridge-manual-embedding" rows="2" class="large-text code" placeholder="text-embedding-3-small, nomic-embed-text"></textarea>
								</div>
							</div>
						</details>

						<?php
						/**
						 * Fires inside the endpoint editor form after built-in fields.
						 *
						 * @since 1.0.1
						 */
						do_action( 'openbridge_endpoint_editor_after_fields' );
						?>

						<div id="openbridge-test-result" class="openbridge-test-result" hidden></div>

						<div class="openbridge-form-actions">
							<button type="button" class="button" id="openbridge-test-btn">
								<?php esc_html_e( 'Test Connection & Fetch Models', 'openbridge-ai-connector' ); ?>
							</button>
							<button type="submit" class="button button-primary" id="openbridge-save-btn">
								<?php esc_html_e( 'Save Endpoint', 'openbridge-ai-connector' ); ?>
							</button>
						</div>
					</form>
				</section>
			</div>
		</div>
		<?php
	}
}
