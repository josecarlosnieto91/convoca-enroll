<?php
/**
 * Los workflows viven donde la plataforma los lee.
 *
 * El repo se publica y ejecuta en Forgejo, que lee `.forgejo/workflows`; tener los YAML solo en
 * `.github/workflows` dejaba el CI y la release sin ejecutarse (H-076).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Contrato de ubicación de los workflows.
 */
final class WorkflowsPlataformaTest extends TestCase {

	/**
	 * Raíz del plugin.
	 *
	 * @return string
	 */
	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Forgejo encuentra el CI y la release en `.forgejo/workflows`.
	 */
	public function test_los_workflows_estan_en_forgejo(): void {
		$this->assertDirectoryExists( $this->raiz() . '/.forgejo/workflows' );

		foreach ( array( 'ci.yml', 'release.yml', 'coverage.yml', 'deploy.yml', 'ci-reintento.yml' ) as $fichero ) {
			$this->assertFileExists(
				$this->raiz() . '/.forgejo/workflows/' . $fichero,
				'falta el workflow ' . $fichero . ' en la ruta que lee Forgejo'
			);
		}
	}

	/**
	 * No quedan copias en la ruta de GitHub que Forgejo no lee.
	 */
	public function test_no_quedan_workflows_en_github(): void {
		$sobrantes = glob( $this->raiz() . '/.github/workflows/*.yml' );
		$this->assertSame( array(), (array) $sobrantes, 'una copia en .github se desincroniza y no se ejecuta' );
	}

	/**
	 * Los workflows reutilizables apuntan a la ruta válida de Forgejo.
	 */
	public function test_los_uses_apuntan_a_forgejo(): void {
		$comprobados = 0;
		foreach ( glob( $this->raiz() . '/.forgejo/workflows/*.yml' ) as $fichero ) {
			$contenido = (string) file_get_contents( $fichero );

			if ( preg_match_all( '/uses:\s*([^\s#]+)/', $contenido, $m ) ) {
				foreach ( $m[1] as $usa ) {
					++$comprobados;
					$this->assertStringNotContainsString(
						'/.github/workflows/',
						$usa,
						basename( $fichero ) . ' referencia un workflow reutilizable en .github'
					);
				}
			}
		}

		$this->assertGreaterThan( 0, $comprobados, 'no se ha encontrado ningún uses: que comprobar' );
	}

	/**
	 * La carpeta de workflows no viaja en el paquete del plugin.
	 */
	public function test_distignore_excluye_forgejo(): void {
		$distignore = (string) file_get_contents( $this->raiz() . '/.distignore' );

		$this->assertStringContainsString( '.forgejo/', $distignore );
	}
}
