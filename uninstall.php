<?php
/**
 * Uninstall cleanup for EOSITE Agent Discovery for MCP.
 *
 * @package EositeAgentDiscoveryMcp
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_mcp_ai_settings' );
delete_option( 'eosite_mcp_bot_hits' );
delete_transient( 'eosite_mcp_llms_short' );
delete_transient( 'eosite_mcp_llms_full' );
delete_transient( 'eosite_mcp_bot_buffer' );
delete_post_meta_by_key( '_eosite_mcp_exclude' );
wp_clear_scheduled_hook( 'eosite_mcp_flush_bot_metrics' );
