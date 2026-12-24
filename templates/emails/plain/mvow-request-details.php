<?php
/**
 * Dettagli della richiesta, condivisi dalle email in testo semplice.
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var array<string, mixed> $details
 */

defined( 'ABSPATH' ) || exit;

echo esc_html__( 'Date and time', 'wp-order-withdrawal' ) . ': ' . esc_html( $details['date'] ) . "\n";
echo esc_html__( 'Name', 'wp-order-withdrawal' ) . ': ' . esc_html( $details['first_name'] . ' ' . $details['last_name'] ) . "\n";
echo esc_html__( 'Email', 'wp-order-withdrawal' ) . ': ' . esc_html( $details['email'] ) . "\n";
echo esc_html__( 'Order number', 'wp-order-withdrawal' ) . ': ' . esc_html( $details['order_number'] ) . "\n";
echo esc_html__( 'Withdrawal', 'wp-order-withdrawal' ) . ': ' . esc_html( 'partial' === $details['type'] ? __( 'Only some items', 'wp-order-withdrawal' ) : __( 'Whole order', 'wp-order-withdrawal' ) ) . "\n";

foreach ( $details['items'] as $item ) {
	echo '- ' . esc_html( $item['name'] . ' × ' . $item['qty'] ) . "\n";
}

if ( '' !== $details['note'] ) {
	echo "\n" . esc_html__( 'Items and quantities', 'wp-order-withdrawal' ) . ":\n" . esc_html( $details['note'] ) . "\n";
}
