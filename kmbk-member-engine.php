<?php
/**
 * Plugin Name:       KMBK Member Engine
 * Plugin URI:        https://github.com/Tenet70/kmbk-member-engine
 * Description:       A modern, customizable WordPress membership plugin for free and paid memberships with Stripe & Offline payments, bulk access rules, menu visibility, private site mode, HTML emails, printable invoices, MRR analytics, Gutenberg blocks, and extensible Pro add-on support.
 * Version:           1.1.1
 * Tested up to: 7.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            KMBK Member Engine
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kmbk-member-engine
 * Domain Path:       /languages
 *
 * @package KMBKMemberEngine
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KMBK_MEMBER_ENGINE_VERSION', '1.1.1' );
define( 'KMBK_MEMBER_ENGINE_DB_VERSION', '1.1.0' );
define( 'KMBK_MEMBER_ENGINE_FILE', __FILE__ );
define( 'KMBK_MEMBER_ENGINE_PATH', plugin_dir_path( __FILE__ ) );
define( 'KMBK_MEMBER_ENGINE_URL', plugin_dir_url( __FILE__ ) );
define( 'KMBK_MEMBER_ENGINE_BASENAME', plugin_basename( __FILE__ ) );

require_once KMBK_MEMBER_ENGINE_PATH . 'src/Autoloader.php';

\KMBKMemberEngine\Autoloader::register();

register_activation_hook( __FILE__, array( \KMBKMemberEngine\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \KMBKMemberEngine\Activator::class, 'deactivate' ) );

/**
 * Return the singleton plugin instance.
 *
 * @return \KMBKMemberEngine\Plugin
 */
function kmbk_member_engine(): \KMBKMemberEngine\Plugin {
	return \KMBKMemberEngine\Plugin::instance();
}

add_action( 'plugins_loaded', static function (): void {
	kmbk_member_engine()->boot();
} );
