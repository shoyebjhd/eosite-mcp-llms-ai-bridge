<?php
/**
 * WP-CLI Commands for EOSITE Agent Discovery for MCP.
 *
 * @package EositeAgentDiscoveryMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Mcp_Cli {

	/**
	 * Register WP-CLI commands when available.
	 */
	public static function init() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		WP_CLI::add_command( 'eosite-mcp status', array( __CLASS__, 'cmd_status' ) );
		WP_CLI::add_command( 'eosite-mcp rebuild', array( __CLASS__, 'cmd_rebuild' ) );
	}

	/**
	 * Print live discovery status and endpoint URLs.
	 */
	public static function cmd_status() {
		$cfg = Eosite_Mcp_Core::get_settings();
		WP_CLI::line( 'EOSITE Agent Discovery for MCP v' . EOSITE_MCP_VERSION );
		WP_CLI::line( 'llms.txt:  ' . ( ! empty( $cfg['enable_llms_txt'] ) ? home_url( '/llms.txt' ) : 'DISABLED' ) );
		WP_CLI::line( 'ard.json:  ' . ( ! empty( $cfg['enable_ard_json'] ) ? home_url( '/.well-known/ard.json' ) : 'DISABLED' ) );
		WP_CLI::line( 'MCP RPC:   ' . ( ! empty( $cfg['enable_mcp_rpc'] ) ? rest_url( 'eosite-mcp/v1/mcp' ) : 'DISABLED' ) );
		WP_CLI::line( 'Sitemap:   ' . Eosite_Mcp_Core::get_sitemap_index_url() );
	}

	/**
	 * Rebuild cached Markdown feeds cleanly.
	 */
	public static function cmd_rebuild() {
		Eosite_Mcp_Core::purge_cache();
		$short = Eosite_Mcp_Core::build_llms_markdown( false );
		$full  = Eosite_Mcp_Core::build_llms_markdown( true );
		set_transient( 'eosite_mcp_llms_short', $short, 6 * HOUR_IN_SECONDS );
		set_transient( 'eosite_mcp_llms_full', $full, 6 * HOUR_IN_SECONDS );
		WP_CLI::success( sprintf( 'Rebuilt cached /llms.txt (%d bytes) and /llms-full.txt (%d bytes).', strlen( $short ), strlen( $full ) ) );
	}
}
