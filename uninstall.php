<?php
/**
 * Delete the export job and any export left on the server.
 *
 * @package JustflowsExport
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-justflows-export-package.php';
Justflows_Export_Package::remove_all();
