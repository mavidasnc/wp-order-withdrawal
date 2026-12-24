<?php
/**
 * Elenco delle richieste nel pannello.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use WP_List_Table;
use WP_Query;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Tabella con filtri per stato, ricerca e paginazione.
 */
class RequestsTable extends WP_List_Table {

	/**
	 * Righe per pagina.
	 */
	private const PER_PAGE = 20;

	/**
	 * Imposta i nomi della tabella.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mvow-request',
				'plural'   => 'mvow-requests',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Colonne.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'date'     => __( 'Date', 'wp-order-withdrawal' ),
			'customer' => __( 'Customer', 'wp-order-withdrawal' ),
			'order'    => __( 'Order', 'wp-order-withdrawal' ),
			'type'     => __( 'Type', 'wp-order-withdrawal' ),
			'status'   => __( 'Status', 'wp-order-withdrawal' ),
			'warnings' => __( 'Warnings', 'wp-order-withdrawal' ),
		);
	}

	/**
	 * Legge la pagina richiesta di risultati.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$args   = array(
			'post_type'      => Request::POST_TYPE,
			'post_status'    => array_keys( Request::statuses() ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $this->get_pagenum(),
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'fields'         => 'ids',
		);
		$status = $this->current_status();
		if ( '' !== $status ) {
			$args['post_status'] = $status;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		if ( '' !== $search ) {
			$number = ltrim( $search, '#' );
			// Il numero sta nell'array serializzato dei dati: si cerca la coppia esatta chiave e valore.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				is_email( $search )
					? array(
						'key'   => '_mvow_email',
						'value' => $search,
					)
					: array(
						'key'     => '_mvow_data',
						'value'   => 's:12:"order_number";' . serialize( $number ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
						'compare' => 'LIKE',
					),
			);
		}

		$query       = new WP_Query( $args );
		$this->items = array_values( array_filter( array_map( array( Request::class, 'get' ), $query->posts ) ) );

		$this->_column_headers = array( $this->get_columns(), array(), array(), 'date' );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Filtri per stato.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$current = $this->current_status();
		$base    = admin_url( 'admin.php?page=' . Admin::PAGE );
		$counts  = wp_count_posts( Request::POST_TYPE );
		$views   = array(
			'all' => sprintf( '<a href="%s"%s>%s</a>', esc_url( $base ), '' === $current ? ' class="current"' : '', esc_html__( 'All', 'wp-order-withdrawal' ) ),
		);

		foreach ( Request::statuses() as $status => $label ) {
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'request_status', $status, $base ) ),
				$status === $current ? ' class="current"' : '',
				esc_html( $label ),
				(int) ( $counts->$status ?? 0 )
			);
		}
		return $views;
	}

	/**
	 * Messaggio a elenco vuoto.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No withdrawal requests.', 'wp-order-withdrawal' );
	}

	/**
	 * Contenuto di una cella.
	 *
	 * @param Request $item        Richiesta.
	 * @param string  $column_name Colonna.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'date':
				return sprintf( '<a href="%s"><strong>%s</strong></a>', esc_url( Admin::request_url( $item->id() ) ), esc_html( $item->date() ) );
			case 'customer':
				return esc_html( $item->first_name() . ' ' . $item->last_name() ) . '<br>' . esc_html( $item->email() );
			case 'order':
				return Admin::order_html( $item );
			case 'type':
				return esc_html( Admin::type_label( $item ) );
			case 'status':
				return esc_html( Request::statuses()[ $item->status() ] ?? $item->status() );
			default:
				return esc_html( implode( ', ', Admin::warnings( $item ) ) );
		}
	}

	/**
	 * Stato scelto nel filtro, '' per tutti.
	 *
	 * @return string
	 */
	private function current_status(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['request_status'] ) ? sanitize_key( wp_unslash( $_GET['request_status'] ) ) : '';
		return array_key_exists( $status, Request::statuses() ) ? $status : '';
	}
}
