<?php
/**
 * Una promoción desde la lista de espera reinicia el plazo de caducidad.
 *
 * La inscripción puede llevar semanas apuntada: si al promoverla a `pendiente_pago` no se sella
 * `_convoca_pendiente_desde`, la caducidad cuenta desde el alta y la siguiente pasada horaria la
 * cierra, vaciando la lista de espera en cascada (H-017).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Caducidad;
use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/Caducidad.php';
require_once dirname( __DIR__, 2 ) . '/includes/Estados.php';

/**
 * Promoción y caducidad.
 */
final class PromocionCaducidadTest extends TestCase {

	/**
	 * Prepara el caso.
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
		$GLOBALS['convoca_test_posts']       = array();
		$GLOBALS['convoca_test_actions']     = array();
		( new ReflectionProperty( Motor_Inscripcion::class, 'transaccion_abierta' ) )->setValue( null, 0 );
		( new ReflectionProperty( Motor_Inscripcion::class, 'pagos_pendientes' ) )->setValue( null, array() );
	}

	/**
	 * La promovida a pago no caduca en la siguiente pasada por tener un alta antigua.
	 */
	public function test_la_promocion_a_pago_reinicia_el_plazo_de_caducidad(): void {
		$ahora = time();

		$actividad              = new \WP_Post();
		$actividad->ID          = 61;
		$actividad->post_type   = 'actividad';
		$actividad->post_status = 'publish';

		$inscripcion             = new \WP_Post();
		$inscripcion->ID         = 71;
		$inscripcion->post_type  = 'inscripcion';
		$inscripcion->post_date  = gmdate( 'Y-m-d H:i:s', $ahora - ( 500 * HOUR_IN_SECONDS ) );

		$GLOBALS['_wp_stores']['posts'][61] = $actividad;
		$GLOBALS['_wp_stores']['posts'][71] = $inscripcion;
		$GLOBALS['convoca_test_posts']      = array( $inscripcion );

		$GLOBALS['_wp_stores']['post_meta'][61] = array(
			'_convoca_requiere_pago'      => '1',
			'_convoca_precio_socio'       => '15',
			'_convoca_plazas_disponibles' => '3',
			'_convoca_caducidad_horas'    => '48',
		);
		$GLOBALS['_wp_stores']['post_meta'][71] = array(
			'_convoca_actividad_id' => '61',
			'_convoca_estado'       => 'lista_espera',
			'_convoca_es_socio'     => '0',
			'_convoca_email'        => 'espera@example.test',
		);

		$this->assertTrue( Motor_Inscripcion::promover_inscripcion( 71, 61 ) );

		$meta = $GLOBALS['_wp_stores']['post_meta'][71];
		$this->assertArrayHasKey( '_convoca_pendiente_desde', $meta, 'la promoción sella el inicio de la espera' );
		$this->assertGreaterThanOrEqual( $ahora, (int) $meta['_convoca_pendiente_desde'], 'el plazo empieza ahora, no en el alta' );

		// El UPDATE atómico de la promoción deja el estado en pendiente_pago; el doble no lo aplica.
		$meta['_convoca_estado']                         = 'pendiente_pago';
		$GLOBALS['_wp_stores']['post_meta'][71]          = $meta;

		$this->assertSame( 0, Caducidad::expirar( $ahora ), 'la siguiente pasada horaria no la cierra' );
		$this->assertSame( 'pendiente_pago', (string) $GLOBALS['_wp_stores']['post_meta'][71]['_convoca_estado'] );
	}
}
