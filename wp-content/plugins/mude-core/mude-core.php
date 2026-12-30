<?php
/**
 * Plugin Name:       Mude Core
 * Description:       Data pengurus, majelis, galeri dan pengaturan situs Muhammadiyah Deutschland e.V.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Muhammadiyah Deutschland e.V.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mude-core
 */

defined( 'ABSPATH' ) || exit;

define( 'MUDE_CORE_VERSI', get_file_data( __FILE__, array( 'versi' => 'Version' ) )['versi'] );
define( 'MUDE_CORE_BERKAS', __FILE__ );
define( 'MUDE_CORE_DIR', __DIR__ );

require MUDE_CORE_DIR . '/includes/bahasa.php';
require MUDE_CORE_DIR . '/includes/pengguna.php';
require MUDE_CORE_DIR . '/includes/pengurus.php';
require MUDE_CORE_DIR . '/includes/majelis.php';
require MUDE_CORE_DIR . '/includes/foto.php';
require MUDE_CORE_DIR . '/includes/pengaturan.php';
require MUDE_CORE_DIR . '/includes/maintenance.php';
require MUDE_CORE_DIR . '/includes/impor.php';
