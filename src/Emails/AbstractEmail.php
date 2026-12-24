<?php
/**
 * Base comune delle email del recesso.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Emails;

use Mavida\OrderWithdrawal\Admin;
use Mavida\OrderWithdrawal\Request;
use Mavida\OrderWithdrawal\Settings;
use WC_Email;

defined( 'ABSPATH' ) || exit;

/**
 * Dati della richiesta, rendering dei template e invio.
 */
abstract class AbstractEmail extends WC_Email {

	/**
	 * Dati passati ai template.
	 *
	 * @var array<string, mixed>
	 */
	protected array $details = array(
		'first_name'   => '',
		'last_name'    => '',
		'email'        => '',
		'order_number' => '',
		'type'         => 'full',
		'items'        => array(),
		'note'         => '',
		'date'         => '',
		'reason'       => '',
		'is_late'      => false,
		'needs_review' => false,
		'admin_url'    => '',
	);

	/**
	 * Le classi figlie impostano id, titolo, descrizione e customer_email prima di chiamarlo.
	 */
	public function __construct() {
		$name                 = str_replace( '_', '-', $this->id );
		$this->template_base  = MVOW_PATH . 'templates/';
		$this->template_html  = "emails/{$name}.php";
		$this->template_plain = "emails/plain/{$name}.php";

		parent::__construct();

		// Il testo semplice di WooCommerce cancellerebbe l'apostrofo codificato da esc_html().
		array_unshift( $this->plain_search, '/&#0*39;/' );
		array_unshift( $this->plain_replace, "'" );
	}

	/**
	 * Titolo predefinito, uguale all'oggetto.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return $this->get_default_subject();
	}

	/**
	 * Destinatario di questa email.
	 *
	 * @param Request $request Richiesta.
	 * @return string '' se non c'è un indirizzo valido.
	 */
	protected function recipient_for( Request $request ): string {
		return is_email( $request->email() ) ? $request->email() : '';
	}

	/**
	 * Invia l'email per una richiesta.
	 *
	 * @param Request $request Richiesta.
	 * @return bool
	 */
	public function send_request( Request $request ): bool {
		$this->setup_locale();

		$this->details   = array(
			'first_name'   => $request->first_name(),
			'last_name'    => $request->last_name(),
			'email'        => $request->email(),
			'order_number' => $request->order_number(),
			'type'         => $request->type(),
			// L'ospite non riceve mai dati presi dall'ordine.
			'items'        => 'account' === $request->source() ? $request->items() : array(),
			'note'         => $request->note(),
			'date'         => $request->date(),
			'reason'       => $request->reason(),
			'is_late'      => $request->is_late(),
			'needs_review' => $request->needs_review(),
			'admin_url'    => Admin::request_url( $request->id() ),
		);
		$this->recipient = $this->recipient_for( $request );

		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
		return $sent;
	}

	/**
	 * Dati finti per l'anteprima.
	 *
	 * @return void
	 */
	public function use_preview_data(): void {
		$this->details = array(
			'first_name'   => 'Mario',
			'last_name'    => 'Rossi',
			'email'        => 'mario.rossi@example.com',
			'order_number' => '1234',
			'type'         => 'partial',
			'items'        => array(
				array(
					'item_id'  => 0,
					'name'     => __( 'Sample product', 'wp-order-withdrawal' ),
					'qty'      => 1,
					'refunded' => 0,
				),
			),
			'note'         => '',
			'date'         => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T' ),
			'reason'       => __( 'Sample reason.', 'wp-order-withdrawal' ),
			'is_late'      => false,
			'needs_review' => false,
			'admin_url'    => admin_url( 'admin.php?page=mvow-requests' ),
		);
	}

	/**
	 * Contenuto HTML.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return $this->render( $this->template_html, false );
	}

	/**
	 * Contenuto in testo semplice.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return $this->render( $this->template_plain, true );
	}

	/**
	 * Disegna un template, sovrascrivibile dal tema.
	 *
	 * @param string $template Percorso relativo.
	 * @param bool   $plain    Testo semplice.
	 * @return string
	 */
	private function render( string $template, bool $plain ): string {
		return wc_get_template_html(
			$template,
			array(
				'details'            => $this->details,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'contact_email'      => Settings::contact_email(),
				'plain_text'         => $plain,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
