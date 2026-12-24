# WP Order Withdrawal

Plugin WooCommerce per il recesso online dagli ordini, completo o parziale, per clienti registrati e ospiti (art. 54-bis del Codice del consumo). Autore: Mavida.

Il manuale illustrato per il negozio è in [docs/manuale.pdf](docs/manuale.pdf) e si apre anche dal pannello, in **WooCommerce > Recessi**.

## Requisiti

| | Minimo |
|---|---|
| PHP | 8.3 (provato anche con 8.4) |
| WordPress | 7.1 |
| WooCommerce | 11.4 |

Funziona con l'archivio ordini nuovo (HPOS) e con quello classico. Non dipende da altri plugin. Con il tema Blocksy usa colori e stili del tema; con gli altri temi usa quelli di WooCommerce.

## Installazione

1. Scarica lo zip dall'[ultima release](https://github.com/mavidasnc/wp-order-withdrawal/releases/latest) (non "Source code") e caricalo da **Plugin > Aggiungi nuovo**.
2. Attiva il plugin. Nasce in bozza la pagina "Recesso dal contratto", per gli ospiti.
3. Pubblica la pagina e metti il link in un menu del footer: chi non ha un account arriva da lì.
4. In **WooCommerce > Impostazioni > Avanzate > Recesso** controlla le opzioni.
5. In **WooCommerce > Impostazioni > Email** imposta il destinatario di "Nuova dichiarazione di recesso".

### Lista di controllo

- [ ] La pagina per gli ospiti è pubblicata e raggiungibile dal footer.
- [ ] In **Impostazioni > Generali** il fuso orario è quello del negozio (es. Roma), non UTC: da lì dipende l'ora delle ricevute.
- [ ] La funzione di recesso nativa di WooCommerce è spenta.
- [ ] La pagina per gli ospiti è esclusa dalla cache, se il sito ne usa una.
- [ ] Un recesso di prova da cliente e uno da ospite arrivano, con ricevuta ed email al negozio.
- [ ] Testi e condizioni di vendita sono stati approvati dal consulente del negozio. Il plugin non dà consigli legali.

## Impostazioni

| Opzione | Default | Note |
|---|---|---|
| Pagina per gli ospiti | creata all'attivazione | Contiene lo shortcode `[mvow_withdrawal_form]` |
| Doppio passaggio | attivo | La legge descrive compilazione e conferma come due momenti distinti |
| Giorni per il recesso | 14 | Contati da "Completato". Senza quella data il termine non parte |
| Richieste tardive | accettate | Se spente, l'account si chiude a fine termine; il form a mano accetta sempre e segnala |
| Stato dell'ordine dopo la richiesta | non modificare | Vale solo per i clienti che hanno fatto l'accesso |

Il pulsante sparisce dagli ordini 12 mesi dopo il termine. Lo shortcode `[mvow_withdrawal_link]` stampa il link di ingresso.

## Aggiornamenti e disinstallazione

Le nuove versioni compaiono nella schermata **Plugin** di WordPress. Disinstallando si tolgono solo le impostazioni: richieste e pagina restano, perché sono prove. La pagina va tolta a mano.

## Per chi sviluppa

```bash
composer install && npm ci
npm run build                         # Sass
composer lint; composer analyze; composer test
bash tests/integration/up.sh          # sito di prova su http://localhost:8897 (Docker), admin/admin
bash tests/integration/run.sh         # prove con WooCommerce vero, con entrambi gli archivi ordini
```

- **Versioni.** Il numero sta solo nell'header di `wp-order-withdrawal.php`. Ogni pull request che tocca il plugin deve alzarlo e aggiungere la sua sezione al `CHANGELOG.md`, altrimenti il controllo la ferma. All'unione su `main` la GitHub Action prova, costruisce lo zip e pubblica la release. Nessun tag a mano.
- **Traduzioni.** Stringhe sorgente in inglese. Dopo una modifica rigenera il `.pot` con `wp i18n make-pot` e completa `languages/wp-order-withdrawal-it_IT.po`; il `.mo` lo crea la build.
- **Manuale.** Testi in `docs/manuale/contenuto.html`, schermate in `docs/manuale/img/` prese dal sito di prova con dati finti. Il PDF va rigenerato quando cambiano le schermate.
- **Template.** Si sovrascrivono dal tema in `wp-order-withdrawal/` (`form.php`, `review.php`, `done.php`) e, per le email, in `woocommerce/emails/`.
- **Hook.** `mvow_request_created` e `mvow_request_status_changed`, con l'oggetto `Mavida\OrderWithdrawal\Request`.
- Regole di sicurezza e contratto tra le classi: [CLAUDE.md](CLAUDE.md).

## Licenza

GPL-2.0-or-later.
