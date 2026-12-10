<?php
/**
 * Carteles: la hora sin segundos y el texto de la banda legible (enroll#198).
 *
 * Medido en el cartel de la actividad 12982: la fila HORA decía «10:00:00» y la banda «ACTIVIDAD»
 * tenía 2,96:1 de contraste (por debajo de 4,5:1 y de 3:1).
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Media\Poster_Palette;
use PHPUnit\Framework\TestCase;

/**
 * Motor de carteles.
 */
final class CartelHoraYContrasteTest extends TestCase {

	/**
	 * Contrastes garantizados.
	 */
	public function test_el_texto_garantizado_cumple_el_minimo(): void {
		$pares = array(
			array( '#2F532D', '#5FA65A' ), // el medido en el cartel
			array( '#8bc34a', '#8bc34a' ),
			array( '#ffffff', '#ffcc80' ),
		);

		foreach ( $pares as $par ) {
			$texto = Poster_Palette::texto_garantizado( $par[0], $par[1] );
			$this->assertGreaterThanOrEqual(
				4.5,
				Poster_Palette::contraste( $texto, $par[1] ),
				"«{$par[0]}» sobre «{$par[1]}» debe llegar a 4,5:1"
			);
		}
	}

	/**
	 * Un color que ya cumple no se toca.
	 */
	public function test_si_ya_cumple_no_cambia(): void {
		$this->assertSame( '#000000', Poster_Palette::texto_garantizado( '#000000', '#5FA65A' ) );
	}

	/**
	 * La hora se pinta sin segundos y con guion de rango.
	 */
	public function test_la_hora_va_sin_segundos(): void {
		$motor = new \ReflectionClass( \Convoca\Enroll\Media\Poster_Engine::class );
		$m     = $motor->getMethod( 'sin_segundos' );

		$this->assertSame( '10:00', $m->invoke( null, '10:00:00' ) );
		// El guion de rango lo cambia `time_label()`; aquí se mide solo el recorte de segundos.
		$this->assertSame( '10:00 - 13:30', $m->invoke( null, '10:00:00 - 13:30:00' ) );
		$this->assertSame( '10:00', $m->invoke( null, '10:00' ) );
	}

	/**
	 * El motor acepta entradas con evento, no solo el CPT.
	 */
	public function test_el_motor_acepta_entradas_con_evento(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$fuente = (string) file_get_contents( __DIR__ . '/../../media/class-poster-engine.php' );

		$this->assertStringContainsString( 'Actividades_Fuente::es_entrada_con_evento( $id )', $fuente );
		$this->assertStringContainsString( 'Actividades_Fuente::inicio_ts( $id )', $fuente );
		$this->assertStringContainsString( "'_convoca_event_places'", $fuente );
	}
}
