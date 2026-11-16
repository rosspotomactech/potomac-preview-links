<?php
/**
 * Plugin Name: Potomac Preview Links
 * Plugin URI:  https://github.com/rosspotomactech/potomac-preview-links
 * Description: Share an unpublished page or post through a secret, expiring link that does not require a login. The content stays a draft.
 * Version: 1.0.0
 * Requires at least: 5.8
 * Tested up to: 7.0.2
 * Requires PHP: 7.4
 * Author: Potomac Technologies, LLC
 * Author URI:  https://potomactech.net
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: potomac-preview-links
 */

// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PTPL_VERSION', '1.0.0' );
define( 'PTPL_FILE', __FILE__ );
define( 'PTPL_DIR', plugin_dir_path( __FILE__ ) );
define( 'PTPL_URL', plugin_dir_url( __FILE__ ) );

require_once PTPL_DIR . 'includes/class-ptpl-links.php';
require_once PTPL_DIR . 'includes/class-ptpl-front.php';
require_once PTPL_DIR . 'includes/class-ptpl-admin.php';

// Automatic updates from GitHub releases. Loaded only where updates are checked.
if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once PTPL_DIR . 'plugin-update-checker/plugin-update-checker.php';

	$ptpl_update_checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/rosspotomactech/potomac-preview-links',
		__FILE__,
		'potomac-preview-links'
	);

	// Install updates from the release ZIP built by the GitHub Action
	$ptpl_update_checker->getVcsApi()->enableReleaseAssets();
}

register_activation_hook( __FILE__, array( 'PTPL_Links', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PTPL_Links', 'deactivate' ) );

add_action( 'init', array( 'PTPL_Links', 'init' ) );
add_action( 'ptpl_prune', array( 'PTPL_Links', 'prune' ) );
add_action( 'transition_post_status', array( 'PTPL_Links', 'on_status_change' ), 10, 3 );
add_action( 'delete_post', array( 'PTPL_Links', 'on_delete_post' ) );

PTPL_Front::init();

if ( is_admin() ) {
	PTPL_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PTPL_DIR . 'includes/class-ptpl-cli.php';
	WP_CLI::add_command( 'preview-links', 'PTPL_CLI' );
}

// Keeps the `wp eval 'echo pt_draft_preview_link( 123, 14 );'` commands from the earlier
// Potomac draft-preview mu-plugin working. They create the link, or renew it and return the same URL.
if ( ! function_exists( 'pt_draft_preview_link' ) ) {
	function pt_draft_preview_link( $post_id, $days = 14 ) {
		$existing = PTPL_Links::for_post( (int) $post_id );
		if ( $existing ) {
			$link = PTPL_Links::renew( (string) reset( $existing )['id'], (int) $days );
		} else {
			$link = PTPL_Links::create( (int) $post_id, (int) $days, 'wp eval' );
		}
		return is_wp_error( $link ) ? $link->get_error_message() : PTPL_Links::url( $link );
	}
}

if ( ! function_exists( 'pt_draft_preview_revoke' ) ) {
	function pt_draft_preview_revoke( $post_id ) {
		PTPL_Links::revoke_post( (int) $post_id );
	}
}
