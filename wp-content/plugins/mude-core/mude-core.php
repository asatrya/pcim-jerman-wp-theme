<?php
/**
 * Plugin Name:       Mude Core
 * Description:       Data pengurus, majelis, galeri dan pengaturan situs Muhammadiyah Deutschland e.V.
 * Version:           0.2.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Muhammadiyah Deutschland e.V.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mude-core
 */

defined( 'ABSPATH' ) || exit;

define( 'MUDE_CORE_VERSION', get_file_data( __FILE__, array( 'version' => 'Version' ) )['version'] );
define( 'MUDE_CORE_FILE', __FILE__ );
define( 'MUDE_CORE_DIR', __DIR__ );

require MUDE_CORE_DIR . '/includes/languages.php';
require MUDE_CORE_DIR . '/includes/users.php';
require MUDE_CORE_DIR . '/includes/board.php';
require MUDE_CORE_DIR . '/includes/departments.php';
require MUDE_CORE_DIR . '/includes/photos.php';
require MUDE_CORE_DIR . '/includes/settings.php';
require MUDE_CORE_DIR . '/includes/maintenance.php';
require MUDE_CORE_DIR . '/includes/import.php';
