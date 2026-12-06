<?php

/**
 * Promover la lista de espera no puede costar O(n log n) consultas.
 *
 * `sort_waitlist()` resolvía la condición de socio **dentro del comparador** de `usort`, que se llama
 * O(n log n) veces: con 200 en espera, más de mil consultas para ordenar, y dentro de una transacción
 * abierta. Y la consulta traía la lista **entera** de la actividad (enroll#179).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;

/**
 * Una consulta por inscripción, no por comparación.
 */
final class PromocionDeEsperaTest extends TestCase {

	/**
	 * El fuente del motor.
	 *
	 * @return string
	 */
	private function fuente(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php' );
	}

	/**
	 * El comparador no resuelve la condición de socio: la recibe ya calculada.
	 */
	public function test_el_comparador_no_consulta_la_ficha(): void {
		$fuente = $this->fuente();

		$ini = strpos( $fuente, 'public static function sort_waitlist(' );
		$this->assertNotFalse( $ini, 'existe la función' );

		$fin = strpos( $fuente, 'public static function es_socio_activo(', $ini );
		$this->assertNotFalse( $fin, 'la siguiente función es la que resuelve el socio' );

		$cuerpo = substr( $fuente, $ini, $fin - $ini );

		$this->assertStringNotContainsString(
			'self::es_socio_activo(',
			substr( $cuerpo, strpos( $cuerpo, 'usort(' ) ),
			'el comparador no puede consultar: se llama O(n log n) veces'
		);
		$this->assertStringContainsString( '$prioridad[', $cuerpo, 'usa la prioridad precalculada' );
	}

	/**
	 * Y la prioridad se calcula una vez por inscripción, antes de ordenar.
	 */
	public function test_la_prioridad_se_precalcula(): void {
		$fuente = $this->fuente();

		$ini    = strpos( $fuente, 'public static function sort_waitlist(' );
		$fin    = strpos( $fuente, 'public static function es_socio_activo(', $ini );
		$cuerpo = substr( $fuente, $ini, $fin - $ini );

		$pos_bucle = strpos( $cuerpo, 'foreach ( $waitlist as $inscripcion )' );
		$pos_orden = strpos( $cuerpo, 'usort(' );

		$this->assertNotFalse( $pos_bucle, 'hay un recorrido para calcular la prioridad' );
		$this->assertLessThan( $pos_orden, $pos_bucle, 'y va antes de ordenar' );
	}

	/**
	 * La consulta está acotada: no trae la lista entera de una actividad con años de historia.
	 */
	public function test_la_consulta_esta_acotada(): void {
		$fuente = $this->fuente();

		$ini    = strpos( $fuente, 'private static function promote_waitlist(' );
		$this->assertNotFalse( $ini );
		$fin    = strpos( $fuente, 'public static function sort_waitlist(', $ini );
		$cuerpo = substr( $fuente, $ini, $fin - $ini );

		$this->assertStringNotContainsString( "'posts_per_page' => -1", $cuerpo, 'sin la lista entera' );
		$this->assertStringContainsString( 'self::LOTE_PROMOCION', $cuerpo, 'con lote' );
	}
}
