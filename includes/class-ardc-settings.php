<?php
/**
 * Plugin settings stored in a single option.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings access, defaults and sanitisation.
 */
class ARDC_Settings {

	const OPTION = 'ardc_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                 => 1,
			'spec_version'            => '0.9',
			'host_name'               => '',
			'host_identifier'         => '',
			'host_documentation_url'  => '',
			'host_logo_url'           => '',
			'include_publisher'       => 1,
			'publisher_identifier'    => '',
			'publisher_display_name'  => '',
			'publisher_identity_type' => 'did',
			'discovery_links'         => 1,
			'auto_skill'              => 1,
			'cache_max_age'           => 300,
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Lowercase host name of this site (the URN publisher).
	 *
	 * @return string
	 */
	public static function domain() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return is_string( $host ) ? strtolower( rtrim( $host, '.' ) ) : '';
	}

	/**
	 * Human-readable host name for the manifest's host object.
	 *
	 * @return string
	 */
	public static function host_display_name() {
		$name = trim( (string) self::get( 'host_name' ) );
		if ( '' === $name ) {
			$name = trim( (string) get_bloginfo( 'name' ) );
		}
		if ( '' === $name ) {
			$name = self::domain();
		}
		return $name;
	}

	/**
	 * Identifier for the host object, defaulting to did:web:<domain>.
	 *
	 * @return string
	 */
	public static function host_identifier() {
		$identifier = trim( (string) self::get( 'host_identifier' ) );
		if ( '' === $identifier ) {
			$domain = self::domain();
			$identifier = '' !== $domain ? 'did:web:' . $domain : '';
		}
		return $identifier;
	}

	/**
	 * Publisher object added to entries, or null when disabled.
	 *
	 * @return array|null
	 */
	public static function publisher() {
		if ( ! self::get( 'include_publisher' ) ) {
			return null;
		}

		$display_name = trim( (string) self::get( 'publisher_display_name' ) );
		if ( '' === $display_name ) {
			$display_name = self::host_display_name();
		}

		$identifier = trim( (string) self::get( 'publisher_identifier' ) );
		if ( '' === $identifier ) {
			$identifier = self::host_identifier();
		}

		if ( '' === $identifier || '' === $display_name ) {
			return null;
		}

		$publisher = array(
			'identifier'  => $identifier,
			'displayName' => $display_name,
		);

		$identity_type = sanitize_key( (string) self::get( 'publisher_identity_type' ) );
		if ( in_array( $identity_type, array( 'did', 'dns', 'https' ), true ) ) {
			$publisher['identityType'] = $identity_type;
		}

		return $publisher;
	}

	/**
	 * Register the setting with the Settings API.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register_setting() {
		register_setting(
			'ardc_settings',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Read a scalar text field from unslashed input.
	 *
	 * @param array  $input Input array.
	 * @param string $key   Field key.
	 * @return string
	 */
	private static function text_value( $input, $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $input[ $key ] ) );
	}

	/**
	 * Sanitise submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$out = array();

		$out['enabled'] = empty( $input['enabled'] ) ? 0 : 1;

		$spec                = self::text_value( $input, 'spec_version' );
		$out['spec_version'] = in_array( $spec, array( '0.9', '1.0' ), true ) ? $spec : $defaults['spec_version'];

		$out['host_name']              = self::text_value( $input, 'host_name' );
		$out['host_identifier']        = self::text_value( $input, 'host_identifier' );
		$out['host_documentation_url'] = esc_url_raw( trim( self::text_value( $input, 'host_documentation_url' ) ) );

		$logo = trim( self::text_value( $input, 'host_logo_url' ) );
		if ( preg_match( '#^data:image/[a-z0-9.+-]+;base64,[A-Za-z0-9+/=\s]+$#i', $logo ) ) {
			$out['host_logo_url'] = preg_replace( '/\s+/', '', $logo );
		} else {
			$out['host_logo_url'] = esc_url_raw( $logo );
		}

		$out['include_publisher']      = empty( $input['include_publisher'] ) ? 0 : 1;
		$out['publisher_identifier']   = self::text_value( $input, 'publisher_identifier' );
		$out['publisher_display_name'] = self::text_value( $input, 'publisher_display_name' );

		$identity_type                  = sanitize_key( self::text_value( $input, 'publisher_identity_type' ) );
		$out['publisher_identity_type'] = in_array( $identity_type, array( 'did', 'dns', 'https' ), true ) ? $identity_type : 'did';
		$out['discovery_links']         = empty( $input['discovery_links'] ) ? 0 : 1;
		$out['auto_skill']              = empty( $input['auto_skill'] ) ? 0 : 1;

		if ( isset( $input['cache_max_age'] ) && is_scalar( $input['cache_max_age'] ) ) {
			$out['cache_max_age'] = min( 86400, absint( $input['cache_max_age'] ) );
		} else {
			$out['cache_max_age'] = (int) $defaults['cache_max_age'];
		}

		return $out;
	}
}
