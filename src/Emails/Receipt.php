<?php
/**
 * Ricevuta al cliente.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Ricevuta della dichiarazione: obbligatoria, non disattivabile.
 */
class Receipt extends AbstractEmail {

	/**
	 * Configura l'email.
	 */
	public function __construct() {
		$this->id             = 'mvow_receipt';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal receipt', 'wp-order-withdrawal' );
		$this->description    = __( 'Sent to the customer as soon as the withdrawal statement is received. It cannot be disabled.', 'wp-order-withdrawal' );
		parent::__construct();
	}

	/**
	 * Oggetto predefinito.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We have received your withdrawal statement', 'wp-order-withdrawal' );
	}

	/**
	 * Sempre attiva.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return true;
	}

	/**
	 * Campi delle impostazioni, senza quello di attivazione.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		unset( $this->form_fields['enabled'] );
	}
}
