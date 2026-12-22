<?php
/**
 * Contrato de desinstalación: las opciones con id dinámico que crea el plugin se limpian al desinstalar.
 *
 * Por qué existe: `Email_Automation` guarda una opción por inscripción y correo
 * (`convoca_enroll_mail_<id>_<slug>`), y la desinstalación solo borraba transients y una lista fija.
 * Medido en la QA de la Fase A (WordPress limpio, 22/12/2026): tras desinstalar los ocho plugins
 * quedaban cuatro opciones `convoca_enroll_mail_*`.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests\Unit;

use PHPUnit\Framework\TestCase;

class OpcionesDinamicasSeLimpianTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	public function test_las_opciones_de_correo_por_inscripcion_se_borran_al_desinstalar(): void {
		$uninstall = (string) file_get_contents( $this->raiz() . '/uninstall.php' );

		$this->assertStringContainsString(
			"option_name LIKE 'convoca_enroll_mail_%'",
			$uninstall,
			'la desinstalación debe borrar las opciones convoca_enroll_mail_* que crea Email_Automation'
		);
	}
}
