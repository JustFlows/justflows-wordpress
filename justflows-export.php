<?php
/**
 * Plugin Name: Justflows Export
 * Plugin URI: https://justflows.com
 * Description: Export this site's content, media, theme styles, menus, header, footer and settings as one .zip for the Justflows WordPress importer.
 * Version: 1.0.0
 * Author: NOOBBase
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: justflows-export
 * Requires at least: 6.2
 * Requires PHP: 7.4
 *
 * @package JustflowsExport
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JUSTFLOWS_EXPORT_VERSION', '1.0.0' );
define( 'JUSTFLOWS_EXPORT_FILE', __FILE__ );
define( 'JUSTFLOWS_EXPORT_DIR', plugin_dir_path( __FILE__ ) );

/** The `site.json` schema version. The Justflows importer refuses versions it does not know. */
define( 'JUSTFLOWS_EXPORT_SCHEMA', 1 );

require_once JUSTFLOWS_EXPORT_DIR . 'includes/class-justflows-export-site-data.php';
require_once JUSTFLOWS_EXPORT_DIR . 'includes/class-justflows-export-package.php';
require_once JUSTFLOWS_EXPORT_DIR . 'includes/class-justflows-export-admin.php';

Justflows_Export_Admin::init();
Justflows_Export_Package::init();

register_deactivation_hook( __FILE__, array( 'Justflows_Export_Package', 'remove_all' ) );
