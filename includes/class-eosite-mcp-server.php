<?php
/**
 * Read-Only Model Context Protocol (MCP) JSON-RPC 2.0 Server & Admin REST API.
 *
 * @package EositeAgentDiscoveryMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Mcp_Server {

	/**
	 * Register REST routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register public MCP JSON-RPC endpoint and authenticated admin sandbox routes.
	 */
	public static function register_routes() {
		$cfg = Eosite_Mcp_Core::get_settings();

		if ( ! empty( $cfg['enable_mcp_rpc'] ) ) {
			register_rest_route(
				'eosite-mcp/v1',
				'/mcp',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'handle_mcp_request' ),
				)
			);
		}

		register_rest_route(
			'eosite-mcp/v1',
			'/admin/mcp-test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_test' ),
			)
		);

		register_rest_route(
			'eosite-mcp/v1',
			'/admin/purge-cache',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_purge' ),
			)
		);

		register_rest_route(
			'eosite-mcp/v1',
			'/admin/reset-bots',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_reset_bots' ),
			)
		);
	}

	/**
	 * Capability check for admin REST routes.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Handle admin sandbox test dispatch locally with latency metric.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_admin_test( WP_REST_Request $req ) {
		$start    = microtime( true );
		$response = self::handle_mcp_request( $req );
		$ms       = round( ( microtime( true ) - $start ) * 1000, 1 );
		$data     = $response->get_data();

		return rest_ensure_response(
			array(
				'duration_ms' => $ms,
				'rpc'         => $data,
			)
		);
	}

	/**
	 * Rebuild cached feeds from admin dashboard.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_admin_purge() {
		Eosite_Mcp_Core::purge_cache();
		$short = Eosite_Mcp_Core::build_llms_markdown( false );
		$full  = Eosite_Mcp_Core::build_llms_markdown( true );
		set_transient( 'eosite_mcp_llms_short', $short, 6 * HOUR_IN_SECONDS );
		set_transient( 'eosite_mcp_llms_full', $full, 6 * HOUR_IN_SECONDS );

		return rest_ensure_response(
			array(
				'short' => $short,
				'full'  => $full,
				'bytes' => strlen( $short ),
			)
		);
	}

	/**
	 * Clear recorded bot metrics.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_admin_reset_bots() {
		delete_transient( 'eosite_mcp_bot_buffer' );
		delete_option( EOSITE_MCP_OPT_BOTS );
		return rest_ensure_response( array( 'cleared' => true ) );
	}

	/**
	 * Process incoming MCP JSON-RPC 2.0 requests cleanly.
	 *
	 * @param WP_REST_Request $req Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_mcp_request( WP_REST_Request $req ) {
		$body   = $req->get_json_params();
		$body   = is_array( $body ) ? $body : array();
		$id     = isset( $body['id'] ) ? $body['id'] : 1;
		$method = sanitize_text_field( (string) ( $body['method'] ?? '' ) );

		if ( 'initialize' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'protocolVersion' => '2025-03-26',
						'serverInfo'      => array(
							'name'    => trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
							'version' => EOSITE_MCP_VERSION,
						),
						'capabilities'    => array(
							'tools' => new stdClass(),
						),
					),
				)
			);
		}

		if ( 'notifications/initialized' === $method || 'ping' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => new stdClass(),
				)
			);
		}

		if ( 'tools/list' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'tools' => self::get_tool_definitions(),
					),
				)
			);
		}

		if ( 'tools/call' === $method ) {
			$params    = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : array();
			$tool_name = sanitize_key( (string) ( $params['name'] ?? '' ) );
			$args      = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

			$result = self::dispatch_tool( $tool_name, $args );
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => $result,
				)
			);
		}

		return rest_ensure_response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => -32601,
					'message' => 'Method not found',
				),
			)
		);
	}

	/**
	 * Define all available read-only MCP tools.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_tool_definitions() {
		$tools = array(
			array(
				'name'        => 'search_site_content',
				'description' => 'Read-only search over published, public, non-passworded site posts, pages, and enabled post types.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query'     => array( 'type' => 'string', 'description' => 'Keyword search query.' ),
						'post_type' => array( 'type' => 'string', 'description' => 'Optional post type filter.' ),
						'limit'     => array( 'type' => 'integer', 'description' => 'Max results (1-15).' ),
					),
					'required'   => array( 'query' ),
				),
			),
			array(
				'name'        => 'get_page_markdown',
				'description' => 'Fetch clean Markdown body and metadata for a public, non-passworded post or page by URL or ID.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'url'     => array( 'type' => 'string', 'description' => 'Canonical post or page URL.' ),
						'post_id' => array( 'type' => 'integer', 'description' => 'Post ID if known.' ),
					),
				),
			),
			array(
				'name'        => 'list_site_topics',
				'description' => 'List top public site categories, tags, or product categories with counts and URLs.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy' => array( 'type' => 'string', 'description' => 'Taxonomy slug (category, post_tag, product_cat).' ),
						'limit'    => array( 'type' => 'integer', 'description' => 'Max terms (1-30).' ),
					),
				),
			),
		);

		if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' ) ) {
			$tools[] = array(
				'name'        => 'get_woocommerce_catalog',
				'description' => 'Read-only WooCommerce catalog search returning visible product pricing, SKU, currency, and stock status.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array( 'type' => 'string', 'description' => 'Product name or keyword.' ),
						'limit' => array( 'type' => 'integer', 'description' => 'Max products (1-15).' ),
					),
				),
			);
		}

		return $tools;
	}

	/**
	 * Dispatch a named MCP tool cleanly.
	 *
	 * @param string               $tool_name Tool identifier.
	 * @param array<string, mixed> $args      Tool arguments.
	 * @return array<string, mixed>
	 */
	private static function dispatch_tool( $tool_name, $args ) {
		switch ( $tool_name ) {
			case 'search_site_content':
				return self::tool_search_site_content( $args );
			case 'get_page_markdown':
				return self::tool_get_page_markdown( $args );
			case 'list_site_topics':
				return self::tool_list_site_topics( $args );
			case 'get_woocommerce_catalog':
				return self::tool_get_woocommerce_catalog( $args );
			default:
				return array(
					'isError' => true,
					'content' => array(
						array(
							'type' => 'text',
							'text' => 'Unknown tool requested.',
						),
					),
				);
		}
	}

	/**
	 * Tool: search_site_content (strictly filters passworded/excluded/noindex posts).
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private static function tool_search_site_content( $args ) {
		$query          = sanitize_text_field( (string) ( $args['query'] ?? '' ) );
		$limit          = max( 1, min( 15, absint( $args['limit'] ?? 8 ) ) );
		$allowed_types  = Eosite_Mcp_Core::get_enabled_post_types();
		$requested_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		$types          = ( '' !== $requested_type && in_array( $requested_type, $allowed_types, true ) )
			? array( $requested_type )
			: $allowed_types;

		$q = new WP_Query(
			array(
				's'              => $query,
				'post_type'      => $types,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $limit + 5,
				'no_found_rows'  => true,
			)
		);

		$items = array();
		foreach ( $q->posts as $p ) {
			if ( ! Eosite_Mcp_Core::is_post_eligible( $p ) ) {
				continue;
			}
			$items[] = array(
				'id'      => (int) $p->ID,
				'title'   => trim( wp_strip_all_tags( $p->post_title ) ),
				'url'     => esc_url_raw( (string) get_permalink( $p->ID ) ),
				'type'    => $p->post_type,
				'excerpt' => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 28 ),
			);
			if ( count( $items ) >= $limit ) {
				break;
			}
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $items, JSON_UNESCAPED_SLASHES ),
				),
			),
		);
	}

	/**
	 * Tool: get_page_markdown (strictly verifies public visibility & no password).
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private static function tool_get_page_markdown( $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$url     = isset( $args['url'] ) ? esc_url_raw( (string) $args['url'] ) : '';

		if ( $post_id <= 0 && '' !== $url ) {
			$post_id = (int) url_to_postid( $url );
		}

		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! ( $post instanceof WP_Post ) || ! Eosite_Mcp_Core::is_post_eligible( $post ) ) {
			return array(
				'isError' => true,
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'Requested public content could not be found or is restricted.',
					),
				),
			);
		}

		$enabled_types = Eosite_Mcp_Core::get_enabled_post_types();
		if ( ! in_array( $post->post_type, $enabled_types, true ) ) {
			return array(
				'isError' => true,
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'Post type is disabled for AI discovery.',
					),
				),
			);
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => Eosite_Mcp_Core::build_post_markdown( $post ),
				),
			),
		);
	}

	/**
	 * Tool: list_site_topics.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private static function tool_list_site_topics( $args ) {
		$tax   = isset( $args['taxonomy'] ) ? sanitize_key( (string) $args['taxonomy'] ) : 'category';
		$limit = max( 1, min( 30, absint( $args['limit'] ?? 15 ) ) );

		$allowed_tax = array( 'category', 'post_tag' );
		if ( taxonomy_exists( 'product_cat' ) ) {
			$allowed_tax[] = 'product_cat';
		}
		if ( ! in_array( $tax, $allowed_tax, true ) || ! taxonomy_exists( $tax ) ) {
			$tax = 'category';
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => true,
				'number'     => $limit,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		$out = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$out[] = array(
					'name'  => wp_strip_all_tags( $term->name ),
					'slug'  => $term->slug,
					'count' => (int) $term->count,
					'url'   => esc_url_raw( (string) $link ),
				);
			}
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $out, JSON_UNESCAPED_SLASHES ),
				),
			),
		);
	}

	/**
	 * Tool: get_woocommerce_catalog (strictly excludes passworded & hidden products).
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private static function tool_get_woocommerce_catalog( $args ) {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return array(
				'isError' => true,
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'WooCommerce is not active on this site.',
					),
				),
			);
		}

		$query = sanitize_text_field( (string) ( $args['query'] ?? '' ) );
		$limit = max( 1, min( 15, absint( $args['limit'] ?? 8 ) ) );

		$q = new WP_Query(
			array(
				's'              => $query,
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $limit + 5,
				'no_found_rows'  => true,
			)
		);

		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$items    = array();
		foreach ( $q->posts as $p ) {
			if ( ! Eosite_Mcp_Core::is_post_eligible( $p ) ) {
				continue;
			}
			$product = wc_get_product( $p->ID );
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}
			$items[] = array(
				'id'            => (int) $p->ID,
				'name'          => trim( wp_strip_all_tags( $product->get_name() ) ),
				'sku'           => sanitize_text_field( (string) $product->get_sku() ),
				'price'         => (string) $product->get_price(),
				'regular_price' => (string) $product->get_regular_price(),
				'sale_price'    => (string) $product->get_sale_price(),
				'currency'      => $currency,
				'stock_status'  => (string) $product->get_stock_status(),
				'in_stock'      => (bool) $product->is_in_stock(),
				'url'           => esc_url_raw( (string) get_permalink( $p->ID ) ),
				'summary'       => wp_trim_words( wp_strip_all_tags( (string) $product->get_short_description() ), 25 ),
			);
			if ( count( $items ) >= $limit ) {
				break;
			}
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $items, JSON_UNESCAPED_SLASHES ),
				),
			),
		);
	}
}
