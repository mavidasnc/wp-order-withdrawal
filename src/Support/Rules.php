<?php
/**
 * Regole pure del recesso, senza dipendenze da WordPress.
 *
 * @package Mavida\OrderWithdrawal
 */

declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Quantità, termini e pulizia dei testi.
 */
final class Rules {

	/**
	 * Mesi dopo i quali il pulsante sparisce dagli ordini.
	 */
	private const BUTTON_MONTHS = 12;

	/**
	 * Quantità ancora recedibile di una riga d'ordine.
	 *
	 * Rimborsi e recessi possono riguardare gli stessi pezzi: ogni richiesta porta con sé quanti pezzi erano già
	 * rimborsati quando è stata inviata, così nessun pezzo si conta due volte.
	 *
	 * @param int                                $ordered      Quantità ordinata.
	 * @param int                                $refunded_now Quantità rimborsata oggi (positiva).
	 * @param list<array{refunded:int, qty:int}> $requests     Richieste valide, dalla più vecchia.
	 * @return int Quantità residua, mai negativa.
	 */
	public static function quantity_left( int $ordered, int $refunded_now, array $requests ): int {
		$used = 0;
		foreach ( $requests as $request ) {
			$used = max( $used, $request['refunded'] ) + $request['qty'];
		}
		return max( 0, $ordered - max( $used, $refunded_now ) );
	}

	/**
	 * Ultimo istante utile per il recesso: la fine dell'ultimo giorno, nel fuso del sito.
	 *
	 * @param int|null     $completed Data di completamento dell'ordine (timestamp) o null.
	 * @param int          $days      Giorni a disposizione.
	 * @param DateTimeZone $tz        Fuso del sito.
	 * @return int|null Timestamp, o null se il termine non è ancora partito.
	 */
	public static function deadline( ?int $completed, int $days, DateTimeZone $tz ): ?int {
		if ( null === $completed ) {
			return null;
		}
		return self::local_date( $completed, $tz )->modify( "+{$days} days" )->setTime( 23, 59, 59 )->getTimestamp();
	}

	/**
	 * Indica se il termine è passato.
	 *
	 * @param int|null     $completed Data di completamento o null.
	 * @param int          $days      Giorni a disposizione.
	 * @param int          $now       Adesso (timestamp).
	 * @param DateTimeZone $tz        Fuso del sito.
	 * @return bool
	 */
	public static function is_late( ?int $completed, int $days, int $now, DateTimeZone $tz ): bool {
		$deadline = self::deadline( $completed, $days, $tz );
		return null !== $deadline && $now > $deadline;
	}

	/**
	 * Indica se l'ordine è troppo vecchio per mostrare il pulsante.
	 *
	 * Senza data di completamento i mesi partono dalla data dell'ordine: serve solo a nascondere il pulsante.
	 *
	 * @param int|null     $completed Data di completamento o null.
	 * @param int          $created   Data dell'ordine (timestamp).
	 * @param int          $days      Giorni a disposizione.
	 * @param int          $now       Adesso (timestamp).
	 * @param DateTimeZone $tz        Fuso del sito.
	 * @return bool
	 */
	public static function is_button_expired( ?int $completed, int $created, int $days, int $now, DateTimeZone $tz ): bool {
		$start = self::deadline( $completed, $days, $tz ) ?? $created;
		return $now > self::local_date( $start, $tz )->modify( '+' . self::BUTTON_MONTHS . ' months' )->getTimestamp();
	}

	/**
	 * Rende innocui gli shortcode scritti nei campi, anche in forma codificata.
	 *
	 * @param string $text Testo già ripulito dai tag.
	 * @return string
	 */
	public static function neutralize_shortcodes( string $text ): string {
		$text = (string) preg_replace( '/&(?:amp;)*(?:#0*91|#x0*5b|lsqb|lbrack);?/i', '(', $text );
		$text = (string) preg_replace( '/&(?:amp;)*(?:#0*93|#x0*5d|rsqb|rbrack);?/i', ')', $text );
		return strtr(
			$text,
			array(
				'[' => '(',
				']' => ')',
			)
		);
	}

	/**
	 * Riconosce un link, per non far usare la ricevuta come mezzo di spam.
	 *
	 * @param string $text Testo da controllare.
	 * @return bool
	 */
	public static function has_link( string $text ): bool {
		return 1 === preg_match( '~://|\bwww\.~i', $text );
	}

	/**
	 * Impronta di una dichiarazione: due invii identici hanno la stessa.
	 *
	 * @param array<string, string> $fields Campi inviati.
	 * @return string 64 caratteri esadecimali.
	 */
	public static function fingerprint( array $fields ): string {
		ksort( $fields );
		$normalized = array_map( static fn( string $value ): string => mb_strtolower( trim( $value ) ), $fields );
		return hash( 'sha256', (string) json_encode( $normalized, JSON_INVALID_UTF8_SUBSTITUTE ) );
	}

	/**
	 * Converte un timestamp in data del sito.
	 *
	 * @param int          $timestamp Timestamp.
	 * @param DateTimeZone $tz        Fuso del sito.
	 * @return DateTimeImmutable
	 */
	private static function local_date( int $timestamp, DateTimeZone $tz ): DateTimeImmutable {
		return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $tz );
	}
}
