<?php
/**
 * Plugin Name:       EOSITE AI & MCP Bridge - llms.txt & Agent Discovery
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Makes WordPress & WooCommerce cleanly legible to ChatGPT, Claude, Perplexity & AI Agents. Auto-generates cached Markdown /llms.txt and /llms-full.txt feeds, /.well-known/ard.json Agent Discovery metadata, and a read-only Model Context Protocol (MCP) JSON-RPC search/catalog endpoint.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb (EOSITE)
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-mcp-llms-ai-bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_MCP_VERSION', '1.0.0' );
define( 'EOSITE_MCP_OPT_CFG', 'eosite_mcp_ai_settings' );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=eosite-ai-mcp-bridge' ) ),
				esc_html__( 'AI & llms.txt Settings', 'eosite-mcp-llms-ai-bridge' )
			)
		);
		return $links;
	}
);

function eosite_mcp_get_settings() {
	$defaults = array(
		'enable_llms_txt' => 1,
		'enable_ard_json' => 1,
		'enable_mcp_rpc'  => 1,
		'max_posts'       => 25,
	);
	$saved = get_option( EOSITE_MCP_OPT_CFG, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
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
		$path = isset( $_SERVER['REQUEST_URI'] ) ? '/' . ltrim( untrailingslashit( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) ), '/' ) : '';
		$cfg  = eosite_mcp_get_settings();

		if ( ( '/llms.txt' === $path || '/llms-full.txt' === $path ) && ! empty( $cfg['enable_llms_txt'] ) ) {
			$cache_key = ( '/llms-full.txt' === $path ) ? 'eosite_mcp_llms_full' : 'eosite_mcp_llms_short';
			$out       = get_transient( $cache_key );
			if ( false === $out ) {
				$limit = ( '/llms-full.txt' === $path ) ? max( 10, min( 60, (int) $cfg['max_posts'] ) ) : 12;
				$lines = array(
					'# ' . get_bloginfo( 'name' ),
					'',
					'> ' . get_bloginfo( 'description' ),
					'> Canonical URL: ' . home_url( '/' ),
					'',
					'## Key Pages',
				);
				$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 15, 'no_found_rows' => true ) );
				foreach ( $pages as $p ) {
					$lines[] = '- [' . wp_strip_all_tags( $p->post_title ) . '](' . get_permalink( $p->ID ) . ')';
				}
				$lines[] = '';
				$lines[] = '## Recent Guides & Articles';
				$posts   = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $limit, 'no_found_rows' => true ) );
				foreach ( $posts as $post_item ) {
					$lines[] = '- [' . wp_strip_all_tags( $post_item->post_title ) . '](' . get_permalink( $post_item->ID ) . ')';
				}
				if ( class_exists( 'WooCommerce' ) ) {
					$lines[]  = '';
					$lines[]  = '## Featured Products';
					$products = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => $limit, 'no_found_rows' => true ) );
					foreach ( $products as $prod ) {
						$lines[] = '- [' . wp_strip_all_tags( $prod->post_title ) . '](' . get_permalink( $prod->ID ) . ')';
					}
				}
				$out = implode( "\n", $lines ) . "\n";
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
	'admin_menu',
	static function () {
		add_options_page(
			__( 'EOSITE AI & MCP Bridge', 'eosite-mcp-llms-ai-bridge' ),
			__( 'EOSITE AI Bridge', 'eosite-mcp-llms-ai-bridge' ),
			'manage_options',
			'eosite-ai-mcp-bridge',
			'eosite_mcp_render_admin_page'
		);
	}
);

function eosite_mcp_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['eosite_mcp_save'] ) && check_admin_referer( 'eosite_mcp_save_nonce' ) ) {
		update_option(
			EOSITE_MCP_OPT_CFG,
			array(
				'enable_llms_txt' => isset( $_POST['enable_llms_txt'] ) ? 1 : 0,
				'enable_ard_json' => isset( $_POST['enable_ard_json'] ) ? 1 : 0,
				'enable_mcp_rpc'  => isset( $_POST['enable_mcp_rpc'] ) ? 1 : 0,
				'max_posts'       => isset( $_POST['max_posts'] ) ? max( 10, min( 60, absint( wp_unslash( $_POST['max_posts'] ) ) ) ) : 25,
			),
			false
		);
		delete_transient( 'eosite_mcp_llms_short' );
		delete_transient( 'eosite_mcp_llms_full' );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'AI & MCP Bridge endpoints refreshed.', 'eosite-mcp-llms-ai-bridge' ) . '</p></div>';
	}
	$cfg = eosite_mcp_get_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'EOSITE AI & MCP Bridge — llms.txt & Agent Discovery', 'eosite-mcp-llms-ai-bridge' ); ?></h1>
		<p>
			<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">/llms.txt</a> &middot;
			<a href="<?php echo esc_url( home_url( '/.well-known/ard.json' ) ); ?>" target="_blank" rel="noopener noreferrer">/.well-known/ard.json</a> &middot;
			<code><?php echo esc_html( rest_url( 'eosite-ai/v1/mcp' ) ); ?></code> &middot;
			<a href="https://eosite.com/tools/robots-ai-generator/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'robots.txt AI Bot Builder ->', 'eosite-mcp-llms-ai-bridge' ); ?></a>
		</p>
		<form method="post" action="">
			<?php wp_nonce_field( 'eosite_mcp_save_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Active Discovery Endpoints', 'eosite-mcp-llms-ai-bridge' ); ?></th>
					<td>
						<label><input type="checkbox" name="enable_llms_txt" value="1" <?php checked( 1, (int) $cfg['enable_llms_txt'] ); ?>> <?php esc_html_e( 'Serve cached /llms.txt & /llms-full.txt', 'eosite-mcp-llms-ai-bridge' ); ?></label><br>
						<label><input type="checkbox" name="enable_ard_json" value="1" <?php checked( 1, (int) $cfg['enable_ard_json'] ); ?>> <?php esc_html_e( 'Serve /.well-known/ard.json Agent Discovery JSON', 'eosite-mcp-llms-ai-bridge' ); ?></label><br>
						<label><input type="checkbox" name="enable_mcp_rpc" value="1" <?php checked( 1, (int) $cfg['enable_mcp_rpc'] ); ?>> <?php esc_html_e( 'Enable read-only MCP JSON-RPC search endpoint', 'eosite-mcp-llms-ai-bridge' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="max_posts"><?php esc_html_e( 'Max Posts/Products in llms-full.txt', 'eosite-mcp-llms-ai-bridge' ); ?></label></th>
					<td><input type="number" id="max_posts" name="max_posts" min="10" max="60" value="<?php echo esc_attr( (string) $cfg['max_posts'] ); ?>" class="small-text"></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save AI Bridge Settings', 'eosite-mcp-llms-ai-bridge' ), 'primary', 'eosite_mcp_save' ); ?>
		</form>
	</div>
	<?php
}
