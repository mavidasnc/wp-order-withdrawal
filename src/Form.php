<?php
/**
 * Form di recesso, per clienti connessi e ospiti.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Mavida\OrderWithdrawal\Support\Rules;
use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verificato in handle_account(); il form ospite non ne ha per scelta.

/**
 * Riceve gli invii e disegna form, riepilogo ed esito.
 */
final class Form {

	/**
	 * Lunghezza massima del testo degli articoli.
	 */
	private const NOTE_LENGTH = 500;

	/**
	 * Vista preparata dall'invio in corso.
	 *
	 * @var array{context:string, template:string, args:array<string, mixed>}|null
	 */
	private static ?array $view = null;

	/**
	 * Aggancia invio, shortcode, endpoint e stile.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'handle' ), 10 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 10 );
		add_action( 'woocommerce_account_' . Account::ENDPOINT . '_endpoint', array( self::class, 'render_account' ), 10 );
		add_shortcode( 'mvow_withdrawal_form', array( self::class, 'shortcode_form' ) );
		add_shortcode( 'mvow_withdrawal_link', array( self::class, 'shortcode_link' ) );
	}

	/**
	 * Pulisce un valore scritto dall'utente: testo semplice, senza shortcode, di lunghezza limitata.
	 *
	 * @param string $value      Valore già senza slash.
	 * @param int    $max_length Lunghezza massima.
	 * @param bool   $multiline  Mantiene gli a capo.
	 * @return string
	 */
	public static function clean( string $value, int $max_length = 100, bool $multiline = false ): string {
		$value = $multiline ? sanitize_textarea_field( str_replace( "\r\n", "\n", $value ) ) : sanitize_text_field( $value );
		return mb_substr( Rules::neutralize_shortcodes( $value ), 0, $max_length );
	}

	/**
	 * Gestisce l'invio e le intestazioni delle pagine con dati personali.
	 *
	 * @return void
	 */
	public static function handle(): void {
		global $wp;

		$posted   = isset( $_POST['mvow_step'] );
		$endpoint = isset( $wp->query_vars[ Account::ENDPOINT ] );
		if ( ! $posted && ! $endpoint ) {
			return;
		}

		wc_nocache_headers();
		send_frame_options_header();

		if ( ! $posted ) {
			return;
		}

		$step = self::post( 'mvow_step' );
		if ( ! in_array( $step, array( 'review', 'confirm', 'edit' ), true ) ) {
			return;
		}

		if ( isset( $_POST['mvow_order'] ) ) {
			self::handle_account( $step );
		} else {
			self::handle_guest( $step );
		}
	}

	/**
	 * Accoda lo stile nelle pagine del form.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		global $wp;

		$post = get_post();
		if ( isset( $wp->query_vars[ Account::ENDPOINT ] ) || ( is_singular() && $post && has_shortcode( $post->post_content, 'mvow_withdrawal_form' ) ) ) {
			self::enqueue_style();
		}
	}

	/**
	 * Contenuto dell'endpoint nell'account.
	 *
	 * @param string $value ID dell'ordine nell'indirizzo.
	 * @return void
	 */
	public static function render_account( $value = '' ): void {
		self::enqueue_style();

		if ( self::$view && 'account' === self::$view['context'] ) {
			self::output( self::$view['template'], self::$view['args'] );
			return;
		}

		if ( '' === (string) $value ) {
			self::message( __( 'To withdraw from a contract, choose an order from your order list.', 'wp-order-withdrawal' ), true );
			return;
		}

		$order = Orders::get_for_customer( absint( $value ) );
		if ( ! $order ) {
			self::message( self::denied_text() );
			return;
		}
		if ( ! Orders::is_open( $order ) ) {
			self::message( self::closed_text( $order ), ! Settings::accept_late() && Orders::is_late( $order ) );
			return;
		}

		$values = array(
			'first_name' => self::clean( $order->get_billing_first_name() ),
			'last_name'  => self::clean( $order->get_billing_last_name() ),
			'email'      => self::clean( $order->get_billing_email() ),
			'type'       => 'full',
		);
		self::output( 'form', self::form_args( 'account', $values, array(), $order, array(), wp_generate_uuid4() ) );
	}

	/**
	 * Shortcode del form ospite. Non precompila mai dati dell'account.
	 *
	 * @return string
	 */
	public static function shortcode_form(): string {
		self::enqueue_style();
		$view = self::$view && 'guest' === self::$view['context'] ? self::$view : array(
			'template' => 'form',
			'args'     => self::form_args( 'guest', array( 'type' => 'full' ), array() ),
		);

		ob_start();
		echo '<div class="woocommerce">';
		if ( function_exists( 'wc_print_notices' ) ) {
			wc_print_notices();
		}
		self::output( $view['template'], $view['args'] );
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Shortcode del link di ingresso.
	 *
	 * @return string
	 */
	public static function shortcode_link(): string {
		$url = is_user_logged_in() ? wc_get_account_endpoint_url( Account::ENDPOINT ) : Settings::guest_page_url();
		if ( '' === $url ) {
			return '';
		}
		return '<a class="mvow-link" href="' . esc_url( $url ) . '">' . esc_html__( 'Withdraw from contract here', 'wp-order-withdrawal' ) . '</a>';
	}

	/**
	 * Invio di un cliente connesso.
	 *
	 * @param string $step Passaggio.
	 * @return void
	 */
	private static function handle_account( string $step ): void {
		$order = Orders::get_for_customer( absint( self::post( 'mvow_order' ) ) );
		if ( ! $order ) {
			self::message_view( self::denied_text() );
			return;
		}

		$values   = self::read_values();
		$selected = self::read_quantities();
		$token    = self::post( 'mvow_token' );
		$token    = wp_is_uuid( $token ) ? $token : wp_generate_uuid4();
		$show     = static function () use ( $values, $selected, $order, $token ): void {
			$errors     = self::error_fields();
			self::$view = array(
				'context'  => 'account',
				'template' => 'form',
				'args'     => self::form_args( 'account', $values, $errors, $order, $selected, $token ),
			);
		};

		if ( ! wp_verify_nonce( self::post( 'mvow_nonce' ), 'mvow_withdraw_' . $order->get_id() ) ) {
			wc_add_notice( __( 'The page has expired. Check the data and send the form again.', 'wp-order-withdrawal' ), 'error' );
			$show();
			return;
		}

		if ( 'edit' === $step || ! self::validate( $values, 'account' ) ) {
			$show();
			return;
		}

		// Per il recesso completo conta solo quello che il cliente ha visto nel riepilogo.
		$qty = 'partial' === $values['type'] || '1' === self::post( 'mvow_reviewed' ) ? $selected : array();

		if ( 'review' === $step ) {
			if ( ! Orders::is_open( $order ) ) {
				self::message_view( self::closed_text( $order ), ! Settings::accept_late() && Orders::is_late( $order ) );
				return;
			}
			$built = Request::build_items( $order, Orders::items_left( $order ), $values['type'], 'full' === $values['type'] ? array() : $qty );
			if ( is_wp_error( $built ) ) {
				self::add_error( $built );
				$show();
				return;
			}
			$values['type'] = $built['type'];
			self::$view     = array(
				'context'  => 'account',
				'template' => 'review',
				'args'     => array(
					'context' => 'account',
					'order'   => $order,
					'values'  => $values,
					'items'   => $built['items'],
					'token'   => $token,
				),
			);
			return;
		}

		$result = Request::submit(
			array(
				'source'       => 'account',
				'order_id'     => $order->get_id(),
				'user_id'      => get_current_user_id(),
				'first_name'   => $values['first_name'],
				'last_name'    => $values['last_name'],
				'email'        => $values['email'],
				'order_number' => (string) $order->get_order_number(),
				'type'         => $values['type'],
				'items'        => $qty,
				'note'         => '',
				'late'         => Orders::is_late( $order ),
			),
			$token
		);

		if ( is_wp_error( $result ) ) {
			if ( 'mvow_closed' === $result->get_error_code() ) {
				self::message_view( self::closed_text( $order ), ! Settings::accept_late() && Orders::is_late( $order ) );
				return;
			}
			self::add_error( $result );
			$show();
			return;
		}

		self::done( 'account', $result );
	}

	/**
	 * Invio dal form ospite: la risposta non dipende mai dall'esistenza dell'ordine.
	 *
	 * @param string $step Passaggio.
	 * @return void
	 */
	private static function handle_guest( string $step ): void {
		$values = self::read_values();
		if ( 'full' === $values['type'] ) {
			$values['note'] = '';
		}
		$show = static function () use ( $values ): void {
			$errors     = self::error_fields();
			self::$view = array(
				'context'  => 'guest',
				'template' => 'form',
				'args'     => self::form_args( 'guest', $values, $errors ),
			);
		};

		if ( '' !== self::post( 'mvow_website' ) ) {
			wc_add_notice(
				sprintf(
					/* translators: %s: shop email address */
					esc_html__( 'Your request has NOT been sent: a field reserved for spam control was filled in. Leave it empty or write to %s.', 'wp-order-withdrawal' ),
					esc_html( Settings::contact_email() )
				),
				'error'
			);
			$show();
			return;
		}

		if ( 'edit' === $step || ! self::validate( $values, 'guest' ) ) {
			$show();
			return;
		}

		if ( 'review' === $step ) {
			self::$view = array(
				'context'  => 'guest',
				'template' => 'review',
				'args'     => array(
					'context' => 'guest',
					'order'   => null,
					'values'  => $values,
					'items'   => array(),
					'token'   => '',
				),
			);
			return;
		}

		$order  = Orders::find_for_guest( $values['order_number'], $values['email'] );
		$fields = array_diff_key( $values, array( 'email2' => '' ) );
		$result = Request::submit(
			array_merge(
				$fields,
				array(
					'source'   => 'guest',
					'order_id' => $order ? $order->get_id() : 0,
					'user_id'  => 0,
					'items'    => array(),
					'late'     => $order && Orders::is_late( $order ),
				)
			),
			Rules::fingerprint( $fields )
		);

		if ( is_wp_error( $result ) ) {
			self::add_error( $result );
			$show();
			return;
		}

		self::done( 'guest', $result );
	}

	/**
	 * Dopo il salvataggio: aggiorna l'ordine e prepara l'esito.
	 *
	 * @param string                                 $context Contesto.
	 * @param array{request:Request, duplicate:bool} $result  Esito di submit().
	 * @return void
	 */
	private static function done( string $context, array $result ): void {
		$request = $result['request'];
		$order   = $result['duplicate'] ? null : $request->order();

		if ( $order ) {
			// Solo testi fissi: nessun dato del cliente nelle note d'ordine.
			/* translators: %d: request ID */
			$note   = sprintf( __( 'Withdrawal request #%d received.', 'wp-order-withdrawal' ), $request->id() );
			$status = 'account' === $context ? Settings::order_status() : '';
			if ( '' !== $status && ! $order->has_status( $status ) ) {
				$order->update_status( $status, __( 'Status changed after a withdrawal request.', 'wp-order-withdrawal' ) );
			}
			$order->add_order_note( $note );
		}

		self::$view = array(
			'context'  => $context,
			'template' => 'done',
			'args'     => array(
				'request'   => $request,
				'duplicate' => $result['duplicate'],
			),
		);
	}

	/**
	 * Legge e pulisce i campi di testo.
	 *
	 * @return array<string, string>
	 */
	private static function read_values(): array {
		return array(
			'first_name'   => self::clean( self::post( 'mvow_first_name' ) ),
			'last_name'    => self::clean( self::post( 'mvow_last_name' ) ),
			'email'        => self::clean( self::post( 'mvow_email' ) ),
			'email2'       => self::clean( self::post( 'mvow_email2' ) ),
			'order_number' => self::clean( self::post( 'mvow_order_number' ), 50 ),
			'type'         => 'partial' === self::post( 'mvow_type' ) ? 'partial' : 'full',
			// Margine oltre il limite, per segnalare l'eccesso invece di tagliare in silenzio.
			'note'         => self::clean( self::post( 'mvow_note' ), 2 * self::NOTE_LENGTH, true ),
		);
	}

	/**
	 * Quantità delle righe spuntate.
	 *
	 * @return array<int, int> item_id => quantità.
	 */
	private static function read_quantities(): array {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- solo interi.
		$checked = isset( $_POST['mvow_item'] ) && is_array( $_POST['mvow_item'] ) ? $_POST['mvow_item'] : array();
		$amounts = isset( $_POST['mvow_qty'] ) && is_array( $_POST['mvow_qty'] ) ? $_POST['mvow_qty'] : array();
		$result  = array();
		foreach ( array_keys( $checked ) as $item_id ) {
			// Un valore negativo o non numerico resta fuori dai limiti e viene rifiutato.
			$amount                       = $amounts[ $item_id ] ?? 0;
			$result[ absint( $item_id ) ] = is_string( $amount ) && ctype_digit( $amount ) ? (int) $amount : 0;
		}
		// phpcs:enable
		return $result;
	}

	/**
	 * Controlla i campi e registra gli errori.
	 *
	 * @param array<string, string> $values  Valori.
	 * @param string                $context Contesto.
	 * @return bool Vero se tutto è corretto.
	 */
	private static function validate( array $values, string $context ): bool {
		$errors = array();

		if ( '' === $values['first_name'] ) {
			$errors['mvow_first_name'] = __( 'Enter your first name.', 'wp-order-withdrawal' );
		}
		if ( '' === $values['last_name'] ) {
			$errors['mvow_last_name'] = __( 'Enter your last name.', 'wp-order-withdrawal' );
		}
		if ( ! is_email( $values['email'] ) || sanitize_email( $values['email'] ) !== $values['email'] ) {
			$errors['mvow_email'] = __( 'Enter a valid email address.', 'wp-order-withdrawal' );
		}

		if ( 'guest' === $context ) {
			if ( ! Settings::two_steps() && 0 !== strcasecmp( $values['email'], $values['email2'] ) ) {
				$errors['mvow_email2'] = __( 'The two email addresses do not match.', 'wp-order-withdrawal' );
			}
			if ( '' === $values['order_number'] ) {
				$errors['mvow_order_number'] = __( 'Enter the order number.', 'wp-order-withdrawal' );
			}
			if ( 'partial' === $values['type'] && '' === $values['note'] ) {
				$errors['mvow_note'] = __( 'List the items and quantities.', 'wp-order-withdrawal' );
			}
			if ( mb_strlen( $values['note'] ) > self::NOTE_LENGTH ) {
				/* translators: %d: maximum number of characters */
				$errors['mvow_note'] = sprintf( __( 'The list of items can be at most %d characters long.', 'wp-order-withdrawal' ), self::NOTE_LENGTH );
			}
		}

		foreach ( array( 'first_name', 'last_name', 'order_number', 'note' ) as $name ) {
			if ( Rules::has_link( $values[ $name ] ) ) {
				$errors[ 'mvow_' . $name ] = __( 'Links are not allowed: please remove them.', 'wp-order-withdrawal' );
			}
		}

		foreach ( $errors as $field => $text ) {
			wc_add_notice( esc_html( $text ), 'error', array( 'id' => $field ) );
		}
		return array() === $errors;
	}

	/**
	 * Registra un errore restituito dal salvataggio.
	 *
	 * @param WP_Error $error Errore.
	 * @return void
	 */
	private static function add_error( WP_Error $error ): void {
		$data = in_array( $error->get_error_code(), array( 'mvow_no_items', 'mvow_changed' ), true ) ? array( 'id' => 'mvow_items' ) : array();
		wc_add_notice( esc_html( $error->get_error_message() ), 'error', $data );
	}

	/**
	 * Campi con errore, per aria-invalid.
	 *
	 * @return list<string>
	 */
	private static function error_fields(): array {
		$fields = array();
		foreach ( wc_get_notices( 'error' ) as $notice ) {
			if ( isset( $notice['data']['id'] ) ) {
				$fields[] = (string) $notice['data']['id'];
			}
		}
		return $fields;
	}

	/**
	 * Argomenti del template del form.
	 *
	 * @param string                $context  Contesto.
	 * @param array<string, string> $values   Valori.
	 * @param array<int, string>    $errors   Campi con errore.
	 * @param WC_Order|null         $order    Ordine (solo account).
	 * @param array<int, int>       $selected Righe spuntate.
	 * @param string                $token    UUID del form.
	 * @return array<string, mixed>
	 */
	private static function form_args( string $context, array $values, array $errors, ?WC_Order $order = null, array $selected = array(), string $token = '' ): array {
		return array(
			'context'   => $context,
			'order'     => $order,
			'values'    => $values + array_fill_keys( array( 'first_name', 'last_name', 'email', 'email2', 'order_number', 'type', 'note' ), '' ),
			'errors'    => $errors,
			'items'     => $order ? Orders::items_left( $order ) : array(),
			'selected'  => $selected,
			'token'     => $token,
			'two_steps' => Settings::two_steps(),
		);
	}

	/**
	 * Testo unico per ordine altrui, rimborso o inesistente.
	 *
	 * @return string
	 */
	private static function denied_text(): string {
		return __( 'This order is not available.', 'wp-order-withdrawal' );
	}

	/**
	 * Testo per un ordine del cliente non più recedibile dall'account.
	 *
	 * @param WC_Order $order Ordine.
	 * @return string
	 */
	private static function closed_text( WC_Order $order ): string {
		if ( ! Settings::accept_late() && Orders::is_late( $order ) ) {
			return sprintf(
				/* translators: %s: shop email address */
				__( 'The time limit set by the shop has passed. If you think you are still entitled, use the form or write to %s.', 'wp-order-withdrawal' ),
				Settings::contact_email()
			);
		}
		return sprintf(
			/* translators: %s: shop email address */
			__( 'This order is not open to withdrawal from your account. If you need help, write to %s.', 'wp-order-withdrawal' ),
			Settings::contact_email()
		);
	}

	/**
	 * Vista con un solo messaggio, per l'account.
	 *
	 * @param string $text       Messaggio.
	 * @param bool   $guest_link Mostra il link al form a mano.
	 * @return void
	 */
	private static function message_view( string $text, bool $guest_link = false ): void {
		self::$view = array(
			'context'  => 'account',
			'template' => 'message',
			'args'     => array(
				'text'       => $text,
				'guest_link' => $guest_link,
			),
		);
	}

	/**
	 * Stampa un messaggio con i link utili.
	 *
	 * @param string $text       Messaggio.
	 * @param bool   $guest_link Mostra il link al form a mano.
	 * @return void
	 */
	private static function message( string $text, bool $guest_link = false ): void {
		echo '<p>' . esc_html( $text ) . '</p>';
		echo '<p><a href="' . esc_url( wc_get_account_endpoint_url( 'orders' ) ) . '">' . esc_html__( 'Go to your orders', 'wp-order-withdrawal' ) . '</a></p>';
		$url = $guest_link ? Settings::guest_page_url() : '';
		if ( '' !== $url ) {
			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the withdrawal form', 'wp-order-withdrawal' ) . '</a></p>';
		}
	}

	/**
	 * Disegna una vista: template sovrascrivibile dal tema, o semplice messaggio.
	 *
	 * @param string               $template Nome della vista.
	 * @param array<string, mixed> $args     Argomenti.
	 * @return void
	 */
	private static function output( string $template, array $args ): void {
		if ( 'message' === $template ) {
			self::message( $args['text'], $args['guest_link'] );
			return;
		}
		wc_get_template( $template . '.php', $args, 'wp-order-withdrawal/', MVOW_PATH . 'templates/' );
	}

	/**
	 * Accoda il foglio di stile.
	 *
	 * @return void
	 */
	private static function enqueue_style(): void {
		wp_enqueue_style( 'mvow-withdrawal', MVOW_URL . 'assets/css/withdrawal.css', array(), MVOW_VERSION );
	}

	/**
	 * Un campo inviato, senza slash. Va sempre pulito prima dell'uso.
	 *
	 * @param string $name Nome.
	 * @return string
	 */
	private static function post( string $name ): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
	}
}
