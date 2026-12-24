<?php
/**
 * Presa in carico (HTML).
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

<p><?php esc_html_e( 'We have checked your withdrawal statement.', 'wp-order-withdrawal' ); ?></p>
<?php wc_get_template( 'emails/mvow-request-details.php', array( 'details' => $details ), '', MVOW_PATH . 'templates/' ); ?>
<?php
if ( $additional_content ) {
	echo '<p>' . nl2br( esc_html( $additional_content ) ) . '</p>';
}

do_action( 'woocommerce_email_footer', $email );
