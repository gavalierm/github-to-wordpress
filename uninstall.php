<?php
/**
 * Removes the cached GitHub data when the plugin is deleted.
 *
 * @package WP_GitHub_Updater
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_site_transient( 'wpghu_cache' );
delete_site_transient( 'wpghu_versions' );
