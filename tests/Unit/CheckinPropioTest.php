<?php
/**
 * Nadie se acredita a sí mismo.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría 2026-12 (enroll#157): un voluntario con plaza pasaba por responsable y podía marcar su
 * propia asistencia. Aunque alguien esté en la lista de responsables, su asistencia la sella otra
 * persona.
 */
class CheckinPropioTest extends TestCase {

	/**
	 * Arnés limpio.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
		);
		$GLOBALS['convoca_test_posts']    = array();
		$GLOBALS['convoca_test_user_can'] = array( 'manage_options' => false );
		$GLOBALS['_test_users']           = array();
	}

	/**
	 * Siembra la inscripción y la persona.
	 *
	 * @param int $user_id Usuario que intenta el check-in.
	 * @return void
	 */
	private function inscripcion( int $user_id ): void {
		$post              = new \stdClass();
		$post->ID          = 77;
		$post->post_type   = 'inscripcion';
		$post->post_status = 'publish';

		$GLOBALS['convoca_test_posts'][77]  = $post;
		$GLOBALS['_wp_stores']['posts'][77] = $post;

		$GLOBALS['_wp_stores']['post_meta'][77] = array(
			'_convoca_estado'       => 'confirmada',
			'_convoca_actividad_id' => '7',
			'_convoca_email'        => 'ana@ejemplo.test',
			'_convoca_user_id'      => (string) $user_id,
		);

		$usuario             = new \WP_User();
		$usuario->ID         = $user_id;
		$usuario->user_email = 'ana@ejemplo.test';
		$GLOBALS['_test_users'][ $user_id ] = $usuario;
	}

	/**
	 * El propio interesado no puede sellarse la asistencia.
	 */
	public function test_no_se_marca_su_propia_asistencia(): void {
		$this->inscripcion( 5 );

		$resultado = Checkin::registrar( 77, 5 );

		$this->assertInstanceOf( \WP_Error::class, $resultado );
		$this->assertSame( 'self_checkin', $resultado->get_error_code() );
		$this->assertArrayNotHasKey( '_convoca_asistencia', $GLOBALS['_wp_stores']['post_meta'][77], 'no se sella nada' );
	}

	/**
	 * Otra persona del equipo sí puede sellarla.
	 */
	public function test_otra_persona_si_puede(): void {
		$this->inscripcion( 5 );

		$resultado = Checkin::registrar( 77, 9 );

		$this->assertNotInstanceOf( \WP_Error::class, $resultado );
	}
}
