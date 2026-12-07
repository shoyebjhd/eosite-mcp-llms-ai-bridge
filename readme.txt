=== AgentBridge ===
Contributors: abdullahalshoyeb
Tags: llms.txt, ai seo, mcp server, structured data, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI discovery & MCP server for WordPress: auto-cached /llms.txt feeds, /.well-known/ard.json, read-only JSON-RPC MCP tools & WooCommerce context sync.

== Description ==

**AgentBridge** equips WordPress blogs, SaaS sites, and WooCommerce stores for **ChatGPT Search**, **Claude**, **Perplexity**, and **Model Context Protocol (MCP)** agents with cached Markdown discovery feeds, head autodiscovery links, and a live read-only JSON-RPC tool server.

### Key Features

* **Auto-Cached `/llms.txt` & `/llms-full.txt` Endpoints:** Publishes clean structured Markdown directories covering pages, guides, and live WooCommerce pricing/stock status with `<link rel="alternate" type="text/markdown">` autodiscovery in `wp_head`.
* **Agent Resource Discovery (`/.well-known/ard.json`):** Exposes machine-readable capability discovery JSON for modern autonomous search crawlers.
* **Read-Only MCP JSON-RPC Server:** Handles `tools/list` and `search_site_content` calls over `/wp-json/eosite-ai/v1/mcp` cleanly with built-in interactive testing sandbox inside `wp-admin`.
* **AI Crawler Policy Generator:** Generates copy-ready `robots.txt` directives for `OAI-SearchBot`, `ChatGPT-User`, `PerplexityBot`, and `ClaudeBot`.

== Installation ==

1. Upload `agentbridge.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Settings -> AgentBridge** to test your live MCP endpoint and preview `/llms.txt`.

== Changelog ==

= 2.3.1 =
* Restricted AI bot telemetry counting strictly to GET frontend requests and added complete uninstall cleanup of bot telemetry options.

= 2.3.0 =
* Added cookieless AI Search Crawler visit telemetry (GPTBot, ClaudeBot, PerplexityBot, OAI-SearchBot) in Studio KPI deck.

= 2.2.0 =
* Added WP-Admin mobile & tablet responsiveness (`<= 782px`) for MCP sandbox tester and /llms.txt preview panels.

= 2.1.0 =
* Added automatic `<link rel="alternate" type="text/markdown">` /llms.txt autodiscovery tag in wp_head and enhanced WordPress.org SEO documentation.

= 2.0.0 =
* Redesigned AgentBridge AI Studio with SVG readiness ring, live /llms.txt Markdown previewer, WooCommerce catalog sync, and interactive MCP JSON-RPC sandbox.
