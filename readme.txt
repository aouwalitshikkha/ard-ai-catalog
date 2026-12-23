=== Aouwal AI Discovery Catalog ===
Contributors: aouwal
Tags: ard, ai-catalog, agent-discovery, mcp, agent-skills
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish an Agentic Resource Discovery (ARD) manifest and AI Catalog so AI agents can discover your MCP servers, agents, skills and APIs.

== Description ==

This plugin turns a WordPress site into a publisher on the open agent discovery layer described in "Discovery with trust: How we are connecting the agentic web with ARD and AI Catalog":

* Serves an ARD v1.0 manifest at `/.well-known/ard.json` and an identical AI Catalog at `/.well-known/ai-catalog.json`, with `Content-Type: application/ai-catalog+json`, CORS enabled, ETag / 304 support and a configurable cache lifetime.
* Advertises the manifest through HTTP `Link` headers (`rel="ard"` and `rel="ai-catalog"`), HTML `<link>` elements and a `robots.txt` `Agentmap:` directive.
* Ships an "AI Resources" manager (one resource per published entry) with fields for identifier, artifact type, URL or inline data, description, tags, capabilities, representative queries, version and extra JSON members.
* Built-in `wordpress-site-search` Agent Skill: a valid `SKILL.md` (served at `/.well-known/ard/skills/wordpress-site-search/SKILL.md`) and matching manifest entry that lets agents search public site content through the WordPress REST API.
* Conformance checks panel following the ARD v1.0 / AI Catalog rules (required terms, `url` xor `data`, `urn:air` identifier format, 2-5 representative queries, duplicate identifier/version pairs, trust manifest structure and more).
* One-click JSON download and an endpoint self-test that fetches the public URLs over HTTP.

== Installation ==

1. Upload the `ard-ai-catalog` folder to `/wp-content/plugins/` or install the ZIP through Plugins > Add New.
2. Activate the plugin.
3. Open **AI Discovery** in the admin menu, review **Settings**, then add entries under **AI Resources**.
4. Visit `https://your-domain/.well-known/ard.json` (or the URL shown on the Overview screen).

== Frequently Asked Questions ==

= Where are the files published? =

At `/.well-known/ard.json`, `/.well-known/ai-catalog.json` and `/.well-known/ard/skills/wordpress-site-search/SKILL.md`. If WordPress is installed in a subdirectory (for example `https://example.com/blog/`), the endpoints live under that subdirectory (`/blog/.well-known/ard.json`). Serving them from the domain root requires a web-server rewrite outside WordPress.

= Does it work with plain permalinks? =

Yes. Requests are matched on the URL path, not on rewrite rules.

= Does this plugin contact external services or collect data? =

No. Manifests and the skill document are generated locally and served by your own site. The only HTTP requests the plugin makes are the optional endpoint self-test on the Overview screen, which requests this site's own manifest URLs when an administrator clicks the button. No data is sent to the plugin author or any third party.

= A static file at .well-known/ard.json already exists. Which one wins? =

The web server serves an existing physical file before WordPress runs, so the static file wins. Remove it or make it match the plugin output.

= How do I validate the result? =

Run Chrome Lighthouse (13.6+) on the homepage and check the ARD / agent discoverability audit, or run the official ARD conformance tool against your manifest. The Overview screen also shows the plugin's own conformance checks and an endpoint self-test.

= How do I register programmatically? =

Use the `ardc_entries`, `ardc_manifest`, `ardc_resource_entry`, `ardc_skill_entry` and `ardc_skill_markdown` filters.

== Changelog ==

= 1.0.1 =
* WordPress.org submission update: the assigned plugin slug is `ard-ai-catalog`, matching the plugin text domain `ard-ai-catalog` (resolves the automated scan's TextDomainMismatch notice that appeared before the slug was changed).
* Official Plugin Check passes with no errors or warnings.

= 1.0.0 =
* First public release for the WordPress.org plugin directory (plugin name: Aouwal AI Discovery Catalog; target slug/URL: `ard-ai-catalog`).
* Publishes an ARD v1.0 manifest at `/.well-known/ard.json` and an AI Catalog at `/.well-known/ai-catalog.json`, with `Link` headers, HTML `<link>` tags and a `robots.txt` `Agentmap` directive.
* AI Resources manager, built-in `wordpress-site-search` Agent Skill, conformance checks, JSON download, endpoint self-test, and conditional request (ETag / `If-None-Match`) support.

= 0.1.3 =
* Renamed the plugin to Aouwal AI Discovery Catalog.

= 0.1.2 =
* Fixed: manifest validation now requires an entry's `publisher` to be a JSON object with non-empty string `identifier` and `displayName` members, rejects non-string `publisher.identityType` values, and reports a present but null publisher.
* Added: unit tests for valid and invalid publisher objects.

= 0.1.1 =
* Fixed: `If-None-Match` now parses the header as an HTTP entity-tag list, handles `*`, supports weak comparison, and rejects partial or malformed values instead of using a substring match.
* Fixed: subdirectory endpoint routing now strips the installation path only on a path-segment boundary, so prefix collisions such as `/blogger/.well-known/ard.json` are not routed.
* Fixed: manifest validation now rejects a present top-level `host` value that is not an object, and validates `host.displayName` and optional host members.
* Added: dependency-free unit tests covering routing, conditional requests and host validation (`php tests/run-tests.php`).

= 0.1.0 =
* First release: manifests, discovery links, AI Resources manager, built-in site search skill, conformance checks, self-test and download.
