<?php
/**
 * El check-in cubre las entradas con evento (enroll#195).
 *
 * El selector listaba solo el CPT y la comprobación de responsable leía un meta que la entrada no
 * tenía: el QR de una entrada solo lo podía pasar un administrador.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Check-in de entradas.
 */
final class CheckinEntradasTest extends TestCase {

	/**
	 * Fuente de un fichero del plugin.
	 *
	 * @param string $ruta Ruta relativa.
	 * @return string
	 */
	private function fuente( string $ruta ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( __DIR__ . '/../../' . $ruta );
	}

	/**
	 * El listado de actividades pide las dos fuentes (enroll#207: es el único listado).
	 */
	public function test_el_listado_consulta_las_dos_fuentes(): void {
		$src = $this->fuente( 'admin/class-admin-actividades.php' );

		$this->assertStringContainsString( 'ids_de_ambas_fuentes(', $src );
		$this->assertStringContainsString( "array( 'actividad', 'post' )", $src, 'une CPT y entradas-evento' );
		$this->assertStringNotContainsString( "'post_type'      => 'actividad',", $src, 'ya no consulta solo el CPT' );
	}

	/**
	 * Los responsables se pueden asignar desde la entrada, con el mismo meta que lee el permiso.
	 */
	public function test_los_responsables_se_asignan_en_la_entrada(): void {
		$src = $this->fuente( 'includes/Metabox_Recordatorios_Entrada.php' );

		$this->assertStringContainsString( "'_convoca_responsables'", $src );
		$this->assertStringContainsString( 'Monitores / Responsables', $src );
	}

	/**
	 * Una entrada sin responsables lo dice en el panel, no falla en silencio.
	 */
	public function test_avisa_si_no_hay_responsables(): void {
		$src = $this->fuente( 'admin/class-admin-monitor-crm.php' );

		$this->assertStringContainsString( 'notice notice-warning inline', $src );
		$this->assertStringContainsString( 'solo un administrador podrá validar su QR', $src );
	}
}
