<?php
/**
 * Plugin Name:       Tinypath
 * Plugin URI:        https://github.com/mrclksr2409/Tinypath
 * Description:       URL shortener for your own domain: create short links, redirect them to any target and count the clicks.
 * Version:           0.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Marcel Kaiser
 * Author URI:        https://github.com/mrclksr2409
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tinypath
 * Domain Path:       /languages
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TINYPATH_VERSION', '0.3.0' );
define( 'TINYPATH_DB_VERSION', '1' );
define( 'TINYPATH_FILE', __FILE__ );
define( 'TINYPATH_DIR', plugin_dir_path( __FILE__ ) );
define( 'TINYPATH_URL', plugin_dir_url( __FILE__ ) );

/**
 * WP-Backend UI — shared admin design system.
 * The loader resolves version conflicts itself if another plugin bundles it too.
 */
require_once TINYPATH_DIR . 'lib/wp-backend-ui/wp-backend-ui.php';

require_once TINYPATH_DIR . 'includes/class-tinypath-options.php';
require_once TINYPATH_DIR . 'includes/class-tinypath-installer.php';
require_once TINYPATH_DIR . 'includes/class-tinypath-links.php';
require_once TINYPATH_DIR . 'includes/class-tinypath-redirector.php';
require_once TINYPATH_DIR . 'includes/class-tinypath-abilities.php';
require_once TINYPATH_DIR . 'includes/class-tinypath.php';

/**
 * Plugin Update Checker — pulls updates from GitHub.
 * Stable channel: GitHub Releases of the `main` branch. Beta channel: head of the `beta` branch.
 */
require_once TINYPATH_DIR . 'plugin-update-checker/plugin-update-checker.php';

$tinypath_update_checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
	'https://github.com/mrclksr2409/Tinypath/',
	__FILE__,
	'tinypath'
);
$tinypath_update_checker->setBranch( 'beta' === Tinypath_Options::get( 'update_channel' ) ? 'beta' : 'main' );
$tinypath_update_checker->getVcsApi()->enableReleaseAssets( '/\.zip($|[?&#])/i' );

register_activation_hook( __FILE__, array( 'Tinypath_Installer', 'install' ) );

Tinypath::instance();
