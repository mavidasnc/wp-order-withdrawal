<?php
/**
 * Impostazioni del plugin e avvisi in bacheca.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Sezione "mvow" in WooCommerce > Impostazioni > Avanzate e lettura dei valori.
 */
class Settings {

	/**
	 * Identificativo della sezione.
	 */
	private const SECTION = 'mvow';

	/**
	 * Minimo di legge dei giorni per il recesso.
	 */
	private const MIN_DAYS = 14;

	/**
	 * Stati ordine che non si possono scegliere.
	 */
	private const EXCLUDED_STATUSES = array( 'pending', 'processing', 'completed', 'cancelled', 'refunded', 'failed', 'checkout-draft' );

	/**
	 * Registra gli hook.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'woocommerce_get_sections_advanced', array( self::class, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_advanced', array( self::class, 'fields' ), 10, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_mvow_days', array( self::class, 'sanitize_days' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_mvow_order_status', array( self::class, 'sanitize_status' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/**
	 * Indica se è attivo il doppio passaggio.
	 *
	 * @return bool
	 */
	public static function two_steps(): bool {
		return 'no' !== get_option( 'mvow_two_steps', 'yes' );
	}

	/**
	 * Giorni a disposizione per il recesso.
	 *
	 * @return int
	 */
	public static function days(): int {
		return max( self::MIN_DAYS, (int) get_option( 'mvow_days', self::MIN_DAYS ) );
	}

	/**
	 * Indica se si accettano le richieste tardive.
	 *
	 * @return bool
	 */
	public static function accept_late(): bool {
		return 'no' !== get_option( 'mvow_accept_late', 'yes' );
	}

	/**
	 * Stato da assegnare all'ordine dopo la richiesta.
	 *
	 * @return string Stato senza prefisso "wc-", '' per non modificarlo.
	 */
	public static function order_status(): string {
		return self::sanitize_status( get_option( 'mvow_order_status', '' ) );
	}

	/**
	 * Indirizzo della pagina per gli ospiti.
	 *
	 * @return string '' se la pagina non è pubblicata.
	 */
	public static function guest_page_url(): string {
		$page_id = (int) wc_get_page_id( 'mvow_withdrawal' );
		return $page_id > 0 && 'publish' === get_post_status( $page_id ) ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Indirizzo di contatto mostrato al cliente.
	 *
	 * @return string
	 */
	public static function contact_email(): string {
		return (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) );
	}

	/**
	 * Aggiunge la sezione alla scheda Avanzate.
	 *
	 * @param array<string, string> $sections Sezioni.
	 * @return array<string, string>
	 */
	public static function add_section( array $sections ): array {
		$sections[ self::SECTION ] = __( 'Withdrawals', 'wp-order-withdrawal' );
		return $sections;
	}

	/**
	 * Campi della sezione.
	 *
	 * @param array<int, array<string, mixed>> $settings Campi.
	 * @param string                           $section  Sezione corrente.
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		return array(
			array(
				'id'    => 'mvow_options',
				'type'  => 'title',
				'title' => __( 'Withdrawals', 'wp-order-withdrawal' ),
			),
			array(
				'id'    => 'woocommerce_mvow_withdrawal_page_id',
				'type'  => 'single_select_page',
				'title' => __( 'Page for guests', 'wp-order-withdrawal' ),
				'desc'  => __( 'Public page containing the [mvow_withdrawal_form] shortcode.', 'wp-order-withdrawal' ),
				'class' => 'wc-enhanced-select-nostd',
				'css'   => 'min-width:300px;',
			),
			array(
				'id'      => 'mvow_two_steps',
				'type'    => 'checkbox',
				'title'   => __( 'Two-step confirmation', 'wp-order-withdrawal' ),
				'desc'    => __( 'Show a summary to be confirmed before sending. Warning if you turn it off: the law describes filling in and confirming as two separate moments.', 'wp-order-withdrawal' ),
				'default' => 'yes',
			),
			array(
				'id'                => 'mvow_days',
				'type'              => 'number',
				'title'             => __( 'Days to withdraw', 'wp-order-withdrawal' ),
				'desc'              => __( 'Counted from order completion, minimum 14. If your shop marks orders Completed when they are shipped, add a margin.', 'wp-order-withdrawal' ),
				'default'           => (string) self::MIN_DAYS,
				'custom_attributes' => array(
					'min'  => (string) self::MIN_DAYS,
					'step' => '1',
				),
			),
			array(
				'id'      => 'mvow_accept_late',
				'type'    => 'checkbox',
				'title'   => __( 'Late requests', 'wp-order-withdrawal' ),
				'desc'    => __( 'Accept requests sent after the deadline. The manual form always accepts them and flags them.', 'wp-order-withdrawal' ),
				'default' => 'yes',
			),
			array(
				'id'      => 'mvow_order_status',
				'type'    => 'select',
				'title'   => __( 'Order status after a request', 'wp-order-withdrawal' ),
				'desc'    => __( 'Applied only to requests from logged in customers.', 'wp-order-withdrawal' ),
				'default' => '',
				'options' => array( '' => __( 'Do not change', 'wp-order-withdrawal' ) ) + self::allowed_statuses(),
			),
			array(
				'id'   => 'mvow_options',
				'type' => 'sectionend',
			),
		);
	}

	/**
	 * Impone il minimo di legge ai giorni salvati.
	 *
	 * @param mixed $value Valore inviato.
	 * @return int
	 */
	public static function sanitize_days( $value ): int {
		return max( self::MIN_DAYS, (int) $value );
	}

	/**
	 * Accetta solo uno stato dell'elenco consentito.
	 *
	 * @param mixed $value Valore.
	 * @return string
	 */
	public static function sanitize_status( $value ): string {
		$value = (string) $value;
		return '' !== $value && array_key_exists( $value, self::allowed_statuses() ) ? $value : '';
	}

	/**
	 * Stati ordine selezionabili, senza prefisso.
	 *
	 * @return array<string, string>
	 */
	private static function allowed_statuses(): array {
		$statuses = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug = str_starts_with( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			if ( ! in_array( $slug, self::EXCLUDED_STATUSES, true ) ) {
				$statuses[ $slug ] = $label;
			}
		}
		return $statuses;
	}

	/**
	 * Avvisi in bacheca nelle schermate WooCommerce e Plugin.
	 *
	 * @return void
	 */
	public static function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( 'plugins' !== $screen->id && ! str_starts_with( $screen->id, 'woocommerce_page_' ) && ! in_array( $screen->id, wc_get_screen_ids(), true ) ) {
			return;
		}

		if ( '' === self::guest_page_url() ) {
			$page_id = (int) wc_get_page_id( 'mvow_withdrawal' );
			$link    = $page_id > 0 ? (string) get_edit_post_link( $page_id, 'raw' ) : '';
			if ( '' === $link ) {
				$link = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=' . self::SECTION );
			}
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'The withdrawal page for guests is not published.', 'wp-order-withdrawal' ),
				esc_url( $link ),
				esc_html__( 'Edit page', 'wp-order-withdrawal' )
			);
		}

		if ( class_exists( FeaturesUtil::class ) && FeaturesUtil::feature_is_enabled( 'order_withdrawal' ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'The WooCommerce native withdrawal feature is enabled too: customers may see two withdrawal procedures.', 'wp-order-withdrawal' )
			);
		}
	}
}
