<?php
/**
 * Withdrawal taken in charge: email al cliente.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Aggiornamento al cliente sul suo recesso.
 */
class Confirmed extends AbstractEmail {

	/**
	 * Configura l'email.
	 */
	public function __construct() {
		$this->id             = 'mvow_confirmed';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal taken in charge', 'wp-order-withdrawal' );
		$this->description    = __( 'Sent to the customer when the shop confirms the statement.', 'wp-order-withdrawal' );
		parent::__construct();
	}

	/**
	 * Oggetto predefinito.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Update on your withdrawal', 'wp-order-withdrawal' );
	}
}
