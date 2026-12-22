<?php
/**
 * Cambiar estado y marcar check-in desde la lista de inscripciones.
 *
 * Son dos botones que se usan en el mostrador: cambiar a «confirmada»/«cancelada» y marcar quién ha venido. Las
 * guardas son lo importante: quien no gestiona el check-in de esa actividad **no puede** tocarla, y no vale con estar
 * dado de alta: se comprueba la actividad concreta de la inscripción.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Admin_Page;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/admin/class-admin-page.php';

/**
 * Ajaxes de la lista.
 */
final class AdminPageAjaxTest extends TestCase {

	/**
	 * Estado global previo.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Pantalla.
	 *
	 * @var Admin_Page
	 */
	private Admin_Page $pagina;

	/**
	 * Prepara el caso.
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
		$GLOBALS['_wp_json']              = array();
		$GLOBALS['nonces_invalidos']      = array();
		$GLOBALS['convoca_test_caps']     = array( 'convoca_manage_checkin' => true, 'manage_options' => true );
		$GLOBALS['convoca_test_user_can'] = array();
		$_POST                            = array();

		// Inscripción 410, de la actividad 61. Para los botones de check-in se marca
		// `confirmada` en la propia prueba: una pendiente no se puede marcar (enroll#81).
		$inscripcion                        = new \WP_Post();
		$inscripcion->ID                    = 410;
		$inscripcion->post_type             = 'inscripcion';
		$GLOBALS['_wp_stores']['posts'][410] = $inscripcion;
		$GLOBALS['_wp_stores']['post_meta'][410] = array(
			'_convoca_actividad_id' => 61,
			'_convoca_estado'       => 'pendiente',
			'_convoca_asistencia'   => '',
		);

		$this->pagina = new Admin_Page();
	}

	/**
	 * Devuelve el almacén a como estaba.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores']            = $this->previo;
		$GLOBALS['_wp_json']              = array();
		$GLOBALS['nonces_invalidos']      = array();
		$GLOBALS['convoca_test_caps']     = array();
		$GLOBALS['convoca_test_user_can'] = array();
		$GLOBALS['convoca_test_post_types'] = array();
		$_POST                            = array();
	}

	/**
	 * Llama un ajax y devuelve la respuesta.
	 *
	 * @param string $metodo Método.
	 * @return array|null
	 */
	private function llamar( string $metodo ): ?array {
		try {
			$this->pagina->{$metodo}();
		} catch ( \Convoca_Json_Cortado $cortado ) {
			return is_array( $cortado->respuesta ) ? $cortado->respuesta : array( 'cortado' => $cortado->respuesta );
		}

		return null;
	}

	/**
	 * El valor de una meta.
	 *
	 * @param int    $id  Inscripción.
	 * @param string $key Clave.
	 * @return string
	 */
	private function meta( int $id, string $key ): string {
		return (string) ( $GLOBALS['_wp_stores']['post_meta'][ $id ][ '_convoca_' . $key ] ?? '' );
	}

	/**
	 * Cambiar de estado: se guarda el estado y el pago.
	 */
	public function test_cambiar_estado(): void {
		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'lista_espera',
			'pagado'         => '1',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertTrue( $respuesta['ok'] );
		$this->assertSame( 'lista_espera', $this->meta( 410, 'estado' ) );
		$this->assertSame( '1', $this->meta( 410, 'pagado' ) );
	}

	/**
	 * Un cambio de estado sin el campo de pago no toca «pagado».
	 *
	 * Antes, cambiar de estado sin marcar la casilla ponía pagado=0 y vaciaba los informes
	 * (auditoría 2026-12, enroll#155).
	 */
	public function test_cambiar_estado_sin_el_campo_no_toca_pagado(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_pagado'] = '1';
		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'lista_espera',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertTrue( $respuesta['ok'] );
		$this->assertSame( '1', $this->meta( 410, 'pagado' ), 'el pago se queda como estaba' );
	}

	/**
	 * Con el campo oculto a 0 (desmarcar la casilla) sí se desmarca.
	 */
	public function test_desmarcar_pagado_con_el_campo(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_pagado'] = '1';
		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'lista_espera',
			'pagado'         => '0',
		);

		$this->llamar( 'ajax_change_state' );

		$this->assertSame( '0', $this->meta( 410, 'pagado' ) );
	}

	/**
	 * Un estado que no existe no se guarda: ni el estado ni el pago.
	 */
	public function test_estado_invalido_no_guarda(): void {
		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'inventado',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertStringContainsString( 'Estado no válido', (string) $respuesta['data'] );
		$this->assertSame( 'pendiente', $this->meta( 410, 'estado' ), 'no se toca' );
	}

	/**
	 * Sin capacidad de check-in ni de administración, manda la actividad: si no es suya, no se toca.
	 */
	public function test_sin_permiso_sobre_la_actividad(): void {
		$GLOBALS['convoca_test_caps']           = array( 'convoca_manage_checkin' => false, 'manage_options' => false );
		$GLOBALS['_wp_stores']['post_meta'][61] = array( '_convoca_responsables' => '7,9' );
		$_POST                                  = array(
			'inscripcion_id' => '410',
			'estado'         => 'lista_espera',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertStringContainsString( 'Sin permisos', (string) $respuesta['data'] );
		$this->assertSame( 'pendiente', $this->meta( 410, 'estado' ), 'no se guarda nada' );
	}

	/**
	 * Check-in: alterna entre «si» y «no», y devuelve la etiqueta que ve el monitor.
	 */
	public function test_alternar_checkin(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado'] = 'confirmada';
		$_POST = array( 'inscripcion_id' => '410' );

		$this->llamar( 'ajax_toggle_checkin' );
		$this->assertSame( 'si', $this->meta( 410, 'asistencia' ) );
		$this->assertNotEmpty( $this->meta( 410, 'checkin_hora' ), 'el botón de la lista sella la hora' );

		$this->llamar( 'ajax_toggle_checkin' );
		$this->assertSame( 'no', $this->meta( 410, 'asistencia' ), 'vuelve a «no»' );
	}

	/**
	 * Una inscripción cancelada no se puede marcar desde la lista (enroll#81).
	 */
	public function test_no_marca_una_cancelada(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado'] = 'cancelada';
		$_POST = array( 'inscripcion_id' => '410' );

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertSame( '', $this->meta( 410, 'asistencia' ), 'no se marca una cancelada' );
	}

	/**
	 * Check-in: la etiqueta que se devuelve acompaña al estado nuevo.
	 */
	public function test_checkin_devuelve_la_etiqueta(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado'] = 'confirmada';
		$_POST = array( 'inscripcion_id' => '410' );

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertSame( 'si', $respuesta['data']['asistencia'] );
		$this->assertSame( 'Registrado', $respuesta['data']['label'] );
	}

	/**
	 * Check-in sin id: error claro, no un 200 mudo.
	 */
	public function test_checkin_sin_id(): void {
		$_POST = array();

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertStringContainsString( 'no válido', (string) $respuesta['data'] );
	}

	/**
	 * Check-in de una actividad ajena: no se toca.
	 */
	public function test_checkin_sin_permiso(): void {
		$GLOBALS['convoca_test_caps']           = array( 'convoca_manage_checkin' => false, 'manage_options' => false );
		$GLOBALS['_wp_stores']['post_meta'][61] = array( '_convoca_responsables' => '7,9' );
		$_POST                                  = array( 'inscripcion_id' => '410' );

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertSame( '', $this->meta( 410, 'asistencia' ) );
	}

	/**
	 * Marcar «pagado» y confirmar en una actividad de pago: el panel lo acepta.
	 *
	 * Antes la casilla se guardaba y `confirmar()` se llamaba sin ella, así que la actividad de pago
	 * rechazaba confirmar algo ya cobrado mientras la REST sí lo permitía (enroll#164).
	 */
	public function test_confirmar_cobrado_en_mano_desde_el_panel(): void {
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_requiere_pago'] = '1';
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'] = '5';

		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'confirmada',
			'pagado'         => '1',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertTrue( $respuesta['ok'], 'el mostrador cobró: puede confirmar' );
		$this->assertSame( 'confirmada', $this->meta( 410, 'estado' ) );
		$this->assertSame( '1', $this->meta( 410, 'pagado' ) );
	}

	/**
	 * Confirmar sin marcar «pagado» en una actividad de pago: se rechaza y no queda como cobrado.
	 */
	public function test_confirmar_sin_cobro_en_actividad_de_pago_se_rechaza(): void {
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_requiere_pago'] = '1';
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'] = '5';

		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'confirmada',
			'pagado'         => '0',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertFalse( $respuesta['ok'], 'sin cobro no se confirma' );
		$this->assertSame( 'pendiente', $this->meta( 410, 'estado' ) );
		$this->assertSame( '', $this->meta( 410, 'pagado' ), 'un rechazo no puede dejar la inscripción como cobrada' );
	}

	/**
	 * Siembra una inscripción de otra actividad (62) y limita el ámbito a la 61.
	 *
	 * @param string $estado Estado inicial de la inscripción ajena.
	 * @return void
	 */
	private function sembrar_ajena( string $estado = 'pendiente' ): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_delegados_actividades'] = array( '1' => array( 61 ) );

		$ajena                        = new \WP_Post();
		$ajena->ID                    = 420;
		$ajena->post_type             = 'inscripcion';
		$GLOBALS['_wp_stores']['posts'][420] = $ajena;
		$GLOBALS['_wp_stores']['post_meta'][420] = array(
			'_convoca_actividad_id' => 62,
			'_convoca_estado'       => $estado,
			'_convoca_asistencia'   => '',
		);
		$GLOBALS['_wp_stores']['post_meta'][62] = array( '_convoca_responsables' => '7' );
	}

	/**
	 * Tener `convoca_manage_checkin` no da permiso para cambiar el estado de una actividad ajena.
	 */
	public function test_checkin_no_salta_el_ambito_al_cambiar_estado(): void {
		$this->sembrar_ajena();
		$GLOBALS['convoca_test_caps'] = array(
			'convoca_manage_checkin' => true,
			'manage_inscripciones'   => true,
			'manage_options'         => false,
			'convoca_manage_enroll'  => false,
		);
		$_POST = array(
			'inscripcion_id' => '420',
			'estado'         => 'confirmada',
			'pagado'         => '1',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertFalse( $respuesta['ok'], 'fuera de su ámbito' );
		$this->assertStringContainsString( 'Sin permisos', (string) $respuesta['data'] );
		$this->assertSame( 'pendiente', $this->meta( 420, 'estado' ) );
		$this->assertSame( '', $this->meta( 420, 'pagado' ), 'tampoco marca pagado' );
	}

	/**
	 * Tener `convoca_manage_checkin` no da permiso para marcar asistencia en una actividad ajena.
	 */
	public function test_checkin_no_salta_el_ambito_al_marcar_asistencia(): void {
		$this->sembrar_ajena( 'confirmada' );
		$GLOBALS['convoca_test_caps'] = array(
			'convoca_manage_checkin' => true,
			'manage_inscripciones'   => false,
			'manage_options'         => false,
			'convoca_manage_enroll'  => false,
		);
		$_POST = array( 'inscripcion_id' => '420' );

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertFalse( $respuesta['ok'], 'fuera de su ámbito' );
		$this->assertSame( '', $this->meta( 420, 'asistencia' ), 'no se marca' );
	}

	/**
	 * La capacidad de check-in solo sirve para asistencia: no cambia estados ni pagos.
	 */
	public function test_solo_checkin_no_cambia_estado_ni_pagado(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_delegados_actividades'] = array( '1' => array( 61 ) );
		$GLOBALS['convoca_test_caps'] = array(
			'convoca_manage_checkin' => true,
			'manage_inscripciones'   => false,
			'manage_options'         => false,
			'convoca_manage_enroll'  => false,
		);
		$_POST = array(
			'inscripcion_id' => '410',
			'estado'         => 'confirmada',
			'pagado'         => '1',
		);

		$respuesta = $this->llamar( 'ajax_change_state' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertStringContainsString( 'Sin permisos', (string) $respuesta['data'] );
		$this->assertSame( 'pendiente', $this->meta( 410, 'estado' ) );
		$this->assertSame( '', $this->meta( 410, 'pagado' ) );
	}

	/**
	 * La capacidad de check-in tampoco sirve para reenviar correos.
	 */
	public function test_solo_checkin_no_reenvia_correo(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_delegados_actividades'] = array( '1' => array( 61 ) );
		$GLOBALS['convoca_test_caps'] = array(
			'convoca_manage_checkin' => true,
			'manage_inscripciones'   => false,
			'manage_options'         => false,
			'convoca_manage_enroll'  => false,
		);
		$_POST = array( 'inscripcion_id' => '410' );

		$respuesta = $this->llamar( 'ajax_resend_email' );

		$this->assertFalse( $respuesta['ok'] );
		$this->assertStringContainsString( 'Sin permisos', (string) $respuesta['data'] );
	}

	/**
	 * Un monitor de la actividad sí puede marcar el check-in de la suya.
	 */
	public function test_monitor_de_la_actividad_marca_su_checkin(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_delegados_actividades'] = array( '1' => array( 61 ) );
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado'] = 'confirmada';
		$GLOBALS['convoca_test_caps'] = array(
			'convoca_manage_checkin' => true,
			'manage_inscripciones'   => true,
			'manage_options'         => false,
			'convoca_manage_enroll'  => false,
		);
		$_POST = array( 'inscripcion_id' => '410' );

		$respuesta = $this->llamar( 'ajax_toggle_checkin' );

		$this->assertTrue( $respuesta['ok'] );
		$this->assertSame( 'si', $this->meta( 410, 'asistencia' ) );
	}
}
