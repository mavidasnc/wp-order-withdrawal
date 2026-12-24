<?php
/**
 * Presa in carico (testo semplice).
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var array<string, mixed> $details
 * @var string               $email_heading
 * @var string               $additional_content
 * @var string               $contact_email
 * @var bool                 $plain_text
 * @var WC_Email             $email
 */

defined( 'ABSPATH' ) || exit;

echo esc_html( $email_heading ) . "\n\n";

echo esc_html__( 'We have checked your withdrawal statement.', 'wp-order-withdrawal' ) . "\n\n";
wc_get_template( 'emails/plain/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' );

if ( $additional_content ) {
	echo "\n" . esc_html( $additional_content ) . "\n";
}

echo "\n" . esc_html( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) . "\n";
