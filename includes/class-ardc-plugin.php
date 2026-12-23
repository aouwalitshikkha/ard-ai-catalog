<?php
/**
 * Plugin bootstrap: wires the settings, resource manager, endpoints and admin UI.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class ARDC_Plugin {

	/**
	 * Register hooks for all components.
	 */
	public function __construct() {
		ARDC_Settings::register();

		$resources = new ARDC_Resource_CPT();
		$resources->register();

		$endpoints = new ARDC_Endpoints();
		$endpoints->register();

		if ( is_admin() ) {
			$admin = new ARDC_Admin();
			$admin->register();
		}
	}
}
