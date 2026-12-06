=== AgentBridge - llms.txt & MCP Discovery ===
Contributors: abdullahalshoyeb
Tags: llms txt, mcp, ai search, geo, discovery
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dynamic transient-cached /llms.txt, /.well-known/ard.json Agent Discovery & read-only Model Context Protocol (MCP) search endpoint.

== Description ==

**AgentBridge** exposes structured, lightweight Markdown and JSON discovery feeds so ChatGPT Search, Claude, Perplexity, and autonomous AI agents can read your published WordPress content and WooCommerce catalog cleanly.

= Key Features =

* **Dynamic `/llms.txt` & `/llms-full.txt` Generation:** Generates clean Markdown directories of published pages, posts, and WooCommerce products, cached safely in transients and purged automatically on `save_post`.
* **Agent Resource Discovery (`/.well-known/ard.json`):** Emits RFC 8288 discovery `<link>` tags in `<head>` and machine-readable JSON metadata for autonomous discovery.
* **Read-Only MCP JSON-RPC Endpoint:** Serves `POST /wp-json/eosite-ai/v1/mcp` supporting `initialize`, `tools/list`, and read-only `search_site_content` queries over published items only.

== Installation ==

1. Install and activate `agentbridge.zip`.
2. Configure feed limits and endpoint toggles under **Settings -> AgentBridge**.

== Frequently Asked Questions ==

= Can AI agents modify posts, read drafts, or access private options through AgentBridge? =
No. The MCP endpoint executes read-only `WP_Query` searches strictly scoped to `post_status => 'publish'` across public post, page, and product types.

= Does caching invalidate automatically when new content is published? =
Yes, `save_post` clears cached `llms.txt` transients immediately.

== Changelog ==

= 1.0.1 =
* WordPress.org standalone naming (`AgentBridge`), clean text domain, and FAQ additions.

= 1.0.0 =
* Initial release with transient-cached `/llms.txt`, `ard.json`, and read-only MCP JSON-RPC endpoint.
