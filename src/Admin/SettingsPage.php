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
	 * Pro Features tab slug (shown only when OpenBridge Pro is inactive).
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const PRO_TAB_SLUG = 'pro-features';

	/**
	 * Base URL for OpenBridge Pro landing page.
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const PRO_URL = 'https://openbridge-pro.vercel.app/';

	/**
	 * Whether OpenBridge Pro is currently active.
	 *
	 * @since 1.0.2
	 *
	 * @return bool
	 */
	public static function is_pro_active(): bool {
		return defined( 'OPENBRIDGE_PRO_VERSION' );
	}

	/**
	 * Build a UTM-tagged URL to the OpenBridge Pro landing page.
	 *
	 * @since 1.0.2
	 *
	 * @param string $medium   UTM medium value.
	 * @param string $content  Optional UTM content value.
	 * @param string $fragment Optional URL fragment (without leading #).
	 * @return string
	 */
	private static function get_pro_url( string $medium, string $content = '', string $fragment = '' ): string {
		$args = array(
			'utm_source'   => 'wp_plugin',
			'utm_medium'   => $medium,
			'utm_campaign' => 'openbridge_pro',
		);
		if ( '' !== $content ) {
			$args['utm_content'] = $content;
		}

		$url = add_query_arg( $args, self::PRO_URL );
		if ( '' !== $fragment ) {
			$url .= '#' . ltrim( $fragment, '#' );
		}

		return $url;
	}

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

		if ( ! self::is_pro_active() ) {
			$default_tabs[ self::PRO_TAB_SLUG ] = __( 'Pro Features', 'openbridge-ai-connector' );
		}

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
			$tabs = array_merge(
				array( 'endpoints' => __( 'Endpoints', 'openbridge-ai-connector' ) ),
				$tabs
			);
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
								__( 'Connect up to %d simultaneous OpenAI-compatible AI providers (OpenRouter, Ollama, Groq, DeepSeek, LM Studio, Token Harbor, Together, or any custom /v1 API) directly to WordPress Connectors and the WP AI Client.', 'openbridge-ai-connector' ),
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
							class="nav-tab <?php echo $active_tab === $tab_slug ? 'nav-tab-active' : ''; ?><?php echo self::PRO_TAB_SLUG === $tab_slug ? ' openbridge-nav-tab-pro' : ''; ?>"
						>
							<?php echo esc_html( $tab_label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php
			if ( self::PRO_TAB_SLUG === $active_tab && ! self::is_pro_active() ) {
				self::render_pro_features_tab();
				echo '</div>';
				return;
			}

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

			<?php if ( ! self::is_pro_active() ) : ?>
				<?php
				$pro_tab_url = add_query_arg(
					array(
						'page' => self::PAGE_SLUG,
						'tab'  => self::PRO_TAB_SLUG,
					),
					admin_url( 'options-general.php' )
				);
				?>
				<p class="openbridge-pro-footnote">
					<?php esc_html_e( 'Running AI in production or across client sites? Need hard spend caps, zero-prompt token cost logs, automatic 3-step failover, or role quotas?', 'openbridge-ai-connector' ); ?>
					<a href="<?php echo esc_url( $pro_tab_url ); ?>">
						<?php esc_html_e( 'Explore OpenBridge Pro features →', 'openbridge-ai-connector' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the informational Pro Features tab when OpenBridge Pro is not active.
	 *
	 * Keeps all Free features unlocked with zero nagging; provides a detailed breakdown
	 * of Pro governance modules, Free vs. Pro comparison, and direct pricing links.
	 *
	 * @since 1.0.2
	 *
	 * @return void
	 */
	private static function render_pro_features_tab(): void {
		$modules = array(
			array(
				'badge'   => __( 'Cost Control', 'openbridge-ai-connector' ),
				'title'   => __( 'Spend Caps & Email Alerts', 'openbridge-ai-connector' ),
				'summary' => __( 'Stop runaway prompt loops or heavy editor usage before they turn into a surprise API bill.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Daily and monthly caps by USD, total tokens, or request count', 'openbridge-ai-connector' ),
					__( 'Scope limits per site, per AI provider, or per WordPress role', 'openbridge-ai-connector' ),
					__( 'Hard Block requests or send throttled Soft Warn email alerts', 'openbridge-ai-connector' ),
				),
			),
			array(
				'badge'   => __( 'GDPR-Safe', 'openbridge-ai-connector' ),
				'title'   => __( 'Local Token Usage Ledger & Pricing', 'openbridge-ai-connector' ),
				'summary' => __( 'Track requests, tokens, latency, and estimated USD cost in your own MySQL database — zero prompt text stored.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Stores metadata only (never prompts or AI responses)', 'openbridge-ai-connector' ),
					__( 'Editable USD-per-1M-token pricing table for any model pattern', 'openbridge-ai-connector' ),
					__( 'One-click CSV export and automatic scheduled log pruning', 'openbridge-ai-connector' ),
				),
			),
			array(
				'badge'   => __( 'Resilience', 'openbridge-ai-connector' ),
				'title'   => __( 'Automatic 3-Step Failover & Circuit Breaker', 'openbridge-ai-connector' ),
				'summary' => __( 'Keep live WordPress AI features running when an upstream provider rate-limits or goes down.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Chain up to 3 ordered backup endpoint slots per provider', 'openbridge-ai-connector' ),
					__( 'Optional model ID override on each fallback slot', 'openbridge-ai-connector' ),
					__( 'Trips on timeouts, HTTP 429, 5xx (or optional 402) with 60s cooldown', 'openbridge-ai-connector' ),
				),
			),
			array(
				'badge'   => __( 'Enterprise Gateways', 'openbridge-ai-connector' ),
				'title'   => __( '20 Endpoint Slots & 16 Presets', 'openbridge-ai-connector' ),
				'summary' => __( 'Expand from 5 to 20 simultaneous endpoints and unlock 6 ready-made enterprise gateway templates.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Azure AI Foundry, Cloudflare AI Gateway & LiteLLM Proxy', 'openbridge-ai-connector' ),
					__( 'Mistral AI, Perplexity (Sonar) & Cerebras presets', 'openbridge-ai-connector' ),
					__( 'Includes all 10 Free presets for cloud and local servers', 'openbridge-ai-connector' ),
				),
			),
			array(
				'badge'   => __( 'Routing Rules', 'openbridge-ai-connector' ),
				'title'   => __( 'Custom Headers, Query Params & Defaults', 'openbridge-ai-connector' ),
				'summary' => __( 'Connect enterprise proxies and enforce consistent generation settings without touching plugin code.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Inject custom HTTP headers with sensitive-value masking', 'openbridge-ai-connector' ),
					__( 'Append URL query parameters (such as Azure api-version)', 'openbridge-ai-connector' ),
					__( 'Set non-destructive default temperature, max_tokens & top_p', 'openbridge-ai-connector' ),
				),
			),
			array(
				'badge'   => __( 'Teams & Agencies', 'openbridge-ai-connector' ),
				'title'   => __( 'Role Access & Sanitized JSON Sync', 'openbridge-ai-connector' ),
				'summary' => __( 'Standardize AI permissions across user roles and replicate setups from staging to production safely.', 'openbridge-ai-connector' ),
				'points'  => array(
					__( 'Allowlist slots and wildcard model patterns per WordPress role', 'openbridge-ai-connector' ),
					__( 'Dry-run validated JSON import/export with zero API keys leaked', 'openbridge-ai-connector' ),
					__( 'One-click slot cloning for fast multi-endpoint configuration', 'openbridge-ai-connector' ),
				),
			),
		);

		$comparison = array(
			array( __( 'Simultaneous AI endpoint slots', 'openbridge-ai-connector' ), __( '5 slots', 'openbridge-ai-connector' ), __( '20 slots', 'openbridge-ai-connector' ) ),
			array( __( 'One-click provider presets', 'openbridge-ai-connector' ), __( '10 presets', 'openbridge-ai-connector' ), __( '16 presets (incl. Azure, Cloudflare, LiteLLM)', 'openbridge-ai-connector' ) ),
			array( __( 'Native WP 7.0 Connectors key ownership', 'openbridge-ai-connector' ), '✓', '✓' ),
			array( __( 'Text, Vision, Image & Embeddings + Model pinning', 'openbridge-ai-connector' ), '✓', '✓' ),
			array( __( 'SSRF-safe local Ollama / LM Studio support', 'openbridge-ai-connector' ), '✓', '✓' ),
			array( __( 'Local zero-prompt token usage ledger & CSV export', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Editable USD-per-1M-token pricing table', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Daily / monthly spend caps & email alerts', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Automatic 3-step failover & circuit breaker', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Custom HTTP headers, query params & body defaults', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Role-based slot & wildcard model allowlists', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Sanitized JSON import/export & one-click slot cloning', 'openbridge-ai-connector' ), '—', '✓' ),
			array( __( 'Automatic plugin updates & priority support', 'openbridge-ai-connector' ), __( 'WP.org', 'openbridge-ai-connector' ), __( 'Freemius', 'openbridge-ai-connector' ) ),
		);

		$plans = array(
			array(
				'key'      => 'personal',
				'name'     => __( 'Personal', 'openbridge-ai-connector' ),
				'price'    => '$29.99',
				'unit'     => __( '/ year · 1 site', 'openbridge-ai-connector' ),
				'lifetime' => __( 'or $89.99 one-time', 'openbridge-ai-connector' ),
				'desc'     => __( 'For a single production WordPress 7.0 site.', 'openbridge-ai-connector' ),
				'featured' => false,
			),
			array(
				'key'      => 'business',
				'name'     => __( 'Business', 'openbridge-ai-connector' ),
				'price'    => '$69.99',
				'unit'     => __( '/ year · 5 sites', 'openbridge-ai-connector' ),
				'lifetime' => __( 'or $199.99 one-time', 'openbridge-ai-connector' ),
				'desc'     => __( 'For freelancers and teams running client sites.', 'openbridge-ai-connector' ),
				'featured' => true,
			),
			array(
				'key'      => 'agency',
				'name'     => __( 'Agency', 'openbridge-ai-connector' ),
				'price'    => '$199.99',
				'unit'     => __( '/ year · 50 sites', 'openbridge-ai-connector' ),
				'lifetime' => __( 'or $499.99 Founding LTD', 'openbridge-ai-connector' ),
				'desc'     => __( 'For agencies standardizing AI across client fleets.', 'openbridge-ai-connector' ),
				'featured' => false,
			),
		);
		?>
		<div class="openbridge-pro-page">
			<section class="openbridge-pro-hero" aria-labelledby="openbridge-pro-hero-title">
				<div class="openbridge-pro-hero-copy">
					<span class="openbridge-pro-eyebrow"><?php esc_html_e( 'OpenBridge Pro Add-On', 'openbridge-ai-connector' ); ?></span>
					<h2 id="openbridge-pro-hero-title"><?php esc_html_e( 'Production AI Guardrails & Cost Control for WordPress 7.0', 'openbridge-ai-connector' ); ?></h2>
					<p>
						<?php esc_html_e( 'Your free endpoints keep working seamlessly. Add OpenBridge Pro to cap surprise API bills, survive provider 429/5xx outages, lock down model access by WordPress role, and keep GDPR-safe token logs without storing prompt text.', 'openbridge-ai-connector' ); ?>
					</p>
					<div class="openbridge-pro-hero-actions">
						<a class="button button-primary button-hero" href="<?php echo esc_url( self::get_pro_url( 'admin_pro_tab', 'hero_primary', 'pricing' ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Get OpenBridge Pro →', 'openbridge-ai-connector' ); ?>
						</a>
						<a class="button button-hero openbridge-pro-btn-ghost" href="<?php echo esc_url( self::get_pro_url( 'admin_pro_tab', 'hero_screenshots' ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'View Live Screenshots', 'openbridge-ai-connector' ); ?>
						</a>
					</div>
					<p class="openbridge-pro-trust">
						<?php esc_html_e( 'From $29.99/year · 14-day money-back guarantee · Unlimited localhost & staging · Zero secrets stored', 'openbridge-ai-connector' ); ?>
					</p>
				</div>
				<div class="openbridge-pro-hero-stats" aria-label="<?php esc_attr_e( 'Pro highlights', 'openbridge-ai-connector' ); ?>">
					<div><strong>20</strong><span><?php esc_html_e( 'Endpoint slots', 'openbridge-ai-connector' ); ?></span></div>
					<div><strong>16</strong><span><?php esc_html_e( 'Provider presets', 'openbridge-ai-connector' ); ?></span></div>
					<div><strong>3-step</strong><span><?php esc_html_e( 'Auto failover', 'openbridge-ai-connector' ); ?></span></div>
					<div><strong>0 B</strong><span><?php esc_html_e( 'Prompts stored', 'openbridge-ai-connector' ); ?></span></div>
				</div>
			</section>

			<section class="openbridge-panel openbridge-pro-section" aria-labelledby="openbridge-pro-modules-heading">
				<div class="openbridge-panel-head">
					<h2 id="openbridge-pro-modules-heading"><?php esc_html_e( 'Everything Included in OpenBridge Pro', 'openbridge-ai-connector' ); ?></h2>
					<span class="openbridge-muted"><?php esc_html_e( 'Every module is included in all plans — no feature gating by tier', 'openbridge-ai-connector' ); ?></span>
				</div>
				<div class="openbridge-pro-grid">
					<?php foreach ( $modules as $module ) : ?>
						<article class="openbridge-pro-card">
							<span class="openbridge-badge is-slot"><?php echo esc_html( $module['badge'] ); ?></span>
							<h3><?php echo esc_html( $module['title'] ); ?></h3>
							<p class="openbridge-pro-card-summary"><?php echo esc_html( $module['summary'] ); ?></p>
							<ul class="openbridge-pro-checks">
								<?php foreach ( $module['points'] as $point ) : ?>
									<li><?php echo esc_html( $point ); ?></li>
								<?php endforeach; ?>
							</ul>
						</article>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="openbridge-panel openbridge-pro-section" aria-labelledby="openbridge-pro-compare-heading">
				<div class="openbridge-panel-head">
					<h2 id="openbridge-pro-compare-heading"><?php esc_html_e( 'Free vs. OpenBridge Pro', 'openbridge-ai-connector' ); ?></h2>
					<span class="openbridge-muted"><?php esc_html_e( 'Plug-in add-on — keeps your existing endpoints & Core API keys intact', 'openbridge-ai-connector' ); ?></span>
				</div>
				<div class="openbridge-pro-table-wrap">
					<table class="widefat striped openbridge-pro-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Capability', 'openbridge-ai-connector' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Free (Installed)', 'openbridge-ai-connector' ); ?></th>
								<th scope="col"><?php esc_html_e( 'OpenBridge Pro', 'openbridge-ai-connector' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $comparison as $row ) : ?>
								<tr>
									<td><?php echo esc_html( $row[0] ); ?></td>
									<td class="<?php echo '—' === $row[1] ? 'openbridge-pro-cell-no' : 'openbridge-pro-cell-val'; ?>"><?php echo esc_html( $row[1] ); ?></td>
									<td class="openbridge-pro-cell-pro"><?php echo esc_html( $row[2] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<section class="openbridge-panel openbridge-pro-section" aria-labelledby="openbridge-pro-pricing-heading">
				<div class="openbridge-panel-head">
					<h2 id="openbridge-pro-pricing-heading"><?php esc_html_e( 'Simple, Transparent Pricing', 'openbridge-ai-connector' ); ?></h2>
					<span class="openbridge-muted"><?php esc_html_e( 'Annual & Lifetime options · VAT invoicing & checkout via Freemius', 'openbridge-ai-connector' ); ?></span>
				</div>
				<div class="openbridge-pro-plans">
					<?php foreach ( $plans as $plan ) : ?>
						<article class="openbridge-pro-plan <?php echo $plan['featured'] ? 'is-featured' : ''; ?>">
							<div class="openbridge-pro-plan-head">
								<h3><?php echo esc_html( $plan['name'] ); ?></h3>
								<?php if ( $plan['featured'] ) : ?>
									<span class="openbridge-badge is-ready"><?php esc_html_e( 'Most Popular', 'openbridge-ai-connector' ); ?></span>
								<?php endif; ?>
							</div>
							<p class="openbridge-muted"><?php echo esc_html( $plan['desc'] ); ?></p>
							<div class="openbridge-pro-price">
								<strong><?php echo esc_html( $plan['price'] ); ?></strong>
								<span><?php echo esc_html( $plan['unit'] ); ?></span>
							</div>
							<p class="openbridge-pro-lifetime"><?php echo esc_html( $plan['lifetime'] ); ?></p>
							<a
								class="button <?php echo $plan['featured'] ? 'button-primary' : 'button-secondary'; ?> openbridge-pro-plan-btn"
								href="<?php echo esc_url( self::get_pro_url( 'admin_pro_tab', 'plan_' . $plan['key'], 'pricing' ) ); ?>"
								target="_blank"
								rel="noopener noreferrer"
							>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: plan name */
										__( 'Choose %s', 'openbridge-ai-connector' ),
										$plan['name']
									)
								);
								?>
							</a>
						</article>
					<?php endforeach; ?>
				</div>
				<p class="openbridge-pro-guarantee">
					<strong><?php esc_html_e( 'Risk-free upgrade:', 'openbridge-ai-connector' ); ?></strong>
					<?php esc_html_e( 'One runaway prompt loop can cost more than a full year of OpenBridge Pro. Every initial purchase includes a 14-day money-back guarantee handled by Freemius.', 'openbridge-ai-connector' ); ?>
				</p>
			</section>
		</div>
		<?php
	}
}
