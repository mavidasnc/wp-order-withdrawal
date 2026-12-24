# wp-order-withdrawal

Plugin WooCommerce per il recesso dagli ordini (art. 54-bis Codice del consumo). PHP 8.3+, WordPress 7.1+, WooCommerce 11.4+, HPOS e archivio classico. Repository pubblico: nessun nome, dato o schermata di clienti.

## Regole
- Codice in inglese, commenti e PHPDoc in italiano (PHPDoc su ogni classe e metodo). WPCS: tab, spazi nelle parentesi, Yoda, escape in uscita. Classi PascalCase in `src/` (PSR-4 `Mavida\OrderWithdrawal\`), metodi e variabili `snake_case`. `declare( strict_types=1 );` in ogni file di `src/`; ogni file (tranne `src/Support/`) inizia con `defined( 'ABSPATH' ) || exit;`.
- Stringhe sorgente in inglese, text domain `wp-order-withdrawal` scritto per esteso; commento `translators:` se ci sono segnaposto. Mai `__()` prima di `init`.
- Nessun codice copiato da altri plugin o da WooCommerce. Niente JavaScript obbligatorio, niente AJAX/REST pubblici.
- Prefissi: `mvow_` (opzioni, hook, azioni, campi), `_mvow_` (meta), `.mvow-` (CSS).

## Sicurezza (vincolante)
- Dati del cliente: testo semplice, puliti in ingresso con `Form::clean()` (`sanitize_text_field`/`sanitize_textarea_field` + `Rules::neutralize_shortcodes()` + lunghezza massima), stampati SOLO con `esc_html`/`esc_attr`/`nl2br( esc_html() )` nel punto di stampa. Vietati `wp_kses*` e `phpcs:ignore` sull'escape.
- Nessun dato del cliente in: note d'ordine, titolo o contenuto dei post, oggetto/titolo/segnaposto/Reply-To delle email, URL, log.
- Permesso sull'ordine deciso solo da `Orders::get_for_customer()`. Ordine altrui, rimborso e ordine inesistente danno lo stesso messaggio.
- Articoli e quantità ricalcolati dal server a ogni passaggio, solo da `$order->get_items( 'line_item' )`. Oltre il residuo = errore, mai riduzione silenziosa.
- Ospite: stessa risposta in ogni caso. Nessun nonce bloccante, nessun token casuale nel form (può finire in cache). Mai mostrare dati presi dall'ordine o dall'account.
- IP e User-Agent non si salvano. IP solo da `REMOTE_ADDR`, come HMAC nella chiave del limite.
- Pannello: scritture solo via POST su `admin-post.php`, nonce `mvow_{azione}_{id}`, `current_user_can( 'edit_shop_orders' )`.

## Contratto tra le classi
Costanti: `MVOW_VERSION`, `MVOW_FILE`, `MVOW_PATH`, `MVOW_URL`. Ogni componente ha `public static function init(): void`, chiamato da `Plugin::init()` su `plugins_loaded`.

### `Support\Rules` (puro, senza WordPress)
- `quantity_left( int $ordered, int $refunded_now, array $requests ): int`: `$requests` = elenco cronologico di `array{refunded:int, qty:int}`.
- `deadline( ?int $completed, int $days, DateTimeZone $tz ): ?int`: fine dell'ultimo giorno utile, null se manca la data.
- `is_late( ?int $completed, int $days, int $now, DateTimeZone $tz ): bool`
- `is_button_expired( ?int $completed, int $created, int $days, int $now, DateTimeZone $tz ): bool`: 12 mesi dopo il termine, o dalla data dell'ordine se manca il completamento.
- `neutralize_shortcodes( string $text ): string`, `has_link( string $text ): bool`, `fingerprint( array $fields ): string` (sha256, 64 caratteri).

### `Settings`
`two_steps(): bool`, `days(): int` (minimo 14), `accept_late(): bool`, `order_status(): string` ('' = non modificare; senza prefisso `wc-`), `guest_page_url(): string` ('' se non pubblicata), `contact_email(): string` (mittente email WooCommerce).
Opzioni: `woocommerce_mvow_withdrawal_page_id` (si legge con `wc_get_page_id( 'mvow_withdrawal' )`), `mvow_two_steps`, `mvow_days`, `mvow_accept_late`, `mvow_order_status`. Scheda WooCommerce > Impostazioni > Avanzate, sezione `mvow`.

### `Orders`
- `get_for_customer( int $order_id ): ?WC_Order`: utente connesso + tipo `shop_order` + `current_user_can( 'view_order', $id )`.
- `find_for_guest( string $number, string $email ): ?WC_Order`: numero (senza `#` e spazi) ED email di fatturazione, senza distinzione di maiuscole; prima per ID, poi tra gli ultimi 50 ordini di quella email confrontando `get_order_number()`.
- `items_left( WC_Order $order ): array<int, array{name:string, ordered:int, refunded:int, left:int}>`: solo righe con `left > 0`. Contano le richieste `account` non rifiutate.
- `is_late( WC_Order $order ): bool`; `is_open( WC_Order $order ): bool`: stato non tra `pending`, `cancelled`, `refunded`, `failed`, `checkout-draft`, `trash`; pulsante non scaduto; tardivi accettati o non in ritardo; almeno un articolo residuo.

### `Request` (tipo di post privato `mvow_withdrawal`, `show_ui` false)
- Stati: `Request::RECEIVED` = `mvow-received`, `CONFIRMED` = `mvow-confirmed`, `REJECTED` = `mvow-rejected`. `Request::statuses(): array<string,string>` con etichette.
- `submit( array $data, string $key ): array{request:Request, duplicate:bool}|WP_Error`: `GET_LOCK`, ricerca doppione per `$key`, per `account` nuovo controllo dei residui, limiti per `guest`, salvataggio, rilascio del lock.
- `get( int $id ): ?Request`, `for_order( int $order_id ): Request[]` (dalla più vecchia), `find_by_email( string $email, int $limit, int $offset ): Request[]`.
- Istanza: `id(): int`, `status(): string`, `order_id(): int`, `order(): ?WC_Order`, `user_id(): int`, `source(): string` (`account`|`guest`), `first_name()`, `last_name()`, `email()`, `order_number()`, `type()` (`full`|`partial`), `items(): list<array{item_id:int,name:string,qty:int,refunded:int}>`, `note(): string`, `is_late(): bool`, `reason(): string`, `receipt_sent(): bool`, `date(): string` (data e ora nel fuso del sito, formati del sito), `needs_review(): bool` (ospite senza ordine).
- Modifiche: `set_status( string $status, string $reason = '' ): bool` (solo da RECEIVED), `set_receipt( bool $sent ): void`, `anonymize(): void`, `delete(): bool` (solo se senza ordine).
- Hook: `do_action( 'mvow_request_created', Request $request )` dopo il rilascio del lock; `do_action( 'mvow_request_status_changed', Request $request )`.

`$data` per `submit()`: `source`, `order_id`, `user_id`, `first_name`, `last_name`, `email`, `order_number`, `type`, `items` (item_id => qty, solo account), `note` (solo guest), `late`.

### `Emails`
Chiavi in `woocommerce_email_classes`: `MVOW_Receipt`, `MVOW_New_Request`, `MVOW_Confirmed`, `MVOW_Rejected` (id: `mvow_receipt`, `mvow_new_request`, `mvow_confirmed`, `mvow_rejected`). `Emails::send_receipt( Request $request ): bool` salva anche l'esito. Su `mvow_request_created`: ricevuta + avviso al negozio. Su `mvow_request_status_changed`: conferma o rifiuto.

### `Form`, `Account`, `Admin`, `Privacy`, `Updater`
- Endpoint account: chiave `mvow-withdraw`, slug `recesso`, valore = ID ordine. Shortcode `[mvow_withdrawal_form]` e `[mvow_withdrawal_link]`.
- `Form` gestisce il POST su `template_redirect` (campo `mvow_step`: `review`, `confirm`, `edit`) e disegna nella stessa risposta.
- Pannello: pagina `mvow-requests` sotto WooCommerce, dettaglio `&request=ID`.
- Classi CSS: `mvow-form`, `mvow-choice`, `mvow-items`, `mvow-summary`, `mvow-done`, `mvow-actions`, `mvow-trap`.
