<?php
// Solo per i test: la posta non parte, finisce in un'opzione. Con mvow_test_mail_fail l'invio fallisce.
add_filter(
	'pre_wp_mail',
	function ( $ignored, $atts ) {
		if ( get_option( 'mvow_test_mail_fail' ) ) {
			return false;
		}
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'mvow_test_mail', array( 'data' => wp_json_encode( $atts ) ) );
		return true;
	},
	10,
	2
);
