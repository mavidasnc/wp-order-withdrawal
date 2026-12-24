<?php
/**
 * Ricevuta al cliente (HTML).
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

<p><?php esc_html_e( 'Your withdrawal statement has been sent to us. It does not depend on our approval.', 'wp-order-withdrawal' ); ?></p>
<p><?php esc_html_e( 'We will contact you about returning the items and the refund.', 'wp-order-withdrawal' ); ?></p>
<?php wc_get_template( 'emails/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' ); ?>
<?php
if ( $additional_content ) {
	echo '<p>' . nl2br( esc_html( $additional_content ) ) . '</p>';
}

do_action( 'woocommerce_email_footer', $email );
