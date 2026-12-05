<?php
/**
 * Plugin Name:       RankCharge Integration
 * Plugin URI:        https://rankcharge.co/docs/integrations/wordpress
 * Description:       Lets RankCharge publish and update posts on this site through a secure REST endpoint, using an Integration Key you control.
 * Version:           1.0.2
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            RankCharge
 * Author URI:        https://rankcharge.co
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankcharge-integration
 *
 * @package RankCharge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RANKCHARGE_VERSION', '1.0.2' );
define( 'RANKCHARGE_PLUGIN_FILE', __FILE__ );
define( 'RANKCHARGE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once RANKCHARGE_PLUGIN_DIR . 'includes/key.php';
require_once RANKCHARGE_PLUGIN_DIR . 'includes/log.php';
require_once RANKCHARGE_PLUGIN_DIR . 'includes/admin.php';
require_once RANKCHARGE_PLUGIN_DIR . 'includes/rest.php';

register_activation_hook(
	__FILE__,
	static function () {
		list( $value, $state ) = rankcharge_key_display();
		unset( $value );
		if ( 'missing' === $state ) {
			rankcharge_store_new_api_key( rankcharge_generate_api_key() );
		}
	}
);
