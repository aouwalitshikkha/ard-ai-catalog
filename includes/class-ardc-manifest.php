<?php
/**
 * Builds the ARD / AI Catalog manifest and the built-in Agent Skill.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manifest builder.
 */
class ARDC_Manifest {

	const SKILL_SLUG = 'wordpress-site-search';

	/**
	 * URL of the primary ARD manifest.
	 *
	 * @return string
	 */
	public static function ard_url() {
		return home_url( '/.well-known/ard.json' );
	}

	/**
	 * URL of the AI Catalog well-known manifest.
	 *
	 * @return string
	 */
	public static function catalog_url() {
		return home_url( '/.well-known/ai-catalog.json' );
	}

	/**
	 * URL of the built-in site search skill document.
	 *
	 * @return string
	 */
	public static function skill_url() {
		return home_url( '/.well-known/ard/skills/' . self::SKILL_SLUG . '/SKILL.md' );
	}

	/**
	 * Build the manifest document and validate it.
	 *
	 * @return array array( 'manifest' => array, 'json' => string, 'issues' => array )
	 */
	public static function build() {
		$issues  = array();
		$entries = array();

		$posts = get_posts(
			array(
				'post_type'      => ARDC_Resource_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);

		foreach ( $posts as $post ) {
			$entry = self::entry_from_post( $post, $issues );
			if ( null !== $entry ) {
				$entries[] = $entry;
			}
		}

		if ( ARDC_Settings::get( 'auto_skill' ) ) {
			$entries[] = self::skill_entry();
		}

		$entries = apply_filters( 'ardc_entries', $entries );
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}

		$manifest = array();

		$manifest['specVersion'] = (string) ARDC_Settings::get( 'spec_version' );

		$host = array(
			'displayName' => ARDC_Settings::host_display_name(),
		);

		$host_identifier = ARDC_Settings::host_identifier();
		if ( '' !== $host_identifier ) {
			$host['identifier'] = $host_identifier;
		}

		$documentation_url = trim( (string) ARDC_Settings::get( 'host_documentation_url' ) );
		if ( '' !== $documentation_url ) {
			$host['documentationUrl'] = $documentation_url;
		}

		$logo_url = trim( (string) ARDC_Settings::get( 'host_logo_url' ) );
		if ( '' !== $logo_url ) {
			$host['logoUrl'] = $logo_url;
		}

		$manifest['host']    = $host;
		$manifest['entries'] = array_values( $entries );

		$manifest = apply_filters( 'ardc_manifest', $manifest );

		$issues = array_merge( $issues, ARDC_Validator::validate( $manifest ) );

		$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			$json     = '{}';
			$issues[] = array(
				'severity' => 'error',
				'entry'    => '',
				'message'  => __( 'The manifest could not be encoded as JSON.', 'ard-ai-catalog' ),
			);
		}

		return array(
			'manifest' => $manifest,
			'json'     => $json . "\n",
			'issues'   => $issues,
		);
	}

	/**
	 * Count issues by severity.
	 *
	 * @param array $issues Issues list.
	 * @return array
	 */
	public static function counts( $issues ) {
		$counts = array(
			'error'   => 0,
			'warning' => 0,
			'info'    => 0,
		);
		foreach ( (array) $issues as $issue ) {
			$severity = isset( $issue['severity'] ) ? $issue['severity'] : 'info';
			if ( ! isset( $counts[ $severity ] ) ) {
				$counts[ $severity ] = 0;
			}
			$counts[ $severity ]++;
		}
		return $counts;
	}

	/**
	 * Convert one AI Resource post into an ARD entry.
	 *
	 * @param WP_Post $post   Post object.
	 * @param array   $issues Issues collected so far (by reference).
	 * @return array|null Entry array, or null when the resource cannot be published.
	 */
	public static function entry_from_post( $post, &$issues ) {
		$post_id = (int) $post->ID;
		$meta    = ARDC_Resource_CPT::get_meta( $post_id );

		$display_name = trim( wp_strip_all_tags( (string) $post->post_title ) );

		$identifier = trim( $meta['identifier'] );
		if ( '' === $identifier ) {
			$slug = '' !== (string) $post->post_name ? (string) $post->post_name : sanitize_title( (string) $post->post_title );
			if ( '' === $slug ) {
				$slug = 'resource-' . $post_id;
			}
			$identifier = 'urn:air:' . ARDC_Settings::domain() . ':' . $slug;
		}

		if ( '' === $display_name ) {
			$display_name = self::name_from_identifier( $identifier );
		}
		if ( '' === $display_name ) {
			$display_name = 'Resource ' . $post_id;
		}

		$type = trim( $meta['type'] );
		if ( '' === $type ) {
			$type = 'application/json';
		}

		$entry = array(
			'identifier'  => $identifier,
			'displayName' => $display_name,
			'type'        => $type,
		);

		$url      = trim( $meta['url'] );
		$data_raw = trim( $meta['data'] );

		if ( '' !== $url ) {
			$entry['url'] = $url;
			if ( '' !== $data_raw ) {
				self::issue(
					$issues,
					'warning',
					$identifier,
					sprintf(
						/* translators: %s: resource title. */
						__( 'Resource "%s" has both a URL and inline data. The URL is published and the inline data is ignored.', 'ard-ai-catalog' ),
						$display_name
					)
				);
			}
		} elseif ( '' !== $data_raw ) {
			$decoded = json_decode( $data_raw );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				self::issue(
					$issues,
					'error',
					$identifier,
					sprintf(
						/* translators: 1: resource title, 2: JSON parser error. */
						__( 'Resource "%1$s" was skipped: inline JSON data is invalid (%2$s).', 'ard-ai-catalog' ),
						$display_name,
						json_last_error_msg()
					)
				);
				return null;
			}
			$entry['data'] = $decoded;
		} else {
			self::issue(
				$issues,
				'error',
				$identifier,
				sprintf(
					/* translators: %s: resource title. */
					__( 'Resource "%s" was skipped: add either an artifact URL or inline JSON data.', 'ard-ai-catalog' ),
					$display_name
				)
			);
			return null;
		}

		$description = trim( $meta['description'] );
		if ( '' !== $description ) {
			$entry['description'] = $description;
		}

		$tags = self::split_list( $meta['tags'] );
		if ( ! empty( $tags ) ) {
			$entry['tags'] = $tags;
		}

		$capabilities = self::split_list( $meta['capabilities'] );
		if ( ! empty( $capabilities ) ) {
			$entry['capabilities'] = $capabilities;
		}

		$queries = self::split_lines( $meta['queries'] );
		if ( ! empty( $queries ) ) {
			$entry['representativeQueries'] = $queries;
		}

		$version = trim( $meta['version'] );
		if ( '' !== $version ) {
			$entry['version'] = $version;
		}

		$modified = get_post_modified_time( 'c', true, $post );
		if ( is_string( $modified ) && '' !== $modified ) {
			$entry['updatedAt'] = $modified;
		}

		$publisher = ARDC_Settings::publisher();
		if ( is_array( $publisher ) ) {
			$entry['publisher'] = $publisher;
		}

		/* Extra JSON members. */
		$extra_raw = trim( $meta['extra'] );
		if ( '' !== $extra_raw ) {
			$extra = json_decode( $extra_raw );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				self::issue(
					$issues,
					'warning',
					$identifier,
					sprintf(
						/* translators: 1: resource title, 2: JSON parser error. */
						__( 'Resource "%1$s": Extra JSON is invalid and was ignored (%2$s).', 'ard-ai-catalog' ),
						$display_name,
						json_last_error_msg()
					)
				);
			} elseif ( ! is_object( $extra ) ) {
				self::issue(
					$issues,
					'warning',
					$identifier,
					sprintf(
						/* translators: %s: resource title. */
						__( 'Resource "%s": Extra JSON must be a JSON object and was ignored.', 'ard-ai-catalog' ),
						$display_name
					)
				);
			} else {
				$protected = array(
					'identifier',
					'displayName',
					'type',
					'url',
					'data',
					'description',
					'tags',
					'capabilities',
					'representativeQueries',
					'version',
					'updatedAt',
					'publisher',
				);
				foreach ( get_object_vars( $extra ) as $key => $value ) {
					if ( in_array( $key, $protected, true ) ) {
						self::issue(
							$issues,
							'warning',
							$identifier,
							sprintf(
								/* translators: 1: resource title, 2: JSON member name. */
								__( 'Resource "%1$s": Extra JSON member "%2$s" is managed by the plugin and was ignored.', 'ard-ai-catalog' ),
								$display_name,
								$key
							)
						);
						continue;
					}
					$entry[ $key ] = $value;
				}
			}
		}

		$filtered = apply_filters( 'ardc_resource_entry', $entry, $post );
		return is_array( $filtered ) ? $filtered : $entry;
	}

	/**
	 * Built-in entry for the WordPress site search Agent Skill.
	 *
	 * @return array
	 */
	public static function skill_entry() {
		$site   = ARDC_Settings::host_display_name();
		$domain = ARDC_Settings::domain();

		$entry = array(
			'identifier'            => 'urn:air:' . $domain . ':' . self::SKILL_SLUG . ':skill',
			'displayName'           => sprintf(
				/* translators: %s: site name. */
				__( '%s site search', 'ard-ai-catalog' ),
				$site
			),
			'type'                  => 'application/agent-skills+md',
			'url'                   => self::skill_url(),
			'description'           => sprintf(
				/* translators: 1: site name, 2: site domain. */
				__( 'Search public articles, pages, and other content published on %1$s (%2$s) through the WordPress REST API. Use when a user wants to find or research content on this site.', 'ard-ai-catalog' ),
				$site,
				$domain
			),
			'tags'                  => array( 'wordpress', 'search', 'content', 'agent-skill' ),
			'capabilities'          => array( 'site-search' ),
			'representativeQueries' => array(
				sprintf(
					/* translators: %s: site name. */
					__( 'search %s for articles about a topic', 'ard-ai-catalog' ),
					$site
				),
				sprintf(
					/* translators: %s: site domain. */
					__( 'find a page on %s', 'ard-ai-catalog' ),
					$domain
				),
				sprintf(
					/* translators: %s: site name. */
					__( 'what has %s published about this', 'ard-ai-catalog' ),
					$site
				),
			),
			'version'               => '1.0.0',
		);

		$publisher = ARDC_Settings::publisher();
		if ( is_array( $publisher ) ) {
			$entry['publisher'] = $publisher;
		}

		$filtered = apply_filters( 'ardc_skill_entry', $entry );
		return is_array( $filtered ) ? $filtered : $entry;
	}

	/**
	 * Markdown document for the built-in Agent Skill.
	 *
	 * @return string
	 */
	public static function skill_markdown() {
		$site      = ARDC_Settings::host_display_name();
		$domain    = ARDC_Settings::domain();
		$search_url = rest_url( 'wp/v2/search' );

		$example_url = add_query_arg(
			array(
				'search'   => 'agent discovery',
				'per_page' => 10,
			),
			$search_url
		);

		$read_url = add_query_arg(
			'_fields',
			'id,title,link,excerpt,content,date,modified',
			rest_url( 'wp/v2/posts' ) . '/{id}'
		);

		$description = sprintf(
			/* translators: 1: site name, 2: site domain. */
			__( 'Search and read public content published on %1$s (%2$s) through the WordPress REST API. Use when the user asks what this site has published, or wants to find articles, pages, or other content on it.', 'ard-ai-catalog' ),
			$site,
			$domain
		);
		$description = self::one_line( wp_strip_all_tags( $description ) );
		if ( strlen( $description ) > 1024 ) {
			$description = substr( $description, 0, 1021 ) . '...';
		}

		$frontmatter  = "---\n";
		$frontmatter .= 'name: ' . self::SKILL_SLUG . "\n";
		$frontmatter .= 'description: ' . self::yaml_scalar( $description ) . "\n";
		$frontmatter .= "metadata:\n";
		$frontmatter .= '  site: ' . self::yaml_scalar( $domain ) . "\n";
		$frontmatter .= "  generator: ard-ai-catalog\n";
		$frontmatter .= "---\n\n";

		$template = <<<'MD'
# WordPress Site Search

Use this skill to find and read public content published on %1$s (%2$s) without crawling the site.

## When to use this skill

- The user asks what %1$s has published about a topic.
- The user wants to find an article, page, or other content on %2$s.
- You need the canonical URL, title, or rendered content of something published on this site before answering a question.

## How to search

Send a `GET` request to the WordPress REST search endpoint:

```
%3$s
```

Supported query parameters:

| Parameter | Description |
| --- | --- |
| `search` | Keyword or natural-language query matched against titles and content. |
| `per_page` | Number of results to return (default 10, maximum 100). |
| `page` | Result page number, starting at 1. |
| `type` | `post` (posts and pages), `term` (categories and tags), or `post_tag`. Defaults to `post`. |
| `subtype` | Restrict posts to a post type such as `post`, `page`, or `any`. |

Example request:

```bash
curl -s "%4$s"
```

## Response

The endpoint returns a JSON array. Each item contains:

- `id` - the object identifier.
- `title` - the human-readable title.
- `url` - the canonical URL of the content.
- `type` - `post` or `term`.
- `subtype` - for posts, the post type (for example `post` or `page`).

## Reading the full content

To read the rendered content of a matching post or page, request:

```
%5$s
```

Replace `{id}` with the `id` from a search result.

Only publicly visible content is returned; drafts, private posts, and password-protected posts are excluded.

## Notes

- If no results are returned, try shorter or broader keywords.
- Respect the site's content and licensing when quoting or reusing content.
- This skill only reads public content; it cannot create, edit, or delete anything.

MD;

		$markdown = sprintf( $template, $site, $domain, $search_url, $example_url, $read_url );

		$filtered = apply_filters( 'ardc_skill_markdown', $frontmatter . $markdown );
		return is_string( $filtered ) ? $filtered : $frontmatter . $markdown;
	}

	/**
	 * Split a stored comma/newline separated list.
	 *
	 * @param string $value Stored value.
	 * @return array
	 */
	private static function split_list( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return array();
		}
		$parts = preg_split( '/[\r\n,]+/', $value );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Split a stored newline separated list.
	 *
	 * @param string $value Stored value.
	 * @return array
	 */
	private static function split_lines( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return array();
		}
		$parts = preg_split( '/\r\n|\r|\n/', $value );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Derive a display name from a identifier's <name> component.
	 *
	 * @param string $identifier Identifier.
	 * @return string
	 */
	private static function name_from_identifier( $identifier ) {
		if ( 0 === strpos( $identifier, 'urn:air:' ) ) {
			$parts = explode( ':', substr( $identifier, 8 ) );
			if ( isset( $parts[1] ) && '' !== $parts[1] ) {
				return $parts[1];
			}
		}
		return $identifier;
	}

	/**
	 * Collapse whitespace to single spaces.
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function one_line( $value ) {
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return trim( (string) $value );
	}

	/**
	 * Single-quoted YAML scalar.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function yaml_scalar( $value ) {
		$value = self::one_line( $value );
		return "'" . str_replace( "'", "''", $value ) . "'";
	}

	/**
	 * Append an issue.
	 *
	 * @param array  $issues   Issue list.
	 * @param string $severity Severity.
	 * @param string $entry    Entry label.
	 * @param string $message  Message.
	 */
	private static function issue( &$issues, $severity, $entry, $message ) {
		$issues[] = array(
			'severity' => $severity,
			'entry'    => $entry,
			'message'  => $message,
		);
	}
}
