<?php
/**
 * Rifiuto (HTML).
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

<p><?php esc_html_e( 'Your withdrawal statement has been rejected for the following reason:', 'wp-order-withdrawal' ); ?></p>
<p><?php echo nl2br( esc_html( $details['reason'] ) ); ?></p>
<p>
	<?php
	/* translators: %s: indirizzo email del negozio */
	echo esc_html( sprintf( __( 'For any question write to %s.', 'wp-order-withdrawal' ), $contact_email ) );
	?>
</p>
<?php wc_get_template( 'emails/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' ); ?>
<?php
if ( $additional_content ) {
	echo '<p>' . nl2br( esc_html( $additional_content ) ) . '</p>';
}

do_action( 'woocommerce_email_footer', $email );
