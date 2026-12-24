<?php
/**
 * Pannello di amministrazione.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Mavida\OrderWithdrawal\Support\Rules;
use WC_Order;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Pagina "Recessi", riquadro nell'ordine, azioni e link del plugin.
 */
class Admin {

	/**
	 * Slug della pagina.
	 */
	public const PAGE = 'mvow-requests';

	/**
	 * Permesso richiesto.
	 */
	private const CAPABILITY = 'edit_shop_orders';

	/**
	 * Azioni ammesse.
	 */
	private const ACTIONS = array( 'confirm', 'reject', 'resend', 'delete' );

	/**
	 * Lunghezza massima del motivo di rifiuto.
	 */
	private const REASON_MAX = 500;

	/**
	 * Registra gli hook.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'add_meta_boxes', array( self::class, 'meta_box' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( "admin_post_mvow_{$action}", array( self::class, 'handle' ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( MVOW_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * Indirizzo del dettaglio di una richiesta.
	 *
	 * @param int $id ID richiesta.
	 * @return string
	 */
	public static function request_url( int $id ): string {
		return admin_url( 'admin.php?page=' . self::PAGE . '&request=' . $id );
	}

	/**
	 * Voce di menu con il contatore delle richieste da trattare.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$title = esc_html__( 'Withdrawals', 'wp-order-withdrawal' );
		$count = (int) ( wp_count_posts( Request::POST_TYPE )->{Request::RECEIVED} ?? 0 );
		$label = $count ? sprintf( '%s <span class="awaiting-mod count-%2$d"><span class="pending-count">%2$d</span></span>', $title, $count ) : $title;

		add_submenu_page( 'woocommerce', $title, $label, self::CAPABILITY, self::PAGE, array( self::class, 'render' ) );
	}

	/**
	 * Disegna elenco o dettaglio.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$id     = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
		$result = isset( $_GET['mvow_result'] ) ? sanitize_key( wp_unslash( $_GET['mvow_result'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap"><h1>' . esc_html__( 'Withdrawals', 'wp-order-withdrawal' ) . '</h1>';
		self::result_notice( $result );
		echo '<p>' . esc_html__( 'Refunds are made from the order page.', 'wp-order-withdrawal' );
		if ( '' !== self::manual_url() ) {
			echo ' <a href="' . esc_url( self::manual_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Manual (PDF)', 'wp-order-withdrawal' ) . '</a>';
		}
		echo '</p>';

		if ( $id ) {
			self::render_request( $id );
		} else {
			$table = new RequestsTable();
			$table->prepare_items();
			$table->views();
			echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
			$table->search_box( __( 'Search by email or order number', 'wp-order-withdrawal' ), 'mvow-search' );
			$table->display();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Riquadro nella pagina dell'ordine, per HPOS e archivio classico.
	 *
	 * @return void
	 */
	public static function meta_box(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! function_exists( 'wc_get_page_screen_id' ) ) {
			return;
		}
		add_meta_box(
			'mvow-requests',
			__( 'Withdrawals', 'wp-order-withdrawal' ),
			array( self::class, 'render_meta_box' ),
			array_unique( array( wc_get_page_screen_id( 'shop-order' ), 'shop_order' ) ),
			'side'
		);
	}

	/**
	 * Contenuto del riquadro: solo link, niente form annidati in quello dell'ordine.
	 *
	 * @param WP_Post|WC_Order $post_or_order Oggetto della schermata.
	 * @return void
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order_id = $post_or_order instanceof WC_Order ? $post_or_order->get_id() : (int) $post_or_order->ID;
		$requests = Request::for_order( $order_id );
		if ( ! $requests ) {
			echo '<p>' . esc_html__( 'No withdrawal requests.', 'wp-order-withdrawal' ) . '</p>';
			return;
		}
		echo '<ul>';
		foreach ( $requests as $request ) {
			printf(
				'<li><a href="%s">%s</a> · %s · %s</li>',
				esc_url( self::request_url( $request->id() ) ),
				esc_html( $request->date() ),
				esc_html( self::type_label( $request ) ),
				esc_html( Request::statuses()[ $request->status() ] ?? $request->status() )
			);
		}
		echo '</ul>';
	}

	/**
	 * Esegue un'azione sulla richiesta.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$action = substr( $action, strlen( 'mvow_' ) );
		$id     = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;

		if ( ! in_array( $action, self::ACTIONS, true ) || ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wp-order-withdrawal' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( "mvow_{$action}_{$id}" );

		$request = Request::get( $id );
		$result  = 'failed';
		$url     = self::request_url( $id );

		if ( $request ) {
			switch ( $action ) {
				case 'confirm':
					$result = $request->set_status( Request::CONFIRMED ) ? 'confirmed' : 'failed';
					break;
				case 'reject':
					$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
					$reason = trim( mb_substr( Rules::neutralize_shortcodes( $reason ), 0, self::REASON_MAX ) );
					if ( '' === $reason ) {
						$result = 'no_reason';
					} elseif ( $request->set_status( Request::REJECTED, $reason ) ) {
						$result = 'rejected';
					}
					break;
				case 'resend':
					$result = ! $request->receipt_sent() && Emails::send_receipt( $request ) ? 'resent' : 'failed';
					break;
				case 'delete':
					if ( empty( $_POST['confirm_delete'] ) ) {
						$result = 'not_confirmed';
					} elseif ( $request->delete() ) {
						$result = 'deleted';
						$url    = admin_url( 'admin.php?page=' . self::PAGE );
					}
					break;
			}
		}

		wp_safe_redirect( add_query_arg( 'mvow_result', $result, $url ) );
		exit;
	}

	/**
	 * Cella o riga "Ordine", già protetta per l'output.
	 *
	 * @param Request $request Richiesta.
	 * @return string
	 */
	public static function order_html( Request $request ): string {
		$order = $request->order();
		if ( $order ) {
			return sprintf( '<a href="%s">#%s</a>', esc_url( $order->get_edit_order_url() ), esc_html( $order->get_order_number() ) );
		}
		$number = esc_html( $request->order_number() );
		return $request->order_id() ? $number . ' (' . esc_html__( 'order deleted', 'wp-order-withdrawal' ) . ')' : $number;
	}

	/**
	 * Etichetta del tipo di recesso.
	 *
	 * @param Request $request Richiesta.
	 * @return string
	 */
	public static function type_label( Request $request ): string {
		return 'partial' === $request->type() ? __( 'Only some items', 'wp-order-withdrawal' ) : __( 'Whole order', 'wp-order-withdrawal' );
	}

	/**
	 * Avvisi di una richiesta.
	 *
	 * @param Request $request Richiesta.
	 * @return list<string>
	 */
	public static function warnings( Request $request ): array {
		$warnings = array();
		if ( $request->is_late() ) {
			$warnings[] = __( 'After the deadline', 'wp-order-withdrawal' );
		}
		if ( $request->needs_review() ) {
			$warnings[] = __( 'To be verified', 'wp-order-withdrawal' );
		}
		if ( ! $request->receipt_sent() ) {
			$warnings[] = __( 'Receipt not sent', 'wp-order-withdrawal' );
		}
		return $warnings;
	}

	/**
	 * Link "Settings" nella riga del plugin.
	 *
	 * @param array<int|string, string> $links Link.
	 * @return array<int|string, string>
	 */
	public static function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=mvow' ) ), esc_html__( 'Settings', 'wp-order-withdrawal' ) )
		);
		return $links;
	}

	/**
	 * Link al manuale nella riga del plugin.
	 *
	 * @param array<int, string> $links Link.
	 * @param string             $file  Plugin della riga.
	 * @return array<int, string>
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( MVOW_FILE ) === $file && '' !== self::manual_url() ) {
			$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( self::manual_url() ), esc_html__( 'Manual (PDF)', 'wp-order-withdrawal' ) );
		}
		return $links;
	}

	/**
	 * Indirizzo del manuale.
	 *
	 * @return string '' se il file non c'è.
	 */
	private static function manual_url(): string {
		return file_exists( MVOW_PATH . 'docs/manuale.pdf' ) ? MVOW_URL . 'docs/manuale.pdf' : '';
	}

	/**
	 * Esito dell'ultima azione.
	 *
	 * @param string $result Codice dell'esito.
	 * @return void
	 */
	private static function result_notice( string $result ): void {
		$messages = array(
			'confirmed'     => array( 'success', __( 'Request confirmed.', 'wp-order-withdrawal' ) ),
			'rejected'      => array( 'success', __( 'Request rejected.', 'wp-order-withdrawal' ) ),
			'resent'        => array( 'success', __( 'Receipt sent.', 'wp-order-withdrawal' ) ),
			'deleted'       => array( 'success', __( 'Request deleted.', 'wp-order-withdrawal' ) ),
			'no_reason'     => array( 'error', __( 'Write the reason for the rejection.', 'wp-order-withdrawal' ) ),
			'not_confirmed' => array( 'error', __( 'Tick the box to confirm the deletion.', 'wp-order-withdrawal' ) ),
			'failed'        => array( 'error', __( 'The action could not be completed.', 'wp-order-withdrawal' ) ),
		);
		if ( isset( $messages[ $result ] ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $messages[ $result ][0] ), esc_html( $messages[ $result ][1] ) );
		}
	}

	/**
	 * Dettaglio di una richiesta con i moduli delle azioni.
	 *
	 * @param int $id ID richiesta.
	 * @return void
	 */
	private static function render_request( int $id ): void {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Back to the list', 'wp-order-withdrawal' ) . '</a></p>';

		$request = Request::get( $id );
		if ( ! $request ) {
			echo '<p>' . esc_html__( 'Request not found.', 'wp-order-withdrawal' ) . '</p>';
			return;
		}

		$items = array();
		foreach ( $request->items() as $item ) {
			$items[] = esc_html( $item['name'] . ' × ' . $item['qty'] );
		}
		$user = $request->user_id() ? get_userdata( $request->user_id() ) : false;

		// Ogni valore è già protetto qui sotto, riga per riga.
		$rows = array(
			__( 'Date and time', 'wp-order-withdrawal' ) => esc_html( $request->date() ),
			__( 'Status', 'wp-order-withdrawal' )        => esc_html( Request::statuses()[ $request->status() ] ?? $request->status() ),
			__( 'Name', 'wp-order-withdrawal' )          => esc_html( $request->first_name() . ' ' . $request->last_name() ),
			__( 'Email', 'wp-order-withdrawal' )         => sprintf( '<a href="%s">%s</a>', esc_url( 'mailto:' . rawurlencode( $request->email() ) ), esc_html( $request->email() ) ),
			__( 'Account', 'wp-order-withdrawal' )       => $user ? esc_html( $user->user_login ) : esc_html__( 'Guest', 'wp-order-withdrawal' ),
			__( 'Order number', 'wp-order-withdrawal' )  => esc_html( $request->order_number() ),
			__( 'Linked order', 'wp-order-withdrawal' )  => $request->order_id() ? self::order_html( $request ) : esc_html__( 'None', 'wp-order-withdrawal' ),
			__( 'Type', 'wp-order-withdrawal' )          => esc_html( self::type_label( $request ) ),
			__( 'Items', 'wp-order-withdrawal' )         => implode( '<br>', $items ),
			__( 'Items and quantities', 'wp-order-withdrawal' ) => nl2br( esc_html( $request->note() ) ),
			__( 'Rejection reason', 'wp-order-withdrawal' ) => nl2br( esc_html( $request->reason() ) ),
			__( 'Warnings', 'wp-order-withdrawal' )      => esc_html( implode( ', ', self::warnings( $request ) ) ),
		);

		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $label => $value ) {
			if ( '' !== $value ) {
				// $value è protetto alla costruzione dell'array.
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		echo '</tbody></table>';

		if ( Request::RECEIVED === $request->status() ) {
			self::form_open( 'confirm', $id );
			submit_button( __( 'Confirm', 'wp-order-withdrawal' ), 'primary', 'submit', false );
			echo '</form>';

			self::form_open( 'reject', $id );
			echo '<p><label for="mvow-reason">' . esc_html__( 'Reason for the rejection (sent to the customer)', 'wp-order-withdrawal' ) . '</label><br>';
			echo '<textarea id="mvow-reason" name="reason" rows="3" class="large-text" maxlength="' . esc_attr( (string) self::REASON_MAX ) . '" required></textarea></p>';
			submit_button( __( 'Reject', 'wp-order-withdrawal' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		if ( ! $request->receipt_sent() ) {
			self::form_open( 'resend', $id );
			submit_button( __( 'Resend receipt', 'wp-order-withdrawal' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		if ( 0 === $request->order_id() ) {
			self::form_open( 'delete', $id );
			echo '<p><label><input type="checkbox" name="confirm_delete" value="1" required> ' . esc_html__( 'I want to delete this request permanently.', 'wp-order-withdrawal' ) . '</label></p>';
			submit_button( __( 'Delete', 'wp-order-withdrawal' ), 'delete', 'submit', false );
			echo '</form>';
		}
	}

	/**
	 * Apre il modulo di un'azione, con nonce.
	 *
	 * @param string $action Azione.
	 * @param int    $id     ID richiesta.
	 * @return void
	 */
	private static function form_open( string $action, int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:1.5em">';
		echo '<input type="hidden" name="action" value="' . esc_attr( "mvow_{$action}" ) . '">';
		echo '<input type="hidden" name="request_id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( "mvow_{$action}_{$id}" );
	}
}
