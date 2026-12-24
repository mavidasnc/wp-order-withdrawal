<?php
/**
 * Registrazione e invio delle email.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Mavida\OrderWithdrawal\Emails\AbstractEmail;
use Mavida\OrderWithdrawal\Emails\Confirmed;
use Mavida\OrderWithdrawal\Emails\NewRequest;
use Mavida\OrderWithdrawal\Emails\Receipt;
use Mavida\OrderWithdrawal\Emails\Rejected;

defined( 'ABSPATH' ) || exit;

/**
 * Collega le quattro email a WooCommerce e agli eventi delle richieste.
 */
class Emails {

	/**
	 * Registra gli hook.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'woocommerce_email_classes', array( self::class, 'register' ) );
		add_filter( 'woocommerce_prepare_email_for_preview', array( self::class, 'preview' ) );
		add_action( 'mvow_request_created', array( self::class, 'on_created' ) );
		add_action( 'mvow_request_status_changed', array( self::class, 'on_status_changed' ) );
	}

	/**
	 * Aggiunge le classi: WC_Email esiste solo quando il mailer è caricato.
	 *
	 * @param array<string, object> $emails Email registrate.
	 * @return array<string, object>
	 */
	public static function register( $emails ) {
		$emails['MVOW_Receipt']     = new Receipt();
		$emails['MVOW_New_Request'] = new NewRequest();
		$emails['MVOW_Confirmed']   = new Confirmed();
		$emails['MVOW_Rejected']    = new Rejected();
		return $emails;
	}

	/**
	 * Riempie l'anteprima con dati finti, senza toccare il database.
	 *
	 * @param object $email Email in anteprima.
	 * @return object
	 */
	public static function preview( $email ) {
		if ( $email instanceof AbstractEmail ) {
			$email->use_preview_data();
		}
		return $email;
	}

	/**
	 * Alla creazione: ricevuta al cliente e avviso al negozio.
	 *
	 * @param Request $request Richiesta.
	 * @return void
	 */
	public static function on_created( Request $request ): void {
		self::send_receipt( $request );
		self::send( 'MVOW_New_Request', $request );
	}

	/**
	 * Al cambio di stato: conferma o rifiuto.
	 *
	 * @param Request $request Richiesta.
	 * @return void
	 */
	public static function on_status_changed( Request $request ): void {
		if ( Request::CONFIRMED === $request->status() ) {
			self::send( 'MVOW_Confirmed', $request );
		} elseif ( Request::REJECTED === $request->status() ) {
			self::send( 'MVOW_Rejected', $request );
		}
	}

	/**
	 * Invia la ricevuta e ne salva l'esito.
	 *
	 * @param Request $request Richiesta.
	 * @return bool
	 */
	public static function send_receipt( Request $request ): bool {
		$sent = self::send( 'MVOW_Receipt', $request );
		$request->set_receipt( $sent );
		return $sent;
	}

	/**
	 * Invia una delle email.
	 *
	 * @param string  $key     Chiave in woocommerce_email_classes.
	 * @param Request $request Richiesta.
	 * @return bool
	 */
	private static function send( string $key, Request $request ): bool {
		$emails = WC()->mailer()->get_emails();
		return isset( $emails[ $key ] ) && $emails[ $key ] instanceof AbstractEmail && $emails[ $key ]->send_request( $request );
	}
}
