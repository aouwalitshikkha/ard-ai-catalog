<?php
/**
 * "AI Resources" custom post type: one post per ARD manifest entry.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the hidden resource post type and its classic meta boxes.
 */
class ARDC_Resource_CPT {

	const POST_TYPE    = 'ardc_resource';
	const META_PREFIX = '_ardc_';
	const NONCE_ACTION = 'ardc_save_resource';
	const NONCE_FIELD  = 'ardc_resource_nonce';

	/**
	 * Meta fields (without prefix).
	 *
	 * @return array
	 */
	public static function meta_fields() {
		return array(
			'identifier',
			'type',
			'url',
			'data',
			'description',
			'tags',
			'capabilities',
			'queries',
			'version',
			'extra',
		);
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
	}

	/**
	 * Auth callback for registered meta.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Register the post type and its meta keys.
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => __( 'AI Resources', 'ard-ai-catalog' ),
			'singular_name'      => __( 'AI Resource', 'ard-ai-catalog' ),
			'menu_name'          => __( 'AI Resources', 'ard-ai-catalog' ),
			'name_admin_bar'     => __( 'AI Resource', 'ard-ai-catalog' ),
			'add_new'            => __( 'Add Resource', 'ard-ai-catalog' ),
			'add_new_item'       => __( 'Add AI Resource', 'ard-ai-catalog' ),
			'new_item'           => __( 'New AI Resource', 'ard-ai-catalog' ),
			'edit_item'          => __( 'Edit AI Resource', 'ard-ai-catalog' ),
			'all_items'          => __( 'AI Resources', 'ard-ai-catalog' ),
			'search_items'       => __( 'Search AI Resources', 'ard-ai-catalog' ),
			'not_found'          => __( 'No AI resources found.', 'ard-ai-catalog' ),
			'not_found_in_trash' => __( 'No AI resources found in Trash.', 'ard-ai-catalog' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => $labels,
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'ard-ai-catalog',
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-networking',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'hierarchical'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'delete_with_user' => false,
			)
		);

		foreach ( self::meta_fields() as $field ) {
			register_post_meta(
				self::POST_TYPE,
				self::META_PREFIX . $field,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => array( __CLASS__, 'can_edit' ),
				)
			);
		}
	}

	/**
	 * All meta values for one resource, as trimmed strings.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_meta( $post_id ) {
		$values = array();
		foreach ( self::meta_fields() as $field ) {
			$value               = get_post_meta( $post_id, self::META_PREFIX . $field, true );
			$values[ $field ] = is_string( $value ) ? $value : '';
		}
		return $values;
	}

	/**
	 * Register meta boxes.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'ardc-resource-core',
			__( 'Resource Definition', 'ard-ai-catalog' ),
			array( $this, 'render_core_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
		add_meta_box(
			'ardc-resource-discovery',
			__( 'Discovery Signals', 'ard-ai-catalog' ),
			array( $this, 'render_discovery_box' ),
			self::POST_TYPE,
			'normal',
			'default'
		);
		add_meta_box(
			'ardc-resource-extra',
			__( 'Advanced: additional JSON members', 'ard-ai-catalog' ),
			array( $this, 'render_extra_box' ),
			self::POST_TYPE,
			'normal',
			'low'
		);
	}

	/**
	 * Core fields meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_core_box( $post ) {
		$meta = self::get_meta( $post->ID );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$types = array(
			'application/mcp-server-card+json',
			'application/a2a-agent-card+json',
			'application/agent-card+json',
			'application/agent-skills+md',
			'application/agent-skills+json',
			'application/agent-skills+zip',
			'application/agent-plugins+zip',
			'application/ai-catalog+json',
			'application/ai-registry+json',
			'application/json',
			'application/openapi+json',
		);
		?>
		<table class="form-table ardc-fields">
			<tr>
				<th scope="row"><label for="ardc_identifier"><?php esc_html_e( 'Identifier', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="text" class="large-text code" id="ardc_identifier" name="ardc_identifier" value="<?php echo esc_attr( $meta['identifier'] ); ?>" placeholder="<?php echo esc_attr( 'urn:air:' . ARDC_Settings::domain() . ':my-resource' ); ?>" />
					<p class="description"><?php esc_html_e( 'Stable, absolute URI for this resource. Leave blank to auto-generate urn:air:<your-domain>:<post-slug>.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_type"><?php esc_html_e( 'Artifact type', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="text" class="large-text code" id="ardc_type" name="ardc_type" list="ardc-type-options" value="<?php echo esc_attr( $meta['type'] ); ?>" placeholder="application/mcp-server-card+json" />
					<datalist id="ardc-type-options">
						<?php foreach ( $types as $type ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<p class="description"><?php esc_html_e( 'IANA media type that identifies the artifact: MCP Server Card, A2A Agent Card, Agent Skill, Agent Plugin, nested AI Catalog, OpenAPI document, and so on. Defaults to application/json.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_url"><?php esc_html_e( 'Artifact URL', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="url" class="large-text code" id="ardc_url" name="ardc_url" value="<?php echo esc_attr( $meta['url'] ); ?>" placeholder="https://example.com/mcp/server-card.json" />
					<p class="description"><?php esc_html_e( 'Public HTTPS URL where the artifact document can be fetched. Mutually exclusive with inline data: when a URL is set, inline data is ignored.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_data"><?php esc_html_e( 'Inline data (JSON)', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<textarea class="large-text code" id="ardc_data" name="ardc_data" rows="5" placeholder='{"name": "My Server", "version": "1.0.0"}'><?php echo esc_textarea( $meta['data'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Optional. Use instead of a URL to embed the complete artifact document inline as JSON.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_version"><?php esc_html_e( 'Version', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="text" class="regular-text code" id="ardc_version" name="ardc_version" value="<?php echo esc_attr( $meta['version'] ); ?>" placeholder="1.0.0" />
					<p class="description"><?php esc_html_e( 'Optional artifact version (Semantic Versioning recommended). Must match the version the artifact itself declares, when it declares one.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Discovery fields meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_discovery_box( $post ) {
		$meta = self::get_meta( $post->ID );
		?>
		<table class="form-table ardc-fields">
			<tr>
				<th scope="row"><label for="ardc_description"><?php esc_html_e( 'Description', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<textarea class="large-text" id="ardc_description" name="ardc_description" rows="3"><?php echo esc_textarea( $meta['description'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Short plain-language summary of what the resource does. Feeds the semantic search index.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_queries"><?php esc_html_e( 'Representative queries', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<textarea class="large-text" id="ardc_queries" name="ardc_queries" rows="4" placeholder="what is the weather in Chicago&#10;get the 5-day forecast for Seattle"><?php echo esc_textarea( $meta['queries'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One natural-language query per line. Provide 2 to 5 examples phrased the way a user would actually ask, not in internal product jargon. Registries build their search index from these.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_tags"><?php esc_html_e( 'Tags', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="ardc_tags" name="ardc_tags" value="<?php echo esc_attr( $meta['tags'] ); ?>" placeholder="weather, forecast, mcp" />
					<p class="description"><?php esc_html_e( 'Comma-separated keywords used for filtering and faceting.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ardc_capabilities"><?php esc_html_e( 'Capabilities', 'ard-ai-catalog' ); ?></label></th>
				<td>
					<input type="text" class="large-text code" id="ardc_capabilities" name="ardc_capabilities" value="<?php echo esc_attr( $meta['capabilities'] ); ?>" placeholder="WeatherTool, ForecastTool" />
					<p class="description"><?php esc_html_e( 'Comma-separated short tool or skill tokens that let registries filter this entry without fetching the artifact.', 'ard-ai-catalog' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Extra JSON members meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_extra_box( $post ) {
		$meta = self::get_meta( $post->ID );
		?>
		<textarea class="large-text code" id="ardc_extra" name="ardc_extra" rows="6" placeholder='{&#10;  "metadata": { "category": "support" },&#10;  "@context": { "acme": "https://acme.com/vocab#" },&#10;  "acme:region": "us-east"&#10;}'><?php echo esc_textarea( $meta['extra'] ); ?></textarea>
		<p class="description"><?php esc_html_e( 'Optional JSON object whose members are merged into this entry, for example metadata, @context namespace declarations, namespaced terms, or trustManifests. Members managed by the plugin (identifier, displayName, type, url, data, description, tags, capabilities, representativeQueries, version, updatedAt, publisher) cannot be overridden here.', 'ard-ai-catalog' ); ?></p>
		<?php
	}

	/**
	 * Persist meta box values.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! is_string( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$prefix = self::META_PREFIX;

		$identifier = self::posted_text( 'ardc_identifier' );
		if ( '' === $identifier ) {
			$slug = '' !== (string) $post->post_name ? (string) $post->post_name : sanitize_title( (string) $post->post_title );
			if ( '' === $slug ) {
				$slug = 'resource-' . (int) $post_id;
			}
			$identifier = 'urn:air:' . ARDC_Settings::domain() . ':' . $slug;
		}
		update_post_meta( $post_id, $prefix . 'identifier', $identifier );

		$type = self::posted_text( 'ardc_type' );
		update_post_meta( $post_id, $prefix . 'type', $type );

		$url = self::posted_text( 'ardc_url' );
		$url = '' !== $url ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
		update_post_meta( $post_id, $prefix . 'url', $url );

		$data = self::posted_raw( 'ardc_data' );
		update_post_meta( $post_id, $prefix . 'data', $data );

		$description = self::posted_textarea( 'ardc_description' );
		update_post_meta( $post_id, $prefix . 'description', $description );

		$tags = self::sanitize_list( self::posted_text( 'ardc_tags' ) );
		update_post_meta( $post_id, $prefix . 'tags', implode( ', ', $tags ) );

		$capabilities = self::sanitize_list( self::posted_text( 'ardc_capabilities' ) );
		update_post_meta( $post_id, $prefix . 'capabilities', implode( ', ', $capabilities ) );

		$queries = self::sanitize_lines( self::posted_textarea( 'ardc_queries' ) );
		update_post_meta( $post_id, $prefix . 'queries', implode( "\n", $queries ) );

		$version = self::posted_text( 'ardc_version' );
		update_post_meta( $post_id, $prefix . 'version', $version );

		$extra = self::posted_raw( 'ardc_extra' );
		update_post_meta( $post_id, $prefix . 'extra', $extra );
	}

	/**
	 * Read a sanitised single-line POST field.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private static function posted_text( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta().
			return '';
		}
		return trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta().
	}

	/**
	 * Read a sanitised multi-line POST field.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private static function posted_textarea( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta().
			return '';
		}
		return trim( sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta().
	}

	/**
	 * Read a raw JSON POST field (validated later with json_decode()).
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private static function posted_raw( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta().
			return '';
		}
		return trim( (string) wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON; validated by json_decode() when the manifest is built.
	}

	/**
	 * Sanitise a comma or newline separated list into an array.
	 *
	 * @param mixed $raw Raw value.
	 * @return array
	 */
	private static function sanitize_list( $raw ) {
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$parts = preg_split( '/[\r\n,]+/', $raw );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = sanitize_text_field( trim( $part ) );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitise a newline separated list into an array (capped at 20 items).
	 *
	 * @param mixed $raw Raw value.
	 * @return array
	 */
	private static function sanitize_lines( $raw ) {
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$parts = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = sanitize_text_field( trim( $part ) );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		$out = array_values( array_unique( $out ) );
		return array_slice( $out, 0, 20 );
	}
}
