<?php
/**
 * Plugin Name:       AgentBridge
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Makes WordPress & WooCommerce legible to ChatGPT, Claude, Perplexity & AI Agents: auto-cached /llms.txt & /llms-full.txt feeds with WooCommerce pricing/stock, /.well-known/ard.json discovery, read-only MCP JSON-RPC search endpoint, live MCP sandbox tester & AI crawler robots.txt helper.
 * Version:           2.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agentbridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_MCP_VERSION', '2.3.1' );
define( 'ABRIDGE_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_MCP_OPT_CFG', 'eosite_mcp_ai_settings' );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=eosite-ai-mcp-bridge' ) ),
				esc_html__( 'AgentBridge Studio', 'agentbridge' )
			)
		);
		return $links;
	}
);

/**
 * Retrieve AgentBridge settings cleanly.
 *
 * @return array<string, mixed>
 */
function eosite_mcp_get_settings() {
	$defaults = array(
		'enable_llms_txt' => 1,
		'enable_ard_json' => 1,
		'enable_mcp_rpc'  => 1,
		'max_posts'       => 25,
		'custom_note'     => '',
	);
	$saved = get_option( EOSITE_MCP_OPT_CFG, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Generate clean Markdown /llms.txt payload for preview or serving.
 *
 * @param bool $full Whether to include full post & product quota.
 * @return string
 */
function abridge_build_llms_markdown( $full = false ) {
	$cfg   = eosite_mcp_get_settings();
	$limit = $full ? max( 10, min( 60, (int) $cfg['max_posts'] ) ) : 12;
	$lines = array(
		'# ' . get_bloginfo( 'name' ),
		'',
		'> ' . get_bloginfo( 'description' ),
		'> Canonical URL: ' . home_url( '/' ),
	);
	if ( ! empty( $cfg['custom_note'] ) ) {
		$lines[] = '> ' . sanitize_text_field( (string) $cfg['custom_note'] );
	}
	$lines[] = '';
	$lines[] = '## Key Pages';
	$pages   = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 15, 'no_found_rows' => true ) );
	foreach ( $pages as $p ) {
		$lines[] = '- [' . wp_strip_all_tags( $p->post_title ) . '](' . get_permalink( $p->ID ) . ')';
	}
	$lines[] = '';
	$lines[] = '## Recent Guides & Articles';
	$posts   = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $limit, 'no_found_rows' => true ) );
	foreach ( $posts as $post_item ) {
		$lines[] = '- [' . wp_strip_all_tags( $post_item->post_title ) . '](' . get_permalink( $post_item->ID ) . ')';
	}
	if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' ) ) {
		$lines[]  = '';
		$lines[]  = '## Featured Store Products';
		$products = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => $limit, 'no_found_rows' => true ) );
		foreach ( $products as $prod_post ) {
			$product = wc_get_product( $prod_post->ID );
			$meta    = $product ? ' (' . wp_strip_all_tags( (string) wc_price( (float) $product->get_price() ) ) . ', ' . ( $product->is_in_stock() ? 'In Stock' : 'Out of Stock' ) . ')' : '';
			$lines[] = '- [' . wp_strip_all_tags( $prod_post->post_title ) . '](' . get_permalink( $prod_post->ID ) . ')' . $meta;
		}
	}
	return implode( "\n", $lines ) . "\n";
}

/**
 * Emit RFC 8288 discovery <link> tags cleanly in <head>.
 */
add_action(
	'wp_head',
	static function () {
		$cfg = eosite_mcp_get_settings();
		if ( ! empty( $cfg['enable_llms_txt'] ) ) {
			echo '<link rel="alternate" type="text/plain" href="' . esc_url( home_url( '/llms.txt' ) ) . '" title="LLM Context">' . "\n";
		}
		if ( ! empty( $cfg['enable_ard_json'] ) ) {
			echo '<link rel="ard" type="application/json" href="' . esc_url( home_url( '/.well-known/ard.json' ) ) . '" title="Agent Resource Discovery">' . "\n";
		}
	},
	5
);

/**
 * Serve dynamic cached /llms.txt, /llms-full.txt & /.well-known/ard.json cleanly.
 */
add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? '/' . ltrim( untrailingslashit( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) ), '/' ) : '';
		$cfg  = eosite_mcp_get_settings();
		$req_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$ua         = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( 'GET' === $req_method && '' !== $ua ) {
			foreach ( array( 'OAI-SearchBot', 'GPTBot', 'ChatGPT-User', 'ClaudeBot', 'PerplexityBot', 'Google-Extended' ) as $bot ) {
				if ( false !== stripos( $ua, $bot ) ) {
					$hits         = get_option( 'eosite_mcp_bot_hits', array() );
					$hits         = is_array( $hits ) ? $hits : array();
					$hits[ $bot ] = (int) ( $hits[ $bot ] ?? 0 ) + 1;
					update_option( 'eosite_mcp_bot_hits', $hits, false );
					break;
				}
			}
		}

		if ( ( '/llms.txt' === $path || '/llms-full.txt' === $path ) && ! empty( $cfg['enable_llms_txt'] ) ) {
			$full      = ( '/llms-full.txt' === $path );
			$cache_key = $full ? 'eosite_mcp_llms_full' : 'eosite_mcp_llms_short';
			$out       = get_transient( $cache_key );
			if ( false === $out ) {
				$out = abridge_build_llms_markdown( $full );
				set_transient( $cache_key, $out, 6 * HOUR_IN_SECONDS );
			}
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: all' );
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		if ( ( '/ard.json' === $path || '/.well-known/ard.json' === $path ) && ! empty( $cfg['enable_ard_json'] ) ) {
			status_header( 200 );
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Access-Control-Allow-Origin: *' );
			echo wp_json_encode(
				array(
					'$schema'     => 'https://ard.spec.org/v0.91/ard.schema.json',
					'name'        => get_bloginfo( 'name' ),
					'description' => get_bloginfo( 'description' ),
					'url'         => home_url( '/' ),
					'entries'     => array(
						array(
							'identifier'  => 'urn:wp:' . wp_parse_url( home_url( '/' ), PHP_URL_HOST ) . ':llms',
							'displayName' => get_bloginfo( 'name' ) . ' LLM Context',
							'type'        => 'text/markdown',
							'url'         => home_url( '/llms.txt' ),
						),
						array(
							'identifier'  => 'urn:wp:' . wp_parse_url( home_url( '/' ), PHP_URL_HOST ) . ':mcp',
							'displayName' => 'Read-Only MCP Catalog Endpoint',
							'type'        => 'application/json',
							'url'         => rest_url( 'eosite-ai/v1/mcp' ),
						),
					),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			);
			exit;
		}
	},
	1
);

add_action(
	'save_post',
	static function () {
		delete_transient( 'eosite_mcp_llms_short' );
		delete_transient( 'eosite_mcp_llms_full' );
	}
);

/**
 * Expose read-only Model Context Protocol (MCP) JSON-RPC endpoint at /wp-json/eosite-ai/v1/mcp.
 */
add_action(
	'rest_api_init',
	static function () {
		$cfg = eosite_mcp_get_settings();
		if ( empty( $cfg['enable_mcp_rpc'] ) ) {
			return;
		}
		register_rest_route(
			'eosite-ai/v1',
			'/mcp',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $req ) {
					$body   = $req->get_json_params();
					$id     = $body['id'] ?? 1;
					$method = sanitize_text_field( (string) ( $body['method'] ?? '' ) );

					if ( 'initialize' === $method ) {
						return rest_ensure_response(
							array(
								'jsonrpc' => '2.0',
								'id'      => $id,
								'result'  => array(
									'protocolVersion' => '2025-03-26',
									'serverInfo'      => array(
										'name'    => get_bloginfo( 'name' ),
										'version' => EOSITE_MCP_VERSION,
									),
									'capabilities'    => array( 'tools' => new stdClass() ),
								),
							)
						);
					}

					if ( 'tools/list' === $method ) {
						return rest_ensure_response(
							array(
								'jsonrpc' => '2.0',
								'id'      => $id,
								'result'  => array(
									'tools' => array(
										array(
											'name'        => 'search_site_content',
											'description' => 'Read-only search over published WordPress posts, pages, and WooCommerce products.',
											'inputSchema' => array(
												'type'       => 'object',
												'properties' => array( 'query' => array( 'type' => 'string' ) ),
												'required'   => array( 'query' ),
											),
										),
									),
								),
							)
						);
					}

					if ( 'tools/call' === $method ) {
						$query = sanitize_text_field( (string) ( $body['params']['arguments']['query'] ?? '' ) );
						$types = class_exists( 'WooCommerce' ) ? array( 'post', 'page', 'product' ) : array( 'post', 'page' );
						$q     = new WP_Query( array( 's' => $query, 'post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => 8, 'no_found_rows' => true ) );
						$items = array();
						foreach ( $q->posts as $p ) {
							$items[] = array(
								'title'   => wp_strip_all_tags( $p->post_title ),
								'url'     => get_permalink( $p->ID ),
								'type'    => $p->post_type,
								'excerpt' => wp_trim_words( wp_strip_all_tags( $p->post_content ), 28 ),
							);
						}
						return rest_ensure_response(
							array(
								'jsonrpc' => '2.0',
								'id'      => $id,
								'result'  => array(
									'content' => array( array( 'type' => 'text', 'text' => wp_json_encode( $items ) ) ),
								),
							)
						);
					}

					return rest_ensure_response(
						array(
							'jsonrpc' => '2.0',
							'id'      => $id,
							'error'   => array( 'code' => -32601, 'message' => 'Method not found' ),
						)
					);
				},
			)
		);
	}
);

add_action(
	'wp_head',
	static function () {
		$cfg = eosite_mcp_get_settings();
		if ( ! empty( $cfg['enable_llms_txt'] ) ) {
			echo '<link rel="alternate" type="text/markdown" title="' . esc_attr__( 'AI Context Feed (llms.txt)', 'agentbridge' ) . '" href="' . esc_url( home_url( '/llms.txt' ) ) . '">' . "\n";
		}
	},
	5
);

add_action(
	'admin_menu',
	static function () {
		add_options_page(
			__( 'AgentBridge Studio', 'agentbridge' ),
			__( 'AgentBridge', 'agentbridge' ),
			'manage_options',
			'eosite-ai-mcp-bridge',
			'eosite_mcp_render_admin_page'
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'settings_page_eosite-ai-mcp-bridge' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'abridge-admin', ABRIDGE_URL . 'assets/admin.css', array(), EOSITE_MCP_VERSION );
		wp_enqueue_script( 'abridge-admin', ABRIDGE_URL . 'assets/admin.js', array(), EOSITE_MCP_VERSION, true );
		wp_localize_script(
			'abridge-admin',
			'ABRIDGE_DATA',
			array(
				'mcpUrl' => rest_url( 'eosite-ai/v1/mcp' ),
				'copied' => __( 'Copied to clipboard cleanly!', 'agentbridge' ),
			)
		);
	}
);

/**
 * Render Settings -> AgentBridge Visual Studio.
 */
function eosite_mcp_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice_msg = '';
	if ( isset( $_POST['eosite_mcp_save'] ) && check_admin_referer( 'eosite_mcp_save_nonce' ) ) {
		update_option(
			EOSITE_MCP_OPT_CFG,
			array(
				'enable_llms_txt' => isset( $_POST['enable_llms_txt'] ) ? 1 : 0,
				'enable_ard_json' => isset( $_POST['enable_ard_json'] ) ? 1 : 0,
				'enable_mcp_rpc'  => isset( $_POST['enable_mcp_rpc'] ) ? 1 : 0,
				'max_posts'       => isset( $_POST['max_posts'] ) ? max( 10, min( 60, absint( wp_unslash( $_POST['max_posts'] ) ) ) ) : 25,
				'custom_note'     => isset( $_POST['custom_note'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_note'] ) ) : '',
			),
			false
		);
		delete_transient( 'eosite_mcp_llms_short' );
		delete_transient( 'eosite_mcp_llms_full' );
		$notice_msg = __( 'AI & MCP Bridge endpoints refreshed cleanly.', 'agentbridge' );
	}
	$cfg     = eosite_mcp_get_settings();
	$preview = abridge_build_llms_markdown( false );
	$score   = (int) ( ! empty( $cfg['enable_llms_txt'] ) ? 35 : 0 ) + ( ! empty( $cfg['enable_ard_json'] ) ? 30 : 0 ) + ( ! empty( $cfg['enable_mcp_rpc'] ) ? 35 : 0 );
	$dash    = round( ( $score / 100 ) * 251.3, 1 );
	$bots_txt = "# Allow major AI search & citation agents cleanly\nUser-agent: OAI-SearchBot\nAllow: /\n\nUser-agent: ChatGPT-User\nAllow: /\n\nUser-agent: PerplexityBot\nAllow: /\n\nUser-agent: ClaudeBot\nAllow: /\n\nSitemap: " . home_url( '/wp-sitemap.xml' );
	?>
	<div class="wrap ab-studio">
		<div class="ab-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="ab-toast" role="status"><?php echo esc_html( $notice_msg ); ?></div>

		<div class="ab-hero">
			<div>
				<div class="ab-kicker">
					<span class="ab-dot"></span>
					<?php esc_html_e( 'AI SEARCH & MODEL CONTEXT PROTOCOL BRIDGE', 'agentbridge' ); ?>
					<span class="ab-ver">v<?php echo esc_html( EOSITE_MCP_VERSION ); ?></span>
				</div>
				<h1><?php esc_html_e( 'AgentBridge AI Readiness Studio', 'agentbridge' ); ?></h1>
				<p><?php esc_html_e( 'Expose structured Markdown /llms.txt feeds, /.well-known/ard.json discovery metadata, and a live read-only MCP JSON-RPC tool server for ChatGPT, Claude & Perplexity.', 'agentbridge' ); ?></p>
			</div>
			<div class="ab-hero-actions">
				<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer" class="ab-btn ab-btn-ghost">/llms.txt &nearr;</a>
				<a href="<?php echo esc_url( home_url( '/.well-known/ard.json' ) ); ?>" target="_blank" rel="noopener noreferrer" class="ab-btn ab-btn-primary">ard.json &nearr;</a>
			</div>
		</div>

		<div class="ab-kpi-grid">
			<div class="ab-card ab-gauge-card">
				<svg class="ab-ring" viewBox="0 0 100 100" aria-hidden="true">
					<circle class="ab-ring-bg" cx="50" cy="50" r="40"></circle>
					<circle class="ab-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $dash . ' 251.3' ); ?>"></circle>
				</svg>
				<div>
					<div class="ab-kpi-lbl"><?php esc_html_e( 'AI Readiness', 'agentbridge' ); ?></div>
					<div class="ab-kpi-val"><?php echo esc_html( (string) $score ); ?><span>%</span></div>
					<div class="ab-kpi-sub"><?php esc_html_e( 'Protocol discovery score', 'agentbridge' ); ?></div>
				</div>
			</div>
			<div class="ab-card">
				<div class="ab-kpi-lbl"><?php esc_html_e( 'LLMs Context Feed', 'agentbridge' ); ?></div>
				<div class="ab-kpi-val"><?php echo ! empty( $cfg['enable_llms_txt'] ) ? esc_html__( 'LIVE', 'agentbridge' ) : esc_html__( 'OFF', 'agentbridge' ); ?></div>
				<div class="ab-kpi-sub"><code>/llms.txt</code> &bull; <code>/llms-full.txt</code></div>
			</div>
			<div class="ab-card">
				<div class="ab-kpi-lbl"><?php esc_html_e( 'MCP JSON-RPC Server', 'agentbridge' ); ?></div>
				<div class="ab-kpi-val"><?php echo ! empty( $cfg['enable_mcp_rpc'] ) ? esc_html__( '2025-03-26', 'agentbridge' ) : esc_html__( 'OFF', 'agentbridge' ); ?></div>
				<div class="ab-kpi-sub"><code>search_site_content</code></div>
			</div>
			<div class="ab-card">
				<div class="ab-kpi-lbl"><?php esc_html_e( 'AI Bot Visits (0 PII)', 'agentbridge' ); ?></div>
				<?php
				$bot_hits  = get_option( 'eosite_mcp_bot_hits', array() );
				$bot_total = is_array( $bot_hits ) ? array_sum( array_map( 'intval', $bot_hits ) ) : 0;
				$top_bot   = ( is_array( $bot_hits ) && ! empty( $bot_hits ) ) ? array_key_first( $bot_hits ) : 'GPTBot/ClaudeBot';
				?>
				<div class="ab-kpi-val"><?php echo esc_html( (string) $bot_total ); ?></div>
				<div class="ab-kpi-sub"><?php echo esc_html( $top_bot ); ?></div>
			</div>
		</div>

		<div class="ab-tabs">
			<button type="button" class="ab-tab is-active" data-tab="sandbox"><?php esc_html_e( 'Live MCP Sandbox & Preview', 'agentbridge' ); ?></button>
			<button type="button" class="ab-tab" data-tab="settings"><?php esc_html_e( 'Endpoints & Custom Context', 'agentbridge' ); ?></button>
			<button type="button" class="ab-tab" data-tab="robots"><?php esc_html_e( 'AI Crawler Policy (robots.txt)', 'agentbridge' ); ?></button>
		</div>

		<div class="ab-tab-pane is-active" data-pane="sandbox">
			<div class="ab-two-col">
				<div class="ab-panel">
					<h2><?php esc_html_e( 'Test Live MCP JSON-RPC Server', 'agentbridge' ); ?></h2>
					<p class="ab-muted"><?php esc_html_e( 'Endpoint:', 'agentbridge' ); ?> <code><?php echo esc_html( rest_url( 'eosite-ai/v1/mcp' ) ); ?></code></p>
					<div class="ab-sandbox-controls">
						<input type="text" id="ab-mcp-query" class="regular-text" placeholder="<?php esc_attr_e( 'Search query (e.g. shipping or pricing)...', 'agentbridge' ); ?>">
						<button type="button" id="ab-run-tools-list" class="ab-btn-sm"><?php esc_html_e( 'Call tools/list', 'agentbridge' ); ?></button>
						<button type="button" id="ab-run-search" class="ab-btn ab-btn-primary"><?php esc_html_e( 'Call search_site_content', 'agentbridge' ); ?></button>
					</div>
					<pre class="ab-code" id="ab-mcp-output"><?php esc_html_e( 'Click "Call tools/list" or run a live query to inspect the real MCP JSON-RPC response from your site.', 'agentbridge' ); ?></pre>
				</div>
				<div class="ab-panel">
					<div class="ab-panel-head">
						<h2><?php esc_html_e( 'Live /llms.txt Output Preview', 'agentbridge' ); ?></h2>
						<button type="button" class="ab-btn-sm ab-copy-btn" data-text="<?php echo esc_attr( $preview ); ?>"><?php esc_html_e( 'Copy Markdown', 'agentbridge' ); ?></button>
					</div>
					<pre class="ab-code"><?php echo esc_html( $preview ); ?></pre>
				</div>
			</div>
		</div>

		<div class="ab-tab-pane" data-pane="settings">
			<div class="ab-panel">
				<h2><?php esc_html_e( 'Discovery Feeds & Curated Site Context', 'agentbridge' ); ?></h2>
				<form method="post" action="">
					<?php wp_nonce_field( 'eosite_mcp_save_nonce' ); ?>
					<div class="ab-toggle-grid">
						<label class="ab-toggle-card"><input type="checkbox" name="enable_llms_txt" value="1" <?php checked( 1, (int) $cfg['enable_llms_txt'] ); ?>><div><strong><?php esc_html_e( 'Serve Cached /llms.txt & /llms-full.txt', 'agentbridge' ); ?></strong><span><?php esc_html_e( 'Publishes clean Markdown directory at site root.', 'agentbridge' ); ?></span></div></label>
						<label class="ab-toggle-card"><input type="checkbox" name="enable_ard_json" value="1" <?php checked( 1, (int) $cfg['enable_ard_json'] ); ?>><div><strong><?php esc_html_e( 'Serve /.well-known/ard.json', 'agentbridge' ); ?></strong><span><?php esc_html_e( 'Open Agent Resource Discovery JSON manifest.', 'agentbridge' ); ?></span></div></label>
						<label class="ab-toggle-card"><input type="checkbox" name="enable_mcp_rpc" value="1" <?php checked( 1, (int) $cfg['enable_mcp_rpc'] ); ?>><div><strong><?php esc_html_e( 'Enable MCP JSON-RPC Search Endpoint', 'agentbridge' ); ?></strong><span><?php esc_html_e( 'Allows AI agents to query posts & products read-only.', 'agentbridge' ); ?></span></div></label>
						<div class="ab-toggle-card"><div><strong><label for="max_posts"><?php esc_html_e( 'Max Items in /llms-full.txt', 'agentbridge' ); ?></label></strong><input type="number" id="max_posts" name="max_posts" min="10" max="60" value="<?php echo esc_attr( (string) $cfg['max_posts'] ); ?>" class="small-text"></div></div>
					</div>
					<p><label for="ab-custom-note"><strong><?php esc_html_e( 'Curated Agent Note (prepended cleanly into /llms.txt):', 'agentbridge' ); ?></strong></label><br>
					<input type="text" id="ab-custom-note" name="custom_note" class="large-text" value="<?php echo esc_attr( (string) $cfg['custom_note'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Pricing, SLAs & documentation verified cleanly at /services/', 'agentbridge' ); ?>"></p>
					<p><button type="submit" name="eosite_mcp_save" class="ab-btn ab-btn-primary"><?php esc_html_e( 'Save & Rebuild Cached Feeds', 'agentbridge' ); ?></button></p>
				</form>
			</div>
		</div>

		<div class="ab-tab-pane" data-pane="robots">
			<div class="ab-panel">
				<div class="ab-panel-head">
					<h2><?php esc_html_e( 'Recommended robots.txt Rules for AI Search Discovery', 'agentbridge' ); ?></h2>
					<button type="button" class="ab-btn-sm ab-copy-btn" data-text="<?php echo esc_attr( $bots_txt ); ?>"><?php esc_html_e( 'Copy Policy', 'agentbridge' ); ?></button>
				</div>
				<pre class="ab-code"><?php echo esc_html( $bots_txt ); ?></pre>
			</div>
		</div>
	</div>
	<?php
}
