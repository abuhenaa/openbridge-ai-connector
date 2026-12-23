=== OpenBridge — Connector for OpenAI-Compatible AI ===
Contributors: codexa
Tags: connector, ai, openai-compatible, llm, ollama
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect up to 5 OpenAI-compatible AI endpoints (OpenRouter, Ollama, Groq, DeepSeek, LM Studio, Token Harbor, or custom APIs) to WordPress.

== Description ==

**OpenBridge** is a WordPress 7.0+ AI Client provider plugin (`AbstractApiProvider`) that registers up to **5 simultaneous OpenAI-compatible AI endpoints** directly into WordPress Core's **`WordPress\AiClient`** and **Settings → Connectors** screen.

Mix cloud AI gateways and self-hosted local servers (such as Ollama or LM Studio) on the same site without writing code.

= Key Features =

* **5 Simultaneous Endpoints:** Register OpenRouter, Ollama, Groq, DeepSeek, LM Studio, Token Harbor, Together AI, Fireworks AI, xAI, or any custom `/v1` API side by side.
* **One-Click Provider Presets:** Pre-filled endpoint templates in **Settings → OpenBridge AI** so administrators do not need to manually look up `/v1` base URLs.
* **Native WordPress 7.0 Connectors Credential Ownership:** API keys are stored, masked, validated, and injected exclusively by WordPress Core in **Settings → Connectors** (including environment variable and `wp-config.php` constant support). OpenBridge never reads or stores raw connector API keys.
* **Full AI Client Capabilities:**
  * Text & Chat generation (`/chat/completions`) including Vision (image input), system instructions, JSON schema outputs, and tool/function calling.
  * Image generation (`/images/generations`).
  * Embeddings (`/embeddings`).
* **Live Connection Test & Click-to-Pin Models:** Test connectivity and pin specific allowed models per capability (text, image, or embedding).
* **SSRF-Safe Local Server Support:** Cloud endpoints require HTTPS; explicitly configured local/self-hosted server endpoints are allowlisted strictly by exact scheme, host, and port.

= Going Further with OpenBridge Pro =

Running AI in production or across client sites? **[OpenBridge Pro](https://openbridge-pro.vercel.app/?utm_source=wporg&utm_medium=readme&utm_campaign=openbridge_pro)** is an optional paid add-on that plugs directly into **Settings → OpenBridge AI** with full gateway controls:

* **20 Simultaneous Endpoint Slots & 16 Presets:** Expand from 5 to 20 slots and unlock enterprise presets for Azure AI Foundry, Cloudflare AI Gateway, LiteLLM Proxy, Mistral, Perplexity, and Cerebras.
* **Local Token Usage Ledger & Spend Caps:** Track tokens, latency, HTTP status, and estimated USD cost in your own MySQL database (zero prompt text stored), export CSVs, edit per-1M token model rates, and enforce daily or monthly hard caps with email alerts.
* **Automatic 3-Step Failover & Circuit Breaker:** Automatically retry failed requests (`429`, `5xx`, timeouts, or optional `402`) across up to 3 backup slots with a 60-second cooldown.
* **Custom Headers, Query Params & Defaults:** Inject gateway auth headers, Azure `api-version` query parameters, and default temperature/max tokens per endpoint.
* **WordPress Role Access & Model Quotas:** Allowlist specific slots and wildcard model patterns per WordPress role.
* **Sanitized JSON Config Portability:** Export and import endpoints, spend caps, pricing tables, and role rules between staging and production with zero secrets leaked, plus one-click slot cloning and automatic log pruning.

[Explore OpenBridge Pro plans & live screenshots →](https://openbridge-pro.vercel.app/?utm_source=wporg&utm_medium=readme&utm_campaign=openbridge_pro_footer#pricing)

== External services ==

This plugin acts as an AI Provider bridge for the WordPress 7.0 AI Client and connects to external (or self-hosted) OpenAI-compatible API endpoints **only when explicitly configured and enabled by a site administrator** under **Settings → OpenBridge AI**. No data is transmitted to any external service by default upon activation.

**What data is sent and when:**
* When an administrator clicks **Test Connection & Fetch Models** or when WordPress discovers available models, a `GET /models` request (with the connector's authorization header, if required) is sent to the configured endpoint Base URL.
* When WordPress Core or another plugin invokes a configured OpenBridge provider through the WordPress AI Client (`wp_ai_client_prompt()`, image generation, or embeddings), the request payload (prompts, system instructions, conversation history, optional image inputs, model ID, and generation parameters) is sent to the configured endpoint Base URL.

Below are the optional one-click third-party service presets included in the plugin, along with their Terms of Service and Privacy Policy links:

* **Token Harbor** (`https://tokenharbor.ai/v1`) — Unified multi-model AI gateway for text, vision, image, and embedding requests. Provided by TH TECHNOLOGY PTE. LTD.: [Terms of Service](https://tokenharbor.ai/terms), [Privacy Policy](https://tokenharbor.ai/privacy).
* **OpenRouter** (`https://openrouter.ai/api/v1`) — Unified API router for accessing multiple AI models. Provided by OpenRouter, Inc.: [Terms of Service](https://openrouter.ai/terms), [Privacy Policy](https://openrouter.ai/privacy).
* **Groq** (`https://api.groq.com/openai/v1`) — High-speed inference API for open-weight language models. Provided by Groq, Inc.: [Terms of Use](https://groq.com/terms-of-use), [Privacy Policy](https://groq.com/privacy-policy).
* **DeepSeek** (`https://api.deepseek.com/v1`) — OpenAI-compatible API for DeepSeek chat and reasoning models. Provided by Hangzhou DeepSeek Artificial Intelligence Co., Ltd.: [Terms of Service](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html), [Privacy Policy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html).
* **Together AI** (`https://api.together.xyz/v1`) — Inference API for open-source text, vision, image, and embedding models. Provided by Together Computer, Inc.: [Terms of Service](https://www.together.ai/terms-of-service), [Privacy Policy](https://www.together.ai/privacy).
* **Fireworks AI** (`https://api.fireworks.ai/inference/v1`) — Serverless inference API for open AI models. Provided by Fireworks AI, Inc.: [Terms of Service](https://fireworks.ai/terms-of-service), [Privacy Policy](https://fireworks.ai/privacy-policy).
* **xAI (Grok)** (`https://api.x.ai/v1`) — OpenAI-compatible API for Grok text, vision, and image models. Provided by xAI: [Terms of Service](https://x.ai/legal/terms-of-service), [Privacy Policy](https://x.ai/legal/privacy-policy).
* **Local / Self-Hosted Servers (Ollama, LM Studio) & Custom Endpoints** — Connects exclusively to the administrator-specified local or custom Base URL. Data handling is governed by the terms and privacy policy of that server or provider.

== Installation ==

1. Upload the `openbridge-ai-connector` folder to `/wp-content/plugins/` or install it directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WordPress 7.0+ and PHP 8.1+).
3. Go to **Settings → OpenBridge AI** and click **+ Add Endpoint**.
4. Pick a preset (such as **OpenRouter**, **Ollama**, **Groq**, **DeepSeek**, or **Token Harbor**) or enter any custom `/v1` Base URL, then click **Save Endpoint**.
5. For endpoints that require an API key, open **Settings → Connectors**, locate your new endpoint card, and save your API key there.
6. Return to **Settings → OpenBridge AI** anytime to test the live connection or pin specific allowed models. Your endpoint is now ready for the official WordPress **AI** plugin and any plugin using `wp_ai_client_prompt()`.

== Frequently Asked Questions ==

= Why use OpenBridge instead of separate single-provider connector plugins? =

Instead of installing and maintaining a separate plugin for each API, OpenBridge manages up to 5 cloud gateways and local servers (OpenRouter, Ollama, Groq, DeepSeek, LM Studio, Token Harbor, Together AI, Fireworks AI, xAI, or custom `/v1` APIs) from one native WordPress screen — with live connection testing, clickable model pinning, and strict WordPress Core credential ownership.

= Can I connect multiple AI providers at the same time? =

Yes. OpenBridge supports up to 5 simultaneous, independently configured OpenAI-compatible endpoints. Each enabled endpoint registers as its own connector in **Settings → Connectors**.

= Where are my API keys stored? =

API keys are entered, stored, masked, and managed natively by WordPress Core under **Settings → Connectors** (or via WordPress's `{CONNECTOR_ID}_API_KEY` environment variable / `wp-config.php` constant convention, such as `TOKEN_HARBOR_API_KEY`). OpenBridge never reads or stores raw API keys directly.

= Does this work with local Ollama or LM Studio without an API key? =

Yes. Pick the **Ollama (Local)** or **LM Studio (Local)** preset (or set Endpoint Type to **Local / Self-Hosted Server** and uncheck **Requires API key**). OpenBridge safely allowlists only that exact local host and port for WordPress HTTP requests.

= What if I want to restrict WordPress to specific models (or my endpoint omits /v1/models)? =

Open the **Allowed / Pinned Model IDs** section in the endpoint editor and enter your allowed text, image, or embedding model IDs (or click discovered model chips after running **Test Connection & Fetch Models**).

== Screenshots ==

1. OpenBridge AI endpoint manager with one-click presets for Token Harbor, OpenRouter, Groq, DeepSeek, Ollama, and custom APIs.
2. Endpoint configuration with live connection test and clickable discovered model chips.
3. Native WordPress 7.0 Settings → Connectors screen managing API keys securely.
4. Using an OpenBridge-connected model inside the WordPress AI Workspace.

== Changelog ==

= 1.0.2 =
* Added an informational Pro Features tab under Settings → OpenBridge AI (hidden automatically when OpenBridge Pro is active).
* Updated provider ordering, FAQ, and documentation links in readme.txt.

= 1.0.1 =
* Added neutral admin UI extension hooks (`openbridge_admin_tabs`, `openbridge_admin_render_tab`, `openbridge_admin_enqueue_scripts`, `openbridge_endpoint_editor_after_fields`) and dynamic slot count display.

= 1.0.0 =
* Initial release with 5 simultaneous OpenAI-compatible provider slots, 10 built-in presets, live connection testing, Text/Vision, Image Generation, Embeddings, and native WordPress 7.0 Connectors integration.
