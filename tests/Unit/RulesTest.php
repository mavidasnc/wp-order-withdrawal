<?php
declare( strict_types=1 );

namespace Mavida\OrderWithdrawal\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Mavida\OrderWithdrawal\Support\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regole pure: quantità, termini, pulizia dei testi.
 */
final class RulesTest extends TestCase {

	/**
	 * Ordinati, rimborsati oggi, richieste, residuo atteso.
	 */
	public static function quantities(): array {
		$one  = array( 'refunded' => 0, 'qty' => 1 );
		$next = array( 'refunded' => 2, 'qty' => 1 );
		return array(
			'nessuna richiesta'                         => array( 3, 0, array(), 3 ),
			'solo rimborso'                             => array( 3, 1, array(), 2 ),
			'recesso di 1'                              => array( 3, 0, array( $one ), 2 ),
			'recesso di 1 e rimborso dello stesso'      => array( 3, 1, array( $one ), 2 ),
			'poi rimborso estraneo e nuovo recesso'     => array( 3, 2, array( $one, $next ), 0 ),
			'due recessi, poi rimborso di entrambi'     => array( 5, 2, array( $one, $one ), 3 ),
			'rimborso prima del recesso'                => array( 3, 1, array( array( 'refunded' => 1, 'qty' => 1 ) ), 1 ),
			'mai negativo'                              => array( 1, 1, array( $one, $one ), 0 ),
		);
	}

	#[DataProvider( 'quantities' )]
	public function test_quantity_left( int $ordered, int $refunded, array $requests, int $expected ): void {
		self::assertSame( $expected, Rules::quantity_left( $ordered, $refunded, $requests ) );
	}

	public function test_deadline_is_end_of_last_day_in_site_timezone(): void {
		$tz        = new DateTimeZone( 'Europe/Rome' );
		$completed = ( new DateTimeImmutable( '2026-10-20 23:30:00', $tz ) )->getTimestamp(); // Dentro i 14 giorni finisce l'ora legale.
		$last      = ( new DateTimeImmutable( '2026-11-03 23:59:59', $tz ) )->getTimestamp();
		self::assertSame( $last, Rules::deadline( $completed, 14, $tz ) );
		self::assertFalse( Rules::is_late( $completed, 14, $last, $tz ) );
		self::assertTrue( Rules::is_late( $completed, 14, $last + 1, $tz ) );
	}

	public function test_without_completion_date_never_late(): void {
		$tz = new DateTimeZone( 'UTC' );
		self::assertNull( Rules::deadline( null, 14, $tz ) );
		self::assertFalse( Rules::is_late( null, 14, PHP_INT_MAX, $tz ) );
	}

	public function test_button_expires_after_twelve_months(): void {
		$tz      = new DateTimeZone( 'UTC' );
		$created = gmmktime( 12, 0, 0, 1, 10, 2025 );
		self::assertFalse( Rules::is_button_expired( null, $created, 14, gmmktime( 11, 0, 0, 1, 10, 2026 ), $tz ) );
		self::assertTrue( Rules::is_button_expired( null, $created, 14, gmmktime( 13, 0, 0, 1, 10, 2026 ), $tz ) );
		self::assertFalse( Rules::is_button_expired( $created, $created, 14, gmmktime( 13, 0, 0, 1, 20, 2026 ), $tz ) );
		self::assertTrue( Rules::is_button_expired( $created, $created, 14, gmmktime( 13, 0, 0, 1, 26, 2026 ), $tz ) );
	}

	public function test_shortcodes_are_neutralized(): void {
		self::assertSame( '(gallery) (a) (b) (c)', Rules::neutralize_shortcodes( '[gallery] &#91;a&#93; &#x5B;b&#x5d; &amp;#091;c&rsqb;' ) );
		self::assertSame( "Caffè d'epoca & co.", Rules::neutralize_shortcodes( "Caffè d'epoca & co." ) );
	}

	public function test_links_are_detected(): void {
		self::assertTrue( Rules::has_link( 'vai su https://example.com' ) );
		self::assertTrue( Rules::has_link( 'WWW.example.com' ) );
		self::assertFalse( Rules::has_link( 'Casco taglia M: 1 pezzo' ) );
	}

	public function test_fingerprint_ignores_order_case_and_spaces(): void {
		$one = Rules::fingerprint( array( 'email' => 'A@b.it', 'number' => '12' ) );
		self::assertSame( $one, Rules::fingerprint( array( 'number' => ' 12 ', 'email' => 'a@B.it' ) ) );
		self::assertNotSame( $one, Rules::fingerprint( array( 'email' => 'a@b.it', 'number' => '13' ) ) );
		self::assertSame( 64, strlen( $one ) );
	}
}
