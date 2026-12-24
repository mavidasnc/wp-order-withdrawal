<?php
/**
 * Riepilogo prima della conferma. Sovrascrivibile in {tema}/wp-order-withdrawal/review.php.
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var string                $context 'account' o 'guest'.
 * @var WC_Order|null         $order   Ordine (solo account).
 * @var array<string, string> $values  Valori già puliti.
 * @var list<array>           $items   Righe scelte (solo account).
 * @var string                $token   UUID del form.
 */

defined( 'ABSPATH' ) || exit;

$mvow_account = 'account' === $context;
// Classe che dà ai pulsanti lo stile dei temi a blocchi; vuota negli altri.
$mvow_button = (string) wc_wp_theme_get_element_class_name( 'button' );
?>
<form method="post" class="mvow-review">
	<h2><?php esc_html_e( 'Check your data. You have not sent anything yet.', 'wp-order-withdrawal' ); ?></h2>
	<dl class="mvow-summary">
		<dt><?php esc_html_e( 'Name', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( $values['first_name'] . ' ' . $values['last_name'] ); ?></dd>
		<dt><?php esc_html_e( 'Email', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( $values['email'] ); ?></dd>
		<dt><?php esc_html_e( 'Order number', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( $mvow_account ? (string) $order->get_order_number() : $values['order_number'] ); ?></dd>
		<dt><?php esc_html_e( 'Withdrawal', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( 'full' === $values['type'] ? __( 'The whole order', 'wp-order-withdrawal' ) : __( 'Only some items', 'wp-order-withdrawal' ) ); ?></dd>
		<?php if ( $items ) : ?>
			<dt><?php esc_html_e( 'Items', 'wp-order-withdrawal' ); ?></dt>
			<?php foreach ( $items as $mvow_item ) : ?>
				<dd><?php echo esc_html( $mvow_item['name'] . ' × ' . $mvow_item['qty'] ); ?></dd>
			<?php endforeach; ?>
		<?php elseif ( '' !== $values['note'] ) : ?>
			<dt><?php esc_html_e( 'Items', 'wp-order-withdrawal' ); ?></dt>
			<dd><?php echo nl2br( esc_html( $values['note'] ) ); ?></dd>
		<?php endif; ?>
	</dl>

	<?php foreach ( $values as $mvow_name => $mvow_value ) : ?>
		<input type="hidden" name="mvow_<?php echo esc_attr( $mvow_name ); ?>" value="<?php echo esc_attr( $mvow_value ); ?>">
	<?php endforeach; ?>

	<?php if ( $mvow_account ) : ?>
		<input type="hidden" name="mvow_order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
		<input type="hidden" name="mvow_token" value="<?php echo esc_attr( $token ); ?>">
		<input type="hidden" name="mvow_reviewed" value="1">
		<?php wp_nonce_field( 'mvow_withdraw_' . $order->get_id(), 'mvow_nonce', false ); ?>
		<?php foreach ( $items as $mvow_item ) : ?>
			<input type="hidden" name="mvow_item[<?php echo esc_attr( (string) $mvow_item['item_id'] ); ?>]" value="1">
			<input type="hidden" name="mvow_qty[<?php echo esc_attr( (string) $mvow_item['item_id'] ); ?>]" value="<?php echo esc_attr( (string) $mvow_item['qty'] ); ?>">
		<?php endforeach; ?>
	<?php endif; ?>

	<p class="mvow-actions">
		<button type="submit" class="button <?php echo esc_attr( $mvow_button ); ?>" name="mvow_step" value="confirm"><?php esc_html_e( 'Confirm withdrawal', 'wp-order-withdrawal' ); ?></button>
		<button type="submit" class="button mvow-edit <?php echo esc_attr( $mvow_button ); ?>" name="mvow_step" value="edit"><?php esc_html_e( 'Edit', 'wp-order-withdrawal' ); ?></button>
	</p>
</form>
