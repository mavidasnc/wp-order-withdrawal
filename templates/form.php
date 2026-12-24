<?php
/**
 * Form di recesso. Sovrascrivibile in {tema}/wp-order-withdrawal/form.php.
 *
 * @package Mavida\OrderWithdrawal
 *
 * @var string                $context   'account' o 'guest'.
 * @var WC_Order|null         $order     Ordine (solo account).
 * @var array<string, string> $values    Valori dei campi.
 * @var list<string>          $errors    ID dei campi con errore.
 * @var array<int, array>     $items     Righe ancora recedibili.
 * @var array<int, int>       $selected  Righe spuntate.
 * @var string                $token     UUID del form.
 * @var bool                  $two_steps Doppio passaggio.
 */

defined( 'ABSPATH' ) || exit;

$mvow_account = 'account' === $context;
// Classe che dà ai pulsanti lo stile dei temi a blocchi; vuota negli altri.
$mvow_button = (string) wc_wp_theme_get_element_class_name( 'button' );
$mvow_fields = array(
	'first_name' => array( __( 'First name', 'wp-order-withdrawal' ), 'text', 'given-name' ),
	'last_name'  => array( __( 'Last name', 'wp-order-withdrawal' ), 'text', 'family-name' ),
	'email'      => array( __( 'Email', 'wp-order-withdrawal' ), 'email', 'email' ),
);
if ( ! $mvow_account ) {
	if ( ! $two_steps ) {
		$mvow_fields['email2'] = array( __( 'Repeat email', 'wp-order-withdrawal' ), 'email', 'email' );
	}
	$mvow_fields['order_number'] = array( __( 'Order number', 'wp-order-withdrawal' ), 'text', 'off' );
}
?>
<form method="post" class="mvow-form">
	<?php if ( $mvow_account ) : ?>
		<h2>
			<?php
			$mvow_created = $order->get_date_created();
			/* translators: 1: order number, 2: order date */
			echo esc_html( sprintf( __( 'Withdraw from order no. %1$s of %2$s', 'wp-order-withdrawal' ), $order->get_order_number(), $mvow_created ? wc_format_datetime( $mvow_created ) : '' ) );
			?>
		</h2>
		<input type="hidden" name="mvow_order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
		<input type="hidden" name="mvow_token" value="<?php echo esc_attr( $token ); ?>">
		<?php wp_nonce_field( 'mvow_withdraw_' . $order->get_id(), 'mvow_nonce', false ); ?>
	<?php else : ?>
		<p class="mvow-trap" aria-hidden="true">
			<label for="mvow_website"><?php esc_html_e( 'Leave this field empty', 'wp-order-withdrawal' ); ?></label>
			<input type="text" id="mvow_website" name="mvow_website" value="" tabindex="-1" autocomplete="off">
		</p>
	<?php endif; ?>

	<?php foreach ( $mvow_fields as $mvow_name => $mvow_field ) : ?>
		<p class="form-row form-row-wide">
			<label for="mvow_<?php echo esc_attr( $mvow_name ); ?>"><?php echo esc_html( $mvow_field[0] ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
			<input type="<?php echo esc_attr( $mvow_field[1] ); ?>" class="input-text" id="mvow_<?php echo esc_attr( $mvow_name ); ?>" name="mvow_<?php echo esc_attr( $mvow_name ); ?>" value="<?php echo esc_attr( $values[ $mvow_name ] ); ?>" autocomplete="<?php echo esc_attr( $mvow_field[2] ); ?>" maxlength="<?php echo 'order_number' === $mvow_name ? 50 : 100; ?>" required<?php echo in_array( 'mvow_' . $mvow_name, $errors, true ) ? ' aria-invalid="true"' : ''; ?>>
		</p>
	<?php endforeach; ?>

	<fieldset class="mvow-choice">
		<legend><?php esc_html_e( 'What are you withdrawing from?', 'wp-order-withdrawal' ); ?></legend>
		<label><input type="radio" name="mvow_type" value="full" <?php checked( 'partial' !== $values['type'] ); ?>> <?php esc_html_e( 'The whole order', 'wp-order-withdrawal' ); ?></label>
		<label><input type="radio" name="mvow_type" value="partial" <?php checked( 'partial' === $values['type'] ); ?>> <?php esc_html_e( 'Only some items', 'wp-order-withdrawal' ); ?></label>
	</fieldset>

	<?php if ( $mvow_account ) : ?>
		<fieldset class="mvow-items mvow-partial" id="mvow_items" tabindex="-1">
			<legend><?php esc_html_e( 'Items (only for a partial withdrawal)', 'wp-order-withdrawal' ); ?></legend>
			<ul>
				<?php foreach ( $items as $mvow_id => $mvow_item ) : ?>
					<li>
						<label class="mvow-item-name">
							<input type="checkbox" class="woocommerce-form__input" name="mvow_item[<?php echo esc_attr( (string) $mvow_id ); ?>]" value="1" <?php checked( isset( $selected[ $mvow_id ] ) ); ?>>
							<?php echo esc_html( $mvow_item['name'] ); ?>
						</label>
						<label class="screen-reader-text" for="mvow_qty_<?php echo esc_attr( (string) $mvow_id ); ?>">
							<?php
							/* translators: 1: product name, 2: maximum quantity */
							echo esc_html( sprintf( __( 'Quantity to return of %1$s (maximum %2$d)', 'wp-order-withdrawal' ), $mvow_item['name'], $mvow_item['left'] ) );
							?>
						</label>
						<input type="number" class="input-text" id="mvow_qty_<?php echo esc_attr( (string) $mvow_id ); ?>" name="mvow_qty[<?php echo esc_attr( (string) $mvow_id ); ?>]" min="1" max="<?php echo esc_attr( (string) $mvow_item['left'] ); ?>" step="1" value="<?php echo esc_attr( (string) min( $selected[ $mvow_id ] ?? $mvow_item['left'], $mvow_item['left'] ) ); ?>">
						<span class="mvow-max" aria-hidden="true">
							<?php
							/* translators: %d: maximum quantity */
							echo esc_html( sprintf( __( 'maximum %d', 'wp-order-withdrawal' ), $mvow_item['left'] ) );
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</fieldset>
	<?php else : ?>
		<p class="form-row form-row-wide mvow-partial">
			<label for="mvow_note"><?php esc_html_e( 'List the items and quantities (only for a partial withdrawal)', 'wp-order-withdrawal' ); ?></label>
			<textarea class="input-text" id="mvow_note" name="mvow_note" rows="4" maxlength="500"<?php echo in_array( 'mvow_note', $errors, true ) ? ' aria-invalid="true"' : ''; ?>><?php echo esc_textarea( $values['note'] ); ?></textarea>
		</p>
	<?php endif; ?>

	<p class="mvow-actions">
		<?php if ( $two_steps ) : ?>
			<button type="submit" class="button <?php echo esc_attr( $mvow_button ); ?>" name="mvow_step" value="review"><?php esc_html_e( 'Continue', 'wp-order-withdrawal' ); ?></button>
		<?php else : ?>
			<button type="submit" class="button <?php echo esc_attr( $mvow_button ); ?>" name="mvow_step" value="confirm"><?php esc_html_e( 'Confirm withdrawal', 'wp-order-withdrawal' ); ?></button>
		<?php endif; ?>
	</p>
</form>
