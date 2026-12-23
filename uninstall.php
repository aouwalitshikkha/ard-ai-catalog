<?php
/**
 * Uninstall: remove settings and stored resources.
 *
 * Self-test transients expire within five minutes on their own.
 *
 * @package ARD_AI_Catalog
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ardc_settings' );

$ardc_resource_ids = get_posts(
	array(
		'post_type'      => 'ardc_resource',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $ardc_resource_ids as $ardc_resource_id ) {
	wp_delete_post( (int) $ardc_resource_id, true );
}
