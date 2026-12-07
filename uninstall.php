<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_mcp_ai_settings' );
delete_option( 'eosite_mcp_bot_hits' );
delete_transient( 'eosite_mcp_llms_short' );
delete_transient( 'eosite_mcp_llms_full' );

