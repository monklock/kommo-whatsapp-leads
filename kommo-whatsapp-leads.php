<?php
/**
 * Plugin Name:       Kommo WhatsApp Conversions
 * Description:       Tracks confirmed WhatsApp leads from Kommo and sends privacy-safe conversion events to GA4.
 * Version:           1.1.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            monklock
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kommo-whatsapp-conversions
 */

defined( 'ABSPATH' ) || exit;

define( 'KWC_VERSION', '1.1.1' );
define( 'KWC_DB_VERSION', '1.1.1' );
define( 'KWC_PLUGIN_FILE', __FILE__ );
define( 'KWC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once KWC_PLUGIN_DIR . 'includes/class-kwc-activator.php';
require_once KWC_PLUGIN_DIR . 'includes/class-kwc-deactivator.php';

register_activation_hook( __FILE__, array( 'KWC_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'KWC_Deactivator', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'KWC_Activator', 'maybe_upgrade' ), 5 );
add_action( 'admin_notices', array( 'KWC_Activator', 'migration_notice' ) );

require_once KWC_PLUGIN_DIR . 'includes/class-kwc.php';

/**
 * Start the plugin.
 *
 * @return void
 */
function kwc_run(): void {
	$plugin = new KWC();
	$plugin->run();
}

kwc_run();
