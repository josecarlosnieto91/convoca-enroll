<?php
/**
 * Quién puede evaluar una actividad.
 *
 * El shortcode comprobaba permisos y asistencia; el manejador AJAX no. Así que un suscriptor que no
 * había ido a la actividad podía mandar la evaluación por AJAX y contaminar los informes: la puerta
 * del formulario no era la puerta de los datos (enroll#166).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Formulario_Evaluacion;
use PHPUnit\Framework\TestCase;

final class EvaluacionPermisosTest extends TestCase {

	/**
	 * Actividad e inscripción sembradas, con la asistencia que se pida.
	 *
	 * @param string $asistencia 'si', 'no' o '' para sin marcar.
	 * @param int    $usuario    Usuario de la inscripción.
	 * @return void
	 */
	private function sembrar( string $asistencia, int $usuario = 7 ): void {
		$actividad              = new \stdClass();
		$actividad->ID          = 61;
		$actividad->post_type   = 'actividad';
		$actividad->post_status = 'publish';

		$inscripcion              = new \stdClass();
		$inscripcion->ID          = 900;
		$inscripcion->post_type   = 'inscripcion';
		$inscripcion->post_status = 'publish';

		$GLOBALS['convoca_test_posts'] = array( $actividad, $inscripcion );

		$GLOBALS['_wp_stores']['post_meta'][61]  = array( '_convoca_responsables' => '' );
		$GLOBALS['_wp_stores']['post_meta'][900] = array(
			'_convoca_actividad_id' => '61',
			'_convoca_user_id'      => (string) $usuario,
			'_convoca_asistencia'   => $asistencia,
		);
	}

	/**
	 * Usuario con rol y capacidades dadas.
	 *
	 * @param int      $id    Identificador.
	 * @param string[] $roles Roles.
	 * @param array    $caps  Capacidades.
	 * @return \WP_User
	 */
	private function usuario( int $id, array $roles, array $caps = array() ): \WP_User {
		$u        = new \WP_User();
		$u->ID    = $id;
		$u->roles = $roles;
		$u->caps  = $caps;

		$GLOBALS['_wp_stores']['current_user'] = $u;
		// `current_user_can` del arnés devuelve `true` por defecto: hay que fijar explícitamente lo
		// que NO tiene, o la prueba diría que cualquiera puede evaluar.
		$GLOBALS['convoca_test_caps'] = array_merge(
			array(
				'manage_options'             => false,
				'convoca_manage_evaluations' => false,
				'gestionar_mis_turnos'       => false,
			),
			$caps
		);

		return $u;
	}

	/**
	 * Sin sesión no se evalúa.
	 */
	public function test_sin_sesion_no_se_evalua(): void {
		$this->sembrar( 'si' );
		$GLOBALS['_wp_stores']['current_user'] = null;
		$GLOBALS['convoca_test_caps']          = array();

		$vacio          = new \WP_User();
		$vacio->ID      = 0;
		$vacio->roles   = array( 'subscriber' );

		$this->assertFalse( Formulario_Evaluacion::puede_evaluar( 61, $vacio ) );
	}

	/**
	 * Un suscriptor que no asistió no puede: es el caso del issue.
	 */
	public function test_un_suscriptor_sin_asistencia_no_puede(): void {
		$this->sembrar( 'si' );
		$usuario = $this->usuario( 7, array( 'subscriber' ) );

		$this->assertFalse( Formulario_Evaluacion::puede_evaluar( 61, $usuario ) );
	}

	/**
	 * Un voluntario aprobado sin asistencia marcada tampoco.
	 */
	public function test_voluntario_sin_asistencia_marcada_no_puede(): void {
		$this->sembrar( '' );
		$usuario = $this->usuario( 7, array( 'voluntario_aprobado' ) );

		$this->assertFalse( Formulario_Evaluacion::puede_evaluar( 61, $usuario ) );
	}

	/**
	 * Un voluntario aprobado que asistió sí puede.
	 */
	public function test_voluntario_con_asistencia_si_puede(): void {
		$this->sembrar( 'si' );
		$usuario = $this->usuario( 7, array( 'voluntario_aprobado' ) );

		$this->assertTrue( Formulario_Evaluacion::puede_evaluar( 61, $usuario ) );
	}

	/**
	 * Ser responsable de la actividad basta, sin ser voluntario ni monitor.
	 */
	public function test_un_responsable_puede(): void {
		$this->sembrar( '' );
		$usuario = $this->usuario( 7, array( 'subscriber' ) );

		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_responsables'] = '5, 7';

		$this->assertTrue( Formulario_Evaluacion::puede_evaluar( 61, $usuario ) );
	}

	/**
	 * Quien gestiona evaluaciones puede.
	 */
	public function test_quien_gestiona_evaluaciones_puede(): void {
		$this->sembrar( '' );
		$usuario = $this->usuario( 7, array( 'subscriber' ), array( 'convoca_manage_evaluations' => true ) );

		$this->assertTrue( Formulario_Evaluacion::puede_evaluar( 61, $usuario ) );
	}

	/**
	 * Una actividad inexistente no se evalúa nunca.
	 */
	public function test_actividad_inexistente_no_pasa(): void {
		$this->sembrar( 'si' );
		$usuario = $this->usuario( 7, array( 'voluntario_aprobado' ) );

		$this->assertFalse( Formulario_Evaluacion::puede_evaluar( 0, $usuario ) );
	}
}
