<?php
/**
 * Promoción de la lista de espera: avisa y mueve el aforo de forma atómica.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Estados;
use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría 2026-12 (enroll#153): al promover desde la lista no se lanzaba el aviso, y el aforo se
 * movía con lectura y escritura separadas (dos procesos perdían una actualización).
 */
class EstadosAforoTest extends TestCase {

	/**
	 * Arnés limpio.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores']              = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
			'sent_mail'  => array(),
			'queries'    => array(),
			'actions'    => array(),
		);
		$GLOBALS['convoca_test_posts']      = array();
		$GLOBALS['convoca_test_actions']    = array();
		$GLOBALS['convoca_test_query_retorno'] = array();
	}

	/**
	 * Siembra una actividad gratuita con la lista de espera y una persona apuntada.
	 *
	 * @return void
	 */
	private function actividad_con_espera(): void {
		$actividad              = new \stdClass();
		$actividad->ID          = 50;
		$actividad->post_type   = 'actividad';
		$actividad->post_status = 'publish';
		$actividad->post_date   = '2026-01-01 10:00:00';

		$espera              = new \stdClass();
		$espera->ID          = 900;
		$espera->post_type   = 'inscripcion';
		$espera->post_status = 'publish';
		$espera->post_date   = '2026-01-02 10:00:00';

		$GLOBALS['convoca_test_posts'][50]     = $actividad;
		$GLOBALS['_wp_stores']['posts'][50]    = $actividad;
		$GLOBALS['convoca_test_posts'][900]    = $espera;
		$GLOBALS['_wp_stores']['posts'][900]   = $espera;

		$GLOBALS['_wp_stores']['post_meta'][50]  = array( '_convoca_plazas_disponibles' => '0' );
		$GLOBALS['_wp_stores']['post_meta'][900] = array(
			'_convoca_actividad_id' => '50',
			'_convoca_estado'       => 'lista_espera',
			'_convoca_es_socio'     => '0',
			'_convoca_email'        => 'espera@ejemplo.test',
			'_convoca_nombre'       => 'Eva',
		);
	}

	/**
	 * Promover lanza el aviso de promoción con la inscripción y la actividad.
	 */
	public function test_promover_avisa(): void {
		$this->actividad_con_espera();

		$promovidos = Motor_Inscripcion::promover_hasta_cubrir( 50, 1 );

		$this->assertSame( 1, $promovidos );

		$avisos = array_values(
			array_filter(
				(array) ( $GLOBALS['convoca_test_actions'] ?? array() ),
				static fn( $a ) => 'convoca_enroll_inscripcion_promovida' === ( $a[0] ?? '' )
			)
		);

		$this->assertNotEmpty( $avisos, 'se avisa a quien sube de la lista' );
		$this->assertSame( 900, (int) ( $avisos[0][2][0] ?? 0 ) );
		$this->assertSame( 50, (int) ( $avisos[0][2][1] ?? 0 ) );
	}

	/**
	 * Sin plazas, confirmar devuelve `no_slots` y el aforo se decide en la propia consulta.
	 */
	public function test_descontar_plaza_es_atomico(): void {
		$GLOBALS['_wp_stores']['post_meta'][70] = array(
			'_convoca_actividad_id' => '50',
			'_convoca_estado'       => 'pendiente',
		);
		$GLOBALS['_wp_stores']['post_meta'][50] = array( '_convoca_plazas_disponibles' => '0' );
		$GLOBALS['convoca_test_query_retorno']  = array( 'CAST(meta_value AS SIGNED) > 0' => 0 );

		$resultado = Estados::cambiar( 70, 'confirmada' );

		$this->assertInstanceOf( \WP_Error::class, $resultado );
		$this->assertSame( 'no_slots', $resultado->get_error_code() );

		$update = implode( "\n", (array) $GLOBALS['_wp_stores']['queries'] );
		$this->assertStringContainsString( 'CAST(meta_value AS SIGNED) - 1', $update, 'el descuento va en la consulta, no en PHP' );
	}
}
