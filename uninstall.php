<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ptpl_links' );
delete_option( 'ptpl_stats' );
delete_option( 'ptpl_settings' );
delete_option( 'ptpl_legacy_imported' );
wp_clear_scheduled_hook( 'ptpl_prune' );
