<?php
/**
 * El QR no falla en silencio.
 *
 * `chillerlan/php-qrcode` estaba en `require-dev`, así que un paquete construido con `--no-dev` se
 * quedaba sin librería: los correos salían sin QR y el `catch` devolvía `false` sin escribir una
 * línea en el registro. Nadie se enteraba hasta que alguien echaba en falta el código en el correo
 * (enroll#170).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Media\QR_Generator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class QrRegistroTest extends TestCase {

	/**
	 * Pinta un QR con un destino imposible y devuelve lo que pasó.
	 *
	 * @return bool
	 */
	private function render_imposible(): bool {
		$GLOBALS['_wp_logs'] = array();

		$metodo = new ReflectionMethod( QR_Generator::class, 'render' );

		return (bool) $metodo->invoke( null, 'https://ejemplo.test/x', '/ruta/que/no/existe/qr.png', 300 );
	}

	/**
	 * Un fallo al pintar el QR queda en el registro, con su contexto.
	 */
	public function test_un_fallo_al_pintar_queda_en_el_registro(): void {
		$this->assertFalse( $this->render_imposible(), 'sin destino no hay fichero' );

		$logs = array_values( array_filter( (array) $GLOBALS['_wp_logs'], static function ( $l ) {
			return 'error' === $l['level'];
		} ) );

		$this->assertNotEmpty( $logs, 'el fallo no puede quedarse en un `return false`' );
		$this->assertStringContainsString( 'No se pudo generar el QR', $logs[0]['message'] );
		$this->assertSame( 'Enroll/QR', $logs[0]['context'] );
	}

	/**
	 * La librería del QR es de producción, no de desarrollo.
	 *
	 * Es la causa raíz de #170: en `require-dev`, un paquete `--no-dev` se queda sin ella y el
	 * correo sale sin código.
	 */
	public function test_la_libreria_del_qr_es_de_produccion(): void {
		$raiz   = dirname( __DIR__, 2 );
		$datos  = json_decode( (string) file_get_contents( $raiz . '/composer.json' ), true );
		$prod   = array_keys( (array) ( $datos['require'] ?? array() ) );
		$dev    = array_keys( (array) ( $datos['require-dev'] ?? array() ) );

		$this->assertContains( 'chillerlan/php-qrcode', $prod, 'el QR se usa en tiempo de ejecución' );
		$this->assertNotContains( 'chillerlan/php-qrcode', $dev, 'no puede volver a `require-dev`' );
		$this->assertContains( 'eluceo/ical', $prod, 'el calendario también se usa en ejecución' );
	}
}
