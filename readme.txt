=== OpenBridge — Connector for OpenAI-Compatible AI ===
Contributors: abuhenaa
Tags: connector, ai, openai-compatible, llm, ollama
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect up to 5 simultaneous OpenAI-compatible AI endpoints (Token Harbor, OpenRouter, Groq, DeepSeek, Ollama, LM Studio, or custom APIs) to WordPress Connectors.

== Description ==

**OpenBridge** connects any OpenAI-compatible AI API directly into WordPress 7.0's native **Settings → Connectors** screen and the **WordPress AI Client** (`WordPress\AiClient`).

Configure **up to 5 simultaneous endpoints** — mix cloud AI gateways and self-hosted local servers on the same site without writing code.

= Key Features =

* **5 Simultaneous Endpoints:** Run Token Harbor, OpenRouter, Groq, DeepSeek, Ollama, LM Studio, or any custom `/v1` API side by side.
* **One-Click Provider Presets:** Pre-filled templates for Token Harbor, OpenRouter, Groq, DeepSeek, Together AI, Fireworks AI, xAI (Grok), Ollama (Local), LM Studio (Local), and Custom endpoints.
* **Native WordPress 7.0 Connectors Sync:** API keys are stored in WordPress core's native connector options (`connectors_ai_{id}_api_key`), automatically supporting REST masking, environment variables, and `wp-config.php` constants.
* **Full AI Client Capabilities:**
  * Text & Chat generation (`/chat/completions`) including Vision (image input), system instructions, JSON schema outputs, and tool calling.
  * Image generation (`/images/generations`).
  * Embeddings (`/embeddings`).
* **Live Connection Test & Model Discovery:** Verify credentials, measure latency, and inspect discovered models before saving.
* **Manual / Pinned Model Fallback:** Specify explicit text, image, or embedding model IDs for endpoints that omit `/v1/models`.
* **SSRF-Safe Local Server Support:** Cloud endpoints strictly require HTTPS; explicitly configured local/self-hosted server endpoints are safely allowlisted by exact host and port.

= External Services =

This plugin connects your WordPress site to external (or self-hosted) OpenAI-compatible AI API endpoints that **you explicitly configure** under **Settings → OpenBridge AI**.

* **What data is sent:** Prompts, system instructions, optional image inputs, model IDs, and API credentials are sent only when an administrator tests a connection or when WordPress / another plugin invokes the configured AI provider via the WordPress AI Client.
* **Where data is sent:** Exclusively to the Base URL(s) configured by the site administrator (for example, `https://tokenharbor.ai/v1`, `https://openrouter.ai/api/v1`, `https://api.groq.com/openai/v1`, or your own local `http://localhost:11434/v1` Ollama server). No data is sent to any third party by default before an endpoint is configured.
* **Terms & Privacy Policies:** Because you choose the provider endpoint(s), please review the Terms of Service and Privacy Policy of each AI provider you connect (e.g., [Token Harbor](https://tokenharbor.ai), [OpenRouter](https://openrouter.ai/privacy), [Groq](https://groq.com/privacy-policy/), [DeepSeek](https://www.deepseek.com), [Together AI](https://www.together.ai/privacy)).

== Installation ==

1. Upload the `openbridge-ai-connector` folder to `/wp-content/plugins/` or install it directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WordPress 7.0+ and PHP 8.1+).
3. Go to **Settings → OpenBridge AI** and click **+ Add Endpoint**.
4. Pick a preset (such as **Token Harbor**, **OpenRouter**, **Groq**, or **Ollama**) or enter any custom `/v1` Base URL and API key.
5. Click **Test Connection & Fetch Models**, then **Save Endpoint**.
6. Your endpoint now appears in **Settings → Connectors** and is ready for the official WordPress **AI** plugin and any plugin using `wp_ai_client_prompt()`.

== Frequently Asked Questions ==

= Can I connect multiple AI providers at the same time? =

Yes. OpenBridge supports up to 5 simultaneous, independently configured OpenAI-compatible endpoints. Each enabled endpoint registers as its own connector in **Settings → Connectors**.

= Does this work with local Ollama or LM Studio without an API key? =

Yes. Pick the **Ollama (Local)** or **LM Studio (Local)** preset (or set Endpoint Type to **Local / Self-Hosted Server** and uncheck **Requires API key**). OpenBridge safely allowlists only that exact local host and port for WordPress HTTP requests.

= Can I store API keys in environment variables or wp-config.php? =

Yes. Every endpoint automatically supports WordPress 7.0's `{CONNECTOR_ID}_API_KEY` environment variable and PHP constant naming convention (for example, `TOKEN_HARBOR_API_KEY`).

= What if my gateway does not implement /v1/models? =

Open the **Optional: Manual / Pinned Model IDs** section in the endpoint editor and enter your text, image, or embedding model IDs manually.

== Changelog ==

= 1.0.0 =
* Initial release with 5 simultaneous OpenAI-compatible provider slots, 10 built-in presets, live connection testing, Text/Vision, Image Generation, Embeddings, and native WordPress 7.0 Connectors integration.
