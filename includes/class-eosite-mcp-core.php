<?php
/**
 * Core Discovery Feeds, Markdown Converter, Eligibility Guards & Bot Telemetry.
 *
 * @package EositeAgentDiscoveryMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Mcp_Core {

	/**
	 * Supported AI crawler user-agent identifiers.
	 *
	 * @var array<int, string>
	 */
	const BOT_AGENTS = array(
		'OAI-SearchBot',
		'GPTBot',
		'ChatGPT-User',
		'ClaudeBot',
		'PerplexityBot',
		'Google-Extended',
	);

	/**
	 * Wire core WordPress hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'render_head_links' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'serve_endpoints' ), 1 );
		add_action( 'save_post', array( __CLASS__, 'purge_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'purge_cache' ) );
		add_action( 'eosite_mcp_flush_bot_metrics', array( __CLASS__, 'flush_bot_buffer' ) );
	}

	/**
	 * Return default plugin options.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'enable_llms_txt'    => 1,
			'enable_ard_json'    => 1,
			'enable_mcp_rpc'     => 1,
			'enable_post_md'     => 1,
			'respect_noindex'    => 1,
			'exclude_wc_utility' => 1,
			'track_bots'         => 1,
			'post_types'         => array( 'post', 'page', 'product' ),
			'max_posts'          => 25,
			'custom_note'        => '',
		);
	}

	/**
	 * Retrieve merged plugin settings safely.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$defaults = self::get_default_settings();
		$saved    = get_option( EOSITE_MCP_OPT_CFG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = wp_parse_args( $saved, $defaults );
		if ( ! is_array( $merged['post_types'] ) || empty( $merged['post_types'] ) ) {
			$merged['post_types'] = array( 'post', 'page' );
		}
		return $merged;
	}

	/**
	 * Purge cached /llms.txt and /llms-full.txt payloads.
	 */
	public static function purge_cache() {
		delete_transient( 'eosite_mcp_llms_short' );
		delete_transient( 'eosite_mcp_llms_full' );
	}

	/**
	 * Resolve public post types allowed for discovery.
	 *
	 * @return array<string, string> Map of slug => label.
	 */
	public static function get_available_post_types() {
		$objects = get_post_types( array( 'public' => true ), 'objects' );
		$out     = array();
		foreach ( $objects as $slug => $obj ) {
			if ( 'attachment' === $slug ) {
				continue;
			}
			$out[ $slug ] = isset( $obj->labels->name ) ? (string) $obj->labels->name : $slug;
		}
		return $out;
	}

	/**
	 * Return active post types selected in settings (intersected with public types).
	 *
	 * @return array<int, string>
	 */
	public static function get_enabled_post_types() {
		$cfg       = self::get_settings();
		$available = array_keys( self::get_available_post_types() );
		$selected  = array_intersect( array_map( 'sanitize_key', (array) $cfg['post_types'] ), $available );
		return ! empty( $selected ) ? array_values( $selected ) : array( 'post', 'page' );
	}

	/**
	 * Resolve WordPress Sitemap index URL safely regardless of permalink structure.
	 *
	 * @return string
	 */
	public static function get_sitemap_index_url() {
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$server = wp_sitemaps_get_server();
			if ( $server && isset( $server->index ) && method_exists( $server->index, 'get_index_url' ) ) {
				$url = (string) $server->index->get_index_url();
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return home_url( '/' );
	}

	/**
	 * Check whether a post is safe & eligible for AI discovery and MCP tools.
	 *
	 * Strictly blocks non-published, password-protected, excluded, noindex,
	 * hidden WooCommerce catalog items, and transactional WooCommerce pages.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	public static function is_post_eligible( $post ) {
		if ( ! ( $post instanceof WP_Post ) ) {
			return false;
		}
		if ( 'publish' !== $post->post_status ) {
			return false;
		}
		if ( '' !== (string) $post->post_password || post_password_required( $post ) ) {
			return false;
		}
		if ( get_post_meta( $post->ID, '_eosite_mcp_exclude', true ) ) {
			return false;
		}

		$cfg = self::get_settings();

		if ( ! empty( $cfg['exclude_wc_utility'] ) && function_exists( 'wc_get_page_id' ) && 'page' === $post->post_type ) {
			$wc_utility_ids = array_filter(
				array(
					(int) wc_get_page_id( 'cart' ),
					(int) wc_get_page_id( 'checkout' ),
					(int) wc_get_page_id( 'myaccount' ),
				)
			);
			if ( in_array( (int) $post->ID, $wc_utility_ids, true ) ) {
				return false;
			}
		}

		if ( ! empty( $cfg['respect_noindex'] ) ) {
			if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
				return false;
			}
			if ( 'yes' === (string) get_post_meta( $post->ID, '_seopress_robots_index', true ) ) {
				return false;
			}
			$rm_robots = get_post_meta( $post->ID, 'rank_math_robots', true );
			if ( is_array( $rm_robots ) && in_array( 'noindex', $rm_robots, true ) ) {
				return false;
			}
		}

		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product || 'hidden' === $product->get_catalog_visibility() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Convert WordPress HTML / block markup cleanly into readable Markdown.
	 *
	 * @param string $html Raw post content HTML.
	 * @return string
	 */
	public static function html_to_markdown( $html ) {
		$html = strip_shortcodes( (string) $html );
		$html = (string) preg_replace( '/<!--\s*\/?wp:[^>]*-->/is', '', $html );
		$html = (string) preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', '', $html );

		for ( $lvl = 1; $lvl <= 6; $lvl++ ) {
			$hashes = str_repeat( '#', $lvl );
			$html   = (string) preg_replace_callback(
				'/<h' . $lvl . '[^>]*>(.*?)<\/h' . $lvl . '>/is',
				static function ( $m ) use ( $hashes ) {
					$txt = trim( wp_strip_all_tags( $m[1] ) );
					return '' !== $txt ? "\n\n" . $hashes . ' ' . $txt . "\n\n" : '';
				},
				$html
			);
		}

		$html = (string) preg_replace_callback(
			'/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
			static function ( $m ) {
				$url = esc_url_raw( $m[1] );
				$txt = trim( wp_strip_all_tags( $m[2] ) );
				if ( '' === $txt || '' === $url ) {
					return $txt;
				}
				return '[' . $txt . '](' . $url . ')';
			},
			$html
		);

		$html = (string) preg_replace( '/<(strong|b)[^>]*>(.*?)<\/\1>/is', '**$2**', $html );
		$html = (string) preg_replace( '/<(em|i)[^>]*>(.*?)<\/\1>/is', '*$2*', $html );
		$html = (string) preg_replace( '/<pre[^>]*>(.*?)<\/pre>/is', "\n\n```\n$1\n```\n\n", $html );
		$html = (string) preg_replace( '/<code[^>]*>(.*?)<\/code>/is', '`$1`', $html );
		$html = (string) preg_replace( '/<blockquote[^>]*>(.*?)<\/blockquote>/is', "\n\n> $1\n\n", $html );
		$html = (string) preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "\n- $1", $html );
		$html = (string) preg_replace( '/<br\s*\/?>/is', "\n", $html );
		$html = (string) preg_replace( '/<\/(p|div|ul|ol|tr|section|article)>/is', "\n\n", $html );

		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Build single-post Markdown payload safely.
	 *
	 * @param WP_Post $post Eligible post object.
	 * @return string
	 */
	public static function build_post_markdown( $post ) {
		$lines = array(
			'# ' . trim( wp_strip_all_tags( $post->post_title ) ),
			'',
			'- URL: ' . esc_url_raw( (string) get_permalink( $post->ID ) ),
			'- Type: ' . sanitize_key( $post->post_type ),
			'- Published: ' . get_the_date( 'Y-m-d', $post ),
			'- Modified: ' . get_the_modified_date( 'Y-m-d', $post ),
		);

		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
				$lines[]  = '- Price: ' . trim( (string) $product->get_price() . ' ' . $currency );
				$lines[]  = '- Stock: ' . ( $product->is_in_stock() ? 'In Stock' : 'Out of Stock' );
				if ( '' !== (string) $product->get_sku() ) {
					$lines[] = '- SKU: ' . sanitize_text_field( (string) $product->get_sku() );
				}
			}
		}

		$lines[] = '';
		$lines[] = self::html_to_markdown( (string) $post->post_content );

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build cached /llms.txt or /llms-full.txt Markdown directory.
	 *
	 * @param bool $full Whether to include full post quota and short summaries.
	 * @return string
	 */
	public static function build_llms_markdown( $full = false ) {
		$cfg   = self::get_settings();
		$limit = $full ? max( 10, min( 60, (int) $cfg['max_posts'] ) ) : 12;
		$types = self::get_enabled_post_types();

		$lines = array(
			'# ' . trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
			'',
			'> ' . trim( wp_strip_all_tags( get_bloginfo( 'description' ) ) ),
			'> Canonical URL: ' . esc_url_raw( home_url( '/' ) ),
			'> Sitemap: ' . esc_url_raw( self::get_sitemap_index_url() ),
		);

		if ( ! empty( $cfg['custom_note'] ) ) {
			$lines[] = '> ' . sanitize_text_field( (string) $cfg['custom_note'] );
		}

		foreach ( $types as $post_type ) {
			$obj        = get_post_type_object( $post_type );
			$section    = $obj && isset( $obj->labels->name ) ? (string) $obj->labels->name : ucfirst( $post_type );
			$batch_size = ( 'page' === $post_type && ! $full ) ? 15 : $limit;

			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'has_password'   => false,
					'posts_per_page' => $batch_size + 10,
					'orderby'        => 'page' === $post_type ? 'menu_order date' : 'date',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);

			$entries = array();
			foreach ( $posts as $post_item ) {
				if ( ! self::is_post_eligible( $post_item ) ) {
					continue;
				}
				$title = trim( wp_strip_all_tags( $post_item->post_title ) );
				$url   = esc_url_raw( (string) get_permalink( $post_item->ID ) );
				$line  = '- [' . $title . '](' . $url . ')';

				if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
					$product = wc_get_product( $post_item->ID );
					if ( $product ) {
						$price = wp_strip_all_tags( (string) wc_price( (float) $product->get_price() ) );
						$stock = $product->is_in_stock() ? 'In Stock' : 'Out of Stock';
						$line .= ' (' . $price . ', ' . $stock . ')';
					}
				} elseif ( $full ) {
					$raw_excerpt = '' !== trim( (string) $post_item->post_excerpt )
						? wp_strip_all_tags( (string) $post_item->post_excerpt )
						: wp_strip_all_tags( strip_shortcodes( (string) $post_item->post_content ) );
					$summary     = wp_trim_words( $raw_excerpt, 20 );
					if ( '' !== $summary ) {
						$line .= ': ' . $summary;
					}
				}

				$entries[] = $line;
				if ( count( $entries ) >= $batch_size ) {
					break;
				}
			}

			if ( ! empty( $entries ) ) {
				$lines[] = '';
				$lines[] = '## ' . $section;
				$lines   = array_merge( $lines, $entries );
			}
		}

		if ( ! empty( $cfg['enable_mcp_rpc'] ) ) {
			$lines[] = '';
			$lines[] = '## Model Context Protocol (MCP)';
			$lines[] = '- Read-Only JSON-RPC Endpoint: ' . esc_url_raw( rest_url( 'eosite-mcp/v1/mcp' ) );
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build /.well-known/ard.json discovery manifest payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_ard_manifest() {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$name = trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
		$cfg  = self::get_settings();

		$entries = array();
		if ( ! empty( $cfg['enable_llms_txt'] ) ) {
			$entries[] = array(
				'identifier'  => 'urn:wp:' . $host . ':llms',
				'displayName' => $name . ' LLM Context',
				'type'        => 'text/markdown',
				'url'         => esc_url_raw( home_url( '/llms.txt' ) ),
			);
			$entries[] = array(
				'identifier'  => 'urn:wp:' . $host . ':llms-full',
				'displayName' => $name . ' Full Context',
				'type'        => 'text/markdown',
				'url'         => esc_url_raw( home_url( '/llms-full.txt' ) ),
			);
		}
		if ( ! empty( $cfg['enable_mcp_rpc'] ) ) {
			$entries[] = array(
				'identifier'  => 'urn:wp:' . $host . ':mcp',
				'displayName' => 'Read-Only MCP Discovery Server',
				'type'        => 'application/json',
				'url'         => esc_url_raw( rest_url( 'eosite-mcp/v1/mcp' ) ),
			);
		}

		return array(
			'specVersion'       => '0.91',
			'discoveryStandard' => 'Agent Resource Discovery',
			'name'              => $name,
			'description'       => trim( wp_strip_all_tags( get_bloginfo( 'description' ) ) ),
			'url'               => esc_url_raw( home_url( '/' ) ),
			'sitemap'           => esc_url_raw( self::get_sitemap_index_url() ),
			'entries'           => $entries,
		);
	}

	/**
	 * Render discovery <link> tags once cleanly in <head>.
	 */
	public static function render_head_links() {
		$cfg = self::get_settings();
		if ( ! empty( $cfg['enable_llms_txt'] ) ) {
			echo '<link rel="alternate" type="text/markdown" title="' . esc_attr__( 'AI Context Feed (llms.txt)', 'eosite-agent-discovery-for-mcp' ) . '" href="' . esc_url( home_url( '/llms.txt' ) ) . '">' . "\n";
		}
		if ( ! empty( $cfg['enable_ard_json'] ) ) {
			echo '<link rel="ard" type="application/json" title="' . esc_attr__( 'Agent Resource Discovery', 'eosite-agent-discovery-for-mcp' ) . '" href="' . esc_url( home_url( '/.well-known/ard.json' ) ) . '">' . "\n";
		}
		if ( ! empty( $cfg['enable_post_md'] ) && is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && self::is_post_eligible( $post ) ) {
				$md_url = add_query_arg( 'eosite_md', '1', get_permalink( $post->ID ) );
				echo '<link rel="alternate" type="text/markdown" title="' . esc_attr__( 'Markdown Version', 'eosite-agent-discovery-for-mcp' ) . '" href="' . esc_url( $md_url ) . '">' . "\n";
			}
		}
	}

	/**
	 * Record AI crawler visits into a lightweight transient buffer without writing wp_options on every GET.
	 */
	private static function record_bot_visit() {
		$cfg = self::get_settings();
		if ( empty( $cfg['track_bots'] ) ) {
			return;
		}
		$req_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$ua         = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( 'GET' !== $req_method || '' === $ua ) {
			return;
		}
		foreach ( self::BOT_AGENTS as $bot ) {
			if ( false !== stripos( $ua, $bot ) ) {
				$buf = get_transient( 'eosite_mcp_bot_buffer' );
				$buf = is_array( $buf ) ? $buf : array();
				$buf[ $bot ] = (int) ( $buf[ $bot ] ?? 0 ) + 1;
				set_transient( 'eosite_mcp_bot_buffer', $buf, DAY_IN_SECONDS );
				if ( array_sum( $buf ) >= 20 ) {
					self::flush_bot_buffer();
				}
				break;
			}
		}
	}

	/**
	 * Flush buffered AI bot counts into persistent non-autoloaded option.
	 */
	public static function flush_bot_buffer() {
		$buf = get_transient( 'eosite_mcp_bot_buffer' );
		if ( ! is_array( $buf ) || empty( $buf ) ) {
			return;
		}
		delete_transient( 'eosite_mcp_bot_buffer' );
		$saved = get_option( EOSITE_MCP_OPT_BOTS, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( $buf as $bot => $count ) {
			$key           = sanitize_text_field( (string) $bot );
			$saved[ $key ] = (int) ( $saved[ $key ] ?? 0 ) + (int) $count;
		}
		update_option( EOSITE_MCP_OPT_BOTS, $saved, false );
	}

	/**
	 * Merge persisted and buffered AI crawler hit counts for display.
	 *
	 * @return array<string, int>
	 */
	public static function get_bot_hits() {
		$saved = get_option( EOSITE_MCP_OPT_BOTS, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$buf   = get_transient( 'eosite_mcp_bot_buffer' );
		if ( is_array( $buf ) ) {
			foreach ( $buf as $bot => $count ) {
				$key           = sanitize_text_field( (string) $bot );
				$saved[ $key ] = (int) ( $saved[ $key ] ?? 0 ) + (int) $count;
			}
		}
		arsort( $saved );
		return $saved;
	}

	/**
	 * Serve /llms.txt, /llms-full.txt, /.well-known/ard.json, and ?eosite_md=1 endpoints cleanly.
	 */
	public static function serve_endpoints() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		self::record_bot_visit();

		$cfg  = self::get_settings();
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$req_path  = isset( $_SERVER['REQUEST_URI'] )
			? trim( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ), '/' )
			: '';
		if ( '' !== $home_path && 0 === strpos( $req_path, $home_path ) ) {
			$req_path = ltrim( substr( $req_path, strlen( $home_path ) ), '/' );
		}
		$path = '/' . $req_path;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only query parameter for Markdown content view.
		if ( ! empty( $cfg['enable_post_md'] ) && isset( $_GET['eosite_md'] ) && '1' === sanitize_key( wp_unslash( $_GET['eosite_md'] ) ) && is_singular() ) {
			$post = get_queried_object();
			if ( ! ( $post instanceof WP_Post ) || ! self::is_post_eligible( $post ) ) {
				status_header( 404 );
				exit;
			}
			self::send_markdown_response( self::build_post_markdown( $post ) );
		}

		if ( ( '/llms.txt' === $path || '/llms-full.txt' === $path ) && ! empty( $cfg['enable_llms_txt'] ) ) {
			$full      = ( '/llms-full.txt' === $path );
			$cache_key = $full ? 'eosite_mcp_llms_full' : 'eosite_mcp_llms_short';
			$out       = get_transient( $cache_key );
			if ( false === $out ) {
				$out = self::build_llms_markdown( $full );
				set_transient( $cache_key, $out, 6 * HOUR_IN_SECONDS );
			}
			self::send_markdown_response( (string) $out );
		}

		if ( ( '/ard.json' === $path || '/.well-known/ard.json' === $path ) && ! empty( $cfg['enable_ard_json'] ) ) {
			header( 'Access-Control-Allow-Origin: *' );
			header( 'X-Content-Type-Options: nosniff' );
			wp_send_json( self::build_ard_manifest(), 200, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		}
	}

	/**
	 * Output plain-text UTF-8 Markdown safely without HTML entity corruption.
	 *
	 * @param string $markdown Sanitized Markdown text.
	 */
	private static function send_markdown_response( $markdown ) {
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: all' );
		// Output is strictly text/plain with nosniff header and all nodes pre-stripped via wp_strip_all_tags/esc_url_raw.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $markdown;
		exit;
	}
}
