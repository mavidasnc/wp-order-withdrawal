<?php
/**
 * Avviso al negozio (HTML).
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

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php esc_html_e( 'A new withdrawal statement has been received.', 'wp-order-withdrawal' ); ?></p>
<?php if ( $details['is_late'] ) : ?>
	<p><strong><?php esc_html_e( 'Sent after the deadline.', 'wp-order-withdrawal' ); ?></strong></p>
<?php endif; ?>
<?php if ( $details['needs_review'] ) : ?>
	<p><strong><?php esc_html_e( 'To be verified: no order matches the number and email.', 'wp-order-withdrawal' ); ?></strong></p>
<?php endif; ?>
<?php wc_get_template( 'emails/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' ); ?>
<p><a href="<?php echo esc_url( 'mailto:' . rawurlencode( $details['email'] ) ); ?>"><?php esc_html_e( 'Write to the customer', 'wp-order-withdrawal' ); ?></a></p>
<p><a href="<?php echo esc_url( $details['admin_url'] ); ?>"><?php esc_html_e( 'View the request', 'wp-order-withdrawal' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo '<p>' . nl2br( esc_html( $additional_content ) ) . '</p>';
}

do_action( 'woocommerce_email_footer', $email );
