<?php
/**
 * Conformance checks for an ARD manifest (ARD v1.0 / AI Catalog entry rules).
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates a manifest array and reports errors, warnings and infos.
 */
class ARDC_Validator {

	/**
	 * Validate a manifest.
	 *
	 * @param mixed $manifest Manifest array.
	 * @return array List of issues: array( 'severity' => string, 'entry' => string, 'message' => string ).
	 */
	public static function validate( $manifest ) {
		$issues = array();

		if ( ! is_array( $manifest ) ) {
			self::add( $issues, 'error', '', __( 'The manifest is not a JSON object.', 'ard-ai-catalog' ) );
			return $issues;
		}

		if ( empty( $manifest['specVersion'] ) || ! is_string( $manifest['specVersion'] ) ) {
			self::add( $issues, 'warning', '', __( 'specVersion is missing. The ARD manifest schema recommends it, for example "0.9".', 'ard-ai-catalog' ) );
		} elseif ( ! preg_match( '/^\d+\.\d+$/', $manifest['specVersion'] ) ) {
			self::add( $issues, 'error', '', __( 'specVersion must be a "Major.Minor" string, for example "0.9".', 'ard-ai-catalog' ) );
		}

		if ( ! isset( $manifest['entries'] ) || ! is_array( $manifest['entries'] ) ) {
			self::add( $issues, 'error', '', __( 'The manifest must contain an "entries" array.', 'ard-ai-catalog' ) );
			return $issues;
		}

		if ( empty( $manifest['entries'] ) ) {
			self::add( $issues, 'warning', '', __( 'The manifest has no entries yet. Add an AI Resource or enable the built-in site search skill.', 'ard-ai-catalog' ) );
		}

		if ( isset( $manifest['collections'] ) ) {
			self::add( $issues, 'warning', '', __( 'Top-level "collections" is not part of ARD and is ignored. Model hierarchies as nested catalog entries inside "entries" instead.', 'ard-ai-catalog' ) );
		}

		if ( array_key_exists( 'host', $manifest ) ) {
			self::validate_host( $manifest['host'], $issues );
		}

		$seen_pairs = array();
		$seen_ids   = array();
		$site_host  = ARDC_Settings::domain();

		foreach ( $manifest['entries'] as $index => $entry ) {
			$label = '#' . ( (int) $index + 1 );
			if ( is_array( $entry ) && isset( $entry['identifier'] ) && is_string( $entry['identifier'] ) && '' !== trim( $entry['identifier'] ) ) {
				$label = $entry['identifier'];
			}

			if ( ! is_array( $entry ) ) {
				self::add( $issues, 'error', $label, __( 'Entry is not a JSON object.', 'ard-ai-catalog' ) );
				continue;
			}

			/* ---------- identifier ---------- */
			$identifier = ( isset( $entry['identifier'] ) && is_string( $entry['identifier'] ) ) ? trim( $entry['identifier'] ) : '';
			if ( '' === $identifier ) {
				self::add( $issues, 'error', $label, __( 'Missing "identifier": every ARD entry requires an absolute URI identifier.', 'ard-ai-catalog' ) );
			} elseif ( 0 !== strpos( $identifier, 'urn:air:' ) ) {
				if ( ! preg_match( '/^[a-z][a-z0-9+.-]*:/i', $identifier ) ) {
					self::add( $issues, 'error', $label, __( 'The "identifier" must be an absolute URI, for example urn:air:example.com:weather-server.', 'ard-ai-catalog' ) );
				} else {
					self::add( $issues, 'warning', $label, __( 'The identifier does not use the recommended urn:air:<publisher>:<name>[:<kind>] form.', 'ard-ai-catalog' ) );
				}
			} elseif ( ! preg_match( '/^urn:air:[^:\s]+:[^:\s]+(?::[^:\s]+)?$/i', $identifier ) ) {
				self::add( $issues, 'warning', $label, __( 'The identifier starts with urn:air: but does not match urn:air:<publisher>:<name>[:<kind>].', 'ard-ai-catalog' ) );
			} else {
				$components = explode( ':', substr( $identifier, 8 ) );
				$publisher  = isset( $components[0] ) ? strtolower( $components[0] ) : '';
				if ( '' !== $site_host && '' !== $publisher && $publisher !== $site_host ) {
					self::add(
						$issues,
						'warning',
						$label,
						sprintf(
							/* translators: 1: URN publisher domain, 2: this site's domain. */
							__( 'The identifier publisher "%1$s" does not match this site\'s domain "%2$s". Only use another domain if you control it.', 'ard-ai-catalog' ),
							$publisher,
							$site_host
						)
					);
				}
			}

			/* ---------- displayName ---------- */
			if ( ! isset( $entry['displayName'] ) || ! is_string( $entry['displayName'] ) || '' === trim( $entry['displayName'] ) ) {
				self::add( $issues, 'warning', $label, __( 'Missing "displayName". Add a human-readable name for this resource.', 'ard-ai-catalog' ) );
			}

			/* ---------- type ---------- */
			$type = ( isset( $entry['type'] ) && is_string( $entry['type'] ) ) ? trim( $entry['type'] ) : '';
			if ( '' === $type ) {
				self::add( $issues, 'error', $label, __( 'Missing "type": every ARD entry requires an artifact media type.', 'ard-ai-catalog' ) );
			} elseif ( ! preg_match( '~^[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]*/[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]*(\s*;.*)?$~', $type ) ) {
				self::add( $issues, 'warning', $label, __( 'The "type" value does not look like a well-formed media type, for example application/mcp-server-card+json.', 'ard-ai-catalog' ) );
			}

			/* ---------- url / data ---------- */
			$has_url  = array_key_exists( 'url', $entry );
			$has_data = array_key_exists( 'data', $entry );
			if ( $has_url && $has_data ) {
				self::add( $issues, 'error', $label, __( 'The entry carries both "url" and "data". Exactly one is allowed.', 'ard-ai-catalog' ) );
			} elseif ( ! $has_url && ! $has_data ) {
				self::add( $issues, 'error', $label, __( 'The entry must carry exactly one of "url" or "data".', 'ard-ai-catalog' ) );
			}
			if ( $has_url ) {
				if ( ! is_string( $entry['url'] ) || '' === trim( $entry['url'] ) ) {
					self::add( $issues, 'error', $label, __( 'The "url" value must be a non-empty string.', 'ard-ai-catalog' ) );
				} elseif ( ! preg_match( '#^https?://#i', $entry['url'] ) ) {
					self::add( $issues, 'warning', $label, __( 'The "url" value is not an http(s) URL, so consumers may not be able to fetch the artifact.', 'ard-ai-catalog' ) );
				}
			}

			/* ---------- representativeQueries ---------- */
			if ( ! array_key_exists( 'representativeQueries', $entry ) ) {
				self::add( $issues, 'warning', $label, __( 'Missing "representativeQueries". Add 2 to 5 natural-language queries so registries can index this resource.', 'ard-ai-catalog' ) );
			} elseif ( ! is_array( $entry['representativeQueries'] ) ) {
				self::add( $issues, 'error', $label, __( '"representativeQueries" must be an array of strings.', 'ard-ai-catalog' ) );
			} else {
				$queries  = $entry['representativeQueries'];
				$has_bad  = false;
				foreach ( $queries as $query ) {
					if ( ! is_string( $query ) || '' === trim( $query ) ) {
						$has_bad = true;
						break;
					}
				}
				if ( $has_bad ) {
					self::add( $issues, 'error', $label, __( '"representativeQueries" must contain only non-empty strings.', 'ard-ai-catalog' ) );
				}
				$count = count( $queries );
				if ( $count < 2 || $count > 5 ) {
					self::add(
						$issues,
						'warning',
						$label,
						sprintf(
							/* translators: %d: number of representative queries. */
							_n( 'The entry has %d representative query. 2 to 5 are recommended.', 'The entry has %d representative queries. 2 to 5 are recommended.', $count, 'ard-ai-catalog' ),
							$count
						)
					);
				}
			}

			/* ---------- optional array fields ---------- */
			foreach ( array( 'tags', 'capabilities' ) as $field ) {
				if ( array_key_exists( $field, $entry ) ) {
					if ( ! is_array( $entry[ $field ] ) ) {
						self::add(
							$issues,
							'error',
							$label,
							sprintf(
								/* translators: %s: field name (tags or capabilities). */
								__( '"%s" must be an array of strings.', 'ard-ai-catalog' ),
								$field
							)
						);
					} else {
						foreach ( $entry[ $field ] as $item ) {
							if ( ! is_string( $item ) ) {
								self::add(
									$issues,
									'error',
									$label,
									sprintf(
										/* translators: %s: field name (tags or capabilities). */
										__( '"%s" must contain only strings.', 'ard-ai-catalog' ),
										$field
									)
								);
								break;
							}
						}
					}
				}
			}

			/* ---------- version & updatedAt ---------- */
			$version = null;
			if ( array_key_exists( 'version', $entry ) ) {
				if ( is_string( $entry['version'] ) && '' !== trim( $entry['version'] ) ) {
					$version = $entry['version'];
				} else {
					self::add( $issues, 'error', $label, __( '"version" must be a non-empty string.', 'ard-ai-catalog' ) );
				}
			}
			if ( isset( $entry['updatedAt'] ) ) {
				if ( ! is_string( $entry['updatedAt'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}[Tt]\d{2}:\d{2}:\d{2}(\.\d+)?([Zz]|[+-]\d{2}:\d{2})$/', $entry['updatedAt'] ) ) {
					self::add( $issues, 'warning', $label, __( '"updatedAt" should be an RFC 3339 date-time with a UTC offset, for example 2026-12-23T10:00:00+00:00.', 'ard-ai-catalog' ) );
				}
			}

			/* ---------- publisher ---------- */
			if ( array_key_exists( 'publisher', $entry ) ) {
				self::validate_publisher( $entry['publisher'], $label, $issues );
			}

			/* ---------- trust manifests ---------- */
			if ( isset( $entry['trustManifest'] ) && ! isset( $entry['trustManifests'] ) ) {
				self::add( $issues, 'warning', $label, __( 'Singular "trustManifest" is not the ARD term. Use the "trustManifests" array instead.', 'ard-ai-catalog' ) );
			}
			if ( array_key_exists( 'trustManifests', $entry ) ) {
				if ( ! is_array( $entry['trustManifests'] ) ) {
					self::add( $issues, 'error', $label, __( '"trustManifests" must be an array.', 'ard-ai-catalog' ) );
				} else {
					foreach ( $entry['trustManifests'] as $trust_manifest ) {
						if ( ! is_array( $trust_manifest ) ) {
							self::add( $issues, 'error', $label, __( 'Every "trustManifests" element must be a JSON object.', 'ard-ai-catalog' ) );
						} elseif ( empty( $trust_manifest['contributor'] ) || ! is_string( $trust_manifest['contributor'] ) ) {
							self::add( $issues, 'error', $label, __( 'Every "trustManifests" element must carry a "contributor" URI.', 'ard-ai-catalog' ) );
						}
					}
				}
			}

			/* ---------- identifier / version uniqueness ---------- */
			if ( '' !== $identifier ) {
				$pair_key = $identifier . "\0" . ( null === $version ? "\0" : $version );
				if ( isset( $seen_pairs[ $pair_key ] ) ) {
					self::add( $issues, 'error', $label, __( 'Duplicate (identifier, version) pair: each pair may appear only once in a manifest.', 'ard-ai-catalog' ) );
				} elseif ( null === $version && isset( $seen_ids[ $identifier ] ) ) {
					self::add( $issues, 'error', $label, __( 'An entry without "version" must be the only entry with this identifier.', 'ard-ai-catalog' ) );
				} elseif ( null !== $version && isset( $seen_ids[ $identifier ] ) && in_array( null, $seen_ids[ $identifier ], true ) ) {
					self::add( $issues, 'error', $label, __( 'This identifier already has an entry without a version; add a version to every entry for the same identifier.', 'ard-ai-catalog' ) );
				}
				$seen_pairs[ $pair_key ] = true;
				$seen_ids[ $identifier ][] = $version;
			}
		}

		return $issues;
	}

	/**
	 * Validate the optional top-level "host" object.
	 *
	 * The host is optional, but when present it must be a JSON object whose
	 * "displayName" is a non-empty string.
	 *
	 * @param mixed $host   Host value from the manifest.
	 * @param array $issues Issue list (by reference).
	 */
	private static function validate_host( $host, &$issues ) {
		if ( is_object( $host ) ) {
			$host = get_object_vars( $host );
		}

		if ( ! is_array( $host ) ) {
			self::add( $issues, 'error', '', __( 'The top-level "host" value must be a JSON object.', 'ard-ai-catalog' ) );
			return;
		}

		if ( ! empty( $host ) && array_keys( $host ) === range( 0, count( $host ) - 1 ) ) {
			self::add( $issues, 'error', '', __( 'The top-level "host" value must be a JSON object, not a list.', 'ard-ai-catalog' ) );
			return;
		}

		if ( ! array_key_exists( 'displayName', $host ) ) {
			self::add( $issues, 'error', '', __( 'The top-level "host" object must contain a "displayName" string.', 'ard-ai-catalog' ) );
		} elseif ( ! is_string( $host['displayName'] ) || '' === trim( $host['displayName'] ) ) {
			self::add( $issues, 'error', '', __( 'The top-level "host.displayName" value must be a non-empty string.', 'ard-ai-catalog' ) );
		}

		foreach ( array( 'identifier', 'documentationUrl', 'logoUrl' ) as $member ) {
			if ( array_key_exists( $member, $host ) && ! is_string( $host[ $member ] ) ) {
				self::add(
					$issues,
					'error',
					'',
					sprintf(
						/* translators: %s: member name inside the host object. */
						__( 'The top-level "host.%s" value must be a string.', 'ard-ai-catalog' ),
						$member
					)
				);
			}
		}
	}

	/**
	 * Validate an entry's optional "publisher" object.
	 *
	 * When present, publisher must be a JSON object whose "identifier" and
	 * "displayName" members are non-empty strings, and whose optional
	 * "identityType" member is a string when present.
	 *
	 * @param mixed  $publisher Publisher value from the entry.
	 * @param string $label     Entry label used in messages.
	 * @param array  $issues    Issue list (by reference).
	 */
	private static function validate_publisher( $publisher, $label, &$issues ) {
		if ( is_object( $publisher ) ) {
			$publisher = get_object_vars( $publisher );
		}

		if ( ! is_array( $publisher ) ) {
			self::add( $issues, 'error', $label, __( 'The "publisher" value must be a JSON object.', 'ard-ai-catalog' ) );
			return;
		}

		if ( ! empty( $publisher ) && array_keys( $publisher ) === range( 0, count( $publisher ) - 1 ) ) {
			self::add( $issues, 'error', $label, __( 'The "publisher" value must be a JSON object, not a list.', 'ard-ai-catalog' ) );
			return;
		}

		foreach ( array( 'identifier', 'displayName' ) as $member ) {
			if ( ! array_key_exists( $member, $publisher ) ) {
				self::add(
					$issues,
					'error',
					$label,
					sprintf(
						/* translators: %s: required publisher member name ("identifier" or "displayName"). */
						__( 'The "publisher" object requires a "%s" string.', 'ard-ai-catalog' ),
						$member
					)
				);
			} elseif ( ! is_string( $publisher[ $member ] ) || '' === trim( $publisher[ $member ] ) ) {
				self::add(
					$issues,
					'error',
					$label,
					sprintf(
						/* translators: %s: required publisher member name ("identifier" or "displayName"). */
						__( 'The "publisher.%s" value must be a non-empty string.', 'ard-ai-catalog' ),
						$member
					)
				);
			}
		}

		if ( array_key_exists( 'identityType', $publisher ) && ! is_string( $publisher['identityType'] ) ) {
			self::add( $issues, 'error', $label, __( 'The "publisher.identityType" value must be a string.', 'ard-ai-catalog' ) );
		}
	}

	/**
	 * Append an issue.
	 *
	 * @param array  $issues   Issue list.
	 * @param string $severity error|warning|info.
	 * @param string $entry    Entry label.
	 * @param string $message  Human-readable message.
	 */
	private static function add( &$issues, $severity, $entry, $message ) {
		$issues[] = array(
			'severity' => $severity,
			'entry'    => $entry,
			'message'  => $message,
		);
	}
}
