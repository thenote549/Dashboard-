<?php
/**
 * Plugin Name: Medical User Dashboard & Case Manager
 * Description: Frontend user portal for registration, dashboard, medical case submissions, and case management.
 * Version: 1.0.0
 * Author: MUD Team
 * Text Domain: medical-user-dashboard-case-manager
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MUDCM_VERSION', '1.0.0' );
define( 'MUDCM_FILE', __FILE__ );
define( 'MUDCM_PATH', plugin_dir_path( __FILE__ ) );
define( 'MUDCM_URL', plugin_dir_url( __FILE__ ) );

require_once MUDCM_PATH . 'includes/class-mudcm-plugin.php';

/**
 * Bootstrap plugin.
 *
 * @return MUDCM_Plugin
 */
function mudcm() {
	return MUDCM_Plugin::instance();
}

register_activation_hook( __FILE__, array( 'MUDCM_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MUDCM_Plugin', 'deactivate' ) );

mudcm();
