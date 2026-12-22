<?php
/**
 * La promoción avisa una sola vez, fuera de la transacción y con el pago ya creado.
 *
 * Antes de H-018 `promover_inscripcion()` lanzaba el gancho dentro de la transacción (antes de
 * crear el pago) y `cancelar()` lo repetía después del COMMIT: el correo salía sin enlace de pago
 * y los suscriptores externos recibían el evento dos veces.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php';

/**
 * Aviso de promoción.
 */
final class PromocionAvisoTest extends TestCase {

	/**
	 * Prepara el caso y los dobles de la pasarela.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
			'queries'    => array(),
		);
		$GLOBALS['convoca_test_posts']     = array();
		$GLOBALS['convoca_test_actions']   = array();
		$GLOBALS['convoca_test_caps']      = array(
			'manage_options'        => false,
			'convoca_manage_enroll' => false,
		);
		$GLOBALS['pago_creado']            = null;
		$GLOBALS['pagos']                  = array();

		( new ReflectionProperty( Motor_Inscripcion::class, 'transaccion_abierta' ) )->setValue( null, 0 );
		( new ReflectionProperty( Motor_Inscripcion::class, 'pagos_pendientes' ) )->setValue( null, array() );
		if ( property_exists( Motor_Inscripcion::class, 'avisos_promocion' ) ) {
			( new ReflectionProperty( Motor_Inscripcion::class, 'avisos_promocion' ) )->setValue( null, array() );
		}

		if ( ! class_exists( 'Convoca\\Core\\Features' ) ) {
			eval( 'namespace Convoca\\Core; class Features { public static function is_gateway_active(): bool { return true; } }' );
		}
		if ( ! class_exists( 'Convoca\\Gateway\\Payment_Handler' ) ) {
			eval( 'namespace Convoca\\Gateway; class Payment_Handler { public static function create_payment( array $a ): array { $GLOBALS["pago_creado"] = $a; $GLOBALS["pagos"][] = $a; return array( "pago_id" => 99, "payment_url" => "https://pago.test/99" ); } public static function build_payment_url( int $id ): string { return "https://pago.test/" . $id; } }' );
		}
	}

	/**
	 * Actividad de pago con una confirmada y una persona en lista de espera.
	 *
	 * @return void
	 */
	private function escenario_espera(): void {
		$actividad              = new \WP_Post();
		$actividad->ID          = 61;
		$actividad->post_type   = 'actividad';
		$actividad->post_status = 'publish';
		$actividad->post_title  = 'Taller de pago';

		$confirmada             = new \WP_Post();
		$confirmada->ID         = 70;
		$confirmada->post_type  = 'inscripcion';
		$confirmada->post_date  = '2026-10-01 10:00:00';

		$espera                 = new \WP_Post();
		$espera->ID             = 71;
		$espera->post_type      = 'inscripcion';
		$espera->post_date      = '2026-10-02 10:00:00';

		$GLOBALS['_wp_stores']['posts'][61] = $actividad;
		$GLOBALS['_wp_stores']['posts'][70] = $confirmada;
		$GLOBALS['_wp_stores']['posts'][71] = $espera;
		$GLOBALS['convoca_test_posts']      = array( $espera );

		$GLOBALS['_wp_stores']['post_meta'][61] = array(
			'_convoca_fecha_inicio'       => gmdate( 'Y-m-d H:i:s', time() + ( 7 * DAY_IN_SECONDS ) ),
			'_convoca_plazas_disponibles' => '3',
			'_convoca_requiere_pago'      => '1',
			'_convoca_precio_socio'       => '15',
		);
		$GLOBALS['_wp_stores']['post_meta'][70] = array(
			'_convoca_actividad_id'   => '61',
			'_convoca_estado'         => 'confirmada',
			'_convoca_checkin_token'  => 'token',
		);
		$GLOBALS['_wp_stores']['post_meta'][71] = array(
			'_convoca_actividad_id'      => '61',
			'_convoca_estado'            => 'lista_espera',
			'_convoca_es_socio'          => '0',
			'_convoca_tipo_inscripcion'  => 'socio',
			'_convoca_email'             => 'espera@example.test',
		);
	}

	/**
	 * Acciones del gancho de promoción.
	 *
	 * @return array<int, mixed>
	 */
	private function avisos(): array {
		return array_values(
			array_filter(
				(array) ( $GLOBALS['convoca_test_actions'] ?? array() ),
				static fn( $a ) => 'convoca_enroll_inscripcion_promovida' === ( $a[0] ?? '' )
			)
		);
	}

	/**
	 * Cancelar avisa una sola vez y con el pago ya creado.
	 */
	public function test_cancelar_avisa_una_sola_vez_y_con_el_pago_creado(): void {
		$this->escenario_espera();

		$this->assertTrue( Motor_Inscripcion::cancelar( 70 ) );

		$avisos = $this->avisos();
		$this->assertCount( 1, $avisos, 'un solo aviso, no dos' );
		$this->assertSame( 71, (int) ( $avisos[0][2][0] ?? 0 ) );
		$this->assertSame( 61, (int) ( $avisos[0][2][1] ?? 0 ) );

		$meta_en_el_aviso = (array) ( $avisos[0][3][71] ?? array() );
		$this->assertSame( 99, (int) ( $meta_en_el_aviso['_convoca_pago_id'] ?? 0 ), 'el pago existía cuando se avisó' );
		$this->assertSame( 99, (int) ( $GLOBALS['_wp_stores']['post_meta'][71]['_convoca_pago_id'] ?? 0 ) );
		$this->assertCount( 1, $GLOBALS['pagos'], 'un solo cobro' );
	}

	/**
	 * Ampliar plazas también avisa después de crear el pago (no durante la promoción).
	 */
	public function test_promover_hasta_cubrir_avisa_con_el_pago_creado(): void {
		$this->escenario_espera();
		unset( $GLOBALS['_wp_stores']['post_meta'][70], $GLOBALS['_wp_stores']['posts'][70] );

		$this->assertSame( 1, Motor_Inscripcion::promover_hasta_cubrir( 61, 1 ) );

		$avisos = $this->avisos();
		$this->assertCount( 1, $avisos );
		$meta_en_el_aviso = (array) ( $avisos[0][3][71] ?? array() );
		$this->assertSame( 99, (int) ( $meta_en_el_aviso['_convoca_pago_id'] ?? 0 ), 'el pago ya estaba creado al avisar' );
	}

	/**
	 * Si el COMMIT falla no se avisa de una promoción que no llegó a existir.
	 */
	public function test_un_commit_fallido_no_avisa(): void {
		$this->escenario_espera();
		$GLOBALS['convoca_test_query_lanza'] = 'COMMIT';

		try {
			$resultado = Motor_Inscripcion::cancelar( 70 );
		} finally {
			unset( $GLOBALS['convoca_test_query_lanza'] );
		}

		$this->assertInstanceOf( \WP_Error::class, $resultado );
		$this->assertCount( 0, $this->avisos(), 'no se avisa dentro de la transacción' );
	}
}
