<?php
/**
 * Avviso al negozio (testo semplice).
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

echo esc_html__( 'A new withdrawal statement has been received.', 'wp-order-withdrawal' ) . "\n\n";
if ( $details['is_late'] ) {
	echo esc_html__( 'Sent after the deadline.', 'wp-order-withdrawal' ) . "\n";
}
if ( $details['needs_review'] ) {
	echo esc_html__( 'To be verified: no order matches the number and email.', 'wp-order-withdrawal' ) . "\n";
}
wc_get_template( 'emails/plain/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' );
echo "\n" . esc_html__( 'View the request', 'wp-order-withdrawal' ) . ': ' . esc_url_raw( $details['admin_url'] ) . "\n";

if ( $additional_content ) {
	echo "\n" . esc_html( $additional_content ) . "\n";
}

echo "\n" . esc_html( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) . "\n";
