<?php
/**
 * Removes the cached GitHub data when the plugin is deleted.
 *
 * @package GitHub_To_WordPress
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_site_transient( 'gtwp_cache' );
