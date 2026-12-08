=== EOSITE Agent Discovery for MCP ===
Contributors: abdullahalshoyeb
Tags: llms.txt, mcp server, ai search, markdown feed, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Structured /llms.txt feeds, per-post Markdown views, /.well-known/ard.json discovery & read-only MCP JSON-RPC 2.0 server with WooCommerce support.

== Description ==

**EOSITE Agent Discovery for MCP** prepares blogs, documentation hubs, agency sites, and WooCommerce stores for autonomous AI search engines and Model Context Protocol (MCP) clients—without external SaaS accounts, API keys, or frontend performance bloat.

Unlike basic static `llms.txt` generators, **EOSITE Agent Discovery for MCP** exposes a full **read-only MCP JSON-RPC 2.0 server**, clean **per-post Markdown endpoints**, strict **privacy and password-protection filtering**, and **WooCommerce catalog awareness**.

### Key Capabilities

* **Read-Only MCP JSON-RPC 2.0 Server (`/wp-json/eosite-mcp/v1/mcp`):** Implements `initialize`, `ping`, `tools/list`, and `tools/call` cleanly with four built-in tools:
  * `search_site_content` — Keyword search across public posts, pages, and selected custom post types.
  * `get_page_markdown` — Converts published post/page HTML into clean Markdown on demand by URL or post ID.
  * `list_site_topics` — Lists top non-empty categories, tags, and product categories with post counts and URLs.
  * `get_woocommerce_catalog` — Exposes visible product SKUs, pricing, currency, and live stock status when WooCommerce is active.
* **Auto-Cached `/llms.txt` & `/llms-full.txt` Feeds:** Publishes lightweight Markdown directories at your site root (including subdirectory installs) with automatic 6-hour caching and instant cache invalidation on post save.
* **Per-Post Clean Markdown Views (`?eosite_md=1`):** Outputs clean Markdown representations for any eligible public post, page, or product with RFC 8288 `<link rel="alternate" type="text/markdown">` head autodiscovery.
* **Agent Resource Discovery (`/.well-known/ard.json`):** Serves a self-contained JSON discovery manifest listing your active Markdown feeds, dynamic XML sitemap index, and MCP endpoint.
* **Strict Privacy, Password & SEO Hygiene Guards:** Automatically blocks password-protected posts (`has_password => false` + `post_password_required()`), drafts, hidden WooCommerce catalog products, WooCommerce Cart/Checkout/My Account utility pages, and posts marked `noindex` by major SEO plugins, plus a per-post **Exclude from /llms.txt & MCP** sidebar checkbox.
* **Interactive Studio, Crawler Telemetry & WP-CLI:** Includes an in-admin MCP JSON-RPC Sandbox tester with millisecond latency telemetry, live `/llms.txt` & `/llms-full.txt` switcher, transient-buffered AI crawler visit metrics (0 PII), dynamic `robots.txt` generator, and `wp eosite-mcp status` / `wp eosite-mcp rebuild` WP-CLI commands.

### Privacy & External Services

This plugin runs **100% locally** on your site. It makes **zero outbound HTTP requests** to external servers, collects **zero visitor IP addresses or cookies**, and stores aggregate AI crawler User-Agent counts only when enabled.

== Installation ==

1. Upload the `eosite-agent-discovery-for-mcp` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and navigate to **Settings -> EOSITE Discovery**.
3. Use the **MCP Sandbox & Live Feeds** tab to test `tools/list` and `search_site_content`, or preview `/llms.txt` and `/.well-known/ard.json`.

== Frequently Asked Questions ==

= How is this different from basic llms.txt generators? =
Beyond generating cached `/llms.txt` and `/llms-full.txt` files, this plugin exposes a compliant read-only Model Context Protocol (MCP) JSON-RPC 2.0 server with four tools (`search_site_content`, `get_page_markdown`, `list_site_topics`, and `get_woocommerce_catalog`), per-post Markdown endpoints (`?eosite_md=1`), and automatic privacy/noindex filtering.

= Can private or password-protected posts leak through MCP or /llms.txt? =
No. All queries explicitly enforce `post_status = publish`, `has_password = false`, and `post_password_required()` checks. WooCommerce Cart, Checkout, My Account, hidden catalog items, `noindex` posts, and posts checked with "Exclude from /llms.txt & MCP search" are automatically excluded.

= Does it work on plain permalinks or subdirectory installations? =
Yes. Path matching normalizes subdirectory base paths automatically, and sitemap references use the core `wp_sitemaps_get_server()` index URL rather than hardcoding `/wp-sitemap.xml`.

= Does the plugin send site data to external servers? =
No. All Markdown generation, MCP tool execution, and discovery manifests run locally inside WordPress with zero external API calls.

= Are third-party AI platforms affiliated with this plugin? =
No. EOSITE Agent Discovery for MCP is an independent open-source plugin developed by EOSITE (Abdullah Al Shoyeb) and implements open discovery conventions such as `/llms.txt` and Model Context Protocol (MCP) JSON-RPC.

== Screenshots ==

1. EOSITE Agent Discovery Studio dashboard showing Setup Readiness Checklist, KPI cards, and interactive MCP JSON-RPC 2.0 Sandbox.
2. Live `/llms.txt` and `/llms-full.txt` Markdown context previewer with one-click cache rebuild.
3. Content & Discovery Rules tab with public post type filters, noindex/WooCommerce guards, and curated agent note.
4. AI Crawler visit breakdown bars and dynamic `robots.txt` policy generator.

== Changelog ==

= 2.4.0 =
* Renamed and re-architected for WordPress.org compliance as EOSITE Agent Discovery for MCP (`eosite-agent-discovery-for-mcp`) with unified `eosite_mcp_` prefixing and modular `includes/` classes.
* Security: Enforced `has_password => false`, `post_password_required()`, SEO `noindex`, hidden catalog product, and WooCommerce Cart/Checkout/Account filtering across all feeds and MCP endpoints.
* Added 3 new MCP JSON-RPC tools (`get_page_markdown`, `list_site_topics`, `get_woocommerce_catalog`) plus per-post `?eosite_md=1` clean Markdown endpoints and post editor exclusion metabox.
* Replaced hardcoded `/wp-sitemap.xml` with dynamic `wp_sitemaps_get_server()` index resolution and made `/llms.txt` / `ard.json` path matching subdirectory-safe.
* Removed uncalled external schema URL, deduplicated `wp_head` links, and moved AI bot telemetry to a transient buffer with hourly WP-Cron flush.

= 2.3.1 =
* Restricted AI crawler telemetry counting strictly to frontend GET requests and added full uninstall cleanup.

= 2.3.0 =
* Added cookieless AI crawler visit telemetry in the Studio KPI deck.

= 2.2.0 =
* Improved WP-Admin responsiveness for mobile and tablet screens (`<= 782px`).

= 2.1.0 =
* Added `<link rel="alternate" type="text/markdown">` head autodiscovery.

= 2.0.0 =
* Added SVG readiness ring, live `/llms.txt` previewer, WooCommerce product support, and MCP sandbox tester.

== Upgrade Notice ==

= 2.4.0 =
Major security, compliance, and feature upgrade: adds password-protected content guards, 4 MCP JSON-RPC tools, per-post Markdown endpoints, and modular Studio v2 UI.
