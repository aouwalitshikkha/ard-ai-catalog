<?php
/**
 * Dependency-free unit tests for Aouwal AI Discovery Catalog.
 *
 * Usage: php tests/run-tests.php
 *
 * Covers:
 * - ARDC_Endpoints::current_route() path-segment boundary handling.
 * - ARDC_Endpoints::if_none_match_matches() conditional request parsing.
 * - ARDC_Validator host validation (absent, valid, and invalid shapes).
 *
 * @package ARD_AI_Catalog
 */

error_reporting( E_ALL ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_reporting -- CLI test runner.

define( 'ABSPATH', __DIR__ . '/' );

/* -------------------------------------------------------------------------
 * Minimal WordPress stubs so the pure classes can be loaded without WordPress.
 * ---------------------------------------------------------------------- */

$GLOBALS['ardc_test_home_url'] = 'https://example.com';

function home_url( $path = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	$base = rtrim( (string) $GLOBALS['ardc_test_home_url'], '/' );
	return $base . '/' . ltrim( (string) $path, '/' );
}

function wp_parse_url( $url, $component = -1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	return parse_url( $url, $component );
}

function wp_unslash( $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	return $value;
}

function untrailingslashit( $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	return rtrim( (string) $value, '/\\' );
}

function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	return $text;
}

function _n( $single, $plural, $number, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test stub.
	return 1 === (int) $number ? $single : $plural;
}

require_once dirname( __DIR__ ) . '/includes/class-ardc-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-ardc-manifest.php';
require_once dirname( __DIR__ ) . '/includes/class-ardc-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-ardc-endpoints.php';

/* -------------------------------------------------------------------------
 * Tiny assertion harness.
 * ---------------------------------------------------------------------- */

$GLOBALS['ardc_tests'] = array(
	'passed'   => 0,
	'failed'   => 0,
	'failures' => array(),
);

/**
 * Register and immediately run one test.
 *
 * @param string   $name     Test name.
 * @param callable $callback Test body.
 */
function ardc_test( $name, $callback ) {
	try {
		$callback();
		$GLOBALS['ardc_tests']['passed']++;
		echo 'PASS  ' . $name . "\n";
	} catch ( Throwable $e ) {
		$GLOBALS['ardc_tests']['failed']++;
		$GLOBALS['ardc_tests']['failures'][] = $name . ': ' . $e->getMessage();
		echo 'FAIL  ' . $name . "\n      " . $e->getMessage() . "\n";
	}
}

/**
 * Assert a condition is true.
 *
 * @param bool   $condition Condition.
 * @param string $message   Failure message.
 */
function ardc_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new Exception( $message );
	}
}

/**
 * Assert strict equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Failure message.
 */
function ardc_assert_same( $expected, $actual, $message = '' ) {
	if ( $expected !== $actual ) {
		throw new Exception(
			trim( $message . ' Expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . '.' )
		);
	}
}

/* -------------------------------------------------------------------------
 * Issue #1: subdirectory endpoint matching requires a path-segment boundary.
 * ---------------------------------------------------------------------- */

/**
 * Invoke the private router for a given home URL and request path.
 *
 * @param string $home_url    Site home URL.
 * @param string $request_uri Request URI.
 * @return string
 */
function ardc_test_route( $home_url, $request_uri ) {
	$GLOBALS['ardc_test_home_url'] = $home_url;
	$_SERVER['REQUEST_URI']        = $request_uri;
	$method                        = new ReflectionMethod( 'ARDC_Endpoints', 'current_route' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	return (string) $method->invoke( new ARDC_Endpoints() );
}

$route_cases = array(
	// Root installation.
	array( 'https://example.com', '/', '', 'root home' ),
	array( 'https://example.com', '/.well-known/ard.json', 'ard', 'root ARD manifest' ),
	array( 'https://example.com', '/.well-known/ai-catalog.json', 'catalog', 'root AI Catalog' ),
	array( 'https://example.com', '/.well-known/ard/skills/wordpress-site-search/SKILL.md', 'skill', 'root skill document' ),
	array( 'https://example.com', '/.well-known/ard.json?version=1', 'ard', 'root manifest with query string' ),
	array( 'https://example.com', '/.well-known/ard.json/', 'ard', 'root manifest with trailing slash' ),
	array( 'https://example.com', '/.well-known/ai-catalog.json/', 'catalog', 'root catalog with trailing slash' ),
	array( 'https://example.com', '/', '', 'root home with query only' ),
	array( 'https://example.com', '/.well-known/other.json', '', 'root unknown well-known path' ),
	array( 'https://example.com', '/blog/.well-known/ard.json', '', 'root install ignores subdirectory-looking path' ),
	// Subdirectory installation: https://example.com/blog/.
	array( 'https://example.com/blog', '/blog/.well-known/ard.json', 'ard', 'subdir ARD manifest' ),
	array( 'https://example.com/blog/', '/blog/.well-known/ard.json', 'ard', 'subdir ARD manifest with trailing slash in home URL' ),
	array( 'https://example.com/blog', '/blog/.well-known/ai-catalog.json', 'catalog', 'subdir AI Catalog' ),
	array( 'https://example.com/blog', '/blog/.well-known/ard/skills/wordpress-site-search/SKILL.md', 'skill', 'subdir skill document' ),
	array( 'https://example.com/blog', '/blog/.well-known/ard.json?x=1', 'ard', 'subdir manifest with query string' ),
	array( 'https://example.com/blog', '/blog/.well-known/ard.json/', 'ard', 'subdir manifest with trailing slash' ),
	array( 'https://example.com/blog', '/blog', '', 'subdir home without slash' ),
	array( 'https://example.com/blog', '/blog/', '', 'subdir home with slash' ),
	array( 'https://example.com/blog', '/blogger/.well-known/ard.json', '', 'prefix collision: /blogger ARD manifest' ),
	array( 'https://example.com/blog', '/blogger/.well-known/ai-catalog.json', '', 'prefix collision: /blogger AI Catalog' ),
	array( 'https://example.com/blog', '/blog-extra/.well-known/ard.json', '', 'prefix collision: /blog-extra' ),
	array( 'https://example.com/blog', '/blog.well-known/ard.json', '', 'prefix collision: /blog.well-known' ),
	array( 'https://example.com/blog', '/blog/sub/.well-known/ard.json', '', 'nested path is not an endpoint' ),
	array( 'https://example.com/blog', '/.well-known/ard.json', 'ard', 'subdir install also serves domain-root well-known path when routed to WordPress' ),
	array( 'https://example.com/blog', '/other/.well-known/ard.json', '', 'unrelated subdirectory' ),
);

foreach ( $route_cases as $case ) {
	ardc_test(
		'route: ' . $case[3] . ' (' . $case[1] . ' on ' . $case[0] . ')',
		function () use ( $case ) {
			ardc_assert_same( $case[2], ardc_test_route( $case[0], $case[1] ) );
		}
	);
}

// A request missing REQUEST_URI must not route.
ardc_test(
	'route: missing REQUEST_URI returns empty route',
	function () {
		$GLOBALS['ardc_test_home_url'] = 'https://example.com';
		unset( $_SERVER['REQUEST_URI'] );
		$method = new ReflectionMethod( 'ARDC_Endpoints', 'current_route' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		ardc_assert_same( '', (string) $method->invoke( new ARDC_Endpoints() ) );
	}
);

/* -------------------------------------------------------------------------
 * Issue #2: RFC-correct If-None-Match parsing and weak comparison.
 * ---------------------------------------------------------------------- */

$current_etag = '"abc123"';
$inm_cases    = array(
	// Valid matches.
	array( '"abc123"', true, 'exact match' ),
	array( 'W/"abc123"', true, 'weak form of current ETag' ),
	array( '*', true, 'wildcard' ),
	array( "  *\t", true, 'wildcard with surrounding whitespace' ),
	array( '"other", "abc123"', true, 'list containing current ETag' ),
	array( '"x","abc123"', true, 'list without spaces' ),
	array( 'W/"x", W/"abc123", "y"', true, 'list with weak tags' ),
	array( '"abc123",, "other"', true, 'empty list element is ignored' ),
	array( '"abc123",', true, 'trailing comma is tolerated' ),
	array( " \"other\" ,\t\"abc123\" ", true, 'optional whitespace around list items' ),
	// Non-matches.
	array( '"nope"', false, 'different ETag' ),
	array( 'W/"nope"', false, 'different weak ETag' ),
	array( '"x", "y"', false, 'list without current ETag' ),
	array( 'x"abc123"', false, 'substring before quoted ETag' ),
	array( '"abc123"x', false, 'substring after quoted ETag' ),
	array( '"xabc123"', false, 'longer opaque tag containing current value' ),
	array( '"abc12"', false, 'shorter opaque tag' ),
	array( 'abc123', false, 'unquoted value' ),
	array( '*, "abc123"', false, 'wildcard mixed into a list is invalid' ),
	array( '', false, 'empty header' ),
	array( "  \t", false, 'whitespace-only header' ),
	array( '"abc123', false, 'unterminated entity tag' ),
	array( 'W/"abc123', false, 'unterminated weak entity tag' ),
	array( '"abc123" junk', false, 'trailing garbage' ),
	array( 'junk "abc123"', false, 'leading garbage' ),
	array( 'w/"abc123"', false, 'lowercase weak indicator is invalid' ),
	array( 'W/abc123', false, 'weak indicator without quotes' ),
	array( '"abc 123"', false, 'space inside entity tag' ),
	array( "\"abc\x01\"", false, 'control character inside entity tag' ),
	array( '"abc123""other"', false, 'missing comma between tags' ),
	array( '"other",, "more"', false, 'unrelated list with an empty element' ),
	array( '"abc123" ,, "other"', true, 'current tag followed by empty list element' ),
);

foreach ( $inm_cases as $case ) {
	ardc_test(
		'if-none-match: ' . $case[2] . ' [' . var_export( $case[0], true ) . ']',
		function () use ( $case, $current_etag ) {
			ardc_assert_same( $case[1], ARDC_Endpoints::if_none_match_matches( $case[0], $current_etag ) );
		}
	);
}

ardc_test(
	'if-none-match: comma inside an opaque tag is not a separator',
	function () {
		ardc_assert_same( true, ARDC_Endpoints::if_none_match_matches( '"x,y", "a,b"', '"a,b"' ) );
		ardc_assert_same( true, ARDC_Endpoints::if_none_match_matches( 'W/"a,b"', '"a,b"' ) );
		ardc_assert_same( false, ARDC_Endpoints::if_none_match_matches( '"a", "b"', '"a,b"' ) );
	}
);

ardc_test(
	'if-none-match: malformed current ETag never matches',
	function () {
		ardc_assert_same( false, ARDC_Endpoints::if_none_match_matches( '"abc"', 'abc' ) );
		ardc_assert_same( false, ARDC_Endpoints::if_none_match_matches( 'W/"abc"', 'abc' ) );
	}
);

/* -------------------------------------------------------------------------
 * Issue #3: top-level host validation.
 * ---------------------------------------------------------------------- */

/**
 * Manifest with one valid entry and an optional host member.
 *
 * @param bool  $include_host Whether to include the host member.
 * @param mixed $host         Host value.
 * @return array
 */
function ardc_test_manifest( $include_host = false, $host = null ) {
	$manifest = array(
		'specVersion' => '0.9',
		'entries'     => array(
			array(
				'identifier'            => 'urn:air:example.com:weather-server',
				'displayName'           => 'Weather Server',
				'type'                  => 'application/mcp-server-card+json',
				'url'                   => 'https://example.com/weather.json',
				'representativeQueries' => array( 'what is the weather', 'forecast for tomorrow' ),
			),
		),
	);
	if ( $include_host ) {
		$manifest['host'] = $host;
	}
	return $manifest;
}

/**
 * Error-level issues from a manifest.
 *
 * @param array $manifest Manifest.
 * @return array
 */
function ardc_test_errors( $manifest ) {
	$out = array();
	foreach ( ARDC_Validator::validate( $manifest ) as $issue ) {
		if ( 'error' === $issue['severity'] ) {
			$out[] = $issue['message'];
		}
	}
	return $out;
}

/**
 * Error-level issues whose message mentions the host object.
 *
 * @param array $manifest Manifest.
 * @return array
 */
function ardc_test_host_errors( $manifest ) {
	$out = array();
	foreach ( ardc_test_errors( $manifest ) as $message ) {
		if ( false !== stripos( $message, 'host' ) ) {
			$out[] = $message;
		}
	}
	return $out;
}

// Validator tests assume example.com as the site domain.
$GLOBALS['ardc_test_home_url'] = 'https://example.com';

ardc_test(
	'host: missing host is valid',
	function () {
		ardc_assert_same( array(), ardc_test_errors( ardc_test_manifest( false ) ) );
	}
);

ardc_test(
	'host: valid host object passes',
	function () {
		ardc_assert_same( array(), ardc_test_errors( ardc_test_manifest( true, array( 'displayName' => 'Example' ) ) ) );
	}
);

ardc_test(
	'host: valid host object with optional string members passes',
	function () {
		$host = array(
			'displayName'      => 'Example',
			'identifier'       => 'did:web:example.com',
			'documentationUrl' => 'https://example.com/docs/ai',
			'logoUrl'          => 'data:image/png;base64,iVBORw0KGgo=',
		);
		ardc_assert_same( array(), ardc_test_errors( ardc_test_manifest( true, $host ) ) );
	}
);

ardc_test(
	'host: stdClass host object passes',
	function () {
		$host = (object) array( 'displayName' => 'Example' );
		ardc_assert_same( array(), ardc_test_errors( ardc_test_manifest( true, $host ) ) );
	}
);

$invalid_hosts = array(
	'string'       => 'not-an-object',
	'integer'      => 42,
	'float'        => 1.5,
	'true'         => true,
	'false'        => false,
	'null'         => null,
	'list'         => array( 'a', 'b' ),
	'empty array'  => array(),
	'empty object' => new stdClass(),
);

foreach ( $invalid_hosts as $label => $host ) {
	ardc_test(
		'host: invalid host type rejected (' . $label . ')',
		function () use ( $host ) {
			$errors = ardc_test_host_errors( ardc_test_manifest( true, $host ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one host error, got ' . count( $errors ) . '.' );
		}
	);
}

$invalid_display_names = array(
	'missing displayName'    => array( 'identifier' => 'did:web:example.com' ),
	'empty displayName'      => array( 'displayName' => '' ),
	'whitespace displayName' => array( 'displayName' => "  \t" ),
	'integer displayName'    => array( 'displayName' => 123 ),
	'boolean displayName'    => array( 'displayName' => true ),
	'null displayName'       => array( 'displayName' => null ),
	'array displayName'      => array( 'displayName' => array( 'Example' ) ),
);

foreach ( $invalid_display_names as $label => $host ) {
	ardc_test(
		'host: invalid displayName rejected (' . $label . ')',
		function () use ( $host ) {
			$errors = ardc_test_host_errors( ardc_test_manifest( true, $host ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one host error, got ' . count( $errors ) . '.' );
		}
	);
}

ardc_test(
	'host: non-string optional members rejected',
	function () {
		$host   = array(
			'displayName'      => 'Example',
			'identifier'       => 123,
			'documentationUrl' => array( 'https://example.com/docs' ),
			'logoUrl'          => false,
		);
		$errors = ardc_test_host_errors( ardc_test_manifest( true, $host ) );
		ardc_assert_same( 3, count( $errors ), 'Expected one error per invalid optional member.' );
	}
);

ardc_test(
	'host: invalid host type reports an object error message',
	function () {
		$errors = ardc_test_host_errors( ardc_test_manifest( true, 'not-an-object' ) );
		ardc_assert( false !== strpos( $errors[0], 'JSON object' ), 'Expected the message to mention JSON object.' );
	}
);

/* -------------------------------------------------------------------------
 * Issue #4: entry publisher validation.
 * ---------------------------------------------------------------------- */

/**
 * Manifest whose single valid entry carries the given publisher value.
 *
 * @param mixed $publisher Publisher value.
 * @return array
 */
function ardc_test_with_publisher( $publisher ) {
	$manifest                             = ardc_test_manifest();
	$manifest['entries'][0]['publisher'] = $publisher;
	return $manifest;
}

/**
 * Error-level issues whose message mentions the publisher object.
 *
 * @param array $manifest Manifest.
 * @return array
 */
function ardc_test_publisher_errors( $manifest ) {
	$out = array();
	foreach ( ARDC_Validator::validate( $manifest ) as $issue ) {
		if ( 'error' === $issue['severity'] && false !== stripos( $issue['message'], 'publisher' ) ) {
			$out[] = $issue['message'];
		}
	}
	return $out;
}

ardc_test(
	'publisher: absent publisher is valid',
	function () {
		ardc_assert_same( array(), ardc_test_errors( ardc_test_manifest() ) );
	}
);

ardc_test(
	'publisher: valid publisher object passes',
	function () {
		$publisher = array(
			'identifier'   => 'did:web:example.com',
			'displayName'  => 'Example Publisher',
			'identityType' => 'did',
		);
		ardc_assert_same( array(), ardc_test_errors( ardc_test_with_publisher( $publisher ) ) );
	}
);

ardc_test(
	'publisher: stdClass publisher passes',
	function () {
		$publisher = (object) array(
			'identifier'  => 'did:web:example.com',
			'displayName' => 'Example Publisher',
		);
		ardc_assert_same( array(), ardc_test_errors( ardc_test_with_publisher( $publisher ) ) );
	}
);

ardc_test(
	'publisher: missing identifier rejected',
	function () {
		$errors = ardc_test_publisher_errors( ardc_test_with_publisher( array( 'displayName' => 'Example Publisher' ) ) );
		ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
		ardc_assert( false !== strpos( $errors[0], 'identifier' ), 'Expected the error to name identifier.' );
	}
);

ardc_test(
	'publisher: missing displayName rejected',
	function () {
		$errors = ardc_test_publisher_errors( ardc_test_with_publisher( array( 'identifier' => 'did:web:example.com' ) ) );
		ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
		ardc_assert( false !== strpos( $errors[0], 'displayName' ), 'Expected the error to name displayName.' );
	}
);

ardc_test(
	'publisher: empty publisher object reports both required members',
	function () {
		ardc_assert_same( 2, count( ardc_test_publisher_errors( ardc_test_with_publisher( array() ) ) ) );
		ardc_assert_same( 2, count( ardc_test_publisher_errors( ardc_test_with_publisher( new stdClass() ) ) ) );
	}
);

$invalid_publisher_values = array(
	'string'  => 'acme',
	'integer' => 123,
	'float'   => 1.5,
	'true'    => true,
	'false'   => false,
	'null'    => null,
	'list'    => array( 'a', 'b' ),
);

foreach ( $invalid_publisher_values as $label => $publisher ) {
	ardc_test(
		'publisher: invalid publisher value rejected (' . $label . ')',
		function () use ( $publisher ) {
			$errors = ardc_test_publisher_errors( ardc_test_with_publisher( $publisher ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
			ardc_assert( false !== strpos( $errors[0], 'JSON object' ), 'Expected the message to mention JSON object.' );
		}
	);
}

$invalid_publisher_members = array(
	'integer'          => 123,
	'float'            => 1.5,
	'true'             => true,
	'false'            => false,
	'null'             => null,
	'array'            => array( 'Example' ),
	'object'           => new stdClass(),
	'empty string'     => '',
	'whitespace string' => "  \t",
);

foreach ( $invalid_publisher_members as $label => $value ) {
	ardc_test(
		'publisher: invalid identifier rejected (' . $label . ')',
		function () use ( $value ) {
			$publisher = array(
				'identifier'  => $value,
				'displayName' => 'Example Publisher',
			);
			$errors    = ardc_test_publisher_errors( ardc_test_with_publisher( $publisher ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
			ardc_assert( false !== strpos( $errors[0], 'publisher.identifier' ), 'Expected the message to name publisher.identifier.' );
		}
	);

	ardc_test(
		'publisher: invalid displayName rejected (' . $label . ')',
		function () use ( $value ) {
			$publisher = array(
				'identifier'  => 'did:web:example.com',
				'displayName' => $value,
			);
			$errors    = ardc_test_publisher_errors( ardc_test_with_publisher( $publisher ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
			ardc_assert( false !== strpos( $errors[0], 'publisher.displayName' ), 'Expected the message to name publisher.displayName.' );
		}
	);
}

ardc_test(
	'publisher: non-string identityType rejected',
	function () {
		foreach ( array( 123, true, array( 'did' ), new stdClass() ) as $value ) {
			$publisher = array(
				'identifier'   => 'did:web:example.com',
				'displayName'  => 'Example Publisher',
				'identityType' => $value,
			);
			$errors    = ardc_test_publisher_errors( ardc_test_with_publisher( $publisher ) );
			ardc_assert( 1 === count( $errors ), 'Expected exactly one publisher error, got ' . count( $errors ) . '.' );
			ardc_assert( false !== strpos( $errors[0], 'identityType' ), 'Expected the message to name identityType.' );
		}
	}
);

ardc_test(
	'publisher: valid string identityType passes',
	function () {
		foreach ( array( 'did', 'dns', 'https' ) as $type ) {
			$publisher = array(
				'identifier'   => 'did:web:example.com',
				'displayName'  => 'Example Publisher',
				'identityType' => $type,
			);
			ardc_assert_same( array(), ardc_test_errors( ardc_test_with_publisher( $publisher ) ) );
		}
	}
);

/* -------------------------------------------------------------------------
 * Summary.
 * ---------------------------------------------------------------------- */

$ardc_summary = $GLOBALS['ardc_tests'];
echo "\n" . $ardc_summary['passed'] . ' passed, ' . $ardc_summary['failed'] . " failed\n";
exit( $ardc_summary['failed'] > 0 ? 1 : 0 );
