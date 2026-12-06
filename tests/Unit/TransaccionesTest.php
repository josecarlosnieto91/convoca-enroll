<?php
/**
 * Transacciones anidadas.
 *
 * MySQL no anida: un `START TRANSACTION` dentro de otra confirma la de fuera y el `ROLLBACK` deja de
 * deshacer nada. El libro de horas abría la suya, así que confirmar desde un check-in cerraba la
 * transacción exterior sin que nadie lo supiera y un fallo posterior no revertía nada (enroll#160).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

final class TransaccionesTest extends TestCase {

	/**
	 * Reinicia el contador de niveles y la lista de consultas.
	 */
	protected function setUp(): void {
		$prop = new ReflectionProperty( Motor_Inscripcion::class, 'transaccion_abierta' );
		$prop->setAccessible( true );
		$prop->setValue( null, 0 );

		$GLOBALS['_wp_stores']['queries'] = array();
	}

	/**
	 * Llama a un método privado del motor.
	 *
	 * @param string $metodo Método.
	 * @param mixed  ...$args Argumentos.
	 * @return void
	 */
	private function motor( string $metodo, ...$args ): void {
		$m = new ReflectionMethod( Motor_Inscripcion::class, $metodo );
		$m->setAccessible( true );
		$m->invoke( null, ...$args );
	}

	/**
	 * Consultas de transacción ejecutadas, en orden.
	 *
	 * @return array<int, string>
	 */
	private function transacciones(): array {
		$salida = array();

		foreach ( (array) ( $GLOBALS['_wp_stores']['queries'] ?? array() ) as $sql ) {
			if ( preg_match( '/^\s*(START TRANSACTION|COMMIT|ROLLBACK)\s*$/i', (string) $sql ) ) {
				$salida[] = strtoupper( trim( (string) $sql ) );
			}
		}

		return $salida;
	}

	/**
	 * Dos aperturas no lanzan dos `START TRANSACTION`.
	 */
	public function test_dos_aperturas_abren_una_sola_transaccion(): void {
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'abrir_transaccion' );

		$this->assertSame( array( 'START TRANSACTION' ), $this->transacciones() );
	}

	/**
	 * Cerrar el nivel interno no confirma la transacción de fuera.
	 */
	public function test_el_nivel_interno_no_confirma_la_de_fuera(): void {
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'cerrar_transaccion', true );

		$this->assertSame( array( 'START TRANSACTION' ), $this->transacciones(), 'el COMMIT espera al último nivel' );
	}

	/**
	 * El último cierre es el que confirma.
	 */
	public function test_el_ultimo_cierre_confirma(): void {
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'cerrar_transaccion', true );
		$this->motor( 'cerrar_transaccion', true );

		$this->assertSame( array( 'START TRANSACTION', 'COMMIT' ), $this->transacciones() );
	}

	/**
	 * Un fallo dentro de la transacción de fuera revierte de verdad.
	 */
	public function test_un_fallo_interno_revierte_la_de_fuera(): void {
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'abrir_transaccion' );
		$this->motor( 'cerrar_transaccion', false );
		$this->motor( 'cerrar_transaccion', false );

		$this->assertSame( array( 'START TRANSACTION', 'ROLLBACK' ), $this->transacciones() );
	}

	/**
	 * Un cierre de más no manda SQL a la base de datos.
	 */
	public function test_un_cierre_de_mas_no_toca_la_base_de_datos(): void {
		$this->motor( 'cerrar_transaccion', true );
		$this->motor( 'cerrar_transaccion', false );

		$this->assertSame( array(), $this->transacciones() );
	}
}
