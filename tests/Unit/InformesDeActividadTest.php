<?php
/**
 * La pantalla de informes dice lo que mide y no duplica el export de inscripciones (enroll#189).
 *
 * Se llamaba «Informes de Inscripciones» y enseñaba ocupación por actividad; además tenía un
 * «Exportar CSV» indistinguible del de Inscripciones. Aquí se fija el contrato del nombre y de los
 * botones.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Informes de actividad: nombre y exportaciones.
 */
final class InformesDeActividadTest extends TestCase {

	/**
	 * Fuente de la pantalla de informes.
	 *
	 * @return string
	 */
	private function reports(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-reports.php' );
	}

	/**
	 * Fuente del menú.
	 *
	 * @return string
	 */
	private function menu(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-page.php' );
	}

	/**
	 * El título describe lo que hay dentro y remite a Inscripciones para el listado.
	 */
	public function test_el_titulo_dice_lo_que_mide(): void {
		$src = $this->reports();

		$this->assertStringContainsString( "esc_html_e( 'Informes de actividad', 'convoca-enroll' )", $src, 'el h1' );
		$this->assertStringNotContainsString( "'Informes de Inscripciones'", $src, 'el nombre viejo prometía otra cosa' );
		$this->assertStringContainsString( 'El listado de inscripciones', $src, 'y dice dónde está el listado' );
		$this->assertStringContainsString( "admin_url( 'admin.php?page=convoca-enroll' )", $src, 'con su enlace' );
	}

	/**
	 * El menú también se llama por lo que es.
	 */
	public function test_el_menu_usa_el_nombre_nuevo(): void {
		$src = $this->menu();

		$this->assertStringContainsString( "__( 'Informes de actividad', 'convoca-enroll' )", $src );
	}

	/**
	 * Cada exportación dice qué exporta: no hay dos botones idénticos para datos distintos.
	 */
	public function test_cada_exportacion_se_identifica(): void {
		$src = $this->reports();

		$this->assertStringNotContainsString( "esc_html_e( 'Exportar CSV', 'convoca-enroll' )", $src, 'ningún botón genérico' );

		foreach ( array( 'Exportar ocupación (CSV)', 'Exportar lista de espera (CSV)', 'Exportar financiero (CSV)', 'Exportar evaluaciones (CSV)' ) as $etiqueta ) {
			$this->assertStringContainsString( $etiqueta, $src, "falta «{$etiqueta}»" );
		}
	}
}
