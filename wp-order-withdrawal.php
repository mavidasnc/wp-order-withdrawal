<?php
/**
 * Plugin Name:       WP Order Withdrawal
 * Plugin URI:        https://github.com/mavidasnc/wp-order-withdrawal
 * Update URI:        https://github.com/mavidasnc/wp-order-withdrawal
 * Description:       Order withdrawal for WooCommerce, for registered customers and guests.
 * Version:           0.1.0
 * Requires at least: 7.1
 * Requires PHP:      8.3
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.4
 * WC tested up to:   11.4
 * Author:            Mavida
 * Author URI:        https://www.mavida.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-order-withdrawal
 * Domain Path:       /languages
 *
 * @package Mavida\OrderWithdrawal
 */

defined( 'ABSPATH' ) || exit;

define( 'MVOW_VERSION', get_file_data( __FILE__, array( 'Version' => 'Version' ) )['Version'] );
define( 'MVOW_FILE', __FILE__ );
define( 'MVOW_PATH', plugin_dir_path( __FILE__ ) );
define( 'MVOW_URL', plugin_dir_url( __FILE__ ) );

if ( ! is_readable( MVOW_PATH . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'WP Order Withdrawal is incomplete: the vendor folder is missing. Install the plugin from a release package.', 'wp-order-withdrawal' ) . '</p></div>';
		}
	);
	return;
}

require_once MVOW_PATH . 'vendor/autoload.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MVOW_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Mavida\OrderWithdrawal\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Mavida\OrderWithdrawal\Plugin::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( \Mavida\OrderWithdrawal\Plugin::class, 'init' ) );
