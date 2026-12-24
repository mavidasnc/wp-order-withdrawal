<?php
/**
 * Regole del recesso applicate agli ordini.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Mavida\OrderWithdrawal\Support\Rules;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Permessi, ricerca degli ordini, quantità residue e termini.
 */
final class Orders {

	/**
	 * Stati in cui l'ordine non è recedibile. Un ordine in attesa di pagamento si annulla, non si recede.
	 */
	private const CLOSED_STATUSES = array( 'pending', 'cancelled', 'refunded', 'failed', 'checkout-draft', 'trash' );

	/**
	 * Ordine del cliente connesso: è l'unico punto che decide i permessi.
	 *
	 * @param int $order_id ID dell'ordine.
	 * @return WC_Order|null Null se non esiste, non è un ordine o non è suo.
	 */
	public static function get_for_customer( int $order_id ): ?WC_Order {
		if ( $order_id <= 0 || ! is_user_logged_in() ) {
			return null;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || ! current_user_can( 'view_order', $order_id ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * Cerca l'ordine di un ospite: servono sia il numero sia l'email di fatturazione.
	 *
	 * @param string $number Numero d'ordine scritto dal cliente.
	 * @param string $email  Email scritta dal cliente.
	 * @return WC_Order|null
	 */
	public static function find_for_guest( string $number, string $email ): ?WC_Order {
		$number = self::normalize_number( $number );
		if ( '' === $number || ! is_email( $email ) ) {
			return null;
		}

		if ( ctype_digit( $number ) ) {
			$order = wc_get_order( (int) $number );
			if ( $order instanceof WC_Order && self::matches( $order, $number, $email ) ) {
				return $order;
			}
		}

		$orders = wc_get_orders(
			array(
				'type'          => 'shop_order',
				'billing_email' => $email,
				'limit'         => 50,
				'orderby'       => 'date',
				'order'         => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			if ( self::matches( $order, $number, $email ) ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * Righe d'ordine con quantità ancora recedibile.
	 *
	 * @param WC_Order $order Ordine.
	 * @return array<int, array{name:string, ordered:int, refunded:int, left:int}> Chiave: ID della riga.
	 */
	public static function items_left( WC_Order $order ): array {
		$history = array();
		foreach ( Request::for_order( $order->get_id() ) as $request ) {
			if ( 'account' !== $request->source() || Request::REJECTED === $request->status() ) {
				continue;
			}
			foreach ( $request->items() as $item ) {
				$history[ $item['item_id'] ][] = array(
					'refunded' => $item['refunded'],
					'qty'      => $item['qty'],
				);
			}
		}

		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$ordered  = (int) $item->get_quantity();
			$refunded = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
			$left     = Rules::quantity_left( $ordered, $refunded, $history[ $item_id ] ?? array() );
			if ( $left > 0 ) {
				$lines[ (int) $item_id ] = array(
					'name'     => $item->get_name(),
					'ordered'  => $ordered,
					'refunded' => $refunded,
					'left'     => $left,
				);
			}
		}
		return $lines;
	}

	/**
	 * Indica se il termine è passato.
	 *
	 * @param WC_Order $order Ordine.
	 * @return bool
	 */
	public static function is_late( WC_Order $order ): bool {
		return Rules::is_late( self::completed( $order ), Settings::days(), time(), wp_timezone() );
	}

	/**
	 * Indica se l'ordine accetta un recesso dall'account. I controlli più leggeri vengono prima.
	 *
	 * @param WC_Order $order Ordine.
	 * @return bool
	 */
	public static function is_open( WC_Order $order ): bool {
		if ( $order->has_status( self::CLOSED_STATUSES ) ) {
			return false;
		}
		$created = $order->get_date_created();
		if ( Rules::is_button_expired( self::completed( $order ), $created ? $created->getTimestamp() : time(), Settings::days(), time(), wp_timezone() ) ) {
			return false;
		}
		if ( ! Settings::accept_late() && self::is_late( $order ) ) {
			return false;
		}
		return array() !== self::items_left( $order );
	}

	/**
	 * Data di completamento come timestamp.
	 *
	 * @param WC_Order $order Ordine.
	 * @return int|null
	 */
	private static function completed( WC_Order $order ): ?int {
		$date = $order->get_date_completed();
		return $date ? $date->getTimestamp() : null;
	}

	/**
	 * Toglie cancelletto e spazi dal numero d'ordine.
	 *
	 * @param string $number Numero.
	 * @return string
	 */
	private static function normalize_number( string $number ): string {
		return mb_strtolower( (string) preg_replace( '/[#\s]+/u', '', $number ) );
	}

	/**
	 * Indica se numero ed email corrispondono all'ordine.
	 *
	 * @param WC_Order $order  Ordine.
	 * @param string   $number Numero già normalizzato.
	 * @param string   $email  Email.
	 * @return bool
	 */
	private static function matches( WC_Order $order, string $number, string $email ): bool {
		return 'shop_order' === $order->get_type()
			&& ! $order->has_status( array( 'checkout-draft', 'trash' ) )
			&& mb_strtolower( $order->get_billing_email() ) === mb_strtolower( $email )
			&& self::normalize_number( (string) $order->get_order_number() ) === $number;
	}
}
