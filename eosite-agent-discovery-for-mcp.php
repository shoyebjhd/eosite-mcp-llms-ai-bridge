<?php
/**
 * Plugin Name:       EOSITE Agent Discovery for MCP
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Publishes cached /llms.txt and /llms-full.txt Markdown feeds, per-post Markdown endpoints, /.well-known/ard.json discovery, and a read-only Model Context Protocol (MCP) JSON-RPC server with optional WooCommerce catalog support.
 * Version:           2.4.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-agent-discovery-for-mcp
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_MCP_VERSION', '2.4.0' );
define( 'EOSITE_MCP_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_MCP_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_MCP_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_MCP_OPT_CFG', 'eosite_mcp_ai_settings' );
define( 'EOSITE_MCP_OPT_BOTS', 'eosite_mcp_bot_hits' );

require_once EOSITE_MCP_PATH . 'includes/class-eosite-mcp-core.php';
require_once EOSITE_MCP_PATH . 'includes/class-eosite-mcp-server.php';
require_once EOSITE_MCP_PATH . 'includes/class-eosite-mcp-admin.php';
require_once EOSITE_MCP_PATH . 'includes/class-eosite-mcp-cli.php';

/**
 * Retrieve merged plugin settings cleanly.
 *
 * @return array<string, mixed>
 */
function eosite_mcp_get_settings() {
	return Eosite_Mcp_Core::get_settings();
}

/**
 * Activation hook: initialize defaults, schedule cron flush, and warm cache.
 */
function eosite_mcp_activate() {
	if ( false === get_option( EOSITE_MCP_OPT_CFG, false ) ) {
		add_option( EOSITE_MCP_OPT_CFG, Eosite_Mcp_Core::get_default_settings(), '', false );
	}
	if ( ! wp_next_scheduled( 'eosite_mcp_flush_bot_metrics' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'eosite_mcp_flush_bot_metrics' );
	}
	Eosite_Mcp_Core::purge_cache();
}
register_activation_hook( __FILE__, 'eosite_mcp_activate' );

/**
 * Deactivation hook: flush buffered metrics and clear scheduled cron event.
 */
function eosite_mcp_deactivate() {
	Eosite_Mcp_Core::flush_bot_buffer();
	wp_clear_scheduled_hook( 'eosite_mcp_flush_bot_metrics' );
	Eosite_Mcp_Core::purge_cache();
}
register_deactivation_hook( __FILE__, 'eosite_mcp_deactivate' );

/**
 * Boot all plugin modules.
 */
function eosite_mcp_boot() {
	Eosite_Mcp_Core::init();
	Eosite_Mcp_Server::init();
	if ( is_admin() ) {
		Eosite_Mcp_Admin::init();
	}
	Eosite_Mcp_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_mcp_boot' );
