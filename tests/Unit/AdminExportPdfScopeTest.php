<?php
/**
 * La exportación PDF respeta el ámbito de actividades de quien exporta.
 *
 * Un monitor con `manage_inscripciones` podía descargar los datos personales de inscripciones de
 * actividades que no gestiona (H-019).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Admin_Page;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/admin/class-admin-page.php';

/**
 * Ámbito del PDF de inscripciones.
 */
final class AdminExportPdfScopeTest extends TestCase {

	/**
	 * Estado previo.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Prepara el caso y el doble de la librería del PDF.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->previo          = $GLOBALS['_wp_stores'] ?? array();
		$GLOBALS['_wp_stores'] = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
			'usuarios'   => array(),
		);
		$GLOBALS['convoca_test_caps']     = array(
			'manage_inscripciones' => true,
			'manage_options'       => false,
		);
		$GLOBALS['convoca_test_user_can'] = array( 'manage_options' => false );
		$GLOBALS['nonce_invalido']        = false;
		$GLOBALS['__pdf_exportado']       = null;
		$_GET                             = array( '_wpnonce' => 'nonce' );

		if ( ! function_exists( 'Convoca\\Core\\convoca_export_pdf' ) ) {
			eval( 'namespace Convoca\\Core; function convoca_export_pdf( $title, $headers, $rows, $filename ) { $GLOBALS["__pdf_exportado"] = array( "titulo" => $title, "cabecera" => $headers, "filas" => $rows, "fichero" => $filename ); }' );
		}
	}

	/**
	 * Devuelve el almacén a como estaba.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores']            = $this->previo;
		$GLOBALS['convoca_test_caps']     = array();
		$GLOBALS['convoca_test_user_can'] = array();
		$GLOBALS['nonce_invalido']        = false;
		$_GET                             = array();
	}

	/**
	 * Un monitor asignado a la actividad 61 no exporta las inscripciones de la 62.
	 */
	public function test_el_pdf_solo_exporta_las_actividades_permitidas(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_delegados_actividades'] = array( '1' => array( 61 ) );

		foreach ( array( 410 => 61, 411 => 62 ) as $inscripcion_id => $actividad_id ) {
			$post                        = new \WP_Post();
			$post->ID                    = $inscripcion_id;
			$post->post_type             = 'inscripcion';
			$post->post_status           = 'publish';
			$GLOBALS['_wp_stores']['posts'][ $inscripcion_id ] = $post;
			$GLOBALS['_wp_stores']['post_meta'][ $inscripcion_id ] = array(
				'_convoca_actividad_id' => (string) $actividad_id,
				'_convoca_nombre'       => 'Persona ' . $inscripcion_id,
				'_convoca_email'        => 'persona' . $inscripcion_id . '@example.test',
				'_convoca_estado'       => 'confirmada',
			);
		}
		$GLOBALS['convoca_test_posts'] = array(
			$GLOBALS['_wp_stores']['posts'][410],
			$GLOBALS['_wp_stores']['posts'][411],
		);

		( new Admin_Page() )->handle_export_inscripciones_pdf();

		$filas = (array) ( $GLOBALS['__pdf_exportado']['filas'] ?? array() );
		$this->assertCount( 1, $filas, 'solo la actividad permitida' );
		$this->assertSame( 'Persona 410', $filas[0][0] );
		$this->assertStringNotContainsString( 'Persona 411', (string) wp_json_encode( $filas ) );
	}
}
