<?php
/**
 * Admin UI: overview dashboard, settings screen and admin-post handlers.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class ARDC_Admin {

	const SELFTEST_TRANSIENT = 'ardc_selftest_';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'admin_menu', array( $this, 'add_submenus' ), 11 );
		add_action( 'admin_head', array( $this, 'print_admin_css' ) );
		add_action( 'admin_post_ardc_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_ardc_selftest', array( $this, 'handle_selftest' ) );
	}

	/**
	 * Top-level menu.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Aouwal AI Discovery Catalog', 'ard-ai-catalog' ),
			__( 'AI Discovery', 'ard-ai-catalog' ),
			'manage_options',
			'ard-ai-catalog',
			array( $this, 'render_dashboard' ),
			'dashicons-networking',
			81
		);
	}

	/**
	 * Settings submenu and rename the auto-created first submenu to "Overview".
	 */
	public function add_submenus() {
		add_submenu_page(
			'ard-ai-catalog',
			__( 'Aouwal AI Discovery Catalog Settings', 'ard-ai-catalog' ),
			__( 'Settings', 'ard-ai-catalog' ),
			'manage_options',
			'ardc-settings',
			array( $this, 'render_settings' )
		);

		global $submenu;
		if ( isset( $submenu['ard-ai-catalog'][0][2] ) && 'ard-ai-catalog' === $submenu['ard-ai-catalog'][0][2] ) {
			$submenu['ard-ai-catalog'][0][0] = __( 'Overview', 'ard-ai-catalog' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Renames the auto-created first submenu.
		}
	}

	/**
	 * Whether the current screen belongs to this plugin.
	 *
	 * @param WP_Screen $screen Screen object.
	 * @return bool
	 */
	private function is_plugin_screen( $screen ) {
		if ( isset( $screen->post_type ) && ARDC_Resource_CPT::POST_TYPE === $screen->post_type ) {
			return true;
		}
		$id = isset( $screen->id ) ? (string) $screen->id : '';
		return ( false !== strpos( $id, 'ard-ai-catalog' ) || false !== strpos( $id, 'ardc-settings' ) );
	}

	/**
	 * Print small admin styles on plugin screens.
	 */
	public function print_admin_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! $this->is_plugin_screen( $screen ) ) {
			return;
		}
		echo '<style id="ardc-admin-css">' . self::css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS.
	}

	/**
	 * Admin CSS.
	 *
	 * @return string
	 */
	private static function css() {
		return '.ardc-wrap .ardc-lead{max-width:900px;font-size:14px}'
			. '.ardc-cards{display:flex;flex-wrap:wrap;gap:12px;margin:16px 0 24px}'
			. '.ardc-card{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:12px 16px;min-width:150px;box-sizing:border-box}'
			. '.ardc-card-num{display:block;font-size:24px;font-weight:600;line-height:1.2}'
			. '.ardc-card-label{display:block;color:#50575e;font-size:12px;margin-top:2px}'
			. '.ardc-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.02em;background:#dcdcde;color:#1d2327}'
			. '.ardc-badge-error{background:#fcf0f1;color:#b32d2e;border:1px solid #d63638}'
			. '.ardc-badge-warning{background:#fcf9e8;color:#8a6100;border:1px solid #dba617}'
			. '.ardc-badge-info{background:#e5f5fa;color:#00718a;border:1px solid #72aee6}'
			. '.ardc-badge-ok{background:#edfaef;color:#007017;border:1px solid #68de7c}'
			. '.ardc-json{background:#1d2327;color:#e8e8e8;padding:14px;border-radius:4px;overflow:auto;max-height:460px;font-size:12px;line-height:1.5;white-space:pre}'
			. '.ardc-endpoints code{word-break:break-all}'
			. '.ardc-fields textarea.code{font-family:Consolas,Monaco,monospace}'
			. '.ardc-settings-section{margin-top:26px}'
			. '.ardc-selftest code{word-break:break-all}';
	}

	/**
	 * Overview dashboard.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$built       = ARDC_Manifest::build();
		$issues      = $built['issues'];
		$counts      = ARDC_Manifest::counts( $issues );
		$entry_count = isset( $built['manifest']['entries'] ) && is_array( $built['manifest']['entries'] ) ? count( $built['manifest']['entries'] ) : 0;
		$enabled     = (bool) ARDC_Settings::get( 'enabled' );

		$transient_key = self::SELFTEST_TRANSIENT . get_current_user_id();
		$selftest      = get_transient( $transient_key );
		if ( false !== $selftest ) {
			delete_transient( $transient_key );
		}

		$download_url  = wp_nonce_url( admin_url( 'admin-post.php?action=ardc_download' ), 'ardc_download' );
		$settings_url  = admin_url( 'admin.php?page=ardc-settings' );
		$new_url       = admin_url( 'post-new.php?post_type=' . ARDC_Resource_CPT::POST_TYPE );
		$resources_url = admin_url( 'edit.php?post_type=' . ARDC_Resource_CPT::POST_TYPE );

		$severity_labels = array(
			'error'   => __( 'Error', 'ard-ai-catalog' ),
			'warning' => __( 'Warning', 'ard-ai-catalog' ),
			'info'    => __( 'Info', 'ard-ai-catalog' ),
		);
		?>
		<div class="wrap ardc-wrap">
			<h1><?php esc_html_e( 'Aouwal AI Discovery Catalog', 'ard-ai-catalog' ); ?></h1>
			<p class="ardc-lead"><?php esc_html_e( 'This site publishes an Agentic Resource Discovery (ARD) manifest that is also a valid AI Catalog. AI agents and registries can find your resources through the well-known endpoints, HTTP Link headers, HTML link tags and robots.txt.', 'ard-ai-catalog' ); ?></p>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'Publishing is currently disabled, so the endpoints below are not being served by this plugin.', 'ard-ai-catalog' ); ?>
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Enable publishing in Settings', 'ard-ai-catalog' ); ?></a>
				</p></div>
			<?php endif; ?>

			<div class="ardc-cards">
				<div class="ardc-card">
					<span class="ardc-card-num"><?php echo esc_html( number_format_i18n( $entry_count ) ); ?></span>
					<span class="ardc-card-label"><?php esc_html_e( 'Entries in manifest', 'ard-ai-catalog' ); ?></span>
				</div>
				<div class="ardc-card">
					<span class="ardc-card-num"><?php echo esc_html( number_format_i18n( $counts['error'] ) ); ?></span>
					<span class="ardc-card-label"><?php esc_html_e( 'Errors', 'ard-ai-catalog' ); ?></span>
				</div>
				<div class="ardc-card">
					<span class="ardc-card-num"><?php echo esc_html( number_format_i18n( $counts['warning'] ) ); ?></span>
					<span class="ardc-card-label"><?php esc_html_e( 'Warnings', 'ard-ai-catalog' ); ?></span>
				</div>
				<div class="ardc-card">
					<span class="ardc-card-num"><span class="ardc-badge <?php echo $enabled ? 'ardc-badge-ok' : 'ardc-badge-warning'; ?>"><?php echo $enabled ? esc_html__( 'Enabled', 'ard-ai-catalog' ) : esc_html__( 'Disabled', 'ard-ai-catalog' ); ?></span></span>
					<span class="ardc-card-label"><?php esc_html_e( 'Publishing status', 'ard-ai-catalog' ); ?></span>
				</div>
			</div>

			<h2><?php esc_html_e( 'Endpoints', 'ard-ai-catalog' ); ?></h2>
			<table class="widefat striped ardc-endpoints">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Document', 'ard-ai-catalog' ); ?></th>
						<th><?php esc_html_e( 'URL', 'ard-ai-catalog' ); ?></th>
						<th><?php esc_html_e( 'Media type', 'ard-ai-catalog' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><strong><?php esc_html_e( 'ARD manifest', 'ard-ai-catalog' ); ?></strong><br /><code>/.well-known/ard.json</code></td>
						<td><a href="<?php echo esc_url( ARDC_Manifest::ard_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( ARDC_Manifest::ard_url() ); ?></a></td>
						<td><code>application/ai-catalog+json</code></td>
					</tr>
					<tr>
						<td><strong><?php esc_html_e( 'AI Catalog', 'ard-ai-catalog' ); ?></strong><br /><code>/.well-known/ai-catalog.json</code></td>
						<td><a href="<?php echo esc_url( ARDC_Manifest::catalog_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( ARDC_Manifest::catalog_url() ); ?></a></td>
						<td><code>application/ai-catalog+json</code></td>
					</tr>
					<?php if ( ARDC_Settings::get( 'auto_skill' ) ) : ?>
						<tr>
							<td><strong><?php esc_html_e( 'Site search skill', 'ard-ai-catalog' ); ?></strong><br /><code>SKILL.md</code></td>
							<td><a href="<?php echo esc_url( ARDC_Manifest::skill_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( ARDC_Manifest::skill_url() ); ?></a></td>
							<td><code>application/agent-skills+md</code></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<p>
				<a class="button button-primary" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download ard.json', 'ard-ai-catalog' ); ?></a>
				<a class="button" href="<?php echo esc_url( ARDC_Manifest::ard_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open endpoint', 'ard-ai-catalog' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ardc_selftest" />
				<?php wp_nonce_field( 'ardc_selftest', 'ardc_selftest_nonce' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Run endpoint self-test', 'ard-ai-catalog' ); ?></button>
				<span class="description"><?php esc_html_e( 'Requests the endpoints over HTTP and checks status, headers and JSON.', 'ard-ai-catalog' ); ?></span>
			</form>

			<?php if ( is_array( $selftest ) ) : ?>
				<h2><?php esc_html_e( 'Self-test results', 'ard-ai-catalog' ); ?></h2>
				<table class="widefat striped ardc-selftest">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Endpoint', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'HTTP', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'Content-Type', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'CORS', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'Result', 'ard-ai-catalog' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $selftest as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $row['label'] ); ?></strong><br /><code><?php echo esc_html( $row['url'] ); ?></code></td>
								<td><?php echo null === $row['status'] ? '&mdash;' : esc_html( (string) $row['status'] ); ?></td>
								<td><code><?php echo esc_html( '' !== $row['content_type'] ? $row['content_type'] : '—' ); ?></code></td>
								<td><code><?php echo esc_html( '' !== $row['cors'] ? $row['cors'] : '—' ); ?></code></td>
								<td><?php echo esc_html( $row['result'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Conformance checks', 'ard-ai-catalog' ); ?></h2>
			<?php if ( empty( $issues ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'No conformance issues found. The manifest passes the plugin\'s ARD v1.0 checks.', 'ard-ai-catalog' ); ?></p></div>
			<?php else : ?>
				<table class="widefat striped ardc-issues">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Severity', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'Entry', 'ard-ai-catalog' ); ?></th>
							<th><?php esc_html_e( 'Issue', 'ard-ai-catalog' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $issues as $issue ) : ?>
							<?php
							$severity = isset( $issue['severity'] ) ? $issue['severity'] : 'info';
							$label    = isset( $severity_labels[ $severity ] ) ? $severity_labels[ $severity ] : $severity;
							?>
							<tr>
								<td><span class="ardc-badge ardc-badge-<?php echo esc_attr( sanitize_html_class( $severity ) ); ?>"><?php echo esc_html( $label ); ?></span></td>
								<td><code><?php echo esc_html( '' !== $issue['entry'] ? $issue['entry'] : '—' ); ?></code></td>
								<td><?php echo esc_html( $issue['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Manifest preview', 'ard-ai-catalog' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Both /.well-known/ard.json and /.well-known/ai-catalog.json return this exact document.', 'ard-ai-catalog' ); ?></p>
			<p>
				<button type="button" class="button" id="ardc-copy-json" data-target="ardc-json"><?php esc_html_e( 'Copy JSON', 'ard-ai-catalog' ); ?></button>
				<span id="ardc-copy-status" aria-live="polite"></span>
			</p>
			<pre class="ardc-json" id="ardc-json"><?php echo esc_html( $built['json'] ); ?></pre>
			<script>
			( function () {
				var btn = document.getElementById( 'ardc-copy-json' );
				if ( ! btn || ! navigator.clipboard ) {
					return;
				}
				btn.addEventListener( 'click', function () {
					var pre = document.getElementById( btn.getAttribute( 'data-target' ) );
					var status = document.getElementById( 'ardc-copy-status' );
					navigator.clipboard.writeText( pre.textContent ).then( function () {
						if ( status ) {
							status.textContent = <?php echo wp_json_encode( __( 'Copied.', 'ard-ai-catalog' ) ); ?>;
						}
					}, function () {
						if ( status ) {
							status.textContent = <?php echo wp_json_encode( __( 'Copy failed. Select the JSON and copy it manually.', 'ard-ai-catalog' ) ); ?>;
						}
					} );
				} );
			}() );
			</script>

			<h2><?php esc_html_e( 'Get started', 'ard-ai-catalog' ); ?></h2>
			<ol class="ardc-lead">
				<li>
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Review the settings', 'ard-ai-catalog' ); ?></a>
					<?php esc_html_e( 'for the host name, identity and discovery signals.', 'ard-ai-catalog' ); ?>
				</li>
				<li>
					<a href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'Add an AI Resource', 'ard-ai-catalog' ); ?></a>
					<?php esc_html_e( 'for each MCP server, A2A agent, Agent Skill, Agent Plugin or API you publish, or', 'ard-ai-catalog' ); ?>
					<a href="<?php echo esc_url( $resources_url ); ?>"><?php esc_html_e( 'manage existing resources', 'ard-ai-catalog' ); ?></a>.
				</li>
				<li><?php esc_html_e( 'Run Chrome Lighthouse (or DevTools) on your homepage and look for the "ARD" / agent discoverability audit to confirm third-party validation.', 'ard-ai-catalog' ); ?></li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = ARDC_Settings::all();
		$domain = ARDC_Settings::domain();
		?>
		<div class="wrap ardc-wrap">
			<h1><?php esc_html_e( 'Aouwal AI Discovery Catalog Settings', 'ard-ai-catalog' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'ardc_settings' ); ?>

				<h2 class="ardc-settings-section"><?php esc_html_e( 'Publishing', 'ard-ai-catalog' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable publishing', 'ard-ai-catalog' ); ?></th>
						<td>
							<input type="hidden" name="ardc_settings[enabled]" value="0" />
							<label>
								<input type="checkbox" name="ardc_settings[enabled]" value="1" <?php checked( 1, (int) $s['enabled'] ); ?> />
								<?php esc_html_e( 'Serve the manifests, the site search skill, and the discovery links.', 'ard-ai-catalog' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_spec_version"><?php esc_html_e( 'specVersion', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<select id="ardc_spec_version" name="ardc_settings[spec_version]">
								<option value="0.9" <?php selected( '0.9', $s['spec_version'] ); ?>><?php esc_html_e( '0.9 — AI Catalog v0.9 Release Candidate (current ARD v1.0 pin)', 'ard-ai-catalog' ); ?></option>
								<option value="1.0" <?php selected( '1.0', $s['spec_version'] ); ?>><?php esc_html_e( '1.0 — AI Catalog v1.0', 'ard-ai-catalog' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Value written to the manifest\'s specVersion member (Major.Minor format).', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_cache_max_age"><?php esc_html_e( 'Cache lifetime (seconds)', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="number" class="small-text" id="ardc_cache_max_age" name="ardc_settings[cache_max_age]" min="0" max="86400" step="1" value="<?php echo esc_attr( (string) $s['cache_max_age'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Sent as Cache-Control: public, max-age=N. Use 0 to send no-cache. ETag and 304 Not Modified responses are always supported.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="ardc-settings-section"><?php esc_html_e( 'Host', 'ard-ai-catalog' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ardc_host_name"><?php esc_html_e( 'Display name', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="ardc_host_name" name="ardc_settings[host_name]" value="<?php echo esc_attr( $s['host_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Human-readable host name in the manifest\'s host object. Leave blank to use the site title.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_host_identifier"><?php esc_html_e( 'Host identifier', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="ardc_host_identifier" name="ardc_settings[host_identifier]" value="<?php echo esc_attr( $s['host_identifier'] ); ?>" placeholder="<?php echo esc_attr( 'did:web:' . $domain ); ?>" />
							<p class="description"><?php esc_html_e( 'Optional verifiable identifier for the host (DID or domain name). Leave blank to use did:web:<your-domain> automatically.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_host_documentation_url"><?php esc_html_e( 'Documentation URL', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="url" class="regular-text code" id="ardc_host_documentation_url" name="ardc_settings[host_documentation_url]" value="<?php echo esc_attr( $s['host_documentation_url'] ); ?>" placeholder="https://example.com/docs/ai" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_host_logo_url"><?php esc_html_e( 'Logo URL', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="ardc_host_logo_url" name="ardc_settings[host_logo_url]" value="<?php echo esc_attr( $s['host_logo_url'] ); ?>" placeholder="https://example.com/logo.png" />
							<p class="description"><?php esc_html_e( 'Optional logo URL. A data: URI is recommended by the AI Catalog specification so clients do not fetch an external image.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="ardc-settings-section"><?php esc_html_e( 'Entry publisher', 'ard-ai-catalog' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Publisher object', 'ard-ai-catalog' ); ?></th>
						<td>
							<input type="hidden" name="ardc_settings[include_publisher]" value="0" />
							<label>
								<input type="checkbox" name="ardc_settings[include_publisher]" value="1" <?php checked( 1, (int) $s['include_publisher'] ); ?> />
								<?php esc_html_e( 'Add a publisher object to every entry.', 'ard-ai-catalog' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_publisher_identifier"><?php esc_html_e( 'Publisher identifier', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="ardc_publisher_identifier" name="ardc_settings[publisher_identifier]" value="<?php echo esc_attr( $s['publisher_identifier'] ); ?>" placeholder="<?php echo esc_attr( 'did:web:' . $domain ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank to use the host identifier.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_publisher_display_name"><?php esc_html_e( 'Publisher display name', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="ardc_publisher_display_name" name="ardc_settings[publisher_display_name]" value="<?php echo esc_attr( $s['publisher_display_name'] ); ?>" placeholder="<?php echo esc_attr( ARDC_Settings::host_display_name() ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank to use the host display name.', 'ard-ai-catalog' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ardc_publisher_identity_type"><?php esc_html_e( 'Publisher identity type', 'ard-ai-catalog' ); ?></label></th>
						<td>
							<select id="ardc_publisher_identity_type" name="ardc_settings[publisher_identity_type]">
								<option value="did" <?php selected( 'did', $s['publisher_identity_type'] ); ?>><?php esc_html_e( 'did — decentralized identifier (did:web:…)', 'ard-ai-catalog' ); ?></option>
								<option value="dns" <?php selected( 'dns', $s['publisher_identity_type'] ); ?>><?php esc_html_e( 'dns — domain name', 'ard-ai-catalog' ); ?></option>
								<option value="https" <?php selected( 'https', $s['publisher_identity_type'] ); ?>><?php esc_html_e( 'https — HTTPS URL', 'ard-ai-catalog' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2 class="ardc-settings-section"><?php esc_html_e( 'Discovery', 'ard-ai-catalog' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Discovery links', 'ard-ai-catalog' ); ?></th>
						<td>
							<input type="hidden" name="ardc_settings[discovery_links]" value="0" />
							<label>
								<input type="checkbox" name="ardc_settings[discovery_links]" value="1" <?php checked( 1, (int) $s['discovery_links'] ); ?> />
								<?php esc_html_e( 'Advertise the manifest with Link headers, HTML link tags, and a robots.txt Agentmap directive.', 'ard-ai-catalog' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Built-in site search skill', 'ard-ai-catalog' ); ?></th>
						<td>
							<input type="hidden" name="ardc_settings[auto_skill]" value="0" />
							<label>
								<input type="checkbox" name="ardc_settings[auto_skill]" value="1" <?php checked( 1, (int) $s['auto_skill'] ); ?> />
								<?php esc_html_e( 'Publish a generated "wordpress-site-search" Agent Skill and its entry, so agents can search public site content through the WordPress REST API.', 'ard-ai-catalog' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Stream the manifest as a JSON download.
	 */
	public function handle_download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ard-ai-catalog' ) );
		}
		check_admin_referer( 'ardc_download' );

		$built = ARDC_Manifest::build();

		nocache_headers();
		header( 'Content-Type: application/ai-catalog+json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ard.json"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $built['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	/**
	 * Fetch the public endpoints over HTTP and store a short-lived report.
	 */
	public function handle_selftest() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ard-ai-catalog' ) );
		}
		check_admin_referer( 'ardc_selftest', 'ardc_selftest_nonce' );

		$targets = array(
			'ard.json'        => array(
				'url'  => ARDC_Manifest::ard_url(),
				'type' => 'json',
			),
			'ai-catalog.json' => array(
				'url'  => ARDC_Manifest::catalog_url(),
				'type' => 'json',
			),
		);
		if ( ARDC_Settings::get( 'auto_skill' ) ) {
			$targets['SKILL.md'] = array(
				'url'  => ARDC_Manifest::skill_url(),
				'type' => 'markdown',
			);
		}

		$results = array();
		foreach ( $targets as $label => $target ) {
			$row = array(
				'label'        => $label,
				'url'          => $target['url'],
				'status'       => null,
				'content_type' => '',
				'cors'         => '',
				'result'       => '',
			);

			$response = wp_remote_get(
				$target['url'],
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'headers'     => array(
						'Accept' => 'application/ai-catalog+json, text/markdown;q=0.9, */*;q=0.8',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				$row['result'] = sprintf(
					/* translators: %s: HTTP client error message. */
					__( 'Request failed: %s. Some hosts and local servers block loopback HTTP requests, so also open the URL directly in a browser.', 'ard-ai-catalog' ),
					$response->get_error_message()
				);
			} else {
				$row['status']       = (int) wp_remote_retrieve_response_code( $response );
				$row['content_type'] = (string) wp_remote_retrieve_header( $response, 'content-type' );
				$row['cors']         = (string) wp_remote_retrieve_header( $response, 'access-control-allow-origin' );
				$body                = (string) wp_remote_retrieve_body( $response );

				if ( 200 !== $row['status'] ) {
					$row['result'] = sprintf(
						/* translators: %d: HTTP status code. */
						__( 'Unexpected HTTP status %d. Check that publishing is enabled and that the server routes .well-known requests to WordPress.', 'ard-ai-catalog' ),
						$row['status']
					);
				} elseif ( 'json' === $target['type'] ) {
					$decoded = json_decode( $body, true );
					if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
						$row['result'] = __( 'Response is not valid JSON.', 'ard-ai-catalog' );
					} elseif ( ! isset( $decoded['entries'] ) || ! is_array( $decoded['entries'] ) ) {
						$row['result'] = __( 'JSON is missing an entries array.', 'ard-ai-catalog' );
					} else {
						$count         = count( $decoded['entries'] );
						$row['result'] = sprintf(
							/* translators: %d: number of entries. */
							_n( 'Valid manifest with %d entry.', 'Valid manifest with %d entries.', $count, 'ard-ai-catalog' ),
							$count
						);
					}
				} else {
					$row['result'] = ( 0 === strpos( ltrim( $body ), '---' ) )
						? __( 'Skill document returned with YAML frontmatter.', 'ard-ai-catalog' )
						: __( 'Skill response does not start with YAML frontmatter.', 'ard-ai-catalog' );
				}
			}

			$results[] = $row;
		}

		set_transient( self::SELFTEST_TRANSIENT . get_current_user_id(), $results, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ard-ai-catalog' ) );
		exit;
	}
}
