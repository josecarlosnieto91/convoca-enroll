<?php
/**
 * Cartel de la familia Lugg: HTML rasterizado (enroll#199).
 *
 * Foto a sangre, velo navy, titular Anton a dos líneas y píldora amarilla no salen con calidad del
 * motor GD. Aquí se fija el contrato del renderizador y su degradación honesta sin Chromium.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Media\Poster_Html_Renderer;
use Convoca\Enroll\Media\Template_Defaults;
use PHPUnit\Framework\TestCase;

/**
 * Familia Lugg.
 */
final class CartelFamiliaLuggTest extends TestCase {

	/**
	 * Fuente de un fichero.
	 *
	 * @param string $ruta Ruta relativa.
	 * @return string
	 */
	private function fuente( string $ruta ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( __DIR__ . '/../../' . $ruta );
	}

	/**
	 * El título se parte en dos líneas sin cortar palabras.
	 */
	public function test_el_titulo_se_parte_en_dos_lineas(): void {
		list( $l1, $l2 ) = Poster_Html_Renderer::partir_titulo( 'Ruta guiada por la senda del Nora' );

		// Contrato del issue: la primera línea no pasa de 18 caracteres y no se corta ninguna palabra.
		$this->assertLessThanOrEqual( 18, mb_strlen( $l1 ) );
		$this->assertSame( trim( $l1 . ' ' . $l2 ), 'Ruta guiada por la senda del Nora' );
		$this->assertStringNotContainsString( '  ', $l1 . ' ' . $l2 );
	}

	/**
	 * Los marcadores obligatorios existen todos, y el precio decide la píldora.
	 */
	public function test_los_marcadores_cubren_la_plantilla(): void {
		$datos = array(
			'title'      => 'Taller de costura',
			'date'       => 'sábado 20 dic',
			'time'       => '10:00 – 13:30',
			'location'   => 'Lugones',
			'places'     => 12,
			'price'      => '5,00 €',
			'image_path' => '/tmp/foto.jpg',
			'logo_path'  => '',
		);

		$m = Poster_Html_Renderer::marcadores( $datos, array( 'nota' => 'Trae tijeras' ) );

		foreach ( array( '{{TITULO_1}}', '{{TITULO_2}}', '{{FECHA}}', '{{HORA}}', '{{SUBLINEA}}', '{{PILDORA}}', '{{NOTA}}', '{{FOTO}}', '{{LOGO_IMG}}' ) as $marcador ) {
			$this->assertArrayHasKey( $marcador, $m );
		}

		// La hora, con «a» en vez de guion, y sin segundos.
		$this->assertSame( '10:00 a 13:30', $m['{{HORA}}'] );
		$this->assertStringContainsString( 'Aportación', $m['{{PILDORA}}'] );
		$this->assertStringContainsString( '12 plazas', $m['{{PILDORA}}'] );
	}

	/**
	 * Sin Chromium se devuelve error explícito, no un cartel a medias.
	 */
	public function test_sin_chromium_hay_error_explicito(): void {
		$bin = ( new Poster_Html_Renderer() )->binario();

		if ( is_wp_error( $bin ) ) {
			$this->assertSame( 'poster_renderer_missing', $bin->get_error_code() );
			return;
		}

		// En una máquina con Chromium (los tests corren aquí) el binario es un ejecutable.
		$this->assertTrue( is_executable( $bin ) );
	}

	/**
	 * La plantilla está registrada como HTML, con sus tres formatos.
	 */
	public function test_la_plantilla_esta_registrada(): void {
		$encontrada = null;
		foreach ( Template_Defaults::get_defaults() as $plantilla ) {
			if ( 'actividad' === ( $plantilla['slug'] ?? '' ) ) {
				$encontrada = $plantilla;
			}
		}

		$this->assertNotNull( $encontrada, 'la plantilla «actividad» está entre las de fábrica' );
		$config = json_decode( (string) $encontrada['config'], true );
		$this->assertSame( 'html', $config['renderer'] );
		$this->assertContains( 'portrait', $config['formatos'] );
		$this->assertContains( 'story', $config['formatos'] );
		$this->assertContains( 'a4', $config['formatos'] );
	}

	/**
	 * La plantilla HTML existe y no carga nada de fuera.
	 */
	public function test_la_plantilla_no_carga_nada_externo(): void {
		$html = $this->fuente( 'media/templates/actividad.html' );

		$this->assertStringContainsString( '{{TITULO_1}}', $html );
		$this->assertStringNotContainsString( 'http://', $html );
		$this->assertStringNotContainsString( 'https://', $html );
		$this->assertStringContainsString( "url('{{BASE}}", $html, 'las fuentes se cargan del propio plugin' );
	}
}
