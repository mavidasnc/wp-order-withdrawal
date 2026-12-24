<?php
/**
 * Richiesta di recesso.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Automattic\WooCommerce\Caches\OrderCache;
use WC_Cache_Helper;
use WC_Order;
use WC_Rate_Limiter;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Tipo di post privato, salvataggio e lettura delle richieste.
 */
final class Request {

	public const POST_TYPE = 'mvow_withdrawal';
	public const RECEIVED  = 'mvow-received';
	public const CONFIRMED = 'mvow-confirmed';
	public const REJECTED  = 'mvow-rejected';

	/**
	 * Secondi tra due richieste dallo stesso IP (ospiti).
	 */
	private const IP_DELAY = 30;

	/**
	 * Richieste ospite al giorno per email.
	 */
	private const DAILY_LIMIT = 5;

	/**
	 * Post della richiesta.
	 *
	 * @var WP_Post
	 */
	private WP_Post $post;

	/**
	 * Si crea solo leggendo dal database.
	 *
	 * @param WP_Post $post Post della richiesta.
	 */
	private function __construct( WP_Post $post ) {
		$this->post = $post;
	}

	/**
	 * Aggancia la registrazione del tipo di post.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ), 10 );
	}

	/**
	 * Registra tipo di post e stati, tutti non pubblici.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'               => __( 'Withdrawal requests', 'wp-order-withdrawal' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'can_export'          => true,
				'delete_with_user'    => false,
				'capability_type'     => 'shop_order',
				'map_meta_cap'        => true,
				'supports'            => false,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);

		foreach ( self::statuses() as $status => $label ) {
			register_post_status(
				$status,
				array(
					'label'                     => $label,
					'public'                    => false,
					'protected'                 => true,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => false,
					'show_in_admin_status_list' => false,
				)
			);
		}
	}

	/**
	 * Stati possibili con le etichette.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			self::RECEIVED  => __( 'Received', 'wp-order-withdrawal' ),
			self::CONFIRMED => __( 'Confirmed', 'wp-order-withdrawal' ),
			self::REJECTED  => __( 'Rejected', 'wp-order-withdrawal' ),
		);
	}

	/**
	 * Calcola tipo e righe di un recesso dall'account.
	 *
	 * @param WC_Order                                                            $order Ordine.
	 * @param array<int, array{name:string, ordered:int, refunded:int, left:int}> $left Risultato di Orders::items_left().
	 * @param string                                                              $type  'full' o 'partial'.
	 * @param array<int, int>                                                     $qty   Quantità scelte (item_id => qty). Per 'full' è quanto il cliente ha visto nel riepilogo, o vuoto.
	 * @return array{type:string, items:list<array{item_id:int,name:string,qty:int,refunded:int}>}|WP_Error
	 */
	public static function build_items( WC_Order $order, array $left, string $type, array $qty ): array|WP_Error {
		$changed = new WP_Error( 'mvow_changed', __( 'The available quantities have changed. Please check and confirm again.', 'wp-order-withdrawal' ) );
		$all     = array_map( static fn( array $line ): int => $line['left'], $left );

		if ( 'full' === $type ) {
			// Confronto non stretto: conta la coppia riga/quantità, non l'ordine.
			if ( array() !== $qty && $qty != $all ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
				return $changed;
			}
			$qty = $all;
		} elseif ( array() === $qty ) {
			return new WP_Error( 'mvow_no_items', __( 'Choose at least one item.', 'wp-order-withdrawal' ) );
		}

		if ( array() === $qty ) {
			return $changed;
		}

		$items = array();
		foreach ( $qty as $item_id => $quantity ) {
			if ( ! isset( $left[ $item_id ] ) || $quantity < 1 || $quantity > $left[ $item_id ]['left'] ) {
				return $changed;
			}
			$items[] = array(
				'item_id'  => (int) $item_id,
				'name'     => $left[ $item_id ]['name'],
				'qty'      => (int) $quantity,
				'refunded' => $left[ $item_id ]['refunded'],
			);
		}

		// Diventa completo se copre tutto e nulla era già stato recesso o rimborsato.
		$untouched = count( $order->get_items( 'line_item' ) ) === count( $left );
		foreach ( $left as $item_id => $line ) {
			$untouched = $untouched && $line['left'] === $line['ordered'] && 0 === $line['refunded'] && ( $qty[ $item_id ] ?? 0 ) === $line['left'];
		}

		return array(
			'type'  => ( 'full' === $type || $untouched ) ? 'full' : 'partial',
			'items' => $items,
		);
	}

	/**
	 * Salva una richiesta, sotto blocco per evitare doppioni.
	 *
	 * @param array<string, mixed> $data Dati già puliti (vedi CLAUDE.md).
	 * @param string               $key  UUID del form (account) o impronta dei campi (guest).
	 * @return array{request:Request, duplicate:bool}|WP_Error
	 */
	public static function submit( array $data, string $key ): array|WP_Error {
		global $wpdb;

		$scope = 'account' === $data['source'] ? 'order' . (int) $data['order_id'] : 'key' . $key;
		// I nomi dei blocchi valgono per tutto il server MySQL: database e prefisso li separano tra siti.
		$lock = 'mvow_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix . $scope ), 0, 32 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $lock ) ) ) {
			return self::not_sent();
		}

		try {
			$result = self::save( $data, $key );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}

		if ( ! is_wp_error( $result ) && ! $result['duplicate'] ) {
			do_action( 'mvow_request_created', $result['request'] );
		}
		return $result;
	}

	/**
	 * Richiesta per ID.
	 *
	 * @param int $id ID.
	 * @return Request|null
	 */
	public static function get( int $id ): ?Request {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && self::POST_TYPE === $post->post_type ? new self( $post ) : null;
	}

	/**
	 * Richieste di un ordine, dalla più vecchia.
	 *
	 * @param int $order_id ID ordine.
	 * @return list<Request>
	 */
	public static function for_order( int $order_id ): array {
		// Senza cache: serve il dato attuale anche dopo l'attesa del blocco.
		return $order_id > 0 ? self::query(
			array(
				'post_parent'    => $order_id,
				'posts_per_page' => -1,
				'cache_results'  => false,
			)
		) : array();
	}

	/**
	 * Richieste per email, dalla più vecchia.
	 *
	 * @param string $email  Email.
	 * @param int    $limit  Quante.
	 * @param int    $offset Da quale.
	 * @return list<Request>
	 */
	public static function find_by_email( string $email, int $limit, int $offset ): array {
		if ( '' === $email ) {
			return array();
		}
		return self::query(
			array(
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'meta_key'       => '_mvow_email', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/**
	 * ID della richiesta.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->post->ID;
	}

	/**
	 * Stato.
	 *
	 * @return string
	 */
	public function status(): string {
		return (string) get_post_status( $this->post->ID );
	}

	/**
	 * ID dell'ordine collegato, 0 se manca.
	 *
	 * @return int
	 */
	public function order_id(): int {
		return (int) $this->post->post_parent;
	}

	/**
	 * Ordine collegato.
	 *
	 * @return WC_Order|null
	 */
	public function order(): ?WC_Order {
		$order = $this->order_id() ? wc_get_order( $this->order_id() ) : null;
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * Utente, 0 per gli ospiti.
	 *
	 * @return int
	 */
	public function user_id(): int {
		return (int) $this->post->post_author;
	}

	/**
	 * Provenienza: 'account' o 'guest'.
	 *
	 * @return string
	 */
	public function source(): string {
		return (string) get_post_meta( $this->post->ID, '_mvow_source', true );
	}

	/**
	 * Nome.
	 *
	 * @return string
	 */
	public function first_name(): string {
		return (string) $this->value( 'first_name' );
	}

	/**
	 * Cognome.
	 *
	 * @return string
	 */
	public function last_name(): string {
		return (string) $this->value( 'last_name' );
	}

	/**
	 * Email.
	 *
	 * @return string
	 */
	public function email(): string {
		return (string) get_post_meta( $this->post->ID, '_mvow_email', true );
	}

	/**
	 * Numero d'ordine dichiarato.
	 *
	 * @return string
	 */
	public function order_number(): string {
		return (string) $this->value( 'order_number' );
	}

	/**
	 * Tipo: 'full' o 'partial'.
	 *
	 * @return string
	 */
	public function type(): string {
		return (string) $this->value( 'type' );
	}

	/**
	 * Righe recesse (solo richieste dall'account).
	 *
	 * @return list<array{item_id:int,name:string,qty:int,refunded:int}>
	 */
	public function items(): array {
		$items = $this->value( 'items' );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Testo degli articoli scritto dall'ospite.
	 *
	 * @return string
	 */
	public function note(): string {
		return (string) $this->value( 'note' );
	}

	/**
	 * Inviata fuori termine.
	 *
	 * @return bool
	 */
	public function is_late(): bool {
		return (bool) $this->value( 'late' );
	}

	/**
	 * Motivo del rifiuto.
	 *
	 * @return string
	 */
	public function reason(): string {
		return (string) $this->value( 'reason' );
	}

	/**
	 * Indica se la ricevuta è partita.
	 *
	 * @return bool
	 */
	public function receipt_sent(): bool {
		return '1' === get_post_meta( $this->post->ID, '_mvow_receipt', true );
	}

	/**
	 * Data e ora di invio nei formati del sito, con il fuso: la ricevuta è una prova e l'ora non deve essere ambigua.
	 *
	 * @return string
	 */
	public function date(): string {
		$time = (int) strtotime( $this->post->post_date_gmt . ' UTC' );
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T', $time );
	}

	/**
	 * Ospite senza ordine collegato.
	 *
	 * @return bool
	 */
	public function needs_review(): bool {
		return 'guest' === $this->source() && 0 === $this->order_id();
	}

	/**
	 * Cambia stato, una volta sola e solo da "Ricevuta".
	 *
	 * @param string $status Nuovo stato.
	 * @param string $reason Motivo già pulito.
	 * @return bool
	 */
	public function set_status( string $status, string $reason = '' ): bool {
		global $wpdb;

		if ( self::RECEIVED === $status || ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}

		// Aggiornamento condizionato: due clic contemporanei non mandano due email.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->update(
			$wpdb->posts,
			array( 'post_status' => $status ),
			array(
				'ID'          => $this->post->ID,
				'post_status' => self::RECEIVED,
			)
		);
		if ( ! $updated ) {
			return false;
		}
		clean_post_cache( $this->post->ID );
		$this->save_value( array( 'reason' => $reason ) );
		do_action( 'mvow_request_status_changed', $this );
		return true;
	}

	/**
	 * Salva l'esito dell'invio della ricevuta.
	 *
	 * @param bool $sent Esito.
	 * @return void
	 */
	public function set_receipt( bool $sent ): void {
		update_post_meta( $this->post->ID, '_mvow_receipt', $sent ? '1' : '0' );
	}

	/**
	 * Toglie i dati personali; restano ordine, articoli, stato e date.
	 *
	 * @return void
	 */
	public function anonymize(): void {
		global $wpdb;

		update_post_meta( $this->post->ID, '_mvow_email', '' );
		$this->save_value(
			array(
				'first_name'   => '',
				'last_name'    => '',
				'order_number' => '',
				'note'         => '',
				'reason'       => '',
			)
		);
		// Anche l'impronta nello slug deriva da dati personali.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_author' => 0,
				'post_name'   => 'anonymized-' . $this->post->ID,
			),
			array( 'ID' => $this->post->ID )
		);
		clean_post_cache( $this->post->ID );
		$this->post = get_post( $this->post->ID );
	}

	/**
	 * Cancella la richiesta, solo se non è collegata a un ordine.
	 *
	 * @return bool
	 */
	public function delete(): bool {
		return 0 === $this->order_id() && (bool) wp_delete_post( $this->post->ID, true );
	}

	/**
	 * Parte protetta dal blocco: doppione, limiti o residui, salvataggio.
	 *
	 * @param array<string, mixed> $data Dati.
	 * @param string               $key  Chiave.
	 * @return array{request:Request, duplicate:bool}|WP_Error
	 */
	private static function save( array $data, string $key ): array|WP_Error {
		$account  = 'account' === $data['source'];
		$order_id = (int) $data['order_id'];
		$existing = self::find_duplicate( $key, $account );

		if ( $existing ) {
			if ( $account && ( $existing->user_id() !== get_current_user_id() || $existing->order_id() !== $order_id ) ) {
				return new WP_Error( 'mvow_generic', __( 'The request could not be sent. Please reload the page and try again.', 'wp-order-withdrawal' ) );
			}
			return array(
				'request'   => $existing,
				'duplicate' => true,
			);
		}

		$type  = (string) $data['type'];
		$items = array();
		$ip    = '';

		if ( $account ) {
			// L'ordine si rilegge dal database: può essere cambiato durante l'attesa.
			clean_post_cache( $order_id );
			wc_get_container()->get( OrderCache::class )->remove( $order_id );
			WC_Cache_Helper::invalidate_cache_group( 'orders' );

			$order = Orders::get_for_customer( $order_id );
			if ( ! $order || ! Orders::is_open( $order ) ) {
				return new WP_Error( 'mvow_closed', __( 'This order is no longer open to withdrawal from your account.', 'wp-order-withdrawal' ) );
			}
			$built = self::build_items( $order, Orders::items_left( $order ), $type, (array) $data['items'] );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$type  = $built['type'];
			$items = $built['items'];
		} else {
			$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$ip      = 'mvow_' . substr( hash_hmac( 'sha256', $address, wp_salt() ), 0, 32 );
			if ( WC_Rate_Limiter::retried_too_soon( $ip ) || self::guest_count( (string) $data['email'] ) >= self::DAILY_LIMIT ) {
				return self::not_sent();
			}
		}

		// wp_insert_post toglie le barre inverse, anche dai meta.
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => self::RECEIVED,
					'post_title'  => __( 'Withdrawal request', 'wp-order-withdrawal' ),
					'post_name'   => $key,
					'post_parent' => $order_id,
					'post_author' => $account ? (int) $data['user_id'] : 0,
					'meta_input'  => array(
						'_mvow_email'  => (string) $data['email'],
						'_mvow_source' => $account ? 'account' : 'guest',
						'_mvow_data'   => array(
							'first_name'   => (string) $data['first_name'],
							'last_name'    => (string) $data['last_name'],
							'order_number' => (string) $data['order_number'],
							'type'         => $type,
							'items'        => $items,
							'note'         => (string) $data['note'],
							'late'         => (bool) $data['late'],
							'reason'       => '',
						),
					),
				)
			),
			true
		);

		$request = is_wp_error( $id ) ? null : self::get( (int) $id );
		if ( ! $request ) {
			return self::not_sent();
		}
		if ( '' !== $ip ) {
			WC_Rate_Limiter::set_rate_limit( $ip, self::IP_DELAY );
		}
		return array(
			'request'   => $request,
			'duplicate' => false,
		);
	}

	/**
	 * Cerca una richiesta già salvata con la stessa chiave.
	 *
	 * Per gli ospiti vale solo nelle ultime 24 ore; dopo, WordPress aggiunge un suffisso allo slug, quindi si cerca
	 * per prefisso.
	 *
	 * @param string $key     Chiave.
	 * @param bool   $account Richiesta dall'account.
	 * @return Request|null
	 */
	private static function find_duplicate( string $key, bool $account ): ?Request {
		global $wpdb;

		$since = $account ? '1970-01-01 00:00:00' : gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name LIKE %s AND post_type = %s AND post_date_gmt > %s ORDER BY ID DESC LIMIT 1",
				$wpdb->esc_like( $key ) . '%',
				self::POST_TYPE,
				$since
			)
		);
		return $id ? self::get( (int) $id ) : null;
	}

	/**
	 * Richieste ospite salvate per questa email nelle ultime 24 ore.
	 *
	 * @param string $email Email.
	 * @return int Al massimo il limite giornaliero.
	 */
	private static function guest_count( string $email ): int {
		// shortcut: invii simultanei con testi diversi possono superare il limite di poco; serve un blocco per email se diventa un problema.
		return count(
			self::query(
				array(
					'posts_per_page' => self::DAILY_LIMIT,
					'cache_results'  => false,
					'date_query'     => array(
						array(
							'column' => 'post_date_gmt',
							'after'  => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
						),
					),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'key'   => '_mvow_email',
							'value' => $email,
						),
						array(
							'key'   => '_mvow_source',
							'value' => 'guest',
						),
					),
				)
			)
		);
	}

	/**
	 * Interrogazione comune sulle richieste.
	 *
	 * @param array<string, mixed> $args Argomenti di get_posts().
	 * @return list<Request>
	 */
	private static function query( array $args ): array {
		$posts = get_posts(
			$args + array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( self::RECEIVED, self::CONFIRMED, self::REJECTED ),
				'orderby'     => array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				),
			)
		);
		return array_map( static fn( WP_Post $post ): Request => new self( $post ), $posts );
	}

	/**
	 * Errore per una richiesta non inviata.
	 *
	 * @return WP_Error
	 */
	private static function not_sent(): WP_Error {
		return new WP_Error(
			'mvow_not_sent',
			sprintf(
				/* translators: %s: shop email address */
				__( 'Your request has NOT been sent. Please try again shortly or write to %s.', 'wp-order-withdrawal' ),
				Settings::contact_email()
			)
		);
	}

	/**
	 * Un valore dell'array dei dati.
	 *
	 * @param string $name Nome.
	 * @return mixed
	 */
	private function value( string $name ): mixed {
		$data = get_post_meta( $this->post->ID, '_mvow_data', true );
		return is_array( $data ) ? ( $data[ $name ] ?? '' ) : '';
	}

	/**
	 * Aggiorna alcuni valori dell'array dei dati.
	 *
	 * @param array<string, mixed> $values Valori.
	 * @return void
	 */
	private function save_value( array $values ): void {
		$data = (array) get_post_meta( $this->post->ID, '_mvow_data', true );
		update_post_meta( $this->post->ID, '_mvow_data', wp_slash( array_merge( $data, $values ) ) );
	}
}
