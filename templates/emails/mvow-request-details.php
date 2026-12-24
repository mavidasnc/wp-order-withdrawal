<?php
/**
 * Dettagli della richiesta, condivisi dalle email HTML.
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var array<string, mixed> $details
 */

defined( 'ABSPATH' ) || exit;
?>
<p>
	<?php esc_html_e( 'Date and time', 'wp-order-withdrawal' ); ?>: <?php echo esc_html( $details['date'] ); ?><br>
	<?php esc_html_e( 'Name', 'wp-order-withdrawal' ); ?>: <?php echo esc_html( $details['first_name'] . ' ' . $details['last_name'] ); ?><br>
	<?php esc_html_e( 'Email', 'wp-order-withdrawal' ); ?>: <?php echo esc_html( $details['email'] ); ?><br>
	<?php esc_html_e( 'Order number', 'wp-order-withdrawal' ); ?>: <?php echo esc_html( $details['order_number'] ); ?><br>
	<?php esc_html_e( 'Withdrawal', 'wp-order-withdrawal' ); ?>: <?php echo esc_html( 'partial' === $details['type'] ? __( 'Only some items', 'wp-order-withdrawal' ) : __( 'Whole order', 'wp-order-withdrawal' ) ); ?>
</p>
<?php if ( $details['items'] ) : ?>
	<ul>
		<?php foreach ( $details['items'] as $item ) : ?>
			<li><?php echo esc_html( $item['name'] . ' × ' . $item['qty'] ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<?php if ( '' !== $details['note'] ) : ?>
	<p><?php esc_html_e( 'Items and quantities', 'wp-order-withdrawal' ); ?>:<br><?php echo nl2br( esc_html( $details['note'] ) ); ?></p>
<?php endif; ?>
