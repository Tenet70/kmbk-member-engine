<?php
/**
 * Plugin Name:       MemberCraft
 * Plugin URI:        https://github.com/Tenet70/membercraft
 * Description:       A modern, customizable WordPress membership plugin for free and paid memberships with Stripe support, one-click page gating, Gutenberg blocks, and extensible Pro add-on support.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            MemberCraft
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       membercraft
 * Domain Path:       /languages
 *
 * @package MemberCraft
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MEMBERCRAFT_VERSION', '1.0.0' );
define( 'MEMBERCRAFT_DB_VERSION', '1.0.0' );
define( 'MEMBERCRAFT_FILE', __FILE__ );
define( 'MEMBERCRAFT_PATH', plugin_dir_path( __FILE__ ) );
define( 'MEMBERCRAFT_URL', plugin_dir_url( __FILE__ ) );
define( 'MEMBERCRAFT_BASENAME', plugin_basename( __FILE__ ) );

require_once MEMBERCRAFT_PATH . 'src/Autoloader.php';

\MemberCraft\Autoloader::register();

register_activation_hook( __FILE__, array( \MemberCraft\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MemberCraft\Activator::class, 'deactivate' ) );

/**
 * Return the singleton plugin instance.
 *
 * @return \MemberCraft\Plugin
 */
function membercraft(): \MemberCraft\Plugin {
	return \MemberCraft\Plugin::instance();
}

add_action( 'plugins_loaded', static function (): void {
	membercraft()->boot();
} );
