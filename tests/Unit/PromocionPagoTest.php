<?php
/**
 * Promoción desde la lista de espera: estado y momento del cobro.
 *
 * Dos fallos de la auditoría de diciembre (enroll#163):
 * 1. El pago se creaba **dentro** de la transacción, así que una reversión dejaba un cobro en la
 *    pasarela sin promoción.
 * 2. Si el importe era 0, la persona subía con estado `pendiente_pago` y sin pago: caducaba sin
 *    poder pagar nada, porque no había nada que pagar.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\CPT_Actividad;
use Convoca\Enroll\Motor_Inscripcion;
use Convoca\Enroll\Promocion_Pago;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

final class PromocionPagoTest extends TestCase {

	/**
	 * Actividad con la configuración pedida e inscripción asociada.
	 *
	 * @param bool  $requiere_pago ¿La actividad es de pago?
	 * @param float $precio        Precio general.
	 * @return void
	 */
	private function sembrar( bool $requiere_pago, float $precio = 0.0 ): void {
		$GLOBALS['_wp_stores']['post_meta'] = array(
			61 => array(
				'_convoca_requiere_pago' => $requiere_pago ? '1' : '',
				'_convoca_precio_socio' => (string) $precio,
			),
			900 => array(
				'_convoca_actividad_id'   => '61',
				'_convoca_tipo_inscripcion' => '',
			),
		);
	}

	/**
	 * Vacía la cola de pagos pendientes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$prop = new ReflectionProperty( Motor_Inscripcion::class, 'pagos_pendientes' );
		$prop->setValue( null, array() );
	}

	/**
	 * Actividad gratuita: se promueve confirmada.
	 */
	public function test_actividad_gratuita_promueve_confirmada(): void {
		$this->sembrar( false );

		$this->assertSame( 'confirmada', Promocion_Pago::estado_de_promocion( 900, 61 ) );
	}

	/**
	 * Actividad de pago con importe cero: también confirmada.
	 *
	 * Es el arreglo del issue: antes quedaba en `pendiente_pago` sin ningún pago que hacer y caducaba.
	 */
	public function test_pago_con_importe_cero_promueve_confirmada(): void {
		$this->sembrar( true, 0.0 );

		$this->assertSame( 'confirmada', Promocion_Pago::estado_de_promocion( 900, 61 ) );
		$this->assertSame( 0, Promocion_Pago::importe_cents( 900, 61 ) );
	}

	/**
	 * Actividad de pago con importe: queda pendiente de pago.
	 */
	public function test_pago_con_importe_queda_pendiente(): void {
		$this->sembrar( true, 15.0 );

		$this->assertSame( 1500, Promocion_Pago::importe_cents( 900, 61 ) );
		$this->assertSame( 'pendiente_pago', Promocion_Pago::estado_de_promocion( 900, 61 ) );
	}

	/**
	 * Un pago de importe cero no crea nada en la pasarela, aunque se le pida.
	 */
	public function test_importe_cero_no_crea_pago(): void {
		$this->sembrar( true, 0.0 );

		Promocion_Pago::crear( 900, 61, 'pendiente_pago' );

		$this->assertArrayNotHasKey( '_convoca_pago_id', $GLOBALS['_wp_stores']['post_meta'][900] ?? array() );
	}

	/**
	 * La cola de pagos se vacía al revertir: no se cobra lo que no se promovió.
	 */
	public function test_un_rollback_no_deja_pagos_encolados(): void {
		$abrir   = new ReflectionMethod( Motor_Inscripcion::class, 'abrir_transaccion' );
		$cerrar  = new ReflectionMethod( Motor_Inscripcion::class, 'cerrar_transaccion' );
		$cola    = new ReflectionProperty( Motor_Inscripcion::class, 'pagos_pendientes' );

		$abrir->invoke( null );
		$cola->setValue( null, array( array( 900, 61, 'pendiente_pago' ) ) );
		$cerrar->invoke( null, false );

		$this->assertSame( array(), $cola->getValue(), 'revertido: no hay nada que cobrar' );
	}
}
