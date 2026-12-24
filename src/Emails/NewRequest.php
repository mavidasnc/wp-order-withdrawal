<?php
/**
 * Avviso al negozio.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Emails;

use Mavida\OrderWithdrawal\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Avvisa il negozio di una nuova dichiarazione.
 */
class NewRequest extends AbstractEmail {

	/**
	 * Configura l'email.
	 */
	public function __construct() {
		$this->id          = 'mvow_new_request';
		$this->title       = __( 'New withdrawal statement', 'wp-order-withdrawal' );
		$this->description = __( 'Sent to the shop when a withdrawal statement is received.', 'wp-order-withdrawal' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Oggetto predefinito.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'New withdrawal statement', 'wp-order-withdrawal' );
	}

	/**
	 * Destinatari configurati.
	 *
	 * @param Request $request Richiesta.
	 * @return string
	 */
	protected function recipient_for( Request $request ): string {
		return (string) $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Campi delle impostazioni, con i destinatari.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array(
				'enabled'   => $this->form_fields['enabled'],
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'wp-order-withdrawal' ),
					'type'        => 'text',
					'description' => __( 'Comma separated. Defaults to the administrator email.', 'wp-order-withdrawal' ),
					'placeholder' => (string) get_option( 'admin_email' ),
					'default'     => '',
				),
			),
			$this->form_fields
		);
	}
}
