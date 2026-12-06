<?php
/**
 * Un pago que no se puede confirmar no se marca como aplicado.
 *
 * La marca `_convoca_pago_aplicado_id` se escribía **antes** de confirmar la inscripción, así que si
 * la confirmación fallaba —la plaza se agotó mientras el cliente pagaba— el pago quedaba como
 * aplicado. El reintento del aviso veía `aplicado === pago`, se saltaba el trabajo, y la inscripción
 * se quedaba pagada, sin plaza y sin que nadie la mirase (enroll#159).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Payment_Listener;
use PHPUnit\Framework\TestCase;

final class PagoFalloConfirmacionTest extends TestCase {

	/**
	 * Arnés limpio y una inscripción pendiente de pago sin plazas.
	 *
	 * @return void
	 */
	private function sembrar(): void {
		$GLOBALS['_wp_stores']['post_meta']    = array();
		$GLOBALS['_wp_stores']['options']      = array();
		$GLOBALS['_wp_stores']['sent_mail']    = array();
		$GLOBALS['_wp_stores']['transients']   = array();
		$GLOBALS['_wp_stores']['posts']        = array();
		$GLOBALS['_wp_stores']['queries']      = array();
		$GLOBALS['convoca_test_posts']         = array();
		$GLOBALS['convoca_test_caps']          = array();
		$GLOBALS['convoca_test_query_retorno'] = array( 'CAST(meta_value AS SIGNED) > 0' => 0 );

		foreach ( array( 410 => 'inscripcion', 61 => 'actividad', 500 => 'convoca_pago' ) as $id => $tipo ) {
			$post              = new \stdClass();
			$post->ID          = $id;
			$post->post_type   = $tipo;
			$post->post_status = 'publish';

			$GLOBALS['convoca_test_posts'][ $id ]  = $post;
			$GLOBALS['_wp_stores']['posts'][ $id ] = $post;
		}

		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado']         = 'pendiente_pago';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_actividad_id']   = '61';
		// Alta que no reservó plaza (desde el panel): al confirmar el cobro hay que descontarla, y
		// es cuando puede fallar por aforo.
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_plaza_consumida'] = '0';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_nombre']         = 'Ana';
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'] = '0';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin']         = 'enroll';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin_id']      = '410';
	}

	/**
	 * Si no hay plaza, el pago no queda como aplicado y el reintento puede volver a intentarlo.
	 */
	public function test_sin_plaza_el_pago_no_queda_como_aplicado(): void {
		$this->sembrar();

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$meta = $GLOBALS['_wp_stores']['post_meta'][410];

		$this->assertSame( '', (string) ( $meta['_convoca_pago_aplicado_id'] ?? '' ), 'un pago que no se pudo aplicar no se marca' );
		$this->assertSame( '1', (string) ( $meta['_convoca_needs_manual_review'] ?? '' ), 'queda para revisión' );
		$this->assertSame( '1', (string) ( $meta['_convoca_pagado'] ?? '' ), 'el dinero sí está cobrado' );
	}

	/**
	 * La inscripción sigue pendiente: no se confirma a medias.
	 */
	public function test_la_inscripcion_no_se_confirma_sin_plaza(): void {
		$this->sembrar();

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$this->assertNotSame( 'confirmada', (string) ( $GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado'] ?? '' ) );
	}

	/**
	 * El reintento del aviso vuelve a intentarlo en vez de decir «ya está».
	 */
	public function test_el_reintento_intenta_de_nuevo(): void {
		$this->sembrar();

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$antes = count( (array) $GLOBALS['_wp_stores']['queries'] );
		$GLOBALS['_wp_stores']['transients'] = array(); // el aviso llega otra vez, sin el dedupe de un minuto.
		$GLOBALS['_wp_stores']['options']    = array();
		// Alguien libera una plaza y el doble deja de simular el aforo agotado.
		$GLOBALS['convoca_test_query_retorno'] = array();
		$GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'] = '3';

		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$this->assertGreaterThan( $antes, count( (array) $GLOBALS['_wp_stores']['queries'] ), 'la segunda vez vuelve a trabajar' );
		$this->assertSame( '500', (string) ( $GLOBALS['_wp_stores']['post_meta'][410]['_convoca_pago_aplicado_id'] ?? '' ), 'ahora sí se aplica' );
	}
}
