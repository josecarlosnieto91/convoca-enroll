<?php
/**
 * Los registros se ven en un solo sitio (core#144).
 *
 * Enroll tenía su pantalla de logs: subconjunto de la consolidada, con su propio borrado y la fecha
 * en otro formato (`10/12/2026 19:16` frente a `2026-12-10 17:54:41`). Ahora redirige con el origen
 * puesto y no ocupa menú.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Registros únicos.
 */
final class LogsUnicosTest extends TestCase {

	/**
	 * Fuente del menú.
	 *
	 * @return string
	 */
	private function menu(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-page.php' );
	}

	/**
	 * La URL vieja lleva a la pantalla consolidada, filtrada por Enroll.
	 */
	public function test_los_logs_redirigen_a_la_consolidada(): void {
		$src = $this->menu();

		$this->assertStringContainsString( 'admin.php?page=conv-logs-central&filter_context=Enroll', $src );
		$this->assertStringNotContainsString( "array( Admin_Logs::class, 'render' )", $src, 'ya no se pinta la pantalla propia' );
	}

	/**
	 * Y sin entrada de menú: una sola pantalla de registros en todo el ecosistema.
	 */
	public function test_no_ocupa_entrada_de_menu(): void {
		$src = $this->menu();

		$this->assertStringNotContainsString( "'convoca_enroll-logs',\n", $src, 'no se registra como página de menú' );
		$this->assertStringContainsString( "'convoca_enroll-logs' === \$pagina", $src, 'se intercepta en admin_init' );
		$this->assertStringNotContainsString( "array( Admin_Logs::class, 'render' )", $src );
	}
}
