# Aouwal AI Discovery Catalog

A WordPress plugin that publishes an [Agentic Resource Discovery (ARD)](https://agenticresourcediscovery.org/spec/) manifest and [AI Catalog](https://ai-catalog.io/) so AI agents and registries can discover what a site offers.

Built from Google's *"Discovery with trust: How we are connecting the agentic web with ARD and AI Catalog"* (Dec 14, 2026) and the ARD v1.0 specification (Dec 17, 2026).

## What it publishes

| URL | Media type | Purpose |
| --- | --- | --- |
| `/.well-known/ard.json` | `application/ai-catalog+json` | Primary ARD manifest (a valid AI Catalog document with ARD discovery terms) |
| `/.well-known/ai-catalog.json` | `application/ai-catalog+json` | Same document at the AI Catalog well-known path |
| `/.well-known/ard/skills/wordpress-site-search/SKILL.md` | `application/agent-skills+md` | Built-in Agent Skill that teaches an agent to search public site content via the WordPress REST API |

Discovery signals emitted on front-end responses:

- HTTP `Link: <…/ard.json>; rel="ard", <…/ai-catalog.json>; rel="ai-catalog"`
- HTML `<link rel="ard" …>` and `<link rel="ai-catalog" …>` in `<head>`
- `Agentmap: <…/ard.json>` in the virtual `robots.txt`

All endpoints send `Access-Control-Allow-Origin: *`, `X-Content-Type-Options: nosniff`, `ETag` (with `304 Not Modified` support) and a configurable `Cache-Control`.

## Admin screens

- **AI Discovery → Overview**: endpoint links, entry/error/warning counts, conformance checks, manifest preview with copy button, JSON download, HTTP self-test.
- **AI Discovery → AI Resources**: an `ardc_resource` post type. Each published resource becomes one manifest entry. Fields:
  - Identifier (blank = auto `urn:air:<domain>:<slug>`)
  - Artifact type (datalist of MCP Server Card, A2A Agent Card, Agent Skill, Agent Plugin, nested AI Catalog, etc.)
  - Artifact URL **or** inline JSON data (mutually exclusive)
  - Version, description, tags, capabilities, representative queries (2–5 recommended)
  - Extra JSON members (merged into the entry; `metadata`, `@context` namespaces, `trustManifests`, …)
- **AI Discovery → Settings**: publishing switch, `specVersion` (`0.9` default, `1.0` optional), cache lifetime, host object fields, publisher object fields, discovery links toggle, built-in skill toggle.

## Example manifest

```json
{
  "specVersion": "0.9",
  "host": {
    "displayName": "BD Info Hub",
    "identifier": "did:web:example.com"
  },
  "entries": [
    {
      "identifier": "urn:air:example.com:wordpress-site-search:skill",
      "displayName": "BD Info Hub site search",
      "type": "application/agent-skills+md",
      "url": "https://example.com/.well-known/ard/skills/wordpress-site-search/SKILL.md",
      "description": "Search public articles, pages, and other content published on …",
      "tags": ["wordpress", "search", "content", "agent-skill"],
      "capabilities": ["site-search"],
      "representativeQueries": [
        "search BD Info Hub for articles about a topic",
        "find a page on example.com",
        "what has BD Info Hub published about this"
      ],
      "version": "1.0.0",
      "publisher": {
        "identifier": "did:web:example.com",
        "displayName": "BD Info Hub",
        "identityType": "did"
      }
    }
  ]
}
```

## Building the installable ZIP

```bash
php bin/build-zip.php
```

This writes `dist/ard-ai-catalog-<version>.zip` with a top-level `ard-ai-catalog/` folder and forward-slash entry names (do not use Windows `Compress-Archive`, which writes backslash separators that break the ZIP on Linux and in WordPress Playground).

## Tests

Dependency-free unit tests cover conditional request parsing, subdirectory routing and host validation:

```bash
php tests/run-tests.php
```

The test suite is excluded from the installable ZIP via `.distignore`.

## Extension filters

- `ardc_entries` — modify the entries array before the manifest is assembled.
- `ardc_manifest` — modify the full manifest array before validation.
- `ardc_resource_entry` — modify one entry built from an AI Resource post (`$entry, $post`).
- `ardc_skill_entry` — modify the built-in skill entry.
- `ardc_skill_markdown` — modify the generated `SKILL.md` document.

## Layout

```
ard-ai-catalog.php              Plugin header, constants, bootstrap
includes/
  class-ardc-plugin.php         Wires components
  class-ardc-settings.php       Option defaults, sanitisation, helpers
  class-ardc-resource-cpt.php   AI Resources post type, meta boxes, save
  class-ardc-validator.php      ARD v1.0 / AI Catalog conformance checks
  class-ardc-manifest.php       Manifest builder + built-in skill
  class-ardc-endpoints.php      Well-known endpoints, Link headers, robots.txt
  class-ardc-admin.php          Overview, Settings, download, self-test
uninstall.php                   Removes settings and stored resources
readme.txt                      WordPress.org style readme
LICENSE                         GPL-2.0 license text
bin/build-zip.php               Builds the installable ZIP with forward-slash paths
tests/run-tests.php             Dependency-free unit tests
.distignore                     Files excluded from distribution
```

## WordPress.org plugin directory checklist

The code follows the WordPress plugin guidelines and passes the official **Plugin Check** plugin with no errors or warnings. Before submitting to WordPress.org:

1. `Contributors: aouwal` in `readme.txt` is set to your WordPress.org username; update it if the account differs. `Author` is `aouwal`, `Author URI` is https://abdulaouwal.com, and `Plugin URI` is the GitHub repository.
2. Keep the plugin slug `ard-ai-catalog` and text domain `ard-ai-catalog` unchanged so translations keep working.
3. Package only the plugin files (the contents of this folder minus `dist/`) inside a folder named `ard-ai-catalog/`.
4. Bump both the `Version:` header and `Stable tag:` for every release.

Compliance notes:

- License is GPL-2.0-or-later; the full license text is in `LICENSE`.
- No external tracking, ads, credits, upsells or third-party assets. Nothing is sent to external servers; the self-test only requests the site's own endpoints when an administrator clicks the button.
- All output is escaped, all input is sanitized, and every form/AJAX handler checks capabilities and nonces.
- All global identifiers are prefixed (`ardc_` / `ARDC_`), including the option (`ardc_settings`), transients (`ardc_selftest_*`), meta keys (`_ardc_*`) and post type (`ardc_resource`).
- Code is human-readable, unminified, and uses no bundled libraries (vanilla JS only).

## Notes

- Matching is done on the request path in `parse_request`, so the endpoints work with any permalink structure.
- If WordPress lives in a subdirectory the endpoints are served under that subdirectory; domain-root `.well-known` needs a server rewrite.
- A physical `/.well-known/ard.json` file takes precedence over the plugin (the web server serves it first).
- ARD v1.0 pins AI Catalog v0.9 (Release Candidate), whose `specVersion` is `"0.9"`; the setting allows `"1.0"` if a consumer requires it.
- Requires WordPress 6.0+ and PHP 7.4+.
