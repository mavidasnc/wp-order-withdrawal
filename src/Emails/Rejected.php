<?php
/**
 * Withdrawal rejected: email al cliente.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Aggiornamento al cliente sul suo recesso.
 */
class Rejected extends AbstractEmail {

	/**
	 * Configura l'email.
	 */
	public function __construct() {
		$this->id             = 'mvow_rejected';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal rejected', 'wp-order-withdrawal' );
		$this->description    = __( 'Sent to the customer when the shop rejects the statement.', 'wp-order-withdrawal' );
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
