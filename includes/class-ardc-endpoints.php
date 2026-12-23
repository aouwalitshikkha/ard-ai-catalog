<?php
/**
 * Serves the well-known endpoints and advertises them.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles /.well-known/ard.json, /.well-known/ai-catalog.json and the built-in
 * SKILL.md, plus Link headers, HTML <link> tags and the robots.txt Agentmap line.
 */
class ARDC_Endpoints {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'parse_request', array( $this, 'maybe_serve' ), 0 );
		add_action( 'send_headers', array( $this, 'send_link_headers' ) );
		add_action( 'wp_head', array( $this, 'print_link_tags' ), 1 );
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 10, 2 );
	}

	/**
	 * Serve a well-known document when the request path matches.
	 */
	public function maybe_serve() {
		if ( is_admin() || ! ARDC_Settings::get( 'enabled' ) ) {
			return;
		}

		$route = $this->current_route();
		if ( '' === $route ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			status_header( 405 );
			header( 'Allow: GET, HEAD, OPTIONS' );
			exit;
		}

		if ( 'OPTIONS' === $method ) {
			status_header( 204 );
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Accept, Content-Type' );
			header( 'Access-Control-Max-Age: 86400' );
			exit;
		}

		if ( 'skill' === $route ) {
			if ( ! ARDC_Settings::get( 'auto_skill' ) ) {
				return;
			}
			$body         = ARDC_Manifest::skill_markdown();
			$content_type = 'application/agent-skills+md; charset=utf-8';
		} else {
			$built        = ARDC_Manifest::build();
			$body         = $built['json'];
			$content_type = 'application/ai-catalog+json; charset=utf-8';
		}

		$max_age = (int) ARDC_Settings::get( 'cache_max_age' );
		$etag    = '"' . md5( $body ) . '"';

		$if_none_match = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) : '';
		$not_modified  = ( '' !== $if_none_match && false !== strpos( $if_none_match, $etag ) );

		status_header( $not_modified ? 304 : 200 );
		header( 'Content-Type: ' . $content_type );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'ETag: ' . $etag );
		if ( $max_age > 0 ) {
			header( 'Cache-Control: public, max-age=' . $max_age );
		} else {
			header( 'Cache-Control: no-cache, must-revalidate' );
		}

		if ( $not_modified || 'HEAD' === $method ) {
			exit;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON or Markdown response body.
		exit;
	}

	/**
	 * Add Link headers advertising both relations on front-end responses.
	 */
	public function send_link_headers() {
		if ( is_admin() || ! ARDC_Settings::get( 'enabled' ) || ! ARDC_Settings::get( 'discovery_links' ) ) {
			return;
		}
		if ( headers_sent() ) {
			return;
		}
		$ard     = ARDC_Manifest::ard_url();
		$catalog = ARDC_Manifest::catalog_url();
		header( 'Link: <' . $ard . '>; rel="ard", <' . $catalog . '>; rel="ai-catalog"', false );
	}

	/**
	 * Print <link> elements in the document head.
	 */
	public function print_link_tags() {
		if ( ! ARDC_Settings::get( 'enabled' ) || ! ARDC_Settings::get( 'discovery_links' ) ) {
			return;
		}
		printf(
			'<link rel="ard" href="%s" type="application/ai-catalog+json" />' . "\n",
			esc_url( ARDC_Manifest::ard_url() )
		);
		printf(
			'<link rel="ai-catalog" href="%s" type="application/ai-catalog+json" />' . "\n",
			esc_url( ARDC_Manifest::catalog_url() )
		);
	}

	/**
	 * Add an Agentmap directive to the virtual robots.txt.
	 *
	 * @param string $output Robots.txt output.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public function filter_robots_txt( $output, $public ) {
		if ( ! $public || ! ARDC_Settings::get( 'enabled' ) || ! ARDC_Settings::get( 'discovery_links' ) ) {
			return $output;
		}
		$line = 'Agentmap: ' . ARDC_Manifest::ard_url();
		if ( false === strpos( $output, $line ) ) {
			$output = rtrim( $output ) . "\n\n" . $line . "\n";
		}
		return $output;
	}

	/**
	 * Determine which well-known document the current request targets.
	 *
	 * Works with any permalink structure and with WordPress installed in a
	 * subdirectory (the subdirectory becomes part of the well-known URL).
	 *
	 * @return string 'ard', 'catalog', 'skill' or ''.
	 */
	private function current_route() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		$request_uri = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed as a URL path only.
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}

		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = is_string( $home_path ) ? '/' . trim( $home_path, '/' ) : '';
		if ( '/' === $home_path ) {
			$home_path = '';
		}

		if ( '' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		$relative = untrailingslashit( '/' . ltrim( $path, '/' ) );

		switch ( $relative ) {
			case '/.well-known/ard.json':
				return 'ard';
			case '/.well-known/ai-catalog.json':
				return 'catalog';
			case '/.well-known/ard/skills/' . ARDC_Manifest::SKILL_SLUG . '/SKILL.md':
				return 'skill';
		}

		return '';
	}
}
