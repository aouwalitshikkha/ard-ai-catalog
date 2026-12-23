<?php
/**
 * Plugin Name:       Aouwal AI Discovery Catalog
 * Plugin URI:        https://github.com/aouwalitshikkha/ard-ai-catalog
 * Description:       Publishes an Agentic Resource Discovery (ARD) manifest and AI Catalog at /.well-known/ard.json and /.well-known/ai-catalog.json, advertises it with Link headers, <link> tags and robots.txt, and ships a built-in WordPress site search Agent Skill.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            aouwal
 * Author URI:        https://abdulaouwal.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ard-ai-catalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARDC_VERSION', '1.0.0' );
define( 'ARDC_PLUGIN_FILE', __FILE__ );
define( 'ARDC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARDC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-settings.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-resource-cpt.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-validator.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-manifest.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-endpoints.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-admin.php';
require_once ARDC_PLUGIN_DIR . 'includes/class-ardc-plugin.php';

/**
 * Main plugin instance.
 *
 * @return ARDC_Plugin
 */
function ardc_plugin() {
	static $instance = null;
	if ( null === $instance ) {
		$instance = new ARDC_Plugin();
	}
	return $instance;
}

/**
 * Seed default settings on activation.
 */
function ardc_activate() {
	if ( false === get_option( ARDC_Settings::OPTION, false ) ) {
		add_option( ARDC_Settings::OPTION, ARDC_Settings::defaults() );
	}
}
register_activation_hook( __FILE__, 'ardc_activate' );

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function ardc_plugin_action_links( $links ) {
	$url = admin_url( 'admin.php?page=ardc-settings' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ard-ai-catalog' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . ARDC_PLUGIN_BASENAME, 'ardc_plugin_action_links' );

/**
 * Boot the plugin once all plugins are loaded.
 */
function ardc_boot() {
	ardc_plugin();
}
add_action( 'plugins_loaded', 'ardc_boot' );
