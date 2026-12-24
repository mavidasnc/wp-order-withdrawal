<?php
/**
 * Strumenti privacy di WordPress e WooCommerce.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Esportazione, cancellazione, anonimizzazione e testo per la privacy policy.
 */
class Privacy {

	/**
	 * Richieste per pagina.
	 */
	private const PAGE = 20;

	/**
	 * Registra gli hook.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( self::class, 'anonymize_for_order' ) );
		add_action( 'admin_init', array( self::class, 'policy_content' ) );
	}

	/**
	 * Registra l'esportatore.
	 *
	 * @param array<string, array<string, mixed>> $exporters Esportatori.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['wp-order-withdrawal'] = array(
			'exporter_friendly_name' => __( 'Withdrawals', 'wp-order-withdrawal' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registra il cancellatore.
	 *
	 * @param array<string, array<string, mixed>> $erasers Cancellatori.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['wp-order-withdrawal'] = array(
			'eraser_friendly_name' => __( 'Withdrawals', 'wp-order-withdrawal' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Esporta le richieste di un indirizzo.
	 *
	 * @param string $email Indirizzo.
	 * @param int    $page  Pagina, da 1.
	 * @return array{data:list<array<string, mixed>>, done:bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$requests = Request::find_by_email( (string) $email, self::PAGE, ( max( 1, (int) $page ) - 1 ) * self::PAGE );
		$data     = array();

		foreach ( $requests as $request ) {
			$items = array();
			foreach ( $request->items() as $item ) {
				$items[] = $item['name'] . ' × ' . $item['qty'];
			}
			$fields = array(
				__( 'Date and time', 'wp-order-withdrawal' ) => $request->date(),
				__( 'Status', 'wp-order-withdrawal' )     => Request::statuses()[ $request->status() ] ?? $request->status(),
				__( 'First name', 'wp-order-withdrawal' ) => $request->first_name(),
				__( 'Last name', 'wp-order-withdrawal' )  => $request->last_name(),
				__( 'Email', 'wp-order-withdrawal' )      => $request->email(),
				__( 'Order number', 'wp-order-withdrawal' ) => $request->order_number(),
				__( 'Items', 'wp-order-withdrawal' )      => implode( ', ', $items ),
				__( 'Items and quantities', 'wp-order-withdrawal' ) => $request->note(),
				__( 'Rejection reason', 'wp-order-withdrawal' ) => $request->reason(),
			);
			$rows   = array();
			foreach ( $fields as $name => $value ) {
				if ( '' !== $value ) {
					$rows[] = array(
						'name'  => $name,
						'value' => $value,
					);
				}
			}
			$data[] = array(
				'group_id'    => 'mvow_withdrawals',
				'group_label' => __( 'Withdrawals', 'wp-order-withdrawal' ),
				'item_id'     => 'mvow-' . $request->id(),
				'data'        => $rows,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $requests ) < self::PAGE,
		);
	}

	/**
	 * Anonimizza o conserva le richieste, secondo l'opzione di WooCommerce per gli ordini.
	 *
	 * @param string $email Indirizzo.
	 * @param int    $page  Pagina, da 1.
	 * @return array{items_removed:bool, items_retained:bool, messages:list<string>, done:bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$remove = 'yes' === get_option( 'woocommerce_erasure_request_removes_order_data', 'no' );
		// Le richieste anonimizzate non corrispondono più all'indirizzo: in quel caso si riparte sempre da zero.
		$offset   = $remove ? 0 : ( max( 1, (int) $page ) - 1 ) * self::PAGE;
		$requests = Request::find_by_email( (string) $email, self::PAGE, $offset );
		$messages = array();

		foreach ( $requests as $request ) {
			if ( $remove ) {
				$request->anonymize();
			} else {
				/* translators: %d: numero della richiesta */
				$messages[] = sprintf( __( 'Withdrawal %d has been retained.', 'wp-order-withdrawal' ), $request->id() );
			}
		}

		return array(
			'items_removed'  => $remove && (bool) $requests,
			'items_retained' => ! $remove && (bool) $requests,
			'messages'       => $messages,
			'done'           => count( $requests ) < self::PAGE,
		);
	}

	/**
	 * Anonimizza le richieste quando WooCommerce anonimizza l'ordine.
	 *
	 * @param WC_Order $order Ordine.
	 * @return void
	 */
	public static function anonymize_for_order( $order ): void {
		foreach ( Request::for_order( $order->get_id() ) as $request ) {
			$request->anonymize();
		}
	}

	/**
	 * Testo suggerito per la privacy policy.
	 *
	 * @return void
	 */
	public static function policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Order Withdrawal',
			wp_kses_post( wpautop( __( 'When you send a withdrawal statement we store your name, email address, order number, the items concerned, the date and time and our answer, to handle the request and to meet legal obligations. IP address and browser details are not stored.', 'wp-order-withdrawal' ) ) )
		);
	}
}
