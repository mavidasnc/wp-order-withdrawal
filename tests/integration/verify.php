<?php
/**
 * Test con WordPress e WooCommerce veri: pagine richieste via HTTP, come farebbe un browser.
 * Uso: wp eval-file verify.php (solo nel sito usa e getta creato da up.sh).
 */

use Mavida\OrderWithdrawal\Emails;
use Mavida\OrderWithdrawal\Orders;
use Mavida\OrderWithdrawal\Request;

if ( 'http://localhost:8897' !== get_option( 'home' ) ) {
	exit( 1 ); // Mai fuori dal sito di prova.
}

$GLOBALS['mvow_t'] = array( 0, 0 );

function check( bool $ok, string $label ): void {
	++$GLOBALS['mvow_t'][ $ok ? 0 : 1 ];
	if ( ! $ok || getenv( 'VERBOSE' ) ) {
		echo $ok ? 'ok  ' : 'KO  ', $label, "\n";
	}
}

/** Prepara una richiesta cURL verso il contenitore web. */
function curl( string $path, ?array $post = null, int $user = 0, bool $follow = true ) {
	static $sessions = array();
	$cookies = array();
	if ( $user ) {
		$sessions[ $user ] ??= array(
			LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user, time() + 3600, 'logged_in', $token = WP_Session_Tokens::get_instance( $user )->create( time() + 3600 ) ),
			AUTH_COOKIE      => wp_generate_auth_cookie( $user, time() + 3600, 'auth', $token ),
		);
		foreach ( $sessions[ $user ] as $name => $value ) {
			$cookies[] = $name . '=' . rawurlencode( $value );
		}
	}
	$ch = curl_init( 'http://wp' . $path );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => array( 'Host: localhost:8897' ),
			CURLOPT_COOKIE         => implode( '; ', $cookies ),
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HEADER         => true,
			CURLOPT_TIMEOUT        => 60,
		)
	);
	if ( null !== $post ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, http_build_query( $post ) );
	}
	return $ch;
}

/** Esegue una richiesta: codice, corpo, intestazioni. */
function http( string $path, ?array $post = null, int $user = 0 ): array {
	$ch  = curl( $path, $post, $user );
	$raw = (string) curl_exec( $ch );
	$at  = curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
	wp_cache_flush();
	return array( curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ), substr( $raw, $at ), substr( $raw, 0, $at ) );
}

/** Campi di un form del plugin, come li invierebbe il browser. */
function fields( string $html, string $xpath = '//form[contains(@class,"mvow-form") or contains(@class,"mvow-review")]' ): array {
	$dom = new DOMDocument();
	@$dom->loadHTML( '<?xml encoding="utf-8">' . $html );
	$xp   = new DOMXPath( $dom );
	$form = $xp->query( $xpath )->item( 0 );
	$out  = array();
	if ( ! $form ) {
		return $out;
	}
	foreach ( $xp->query( './/input|.//textarea', $form ) as $el ) {
		$type = $el->getAttribute( 'type' );
		if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $el->hasAttribute( 'checked' ) ) {
			continue;
		}
		if ( 'submit' !== $type ) {
			$out[ $el->getAttribute( 'name' ) ] = 'textarea' === $el->nodeName ? $el->textContent : $el->getAttribute( 'value' );
		}
	}
	return $out;
}

function text( string $html ): string {
	$html = (string) preg_replace( '~<(script|style)\b.*?</\1>~is', '', $html );
	return html_entity_decode( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) ), ENT_QUOTES );
}

/** Solo la parte del plugin, per confrontare le risposte. */
function plugin_part( string $html ): string {
	return preg_match( '~<div class="mvow-done".*?</dl>\s*</div>~s', $html, $m ) ? text( $m[0] ) : '';
}

function count_requests(): int {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type='mvow_withdrawal'" );
}

function last_request(): ?Request {
	global $wpdb;
	wp_cache_flush();
	return Request::get( (int) $wpdb->get_var( "SELECT MAX(ID) FROM $wpdb->posts WHERE post_type='mvow_withdrawal'" ) );
}

/** Email inviate dall'ultima chiamata. */
function mails(): array {
	global $wpdb;
	$rows = $wpdb->get_col( 'SELECT data FROM wp_mvow_test_mail ORDER BY id' );
	$wpdb->query( 'DELETE FROM wp_mvow_test_mail' );
	return array_map( static fn( $row ) => json_decode( $row, true ), $rows );
}

function to( array $mails, string $address ): array {
	return array_values( array_filter( $mails, static fn( $mail ) => in_array( $address, (array) $mail['to'], true ) ) );
}

function reset_limits(): void {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->prefix}wc_rate_limits" );
	WC_Cache_Helper::invalidate_cache_group( 'wc_rate_limit' );
	wp_cache_flush();
}

function customer( string $login ): int {
	$user = get_user_by( 'login', $login );
	return $user ? $user->ID : wc_create_new_customer( "$login@example.com", $login, 'prova' );
}

function product( string $name ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_regular_price( '50' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 100 );
	return $product->save();
}

function order( int $user, array $lines, string $status = 'completed', int $days_ago = 1 ): WC_Order {
	$order = wc_create_order( array( 'customer_id' => $user ) );
	foreach ( $lines as $product => $qty ) {
		$order->add_product( wc_get_product( $product ), $qty );
	}
	$order->set_address(
		array(
			'first_name' => 'Anna',
			'last_name'  => 'Bianchi',
			'email'      => $user ? get_userdata( $user )->user_email : 'ospite@example.com',
			'country'    => 'IT',
		)
	);
	$order->calculate_totals();
	$order->set_status( $status );
	$order->save();
	$order->set_date_created( time() - $days_ago * DAY_IN_SECONDS );
	if ( 'completed' === $status ) {
		$order->set_date_completed( time() - $days_ago * DAY_IN_SECONDS );
	}
	$order->save();
	mails(); // Le email di WooCommerce per il nuovo ordine non interessano.
	return wc_get_order( $order->get_id() );
}

add_filter( 'woocommerce_email_enabled_customer_completed_order', '__return_false' );
foreach ( array( 'mvow_two_steps' => 'yes', 'mvow_days' => 14, 'mvow_accept_late' => 'yes', 'mvow_order_status' => '', 'mvow_test_mail_fail' => '' ) as $name => $value ) {
	update_option( $name, $value );
}
update_option( 'date_format', 'd/m/Y' );
wp_update_post( array( 'ID' => wc_get_page_id( 'mvow_withdrawal' ), 'post_status' => 'publish' ) );
flush_rewrite_rules();

$anna    = customer( 'anna' );
$bruno   = customer( 'bruno' );
$admin   = 1;
$helmet  = product( 'Casco "Città" d\'epoca' );
$gloves  = product( 'Guanti <b>neri</b>' );
$account = (string) wp_parse_url( wc_get_page_permalink( 'myaccount' ), PHP_URL_PATH );
$guest   = (string) wp_parse_url( get_permalink( wc_get_page_id( 'mvow_withdrawal' ) ), PHP_URL_PATH );
$form    = static fn( WC_Order $order ): string => $account . 'recesso/' . $order->get_id() . '/';
check( 'Recesso dal contratto' === get_the_title( wc_get_page_id( 'mvow_withdrawal' ) ), 'titolo italiano della pagina ospiti' );
mails();
reset_limits();
$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->posts} SET post_date_gmt = '2020-01-01 00:00:00' WHERE post_type = 'mvow_withdrawal'" );

/* ---------- Cliente connesso ---------- */
$order = order( $anna, array( $helmet => 3, $gloves => 2 ) );
$list  = http( $account . 'orders/', null, $anna );
check( str_contains( $list[1], $form( $order ) ), 'pulsante nell\'elenco ordini' );
check( 1 === substr_count( http( $account . 'view-order/' . $order->get_id() . '/', null, $anna )[1], 'recesso/' . $order->get_id() ), 'pulsante una sola volta nel dettaglio' );
check( str_contains( $list[1], $account . 'recesso/"' ), 'voce di menu' );
$thanks = http( (string) wp_parse_url( $order->get_checkout_order_received_url(), PHP_URL_PATH ) . '?key=' . $order->get_order_key(), null, $anna );
check( 200 === $thanks[0] && ! str_contains( $thanks[1], 'recesso/' . $order->get_id() ), 'nessun pulsante nella pagina grazie' );

$page = http( $form( $order ), null, $anna );
$f    = fields( $page[1] );
check( 'Anna' === ( $f['mvow_first_name'] ?? '' ) && 'anna@example.com' === $f['mvow_email'], 'form precompilato' );
check( str_contains( strtolower( $page[2] ), 'no-store' ), 'pagina mai in cache' );
check( str_contains( $page[1], 'Guanti &lt;b&gt;neri' ) || ! str_contains( $page[1], 'Guanti <b>neri</b>' ), 'nome articolo protetto' );

$foreign = http( $form( $order ), null, $bruno );
$missing = http( $account . 'recesso/99999999/', null, $bruno );
$body    = static fn( array $r ): string => preg_match( '~woocommerce-MyAccount-content.*~s', $r[1], $m ) ? substr( text( '<p ' . $m[0] ), 0, 200 ) : 'x';
check( $body( $foreign ) === $body( $missing ) && ! str_contains( $foreign[1], 'mvow-form' ), 'ordine altrui e inesistente: stessa risposta' );
$before = count_requests();
http( $form( $order ), array( 'mvow_step' => 'confirm' ) + $f, $bruno );
check( count_requests() === $before, 'conferma su ordine altrui rifiutata' );
check( str_contains( text( http( $form( $order ) )[1] ), 'Password' ), 'non connesso: solo il login' );

$ids     = array_keys( $order->get_items() );
$partial = array(
	'mvow_type'               => 'partial',
	"mvow_item[{$ids[0]}]"    => '1',
	"mvow_qty[{$ids[0]}]"     => '1',
	'mvow_first_name'         => 'Ann\'à \\ "B" [gallery]',
	'mvow_last_name'          => '<script>alert(1)</script>"><img src=x onerror=alert(2)>',
) + $f;
unset( $partial[ "mvow_item[{$ids[1]}]" ] );
/** http_build_query vuole array annidati. */
$nest = static function ( array $flat ): array {
	parse_str( http_build_query( $flat ), $out );
	return $out;
};
$review = http( $form( $order ), $nest( array( 'mvow_step' => 'review' ) + $partial ), $anna );
check( str_contains( $review[1], 'mvow-review' ) && count_requests() === $before && array() === mails(), 'il riepilogo non salva e non invia' );
check( ! str_contains( $review[1], '<script>alert' ) && ! str_contains( $review[1], '<img src=x' ), 'riepilogo senza codice attivo' );
$rf   = fields( $review[1] );
$edit = http( $form( $order ), $nest( array( 'mvow_step' => 'edit' ) + $rf ), $anna );
check( fields( $edit[1] )['mvow_first_name'] === $rf['mvow_first_name'] && isset( fields( $edit[1] )[ "mvow_item[{$ids[0]}]" ] ), 'Modifica conserva i dati' );

// Dieci conferme uguali e contemporanee.
$multi = curl_multi_init();
$all   = array();
for ( $i = 0; $i < 10; $i++ ) {
	$all[] = $ch = curl( $form( $order ), $nest( array( 'mvow_step' => 'confirm' ) + $rf ), $anna );
	curl_multi_add_handle( $multi, $ch );
}
do {
	curl_multi_exec( $multi, $running );
	curl_multi_select( $multi );
} while ( $running );
$done    = array_map( 'curl_multi_getcontent', $all );
$request = last_request();
$sent    = mails();
check( count_requests() === $before + 1, 'dieci conferme insieme: una richiesta (' . ( count_requests() - $before ) . ')' );
check( 1 === count( to( $sent, 'anna@example.com' ) ) && 1 === count( to( $sent, 'negozio@example.com' ) ), 'una ricevuta e un avviso (' . count( $sent ) . ')' );
check( 10 === count( array_filter( $done, static fn( $html ) => str_contains( $html, 'mvow-done' ) ) ), 'tutte vedono l\'esito' );
check( "Ann'à \\ \"B\" (gallery)" === $request->first_name(), 'accenti, barre e shortcode: ' . $request->first_name() );
check( 'partial' === $request->type() && 1 === $request->items()[0]['qty'] && 1 === count( $request->items() ), 'recesso parziale di un pezzo' );
$receipt = to( $sent, 'anna@example.com' )[0]['message'] ?? '';
check( 1 === preg_match( '/ CES?T$/', $request->date() ), 'ora con il fuso: ' . $request->date() );
check( str_contains( text( $receipt ), $request->date() ) && str_contains( text( $receipt ), 'Casco "Città"' ), 'ricevuta con data, ora e articoli' );
$raw = implode( '', array_column( $sent, 'message' ) );
check( ! str_contains( $raw, '<script>alert' ) && ! str_contains( $raw, '<img src=x' ), 'email senza codice attivo' );
$heads = wp_json_encode( array_map( static fn( $mail ) => array( $mail['subject'], $mail['headers'] ), $sent ) );
check( ! str_contains( $heads, 'onerror' ) && ! str_contains( $heads, 'gallery' ), 'nessun dato del cliente nelle intestazioni' );
$order = wc_get_order( $order->get_id() );
check( 'completed' === $order->get_status(), 'stato ordine invariato' );
check( ! str_contains( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) ), 'gallery' ), 'note ordine senza dati del cliente' );
check( 2 === Orders::items_left( $order )[ $ids[0] ]['left'], 'residuo 2 dopo il recesso di 1' );

// Rimborso dello stesso pezzo, poi rimborso estraneo e nuovo recesso.
$refund = static function ( int $qty ) use ( $order, $ids ): void {
	wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 50 * $qty, 'line_items' => array( $ids[0] => array( 'qty' => $qty, 'refund_total' => 50 * $qty ) ) ) );
	wp_cache_flush();
	mails();
};
$refund( 1 );
check( 2 === Orders::items_left( wc_get_order( $order->get_id() ) )[ $ids[0] ]['left'], 'il rimborso dello stesso pezzo non si conta due volte' );
$refund( 1 );
check( 1 === Orders::items_left( wc_get_order( $order->get_id() ) )[ $ids[0] ]['left'], 'il rimborso estraneo riduce il residuo' );

// Dati manipolati.
$fresh  = fields( http( $form( $order ), null, $anna )[1] );
$before = count_requests();
$try    = static function ( array $change ) use ( $fresh, $form, $order, $anna, $nest ): string {
	return http( $form( $order ), $nest( array( 'mvow_step' => 'confirm', 'mvow_type' => 'partial' ) + $change + $fresh ), $anna )[1];
};
$try( array( "mvow_item[{$ids[0]}]" => 1, "mvow_qty[{$ids[0]}]" => 99 ) );
$try( array( "mvow_item[{$ids[0]}]" => 1, "mvow_qty[{$ids[0]}]" => 0 ) );
$try( array( "mvow_item[{$ids[0]}]" => 1, "mvow_qty[{$ids[0]}]" => -1 ) );
$try( array( 'mvow_item[123456]' => 1, 'mvow_qty[123456]' => 1 ) );
$none = $try( array() );
$bad  = $try( array( 'mvow_nonce' => 'sbagliato', "mvow_item[{$ids[0]}]" => 1, "mvow_qty[{$ids[0]}]" => 1, 'mvow_first_name' => 'Conservato' ) );
check( count_requests() === $before && array() === mails(), 'quantità, righe e nonce manipolati: nessun salvataggio' );
check( str_contains( $none, 'mvow-form' ), 'parziale senza articoli: si torna al form' );
check( 'Conservato' === ( fields( $bad )['mvow_first_name'] ?? '' ) && 'sbagliato' !== fields( $bad )['mvow_nonce'], 'nonce scaduto: dati conservati e nonce nuovo' );

// Recesso completo del residuo, poi l'ordine si chiude.
$r2 = fields( http( $form( $order ), $nest( array( 'mvow_step' => 'review', 'mvow_type' => 'full' ) + $fresh ), $anna )[1] );
http( $form( $order ), $nest( array( 'mvow_step' => 'confirm' ) + $r2 ), $anna );
check( count_requests() === $before + 1 && array() === Orders::items_left( wc_get_order( $order->get_id() ) ), 'secondo recesso: residuo esaurito' );
check( ! str_contains( http( $account . 'orders/', null, $anna )[1], $form( $order ) ), 'pulsante sparito a residuo esaurito' );
mails();

/* ---------- Opzioni e termini ---------- */
$late = order( $anna, array( $helmet => 1 ), 'completed', 40 );
check( Orders::is_open( $late ) && Orders::is_late( $late ), 'tardivo accettato con opzione attiva' );
update_option( 'mvow_accept_late', 'no' );
$closed = http( $form( $late ), null, $anna );
check( ! str_contains( $closed[1], 'mvow-form' ) && str_contains( $closed[1], $guest ), 'tardivi spenti: niente form, link al modulo a mano' );
update_option( 'mvow_accept_late', 'yes' );
$shipped = order( $anna, array( $helmet => 1 ), 'on-hold', 40 );
check( ! Orders::is_late( $shipped ) && Orders::is_open( $shipped ), 'senza data di completamento il termine non parte' );
check( ! Orders::is_open( order( $anna, array( $helmet => 1 ), 'on-hold', 400 ) ), 'pulsante assente dopo 12 mesi' );
foreach ( array( 'pending', 'cancelled', 'failed', 'refunded' ) as $status ) {
	check( ! Orders::is_open( order( $anna, array( $helmet => 1 ), $status ) ), "ordine $status non recedibile" );
}

update_option( 'mvow_two_steps', 'no' );
update_option( 'mvow_order_status', 'on-hold' );
$stock  = wc_get_product( $helmet )->get_stock_quantity();
$direct = http( $form( $late ), null, $anna );
check( str_contains( $direct[1], 'value="confirm"' ) && ! str_contains( $direct[1], 'value="review"' ), 'un solo passaggio: conferma diretta' );
mails();
$before = count_requests();
http( $form( $late ), $nest( array( 'mvow_step' => 'confirm' ) + fields( $direct[1] ) ), $anna );
$request = last_request();
wp_cache_flush();
check( count_requests() === $before + 1 && 'full' === $request->type() && $request->is_late(), 'recesso completo in un passaggio, segnato fuori termine' );
check( 'on-hold' === wc_get_order( $late->get_id() )->get_status(), 'cambio di stato con opzione attiva' );
check( str_contains( text( to( mails(), 'negozio@example.com' )[0]['message'] ?? '' ), 'termine' ) || 'it_IT' !== get_locale(), 'avviso fuori termine al negozio' );
check( wc_get_product( $helmet )->get_stock_quantity() === $stock, 'scorte invariate' );
check( str_contains( http( $guest )[1], 'mvow_email2' ), 'ospite con un passaggio: ripeti email' );
update_option( 'mvow_two_steps', 'yes' );
update_option( 'mvow_order_status', '' );

/* ---------- Ospite ---------- */
$theirs = order( 0, array( $helmet => 2 ), 'completed', 2 );
$blank  = http( $guest );
$gf     = fields( $blank[1] );
check( $gf && ! array_filter( array_diff_key( $gf, array( 'mvow_type' => 1 ) ) ), 'form ospite vuoto' );
check( ! str_contains( $blank[1], 'mvow_nonce' ) && ! str_contains( $blank[1], 'mvow_token' ), 'nessun codice nel form: può stare in cache' );
$mine = fields( http( $guest, null, $anna )[1] );
check( '' === $mine['mvow_email'] && '' === $mine['mvow_first_name'], 'nessun dato dell\'account nel form ospite' );
$data = array( 'mvow_first_name' => 'Ugo', 'mvow_last_name' => 'Neri', 'mvow_type' => 'partial', 'mvow_note' => "1 casco\n[gallery] <b>x</b>" ) + $gf;
$send = static function ( array $change, int $user = 0 ) use ( $data, $guest ): array {
	reset_limits();
	$review = http( $guest, array( 'mvow_step' => 'review' ) + $change + $data, $user );
	return http( $guest, array( 'mvow_step' => 'confirm' ) + fields( $review[1] ), $user );
};
$cases  = array(
	'giusto'      => array( 'mvow_order_number' => '#' . $theirs->get_order_number(), 'mvow_email' => 'OSPITE@example.com' ),
	'altra email' => array( 'mvow_order_number' => $theirs->get_order_number(), 'mvow_email' => 'altro@example.com' ),
	'inesistente' => array( 'mvow_order_number' => '88888888', 'mvow_email' => 'terzo@example.com' ),
);
$parts  = array();
$notes  = array();
$linked = array();
foreach ( $cases as $name => $case ) {
	$r              = $send( $case );
	$request        = last_request();
	$linked[ $name ] = $request->order_id();
	$strip          = static fn( string $t ): string => str_ireplace( array( ltrim( $case['mvow_order_number'], '#' ), '#', $case['mvow_email'], $request->date() ), '', $t );
	$parts[ $name ] = $r[0] . $strip( plugin_part( $r[1] ) );
	$notes[ $name ] = $strip( text( to( mails(), $case['mvow_email'] )[0]['message'] ?? 'nessuna' ) );
}
check( 1 === count( array_unique( $parts ) ) && strlen( $parts['giusto'] ) > 40, 'ospite: stessa risposta in ogni caso' );
check( 1 === count( array_unique( $notes ) ) && 'nessuna' !== $notes['giusto'], 'ospite: stessa ricevuta in ogni caso' );
check( $theirs->get_id() === $linked['giusto'] && 0 === $linked['altra email'] && 0 === $linked['inesistente'], 'collegato solo se numero ed email corrispondono' );
check( $request->needs_review() && 0 === $request->user_id() && "1 casco\n(gallery) x" === $request->note(), 'da verificare, testo pulito: ' . wp_json_encode( $request->note() ) );
$theirs = wc_get_order( $theirs->get_id() );
check( 2 === current( Orders::items_left( $theirs ) )['left'] && 'completed' === $theirs->get_status(), 'l\'ospite non consuma quantità e non cambia l\'ordine' );

$before = count_requests();
$again  = http( $guest, array( 'mvow_step' => 'confirm' ) + $cases['inesistente'] + $data );
check( count_requests() === $before && str_contains( $again[1], 'mvow-done' ) && array() === mails(), 'stesso invio ripetuto: già inviato, anche entro 30 secondi' );
$r = http( $guest, array( 'mvow_step' => 'confirm', 'mvow_order_number' => '5', 'mvow_email' => 'x1@example.com' ) + $data );
check( count_requests() === $before && ! str_contains( $r[1], 'mvow-done' ), 'meno di 30 secondi: fermato' );
$send( array( 'mvow_order_number' => '1', 'mvow_email' => 'x2@example.com' ), $anna );
check( 'guest' === last_request()->source() && 0 === last_request()->user_id(), 'connesso sul form a mano: resta ospite' );
for ( $i = 0; $i < 5; $i++ ) {
	$send( array( 'mvow_order_number' => "70$i", 'mvow_email' => 'molti@example.com' ) );
}
$before = count_requests();
$sixth  = $send( array( 'mvow_order_number' => '705', 'mvow_email' => 'molti@example.com' ) );
check( count_requests() === $before && ! str_contains( $sixth[1], 'mvow-done' ), 'sesta richiesta del giorno fermata' );
foreach ( array(
	'campo trappola'  => array( 'mvow_website' => 'x' ),
	'link nel testo'  => array( 'mvow_note' => 'vedi https://spam.example' ),
	'email sbagliata' => array( 'mvow_email' => 'non-valida' ),
	'testo mancante'  => array( 'mvow_note' => '' ),
	'testo lungo'     => array( 'mvow_note' => str_repeat( 'a', 501 ) ),
) as $name => $change ) {
	reset_limits();
	$r = http( $guest, array( 'mvow_step' => 'confirm' ) + $change + array( 'mvow_order_number' => '9', 'mvow_email' => 'y@example.com' ) + $data );
	check( count_requests() === $before && str_contains( $r[1], 'mvow-form' ) && str_contains( $r[1], 'woocommerce-error' ) || str_contains( $r[1], 'is-error' ), "ospite, $name: errore visibile e nessun salvataggio" );
}
mails();

/* ---------- Posta non partita ---------- */
update_option( 'mvow_test_mail_fail', 1 );
$fail = $send( array( 'mvow_order_number' => '404', 'mvow_email' => 'fail@example.com' ) );
update_option( 'mvow_test_mail_fail', '' );
$request = last_request();
check( 'fail@example.com' === $request->email() && ! $request->receipt_sent() && str_contains( $fail[1], 'mvow-done' ), 'posta non partita: richiesta salvata' );

/* ---------- Pannello ---------- */
$detail = '/wp-admin/admin.php?page=mvow-requests&request=';
$act    = static function ( string $action, Request $request, array $extra = array(), int $user = 1, bool $nonce = true ) use ( $detail ): array {
	$f = fields( http( $detail . $request->id(), null, 1 )[1], "//form[.//input[@value='mvow_$action']]" );
	if ( ! $nonce ) {
		unset( $f['_wpnonce'] );
	}
	return http( '/wp-admin/admin-post.php', $extra + $f + array( 'action' => "mvow_$action", 'request_id' => $request->id() ), $user );
};
$listing = http( '/wp-admin/admin.php?page=mvow-requests', null, $admin );
check( 200 === $listing[0] && str_contains( $listing[1], 'molti@example.com' ), 'elenco nel pannello' );
$xss = Request::for_order( $order->get_id() )[0];
$one = http( $detail . $xss->id(), null, $admin );
check( str_contains( $one[1], 'Ann&#039;à' ) && ! str_contains( $one[1] . $listing[1], '<script>alert(1)' ) && ! str_contains( $one[1] . $listing[1], '<img src=x' ), 'pannello senza codice attivo' );
check( str_contains( http( '/wp-admin/admin.php?page=mvow-requests&s=88888888', null, $admin )[1], 'terzo@example.com' ), 'ricerca per numero' );
$edit_url = str_replace( 'http://localhost:8897', '', $order->get_edit_order_url() );
check( str_contains( http( $edit_url, null, $admin )[1], 'request=' . $xss->id() ), 'riquadro nella pagina dell\'ordine' );
check( str_contains( http( '/wp-admin/admin.php?page=wc-settings&tab=advanced&section=mvow', null, $admin )[1], 'mvow_days' ), 'pagina impostazioni' );
check( 200 !== http( '/wp-admin/admin.php?page=mvow-requests', null, $anna )[0], 'pannello chiuso ai clienti' );

mails();
$act( 'resend', $request );
check( 1 === count( to( mails(), 'fail@example.com' ) ) && last_request()->receipt_sent(), 'reinvio della ricevuta' );
$status = static fn( Request $r ): string => (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT post_status FROM {$GLOBALS['wpdb']->posts} WHERE ID = %d", $r->id() ) );
$act( 'confirm', $xss, array(), $admin, false );
$act( 'confirm', $xss, array(), $anna );
$act( 'confirm', $xss, array( '_wpnonce' => fields( http( $detail . $request->id(), null, 1 )[1], "//form[.//input[@value='mvow_confirm']]" )['_wpnonce'] ) );
check( Request::RECEIVED === $status( $xss ), 'senza nonce, da cliente o con nonce di un\'altra richiesta: nessun cambio' );
$act( 'confirm', $xss );
$m = mails();
check( Request::CONFIRMED === $status( $xss ) && 1 === count( to( $m, 'anna@example.com' ) ), 'conferma con email al cliente' );
$act( 'reject', $xss, array( 'reason' => 'no' ) );
check( Request::CONFIRMED === $status( $xss ) && array() === mails(), 'richiesta già gestita: non cambia' );
$act( 'reject', $request, array( 'reason' => '  ' ) );
check( Request::RECEIVED === $status( $request ), 'rifiuto senza motivo: non parte' );
$act( 'reject', $request, array( 'reason' => 'Articolo <b>usato</b> [gallery]' ) );
$m = mails();
check( Request::REJECTED === $status( $request ) && str_contains( text( $m[0]['message'] ?? '' ), 'Articolo usato (gallery)' ), 'rifiuto con motivo nell\'email' );
$act( 'delete', $request );
check( Request::REJECTED === $status( $request ), 'eliminazione senza casella: non parte' );
$act( 'delete', $request, array( 'confirm_delete' => 1 ) );
check( '' === $status( $request ), 'eliminazione di una richiesta senza ordine' );
http( '/wp-admin/admin-post.php', array( 'action' => 'mvow_delete', 'request_id' => $xss->id(), 'confirm_delete' => 1 ), $admin );
check( ! $xss->delete() && Request::CONFIRMED === $status( $xss ), 'una richiesta con ordine non si elimina' );

// Un rifiuto libera le quantità.
$again = order( $anna, array( $gloves => 1 ) );
http( $form( $again ), $nest( array( 'mvow_step' => 'confirm' ) + fields( http( $form( $again ), null, $anna )[1] ) ), $anna );
$request = last_request();
check( ! Orders::is_open( wc_get_order( $again->get_id() ) ), 'tutto recesso: ordine chiuso' );
$act( 'reject', $request, array( 'reason' => 'prova' ) );
wp_cache_flush();
check( Orders::is_open( wc_get_order( $again->get_id() ) ), 'dopo il rifiuto l\'ordine si riapre' );

/* ---------- Email, privacy, impostazioni ---------- */
$before = count_requests();
foreach ( array( 'MVOW_Receipt', 'MVOW_New_Request', 'MVOW_Confirmed', 'MVOW_Rejected' ) as $key ) {
	$email = Emails::preview( WC()->mailer()->get_emails()[ $key ] );
	check( strlen( text( $email->get_content_html() ) ) > 60 && strlen( trim( $email->get_content_plain() ) ) > 60, "anteprima $key" );
}
check( count_requests() === $before, 'le anteprime non scrivono' );
$receipt = WC()->mailer()->get_emails()['MVOW_Receipt'];
$receipt->enabled = 'no';
check( $receipt->is_enabled(), 'la ricevuta non si può spegnere' );

$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
$find      = static fn( array $list ): callable => current( array_filter( $list, static fn( $e, $k ) => str_contains( $k . wp_json_encode( $e['callback'] ), 'mvow' ) || str_contains( wp_json_encode( $e['callback'] ), 'OrderWithdrawal' ), ARRAY_FILTER_USE_BOTH ) )['callback'];
check( str_contains( wp_json_encode( $find( $exporters )( 'terzo@example.com', 1 ) ), '88888888' ), 'esportazione dei dati' );
update_option( 'woocommerce_erasure_request_removes_order_data', 'no' );
$find( $erasers )( 'terzo@example.com', 1 );
check( 1 === count( Request::find_by_email( 'terzo@example.com', 5, 0 ) ), 'cancellazione: conservata se WooCommerce conserva gli ordini' );
update_option( 'woocommerce_erasure_request_removes_order_data', 'yes' );
$find( $erasers )( 'terzo@example.com', 1 );
wp_cache_flush();
check( array() === Request::find_by_email( 'terzo@example.com', 5, 0 ), 'cancellazione: dati tolti' );
update_option( 'woocommerce_erasure_request_removes_order_data', 'no' );
update_option( 'mvow_days', 3 );
check( 14 === Mavida\OrderWithdrawal\Settings::days(), 'mai meno di 14 giorni' );
update_option( 'mvow_days', 14 );

$theirs->delete( true );
wp_cache_flush();
$orphan = Request::get( (int) $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type='mvow_withdrawal' AND post_parent=" . $theirs->get_id() . ' LIMIT 1' ) ?: (int) $GLOBALS['wpdb']->get_var( "SELECT MAX(ID) FROM {$GLOBALS['wpdb']->posts} WHERE post_type='mvow_withdrawal' AND post_parent=" . (int) $linked['giusto'] ) );
check( null !== $orphan && null === $orphan->order() && 200 === http( $detail . $orphan->id(), null, $admin )[0], 'ordine eliminato: la richiesta resta' );

[ $good, $bad ] = $GLOBALS['mvow_t'];
echo "$good superati, $bad falliti\n";
exit( $bad ? 1 : 0 );
