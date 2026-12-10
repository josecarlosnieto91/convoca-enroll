<?php
/**
 * El formulario de inscripción se lee en modo oscuro (enroll#191).
 *
 * Las cajas fijaban fondo claro y el tema pone el texto casi blanco en `dark-mode`: el aviso, el
 * bloque de compromiso y la confirmación quedaban ilegibles. Aquí se fija el contrato: cada bloque
 * tiene su variante oscura y en claro no cambia nada.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Modo oscuro del formulario público.
 */
final class ModoOscuroFormularioTest extends TestCase {

	/**
	 * Hoja pública del plugin.
	 *
	 * @return string
	 */
	private function css(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/convoca-enroll-public.css' );
	}

	/**
	 * Los cuatro bloques que se veían ilegibles tienen regla propia.
	 */
	public function test_los_cuatro_bloques_tienen_variante_oscura(): void {
		$css = $this->css();

		foreach ( array( '.conv-intro-text', '.convoca-box-warning.conv-compromiso-section', '.convoca-success-screen' ) as $selector ) {
			$this->assertMatchesRegularExpression(
				'/' . preg_quote( '.dark-mode', '/' ) . '[^{]*' . preg_quote( $selector, '/' ) . '[^{]*\{/s',
				$css,
				"falta la variante oscura de {$selector}"
			);
		}
	}

	/**
	 * Y los avisos, con sus tres tonos, para que el texto no quede claro sobre caja clara.
	 */
	public function test_los_avisos_tienen_variante_oscura(): void {
		$css = $this->css();

		foreach ( array( 'info', 'warning', 'error' ) as $tono ) {
			$this->assertStringContainsString( '.dark-mode .convoca-alert--' . $tono, $css, "aviso {$tono}" );
		}
	}

	/**
	 * Todo dentro de `dark-mode`: en modo claro no se toca ningún color.
	 */
	public function test_el_modo_claro_no_cambia(): void {
		$css = $this->css();
		$bloque = substr( $css, (int) strpos( $css, 'enroll#191' ) );

		$this->assertStringContainsString( '.dark-mode', $bloque );
		$this->assertStringNotContainsString( "\n.convoca-success-screen {", $bloque, 'sin regla suelta para el modo claro' );
		$this->assertStringNotContainsString( "\n.conv-intro-text {", $bloque );
	}
}
