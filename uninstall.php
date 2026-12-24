<?php
/**
 * Disinstallazione: si tolgono solo le impostazioni. Richieste di recesso e pagina restano.
 *
 * @package Mavida\OrderWithdrawal
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'mvow_two_steps', 'mvow_days', 'mvow_accept_late', 'mvow_order_status', 'woocommerce_mvow_withdrawal_page_id' ) as $mvow_option ) {
	delete_option( $mvow_option );
}

foreach ( array( 'receipt', 'new_request', 'confirmed', 'rejected' ) as $mvow_email ) {
	delete_option( "woocommerce_mvow_{$mvow_email}_settings" );
}
