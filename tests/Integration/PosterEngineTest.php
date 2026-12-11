<?php
/**
 * Poster Engine unit tests.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Media\Poster_Engine;
use Convoca\Enroll\Media\Template_Manager;

/**
 * Test poster generation and template management.
 */
class PosterEngineTest extends IntegrationTestCase {

	protected $actividad_id;

	public function setUp(): void {
		parent::setUp();

		// El motor usa Imagick. Si la extension esta pero NO tiene formatos compilados (contenedores
		// minimos), setImageFormat falla y la prueba se lee como fallo del codigo. Se salta con el
		// motivo a la vista; en el CI, con Imagick completo, la prueba corre de verdad.
		if ( ! extension_loaded( 'imagick' ) ) {
			$this->markTestSkipped( 'Sin la extension Imagick: no se puede generar el cartel.' );
		}
		if ( ! count( \Imagick::queryFormats( 'PNG' ) ) ) {
			$this->markTestSkipped( 'Imagick sin formatos compilados en este entorno (queryFormats(PNG) = 0).' );
		}

		$this->actividad_id = $this->crear_actividad( array(
			'post_type'  => 'actividad',
			'post_title' => 'Test Activity',
		) );
		update_post_meta( $this->actividad_id, '_convoca_fecha_inicio', date( 'Y-m-d H:i:s', strtotime( '+7 days' ) ) );
		update_post_meta( $this->actividad_id, '_convoca_ubicacion', 'Test Location' );
	}

	public function test_render_returns_array(): void {
		$result = Poster_Engine::render( $this->actividad_id, 'actividad' );
		$this->assertNotWPError( $result );
		$this->assertArrayHasKey( 'files', $result );
		$this->assertArrayHasKey( 'url', $result );
	}

	public function test_render_with_invalid_activity_returns_error(): void {
		$result = Poster_Engine::render( 99999, 'actividad' );
		$this->assertWPError( $result );
	}

	public function test_templates_list(): void {
		$templates = Template_Manager::get_all();
		$this->assertNotEmpty( $templates );
		// Una sola plantilla por decisión de producto: el cartel editorial (enroll#199).
		$this->assertGreaterThanOrEqual( 1, count( $templates ) );
	}

	public function test_template_has_required_fields(): void {
		$tpl = Template_Manager::get( 'actividad' );
		$this->assertNotNull( $tpl );
		$this->assertArrayHasKey( 'config', $tpl );
		$this->assertNotEmpty( $tpl['config']['layers'] );
	}

	public function test_render_jpg_format(): void {
		$result = Poster_Engine::render( $this->actividad_id, 'actividad', array(
			'export_type' => 'jpg',
		) );
		$this->assertNotWPError( $result );
		$this->assertStringEndsWith( '.jpg', $result['files']['portrait'], 'el 4:5 es el formato que se ofrece' );
	}
}
