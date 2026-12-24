<?php
/**
 * Esito dell'invio. Sovrascrivibile in {tema}/wp-order-withdrawal/done.php.
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var \Mavida\OrderWithdrawal\Request $request   Richiesta salvata.
 * @var bool                            $duplicate Era già stata inviata.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="mvow-done" role="status">
	<p>
		<?php
		echo esc_html(
			sprintf(
				$duplicate
					/* translators: %s: date and time */
					? __( 'This statement was already sent on %s.', 'wp-order-withdrawal' )
					/* translators: %s: date and time */
					: __( 'We received your withdrawal statement on %s.', 'wp-order-withdrawal' ),
				$request->date()
			)
		);
		?>
	</p>

	<?php if ( $request->receipt_sent() ) : ?>
		<p>
			<?php
			/* translators: %s: email address */
			echo esc_html( sprintf( __( 'We sent a receipt to %s.', 'wp-order-withdrawal' ), $request->email() ) );
			?>
		</p>
	<?php elseif ( ! $duplicate ) : // Su un doppio clic la prima richiesta può essere ancora in fase di invio. ?>
		<p><?php esc_html_e( 'Your statement is registered, but we could not send the receipt. Print or save this page.', 'wp-order-withdrawal' ); ?></p>
	<?php endif; ?>

	<dl class="mvow-summary">
		<dt><?php esc_html_e( 'Name', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( $request->first_name() . ' ' . $request->last_name() ); ?></dd>
		<dt><?php esc_html_e( 'Order number', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( $request->order_number() ); ?></dd>
		<dt><?php esc_html_e( 'Withdrawal', 'wp-order-withdrawal' ); ?></dt>
		<dd><?php echo esc_html( 'full' === $request->type() ? __( 'The whole order', 'wp-order-withdrawal' ) : __( 'Only some items', 'wp-order-withdrawal' ) ); ?></dd>
		<?php if ( $request->items() ) : ?>
			<dt><?php esc_html_e( 'Items', 'wp-order-withdrawal' ); ?></dt>
			<?php foreach ( $request->items() as $mvow_item ) : ?>
				<dd><?php echo esc_html( $mvow_item['name'] . ' × ' . $mvow_item['qty'] ); ?></dd>
			<?php endforeach; ?>
		<?php elseif ( '' !== $request->note() ) : ?>
			<dt><?php esc_html_e( 'Items', 'wp-order-withdrawal' ); ?></dt>
			<dd><?php echo nl2br( esc_html( $request->note() ) ); ?></dd>
		<?php endif; ?>
	</dl>
</div>
