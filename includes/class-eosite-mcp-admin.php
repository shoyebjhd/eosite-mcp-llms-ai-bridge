<?php
/**
 * Admin Studio v2 UI, Post Exclusions Metabox & Diagnostics.
 *
 * @package EositeAgentDiscoveryMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Mcp_Admin {

	/**
	 * Wire admin menu, assets, plugin links, and post metabox.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_MCP_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );
		add_action( 'save_post', array( __CLASS__, 'save_metabox' ) );
	}

	/**
	 * Add direct Studio link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=eosite-agent-discovery' ) ),
				esc_html__( 'Discovery Studio', 'eosite-agent-discovery-for-mcp' )
			)
		);
		return $links;
	}

	/**
	 * Register Settings -> EOSITE Agent Discovery page.
	 */
	public static function register_menu() {
		add_options_page(
			__( 'EOSITE Agent Discovery for MCP', 'eosite-agent-discovery-for-mcp' ),
			__( 'EOSITE Discovery', 'eosite-agent-discovery-for-mcp' ),
			'manage_options',
			'eosite-agent-discovery',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue Studio CSS & JS strictly on this plugin's screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'settings_page_eosite-agent-discovery' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-mcp-admin', EOSITE_MCP_URL . 'assets/admin.css', array(), EOSITE_MCP_VERSION );
		wp_enqueue_script( 'eosite-mcp-admin', EOSITE_MCP_URL . 'assets/admin.js', array(), EOSITE_MCP_VERSION, true );
		wp_localize_script(
			'eosite-mcp-admin',
			'EOSITE_MCP_ADMIN',
			array(
				'restRoot'  => esc_url_raw( rest_url( 'eosite-mcp/v1/' ) ),
				'mcpUrl'    => esc_url_raw( rest_url( 'eosite-mcp/v1/mcp' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'hasWoo'    => class_exists( 'WooCommerce' ) ? 1 : 0,
				'i18n'      => array(
					'copied'       => __( 'Copied to clipboard.', 'eosite-agent-discovery-for-mcp' ),
					'rebuilt'      => __( 'Cached /llms.txt and /llms-full.txt feeds rebuilt.', 'eosite-agent-discovery-for-mcp' ),
					'botsCleared'  => __( 'AI crawler telemetry counters reset.', 'eosite-agent-discovery-for-mcp' ),
					'running'      => __( 'Running MCP JSON-RPC request...', 'eosite-agent-discovery-for-mcp' ),
					'errorPrefix'  => __( 'Request error:', 'eosite-agent-discovery-for-mcp' ),
					'confirmReset' => __( 'Reset all recorded AI crawler visit counts?', 'eosite-agent-discovery-for-mcp' ),
				),
			)
		);
	}

	/**
	 * Register post sidebar metabox to opt specific posts out of AI feeds.
	 */
	public static function register_metabox() {
		$types = Eosite_Mcp_Core::get_enabled_post_types();
		foreach ( $types as $post_type ) {
			add_meta_box(
				'eosite-mcp-visibility',
				__( 'EOSITE AI Discovery', 'eosite-agent-discovery-for-mcp' ),
				array( __CLASS__, 'render_metabox' ),
				$post_type,
				'side',
				'low'
			);
		}
	}

	/**
	 * Render post sidebar metabox.
	 *
	 * @param WP_Post $post Current post object.
	 */
	public static function render_metabox( $post ) {
		wp_nonce_field( 'eosite_mcp_meta_save', 'eosite_mcp_meta_nonce' );
		$excluded = (bool) get_post_meta( $post->ID, '_eosite_mcp_exclude', true );
		$md_url   = add_query_arg( 'eosite_md', '1', get_permalink( $post->ID ) );
		?>
		<p>
			<label>
				<input type="checkbox" name="eosite_mcp_exclude" value="1" <?php checked( $excluded ); ?>>
				<?php esc_html_e( 'Exclude from /llms.txt & MCP search', 'eosite-agent-discovery-for-mcp' ); ?>
			</label>
		</p>
		<?php if ( 'publish' === $post->post_status && '' === (string) $post->post_password && ! $excluded ) : ?>
			<p class="description">
				<a href="<?php echo esc_url( $md_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Preview Markdown View', 'eosite-agent-discovery-for-mcp' ); ?> &nearr;
				</a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save metabox exclusion flag safely.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_metabox( $post_id ) {
		if ( ! isset( $_POST['eosite_mcp_meta_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['eosite_mcp_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'eosite_mcp_meta_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['eosite_mcp_exclude'] ) ) {
			update_post_meta( $post_id, '_eosite_mcp_exclude', '1' );
		} else {
			delete_post_meta( $post_id, '_eosite_mcp_exclude' );
		}
		Eosite_Mcp_Core::purge_cache();
	}

	/**
	 * Handle settings save POST cleanly.
	 *
	 * @return string Notice text if saved.
	 */
	private static function maybe_save_settings() {
		if ( ! isset( $_POST['eosite_mcp_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		check_admin_referer( 'eosite_mcp_save_nonce' );

		$available_types = array_keys( Eosite_Mcp_Core::get_available_post_types() );
		$raw_types       = isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) )
			: array( 'post', 'page' );
		$selected_types  = array_values( array_intersect( $raw_types, $available_types ) );
		if ( empty( $selected_types ) ) {
			$selected_types = array( 'post', 'page' );
		}

		update_option(
			EOSITE_MCP_OPT_CFG,
			array(
				'enable_llms_txt'    => isset( $_POST['enable_llms_txt'] ) ? 1 : 0,
				'enable_ard_json'    => isset( $_POST['enable_ard_json'] ) ? 1 : 0,
				'enable_mcp_rpc'     => isset( $_POST['enable_mcp_rpc'] ) ? 1 : 0,
				'enable_post_md'     => isset( $_POST['enable_post_md'] ) ? 1 : 0,
				'respect_noindex'    => isset( $_POST['respect_noindex'] ) ? 1 : 0,
				'exclude_wc_utility' => isset( $_POST['exclude_wc_utility'] ) ? 1 : 0,
				'track_bots'         => isset( $_POST['track_bots'] ) ? 1 : 0,
				'post_types'         => $selected_types,
				'max_posts'          => isset( $_POST['max_posts'] ) ? max( 10, min( 60, absint( wp_unslash( $_POST['max_posts'] ) ) ) ) : 25,
				'custom_note'        => isset( $_POST['custom_note'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_note'] ) ) : '',
			),
			false
		);

		Eosite_Mcp_Core::purge_cache();
		return __( 'Discovery settings saved and Markdown caches rebuilt.', 'eosite-agent-discovery-for-mcp' );
	}

	/**
	 * Render Studio v2 Admin Screen.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice_msg    = self::maybe_save_settings();
		$cfg           = Eosite_Mcp_Core::get_settings();
		$preview_short = Eosite_Mcp_Core::build_llms_markdown( false );
		$preview_full  = Eosite_Mcp_Core::build_llms_markdown( true );
		$tools         = Eosite_Mcp_Server::get_tool_definitions();
		$sitemap_url   = Eosite_Mcp_Core::get_sitemap_index_url();
		$permalinks    = '' !== (string) get_option( 'permalink_structure', '' );
		$blog_public   = '1' === (string) get_option( 'blog_public', '1' );
		$bot_hits      = Eosite_Mcp_Core::get_bot_hits();
		$bot_total     = array_sum( array_map( 'intval', $bot_hits ) );
		$available_pt  = Eosite_Mcp_Core::get_available_post_types();

		$score = ( ! empty( $cfg['enable_llms_txt'] ) ? 30 : 0 )
			+ ( ! empty( $cfg['enable_ard_json'] ) ? 20 : 0 )
			+ ( ! empty( $cfg['enable_mcp_rpc'] ) ? 30 : 0 )
			+ ( ! empty( $cfg['enable_post_md'] ) ? 10 : 0 )
			+ ( $permalinks ? 10 : 0 );
		$dash  = round( ( $score / 100 ) * 251.3, 1 );

		$bots_txt = "# Allow major AI search & citation crawlers\n"
			. "User-agent: OAI-SearchBot\nAllow: /\n\n"
			. "User-agent: ChatGPT-User\nAllow: /\n\n"
			. "User-agent: PerplexityBot\nAllow: /\n\n"
			. "User-agent: ClaudeBot\nAllow: /\n\n"
			. 'Sitemap: ' . esc_url_raw( $sitemap_url );
		?>
		<div class="wrap eosite-mcp-studio">
			<div class="eosite-mcp-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="eosite-mcp-toast" role="status" aria-live="polite"><?php echo esc_html( $notice_msg ); ?></div>

			<div class="eosite-mcp-hero">
				<div>
					<div class="eosite-mcp-kicker">
						<span class="eosite-mcp-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'EOSITE MODEL CONTEXT PROTOCOL & AI DISCOVERY', 'eosite-agent-discovery-for-mcp' ); ?>
						<span class="eosite-mcp-ver">v<?php echo esc_html( EOSITE_MCP_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE Agent Discovery Studio', 'eosite-agent-discovery-for-mcp' ); ?></h1>
					<p><?php esc_html_e( 'Serve cached /llms.txt feeds, per-post Markdown views, /.well-known/ard.json manifests, and a read-only MCP JSON-RPC 2.0 tool server with strict password & privacy guards.', 'eosite-agent-discovery-for-mcp' ); ?></p>
				</div>
				<div class="eosite-mcp-hero-actions">
					<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer" class="eosite-mcp-btn eosite-mcp-btn-ghost">/llms.txt &nearr;</a>
					<a href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" rel="noopener noreferrer" class="eosite-mcp-btn eosite-mcp-btn-ghost">/llms-full.txt &nearr;</a>
					<a href="<?php echo esc_url( home_url( '/.well-known/ard.json' ) ); ?>" target="_blank" rel="noopener noreferrer" class="eosite-mcp-btn eosite-mcp-btn-primary">ard.json &nearr;</a>
				</div>
			</div>

			<div class="eosite-mcp-checklist" aria-label="<?php esc_attr_e( 'Setup Readiness Checklist', 'eosite-agent-discovery-for-mcp' ); ?>">
				<div class="eosite-mcp-step <?php echo ( ! empty( $cfg['enable_llms_txt'] ) && ! empty( $cfg['enable_mcp_rpc'] ) ) ? 'is-done' : ''; ?>">
					<span class="eosite-mcp-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Discovery Feeds Active', 'eosite-agent-discovery-for-mcp' ); ?></strong>
						<span><?php esc_html_e( '/llms.txt, ard.json & MCP JSON-RPC enabled', 'eosite-agent-discovery-for-mcp' ); ?></span>
					</div>
				</div>
				<div class="eosite-mcp-step <?php echo ( $permalinks && $blog_public ) ? 'is-done' : ''; ?>">
					<span class="eosite-mcp-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Permalinks & Indexing', 'eosite-agent-discovery-for-mcp' ); ?></strong>
						<span>
							<?php
							if ( ! $blog_public ) {
								esc_html_e( 'Search engine visibility is discouraged in Settings -> Reading', 'eosite-agent-discovery-for-mcp' );
							} elseif ( ! $permalinks ) {
								esc_html_e( 'Pretty permalinks recommended for clean /llms.txt & REST routes', 'eosite-agent-discovery-for-mcp' );
							} else {
								esc_html_e( 'Pretty permalinks & public indexing ready', 'eosite-agent-discovery-for-mcp' );
							}
							?>
						</span>
					</div>
				</div>
				<div class="eosite-mcp-step is-done">
					<span class="eosite-mcp-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Privacy & Password Guards', 'eosite-agent-discovery-for-mcp' ); ?></strong>
						<span><?php esc_html_e( 'Passworded, draft, hidden & transactional pages blocked', 'eosite-agent-discovery-for-mcp' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-mcp-kpi-grid">
				<div class="eosite-mcp-card eosite-mcp-gauge-card">
					<svg class="eosite-mcp-ring" viewBox="0 0 100 100" aria-hidden="true">
						<circle class="eosite-mcp-ring-bg" cx="50" cy="50" r="40"></circle>
						<circle class="eosite-mcp-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $dash . ' 251.3' ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-mcp-kpi-lbl"><?php esc_html_e( 'Discovery Score', 'eosite-agent-discovery-for-mcp' ); ?></div>
						<div class="eosite-mcp-kpi-val"><?php echo esc_html( (string) $score ); ?><span>%</span></div>
						<div class="eosite-mcp-kpi-sub"><?php esc_html_e( 'Protocol & permalink health', 'eosite-agent-discovery-for-mcp' ); ?></div>
					</div>
				</div>
				<div class="eosite-mcp-card">
					<div class="eosite-mcp-kpi-lbl"><?php esc_html_e( 'MCP Read-Only Tools', 'eosite-agent-discovery-for-mcp' ); ?></div>
					<div class="eosite-mcp-kpi-val"><?php echo ! empty( $cfg['enable_mcp_rpc'] ) ? esc_html( (string) count( $tools ) ) : esc_html__( 'OFF', 'eosite-agent-discovery-for-mcp' ); ?></div>
					<div class="eosite-mcp-kpi-sub"><?php echo class_exists( 'WooCommerce' ) ? esc_html__( 'Core + WooCommerce Catalog', 'eosite-agent-discovery-for-mcp' ) : esc_html__( 'Core Search, Markdown & Topics', 'eosite-agent-discovery-for-mcp' ); ?></div>
				</div>
				<div class="eosite-mcp-card">
					<div class="eosite-mcp-kpi-lbl"><?php esc_html_e( '/llms.txt Payload Size', 'eosite-agent-discovery-for-mcp' ); ?></div>
					<div class="eosite-mcp-kpi-val" id="eosite-mcp-kpi-bytes"><?php echo esc_html( number_format_i18n( round( strlen( $preview_short ) / 1024, 1 ), 1 ) ); ?><span> KB</span></div>
					<div class="eosite-mcp-kpi-sub"><?php esc_html_e( 'Cached 6h • auto-purged on save', 'eosite-agent-discovery-for-mcp' ); ?></div>
				</div>
				<div class="eosite-mcp-card">
					<div class="eosite-mcp-kpi-lbl"><?php esc_html_e( 'AI Crawler Visits (0 PII)', 'eosite-agent-discovery-for-mcp' ); ?></div>
					<div class="eosite-mcp-kpi-val" id="eosite-mcp-kpi-bots"><?php echo esc_html( number_format_i18n( $bot_total ) ); ?></div>
					<div class="eosite-mcp-kpi-sub"><?php esc_html_e( 'Transient-buffered bot telemetry', 'eosite-agent-discovery-for-mcp' ); ?></div>
				</div>
			</div>

			<div class="eosite-mcp-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Studio Sections', 'eosite-agent-discovery-for-mcp' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="eosite-mcp-tab is-active" data-tab="sandbox"><?php esc_html_e( 'MCP Sandbox & Live Feeds', 'eosite-agent-discovery-for-mcp' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-mcp-tab" data-tab="settings"><?php esc_html_e( 'Content & Discovery Rules', 'eosite-agent-discovery-for-mcp' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-mcp-tab" data-tab="telemetry"><?php esc_html_e( 'AI Crawlers & Robots Policy', 'eosite-agent-discovery-for-mcp' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-mcp-tab" data-tab="diagnostics"><?php esc_html_e( 'Endpoints & Diagnostics', 'eosite-agent-discovery-for-mcp' ); ?></button>
			</div>

			<div class="eosite-mcp-tab-pane is-active" role="tabpanel" data-pane="sandbox">
				<div class="eosite-mcp-two-col">
					<div class="eosite-mcp-panel">
						<div class="eosite-mcp-panel-head">
							<h2><?php esc_html_e( 'Interactive MCP JSON-RPC 2.0 Sandbox', 'eosite-agent-discovery-for-mcp' ); ?></h2>
							<span class="eosite-mcp-badge" id="eosite-mcp-latency"><?php esc_html_e( 'Ready', 'eosite-agent-discovery-for-mcp' ); ?></span>
						</div>
						<p class="eosite-mcp-muted"><?php esc_html_e( 'Public Endpoint:', 'eosite-agent-discovery-for-mcp' ); ?> <code><?php echo esc_html( rest_url( 'eosite-mcp/v1/mcp' ) ); ?></code></p>
						<div class="eosite-mcp-sandbox-form">
							<label for="eosite-mcp-tool-select" class="screen-reader-text"><?php esc_html_e( 'Select MCP Request', 'eosite-agent-discovery-for-mcp' ); ?></label>
							<select id="eosite-mcp-tool-select">
								<option value="tools/list"><?php esc_html_e( 'tools/list (Inspect Schema)', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<option value="initialize"><?php esc_html_e( 'initialize (Handshake)', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<option value="search_site_content" selected><?php esc_html_e( 'tools/call -> search_site_content', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<option value="get_page_markdown"><?php esc_html_e( 'tools/call -> get_page_markdown', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<option value="list_site_topics"><?php esc_html_e( 'tools/call -> list_site_topics', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<?php if ( class_exists( 'WooCommerce' ) ) : ?>
									<option value="get_woocommerce_catalog"><?php esc_html_e( 'tools/call -> get_woocommerce_catalog', 'eosite-agent-discovery-for-mcp' ); ?></option>
								<?php endif; ?>
							</select>
							<input type="text" id="eosite-mcp-arg-input" class="regular-text" placeholder="<?php esc_attr_e( 'Keyword, URL, Post ID, or taxonomy (e.g. category)...', 'eosite-agent-discovery-for-mcp' ); ?>">
							<button type="button" id="eosite-mcp-run-btn" class="eosite-mcp-btn eosite-mcp-btn-primary"><?php esc_html_e( 'Run Request', 'eosite-agent-discovery-for-mcp' ); ?></button>
						</div>
						<pre class="eosite-mcp-code" id="eosite-mcp-output"><?php esc_html_e( 'Select any MCP method or tool above and click "Run Request" to test the live JSON-RPC response.', 'eosite-agent-discovery-for-mcp' ); ?></pre>
					</div>

					<div class="eosite-mcp-panel">
						<div class="eosite-mcp-panel-head">
							<h2><?php esc_html_e( 'Live Markdown Context Preview', 'eosite-agent-discovery-for-mcp' ); ?></h2>
							<div class="eosite-mcp-btn-group">
								<button type="button" class="eosite-mcp-btn-sm is-active" id="eosite-mcp-view-short">/llms.txt</button>
								<button type="button" class="eosite-mcp-btn-sm" id="eosite-mcp-view-full">/llms-full.txt</button>
								<button type="button" class="eosite-mcp-btn-sm" id="eosite-mcp-rebuild-btn"><?php esc_html_e( 'Rebuild', 'eosite-agent-discovery-for-mcp' ); ?></button>
								<button type="button" class="eosite-mcp-btn-sm eosite-mcp-copy-btn" data-copy-target="eosite-mcp-llms-preview"><?php esc_html_e( 'Copy', 'eosite-agent-discovery-for-mcp' ); ?></button>
							</div>
						</div>
						<pre class="eosite-mcp-code" id="eosite-mcp-llms-preview" data-short="<?php echo esc_attr( $preview_short ); ?>" data-full="<?php echo esc_attr( $preview_full ); ?>"><?php echo esc_html( $preview_short ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-mcp-tab-pane" role="tabpanel" data-pane="settings">
				<div class="eosite-mcp-panel">
					<h2><?php esc_html_e( 'Discovery Feeds, Markdown Views & Safety Filters', 'eosite-agent-discovery-for-mcp' ); ?></h2>
					<form method="post" action="">
						<?php wp_nonce_field( 'eosite_mcp_save_nonce' ); ?>
						<div class="eosite-mcp-toggle-grid">
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="enable_llms_txt" value="1" <?php checked( 1, (int) $cfg['enable_llms_txt'] ); ?>>
								<div><strong><?php esc_html_e( 'Serve /llms.txt & /llms-full.txt', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Cached Markdown directory with head autodiscovery.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="enable_ard_json" value="1" <?php checked( 1, (int) $cfg['enable_ard_json'] ); ?>>
								<div><strong><?php esc_html_e( 'Serve /.well-known/ard.json', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Machine-readable Agent Resource Discovery manifest.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="enable_mcp_rpc" value="1" <?php checked( 1, (int) $cfg['enable_mcp_rpc'] ); ?>>
								<div><strong><?php esc_html_e( 'Enable MCP JSON-RPC Server', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Read-only site search, Markdown, topics & WooCommerce tools.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="enable_post_md" value="1" <?php checked( 1, (int) $cfg['enable_post_md'] ); ?>>
								<div><strong><?php esc_html_e( 'Per-Post Markdown (?eosite_md=1)', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Clean Markdown endpoint & head link on public posts.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="respect_noindex" value="1" <?php checked( 1, (int) $cfg['respect_noindex'] ); ?>>
								<div><strong><?php esc_html_e( 'Respect SEO noindex Directives', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Automatically omit posts marked noindex by SEO plugins.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="exclude_wc_utility" value="1" <?php checked( 1, (int) $cfg['exclude_wc_utility'] ); ?>>
								<div><strong><?php esc_html_e( 'Auto-Exclude Cart/Checkout/Account', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Keep transactional WooCommerce pages out of AI context.', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<label class="eosite-mcp-toggle-card">
								<input type="checkbox" name="track_bots" value="1" <?php checked( 1, (int) $cfg['track_bots'] ); ?>>
								<div><strong><?php esc_html_e( 'Cookieless AI Bot Counter', 'eosite-agent-discovery-for-mcp' ); ?></strong><span><?php esc_html_e( 'Logs only crawler name counts via transient buffer (0 PII).', 'eosite-agent-discovery-for-mcp' ); ?></span></div>
							</label>
							<div class="eosite-mcp-toggle-card">
								<div>
									<strong><label for="eosite-mcp-max-posts"><?php esc_html_e( 'Max Items Per Section (/llms-full.txt)', 'eosite-agent-discovery-for-mcp' ); ?></label></strong>
									<input type="number" id="eosite-mcp-max-posts" name="max_posts" min="10" max="60" value="<?php echo esc_attr( (string) $cfg['max_posts'] ); ?>" class="small-text">
								</div>
							</div>
						</div>

						<h3><?php esc_html_e( 'Included Public Post Types', 'eosite-agent-discovery-for-mcp' ); ?></h3>
						<div class="eosite-mcp-chip-row">
							<?php foreach ( $available_pt as $pt_slug => $pt_label ) : ?>
								<label class="eosite-mcp-chip">
									<input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( in_array( $pt_slug, (array) $cfg['post_types'], true ) ); ?>>
									<span><?php echo esc_html( $pt_label ); ?> (<code><?php echo esc_html( $pt_slug ); ?></code>)</span>
								</label>
							<?php endforeach; ?>
						</div>

						<p class="eosite-mcp-field">
							<label for="eosite-mcp-custom-note"><strong><?php esc_html_e( 'Curated Agent Note (prepended cleanly into /llms.txt):', 'eosite-agent-discovery-for-mcp' ); ?></strong></label>
							<input type="text" id="eosite-mcp-custom-note" name="custom_note" class="large-text" value="<?php echo esc_attr( (string) $cfg['custom_note'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Official product docs, pricing & SLAs verified at /pricing/', 'eosite-agent-discovery-for-mcp' ); ?>">
						</p>
						<p>
							<button type="submit" name="eosite_mcp_save" class="eosite-mcp-btn eosite-mcp-btn-primary"><?php esc_html_e( 'Save Settings & Rebuild Feeds', 'eosite-agent-discovery-for-mcp' ); ?></button>
						</p>
					</form>
				</div>
			</div>

			<div class="eosite-mcp-tab-pane" role="tabpanel" data-pane="telemetry">
				<div class="eosite-mcp-two-col">
					<div class="eosite-mcp-panel">
						<div class="eosite-mcp-panel-head">
							<h2><?php esc_html_e( 'AI Crawler Visits Breakdown', 'eosite-agent-discovery-for-mcp' ); ?></h2>
							<button type="button" class="eosite-mcp-btn-sm" id="eosite-mcp-reset-bots-btn"><?php esc_html_e( 'Reset Counters', 'eosite-agent-discovery-for-mcp' ); ?></button>
						</div>
						<p class="eosite-mcp-muted"><?php esc_html_e( 'Aggregate counts only — zero IP addresses, cookies, or visitor data stored.', 'eosite-agent-discovery-for-mcp' ); ?></p>
						<div class="eosite-mcp-bars" id="eosite-mcp-bot-bars">
							<?php
							$max_hit = max( 1, ! empty( $bot_hits ) ? max( array_map( 'intval', $bot_hits ) ) : 1 );
							foreach ( Eosite_Mcp_Core::BOT_AGENTS as $bot_name ) :
								$cnt = (int) ( $bot_hits[ $bot_name ] ?? 0 );
								$pct = round( ( $cnt / $max_hit ) * 100 );
								?>
								<div class="eosite-mcp-bar-row">
									<div class="eosite-mcp-bar-meta">
										<span><?php echo esc_html( $bot_name ); ?></span>
										<strong><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
									</div>
									<div class="eosite-mcp-bar-track"><div class="eosite-mcp-bar-fill" style="width:<?php echo esc_attr( (string) $pct ); ?>%"></div></div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="eosite-mcp-panel">
						<div class="eosite-mcp-panel-head">
							<h2><?php esc_html_e( 'Recommended AI Crawler robots.txt Rules', 'eosite-agent-discovery-for-mcp' ); ?></h2>
							<button type="button" class="eosite-mcp-btn-sm eosite-mcp-copy-btn" data-copy-target="eosite-mcp-robots-pre"><?php esc_html_e( 'Copy Policy', 'eosite-agent-discovery-for-mcp' ); ?></button>
						</div>
						<p class="eosite-mcp-muted"><?php esc_html_e( 'Includes your active WordPress Sitemap index URL resolved dynamically.', 'eosite-agent-discovery-for-mcp' ); ?></p>
						<pre class="eosite-mcp-code" id="eosite-mcp-robots-pre"><?php echo esc_html( $bots_txt ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-mcp-tab-pane" role="tabpanel" data-pane="diagnostics">
				<div class="eosite-mcp-panel">
					<h2><?php esc_html_e( 'Live Endpoints & Environment Diagnostics', 'eosite-agent-discovery-for-mcp' ); ?></h2>
					<table class="eosite-mcp-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Component', 'eosite-agent-discovery-for-mcp' ); ?></th>
								<th><?php esc_html_e( 'Value / URL', 'eosite-agent-discovery-for-mcp' ); ?></th>
								<th><?php esc_html_e( 'Status', 'eosite-agent-discovery-for-mcp' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><strong>/llms.txt</strong></td>
								<td><code><?php echo esc_html( home_url( '/llms.txt' ) ); ?></code></td>
								<td><span class="eosite-mcp-pill"><?php echo ! empty( $cfg['enable_llms_txt'] ) ? esc_html__( 'Active', 'eosite-agent-discovery-for-mcp' ) : esc_html__( 'Off', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
							<tr>
								<td><strong>/llms-full.txt</strong></td>
								<td><code><?php echo esc_html( home_url( '/llms-full.txt' ) ); ?></code></td>
								<td><span class="eosite-mcp-pill"><?php echo ! empty( $cfg['enable_llms_txt'] ) ? esc_html__( 'Active', 'eosite-agent-discovery-for-mcp' ) : esc_html__( 'Off', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
							<tr>
								<td><strong>/.well-known/ard.json</strong></td>
								<td><code><?php echo esc_html( home_url( '/.well-known/ard.json' ) ); ?></code></td>
								<td><span class="eosite-mcp-pill"><?php echo ! empty( $cfg['enable_ard_json'] ) ? esc_html__( 'Active', 'eosite-agent-discovery-for-mcp' ) : esc_html__( 'Off', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
							<tr>
								<td><strong>MCP JSON-RPC 2.0</strong></td>
								<td><code><?php echo esc_html( rest_url( 'eosite-mcp/v1/mcp' ) ); ?></code></td>
								<td><span class="eosite-mcp-pill"><?php echo ! empty( $cfg['enable_mcp_rpc'] ) ? esc_html__( 'Active', 'eosite-agent-discovery-for-mcp' ) : esc_html__( 'Off', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'Active Sitemap Index', 'eosite-agent-discovery-for-mcp' ); ?></strong></td>
								<td><code><?php echo esc_html( $sitemap_url ); ?></code></td>
								<td><span class="eosite-mcp-pill"><?php esc_html_e( 'Dynamic', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
							<tr>
								<td><strong>WP-CLI</strong></td>
								<td><code>wp eosite-mcp status</code> &bull; <code>wp eosite-mcp rebuild</code></td>
								<td><span class="eosite-mcp-pill"><?php esc_html_e( 'Included', 'eosite-agent-discovery-for-mcp' ); ?></span></td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
