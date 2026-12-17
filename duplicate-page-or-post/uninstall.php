<?php
/**
 * Removes the plugin data when the plugin is deleted from the Plugins screen.
 *
 * Deletes the settings option and the "copy of" marker (`_wpda_duplicate_original`) that copies carry.
 * The copies themselves are normal posts and stay. On multisite, every site is cleaned.
 *
 * @package Duplicate_Page_Or_Post
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin data of the current site.
 */
function wpda_duplicate_uninstall_site() {
	delete_option( 'wpdevart_duplicate_post_admin_parametrs' );
	delete_post_meta_by_key( '_wpda_duplicate_original' );
}

if ( is_multisite() && function_exists( 'get_sites' ) ) {
	$wpda_duplicate_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpda_duplicate_site_ids as $wpda_duplicate_site_id ) {
		switch_to_blog( $wpda_duplicate_site_id );
		wpda_duplicate_uninstall_site();
		restore_current_blog();
	}
} else {
	wpda_duplicate_uninstall_site();
}
