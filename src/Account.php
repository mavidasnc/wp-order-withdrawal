<?php
/**
 * Integrazione con "Il mio account".
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint, voce di menu e pulsante sugli ordini.
 */
final class Account {

	public const ENDPOINT = 'mvow-withdraw';

	/**
	 * Aggancia i filtri di WooCommerce.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ), 10 );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( self::class, 'title' ), 10 );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ), 15 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'order_actions' ), 10, 2 );
	}

	/**
	 * Registra l'endpoint.
	 *
	 * @param array<string, string> $vars Endpoint di WooCommerce.
	 * @return array<string, string>
	 */
	public static function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = 'recesso';
		return $vars;
	}

	/**
	 * Titolo della pagina dell'endpoint.
	 *
	 * @return string
	 */
	public static function title(): string {
		return __( 'Withdraw from contract', 'wp-order-withdrawal' );
	}

	/**
	 * Aggiunge la voce di menu prima di "Esci".
	 *
	 * @param array<string, string> $items Voci.
	 * @return array<string, string>
	 */
	public static function menu_items( array $items ): array {
		$logout = array_intersect_key( $items, array( 'customer-logout' => '' ) );
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = __( 'Withdrawal', 'wp-order-withdrawal' );
		return $items + $logout;
	}

	/**
	 * Pulsante nell'elenco e nel dettaglio ordine, solo per il titolare connesso.
	 *
	 * @param array<string, array<string, string>> $actions Azioni.
	 * @param WC_Order                             $order   Ordine.
	 * @return array<string, array<string, string>>
	 */
	public static function order_actions( array $actions, WC_Order $order ): array {
		// Lo stesso template serve la pagina "ordine ricevuto".
		if ( is_wc_endpoint_url( 'order-received' ) ) {
			return $actions;
		}
		$owned = Orders::get_for_customer( $order->get_id() );
		if ( $owned && Orders::is_open( $owned ) ) {
			$actions[ self::ENDPOINT ] = array(
				'url'        => wc_get_endpoint_url( self::ENDPOINT, (string) $order->get_id(), wc_get_page_permalink( 'myaccount' ) ),
				'name'       => __( 'Withdraw from contract here', 'wp-order-withdrawal' ),
				/* translators: %s: order number */
				'aria-label' => sprintf( __( 'Withdraw from contract here: order %s', 'wp-order-withdrawal' ), $order->get_order_number() ),
			);
		}
		return $actions;
	}
}
