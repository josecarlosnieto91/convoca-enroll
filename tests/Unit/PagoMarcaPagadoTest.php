<?php
/**
 * Un pago cobrado por la pasarela deja la inscripción como pagada.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Payment_Listener;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría 2026-12 (enroll#155): el pago online nunca escribía `pagado`, así que «Ingresos»
 * excluía todo lo cobrado por la pasarela y la columna «Pagado» salía vacía.
 */
class PagoMarcaPagadoTest extends TestCase {

	/**
	 * Arnés limpio.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores']['post_meta']  = array();
		$GLOBALS['_wp_stores']['options']    = array();
		$GLOBALS['_wp_stores']['sent_mail']  = array();
		$GLOBALS['_wp_stores']['transients'] = array();
		$GLOBALS['_wp_stores']['posts']      = array();
		$GLOBALS['convoca_test_posts']       = array();
		$GLOBALS['convoca_test_caps']        = array();
	}

	/**
	 * Siembra un post en los dos almacenes (get_post y get_posts).
	 *
	 * @param int    $id   Identificador.
	 * @param string $tipo Tipo de contenido.
	 * @return void
	 */
	private function post( int $id, string $tipo ): void {
		$post              = new \stdClass();
		$post->ID          = $id;
		$post->post_type   = $tipo;
		$post->post_status = 'publish';

		$GLOBALS['convoca_test_posts'][ $id ]  = $post;
		$GLOBALS['_wp_stores']['posts'][ $id ] = $post;
	}

	/**
	 * Al aplicar el pago se marca la inscripción como pagada.
	 */
	public function test_el_pago_completado_marca_pagado(): void {
		$this->post( 410, 'inscripcion' );
		$this->post( 61, 'actividad' );
		$this->post( 500, 'convoca_pago' );

		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado']       = 'pendiente_pago';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_actividad_id'] = '61';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin']       = 'enroll';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin_id']    = '410';

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$meta = $GLOBALS['_wp_stores']['post_meta'][410];

		$this->assertSame( '1', (string) ( $meta['_convoca_pagado'] ?? '' ), 'el pago aplicado se marca como pagado' );
		$this->assertSame( '500', (string) ( $meta['_convoca_pago_aplicado_id'] ?? '' ) );
	}

	/**
	 * Un cobro sobre una inscripción cancelada no se descarta en silencio: se marca y se avisa.
	 */
	public function test_cobro_sobre_cancelada_pide_revision_y_avisa(): void {
		$this->post( 410, 'inscripcion' );
		$this->post( 500, 'convoca_pago' );

		$GLOBALS['_wp_stores']['options']['admin_email']              = 'secretaria@ejemplo.test';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado']  = 'cancelada';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_nombre']  = 'Ana';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_email']   = 'ana@ejemplo.test';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin']    = 'enroll';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin_id'] = '410';

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array( 'method' => 'tarjeta' ) );

		$meta = $GLOBALS['_wp_stores']['post_meta'][410];

		$this->assertSame( '1', (string) ( $meta['_convoca_needs_manual_review'] ?? '' ), 'queda para revisión' );
		$this->assertStringContainsString( 'reembolsar', (string) ( $meta['_convoca_review_note'] ?? '' ) );
		$this->assertArrayNotHasKey( '_convoca_pagado', $meta, 'no se marca pagada una cancelada' );
		$this->assertNotEmpty( $GLOBALS['_wp_stores']['sent_mail'] ?? array(), 'se avisa a secretaría' );
	}

	/**
	 * Un cobro sobre una inscripción expirada también se revisa.
	 */
	public function test_cobro_sobre_expirada_pide_revision(): void {
		$this->post( 410, 'inscripcion' );
		$this->post( 500, 'convoca_pago' );

		$GLOBALS['_wp_stores']['options']['admin_email']               = 'secretaria@ejemplo.test';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado']    = 'expirada';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin']    = 'enroll';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin_id'] = '410';

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'enroll', 410, array() );

		$this->assertSame( '1', (string) ( $GLOBALS['_wp_stores']['post_meta'][410]['_convoca_needs_manual_review'] ?? '' ) );
	}

	/**
	 * Un pago de otro plugin no toca la inscripción.
	 */
	public function test_un_pago_de_otro_origen_no_marca_nada(): void {
		$this->post( 410, 'inscripcion' );
		$this->post( 500, 'convoca_pago' );

		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_estado']    = 'pendiente_pago';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin']    = 'members';
		$GLOBALS['_wp_stores']['post_meta'][500]['_convoca_origin_id'] = '410';

		$listener = new Payment_Listener();
		$listener->on_payment_completed( 500, 'members', 410, array() );

		$this->assertArrayNotHasKey( '_convoca_pagado', $GLOBALS['_wp_stores']['post_meta'][410] );
	}
}
