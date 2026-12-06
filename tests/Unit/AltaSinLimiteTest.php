<?php
/**
 * El alta manual no está limitada por IP.
 *
 * El motor aplicaba 5 altas por hora y por IP. El controlador público ya lo hace, así que el límite
 * del motor solo servía para frenar al mostrador: tras cinco altas en una hora, la recepción se
 * quedaba bloqueada, y un límite por IP no distingue a la persona del mostrador de un visitante
 * (enroll#167).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;

final class AltaSinLimiteTest extends TestCase {

	/**
	 * Actividad publicada lista para inscribirse.
	 *
	 * @return void
	 */
	private function sembrar(): void {
		$actividad              = new \WP_Post();
		$actividad->ID          = 61;
		$actividad->post_type   = 'actividad';
		$actividad->post_status = 'publish';
		$actividad->post_title  = 'Limpieza de playa';

		$GLOBALS['_wp_stores']['posts'][61] = $actividad;
		$GLOBALS['_wp_stores']['post_meta'][61] = array(
			'_convoca_plazas_disponibles' => '20',
			'_convoca_plazas_totales'     => '20',
			'_convoca_requiere_pago'      => '',
		);
		$GLOBALS['convoca_test_posts'] = array( $actividad );
	}

	/**
	 * Con el cubo del motor agotado, el alta sigue adelante.
	 *
	 * Es exactamente el caso del mostrador: el motor ya no mira ese cubo porque quien limita es el
	 * controlador público.
	 */
	public function test_el_cubo_del_motor_no_frena_el_alta(): void {
		$this->sembrar();

		$GLOBALS['convoca_test_rate_ok'] = array( 'enroll_inscribir' => false );

		$resultado = Motor_Inscripcion::inscribir(
			61,
			array(
				'nombre'     => 'Ana',
				'email'      => 'ana@ejemplo.test',
				'consentimiento' => '1',
			)
		);

		// Lo que se mide es que el motor **no** corte por el cubo. Otros errores de validación
		// (dominio de correo, consentimiento) son legítimos y no tienen nada que ver.
		if ( is_wp_error( $resultado ) ) {
			$this->assertNotSame( 'rate_limit', $resultado->get_error_code(), 'el motor no limita por IP' );
		} else {
			$this->assertIsInt( $resultado );
		}

		unset( $GLOBALS['convoca_test_rate_ok'] );
	}
}
