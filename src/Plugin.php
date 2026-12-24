<?php
/**
 * Avvio del plugin.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

defined( 'ABSPATH' ) || exit;

/**
 * Avvia i componenti e gestisce attivazione e disattivazione.
 */
final class Plugin {

	/**
	 * Avvia i componenti, solo se WooCommerce è presente.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		Request::init();
		Form::init();
		Account::init();
		Settings::init();
		Emails::init();
		Privacy::init();
		Updater::init();

		if ( is_admin() ) {
			Admin::init();
		}
	}

	/**
	 * Crea in bozza la pagina per gli ospiti e chiede il ricalcolo dei permalink.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		require_once WC()->plugin_path() . '/includes/admin/wc-admin-functions.php';

		// All'attivazione WordPress non conosce ancora le traduzioni del plugin: servono per il titolo della pagina.
		load_plugin_textdomain( 'wp-order-withdrawal', false, dirname( plugin_basename( MVOW_FILE ) ) . '/languages' );

		wc_create_page(
			'recesso',
			'woocommerce_mvow_withdrawal_page_id',
			__( 'Withdraw from contract', 'wp-order-withdrawal' ),
			'<!-- wp:shortcode -->[mvow_withdrawal_form]<!-- /wp:shortcode -->',
			0,
			'draft'
		);

		update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
	}

	/**
	 * Ricalcola i permalink alla disattivazione.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
