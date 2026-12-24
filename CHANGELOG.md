# Changelog

Tutte le modifiche rilevanti del plugin. Formato basato su [Keep a Changelog](https://keepachangelog.com/it/1.1.0/), versioni [SemVer](https://semver.org/lang/it/).
Le note di ogni versione diventano il testo della release su GitHub e di "Visualizza i dettagli" in WordPress.

## [0.1.5] - 2026-12-24

### Changed
- Manuale PDF aggiornato: schermate dell'ultima versione, ora con il fuso orario e pagina dedicata al telefono.

## [0.1.4] - 2026-12-24

### Changed
- Recesso parziale da telefono: articolo, quantità e massimo stanno sulla stessa riga.

## [0.1.3] - 2026-12-24

### Fixed
- I pulsanti del form prendono lo stile anche nei temi a blocchi, come Twenty Twenty-Five.

## [0.1.2] - 2026-12-24

### Fixed
- Data e ora di ricevute, esito e pannello indicano sempre il fuso orario: con il sito impostato su UTC l'ora poteva sembrare sbagliata.

## [0.1.1] - 2026-12-24

### Added
- Manuale PDF per il negozio, con link dalla pagina Recessi e dalla schermata Plugin.

### Changed
- Gli ordini in attesa di pagamento non hanno più il pulsante di recesso: si possono annullare.

### Fixed
- Spazio tra i campi del form con i temi che lo azzerano.

## [0.1.0] - 2026-12-24

Prima versione di prova, per siti di staging.

### Added
- Recesso dall'area account: pulsante "Recedere dal contratto qui" nell'elenco e nel dettaglio dell'ordine, voce di menu, form precompilato, recesso completo o parziale con scelta di articoli e quantità.
- Pagina pubblica per gli ospiti, con form da compilare a mano.
- Riepilogo e "Conferma recesso" prima dell'invio (opzione, attiva di default).
- Ricevuta al cliente con contenuto, data e ora; avviso al negozio; email di conferma e di rifiuto.
- Pannello "Recessi" sotto WooCommerce: elenco, filtri, ricerca, conferma, rifiuto con motivo, reinvio della ricevuta. Riquadro nella pagina dell'ordine.
- Impostazioni: pagina per gli ospiti, doppio passaggio, giorni, richieste tardive, stato dell'ordine dopo la richiesta.
- Esportazione e cancellazione dei dati personali con gli strumenti di WordPress.
- Traduzione italiana (.po e .mo).
- Aggiornamenti automatici dalle release di GitHub.
