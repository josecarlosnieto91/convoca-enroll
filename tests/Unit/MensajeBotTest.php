<?php
/**
 * El rechazo del anti-bot dice qué hacer (core#143).
 *
 * Un «no se ha podido procesar» a secas deja a la persona sin saber que recargar la página lo
 * arregla. Aquí se acredita que cada motivo tiene su frase y que los dos casos recuperables lo dicen.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Form_Inscripcion;

/**
 * Mensajes del anti-bot en el formulario de inscripción.
 */
final class MensajeBotTest extends \PHPUnit\Framework\TestCase {

	/**
	 * Llama al método privado del formulario.
	 *
	 * @param string $motivo Motivo del anti-bot.
	 * @return string
	 */
	private function mensaje( string $motivo ): string {
		// Desde PHP 8.1 no hace falta `setAccessible()` para invocar un método privado.
		$metodo = new \ReflectionMethod( Form_Inscripcion::class, 'mensaje_bot' );

		return (string) $metodo->invoke( null, $motivo );
	}

	/**
	 * Los motivos recuperables dicen que se recargue la página; ninguno se queda mudo.
	 */
	public function test_cada_motivo_tiene_su_frase(): void {
		$motivos = array( 'honeypot', 'sello_falso', 'sello_repetido', 'rapido', 'caducado', 'desconocido' );

		foreach ( $motivos as $motivo ) {
			$frase = $this->mensaje( $motivo );

			$this->assertNotSame( '', $frase, "el motivo {$motivo} tiene frase" );
			$this->assertStringContainsString( 'a', $frase, "la frase de {$motivo} es texto" );
		}

		$this->assertStringContainsString( 'caducado', strtolower( $this->mensaje( 'caducado' ) ), 'el caducado se nombra' );
		$this->assertStringContainsString( 'Recarga', $this->mensaje( 'caducado' ), 'y explica que se recargue' );
		$this->assertStringContainsString( 'Recarga', $this->mensaje( 'sello_repetido' ), 'el reenvío también' );
		$this->assertStringContainsString( 'espera', strtolower( $this->mensaje( 'rapido' ) ), 'el rápido pide esperar' );
	}
}
