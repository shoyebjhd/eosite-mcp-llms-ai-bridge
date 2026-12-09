# EOSITE Agent Discovery for MCP

![WordPress 6.2–7.2](https://img.shields.io/badge/WordPress-6.2%E2%80%937.2-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.4.0](https://img.shields.io/badge/Release-v2.4.0-6366f1?style=flat-square)

Read-only WordPress MCP (JSON-RPC 2.0) server, cached /llms.txt, Markdown endpoints (?eosite_md=1), and AI bot telemetry.

- **Direct WordPress Install ZIP (v2.4.0):** [eosite-agent-discovery-for-mcp.zip](https://github.com/shoyebjhd/eosite-mcp-llms-ai-bridge/releases/latest/download/eosite-agent-discovery-for-mcp.zip)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-agent-discovery-for-mcp](https://eosite.com/open-source/#eosite-agent-discovery-for-mcp)
- **Plugin Slug / Text Domain:** `eosite-agent-discovery-for-mcp`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.4.0

- Read-only Model Context Protocol (JSON-RPC 2.0) server (`POST /wp-json/eosite-mcp/v1/rpc`) with 4 tools (`search_site_content`, `get_page_markdown`, `list_site_topics`, `get_woocommerce_catalog`)
- Cached `/llms.txt` discovery index and per-post `?eosite_md=1` clean Markdown output
- Strict password-protected post exclusion, transient-buffered AI bot telemetry, and WP-CLI commands
- WordPress.org Plugin Check (PCP) verified: 0 errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-mcp-llms-ai-bridge/releases/latest/download/eosite-agent-discovery-for-mcp.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-agent-discovery-for-mcp.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
