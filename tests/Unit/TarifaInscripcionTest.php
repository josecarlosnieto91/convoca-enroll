<?php
/**
 * La tarifa la decide el servidor, no el formulario.
 *
 * Hallazgo crítico de la auditoría 2026-12 (enroll#150): el socio que se inscribe a sí mismo
 * podía mandar `tipo_inscripcion=general`; el tipo no casaba con ningún precio, el importe salía
 * 0 € y la plaza quedaba «confirmada» en una actividad de pago.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Form_Inscripcion;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/public/class-form-inscripcion.php';

/**
 * Decisión de tipo e importe.
 */
final class TarifaInscripcionTest extends TestCase {

	/**
	 * Meta de una actividad de pago: 5 € socio, 7 € socio de día.
	 *
	 * @return array<string, mixed>
	 */
	private function meta_pago(): array {
		return array(
			'requiere_pago'     => true,
			'precio_socio'      => '5.00',
			'precio_socio_dia'  => '7.00',
		);
	}

	/**
	 * El socio que se inscribe a sí mismo no se queda sin tarifa.
	 */
	public function test_socio_que_se_inscribe_a_si_mismo_paga_la_tarifa_de_socio(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, false, false, true, false, 'general', $this->meta_pago() );

		$this->assertIsArray( $r );
		$this->assertSame( 'socio', $r['tipo'] );
		$this->assertSame( 5.0, $r['importe'] );
	}

	/**
	 * Un tipo manipulado no puede acabar en 0 €: es un error.
	 */
	public function test_un_tipo_fuera_de_la_lista_blanca_es_un_error(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, false, false, true, true, 'general', $this->meta_pago() );

		$this->assertInstanceOf( \WP_Error::class, $r );
		$this->assertSame( 'invalid_tipo_inscripcion', $r->get_error_code() );
	}

	/**
	 * Aunque mande «socio_dia», el socio que se inscribe a sí mismo va por «socio».
	 */
	public function test_el_tipo_del_socio_lo_fija_el_servidor(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, false, false, true, true, 'socio_dia', $this->meta_pago() );

		$this->assertSame( 'socio', $r['tipo'] );
		$this->assertSame( 5.0, $r['importe'] );
	}

	/**
	 * Un anónimo paga siempre la tarifa de socio de día.
	 */
	public function test_anonimo_paga_socio_de_dia(): void {
		$r = Form_Inscripcion::resolver_tarifa( false, false, false, true, true, 'general', $this->meta_pago() );

		$this->assertSame( 'socio_dia', $r['tipo'] );
		$this->assertSame( 7.0, $r['importe'] );
	}

	/**
	 * El socio que inscribe a un menor paga socio de día.
	 */
	public function test_menor_del_socio_paga_socio_de_dia(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, true, false, true, false, 'general', $this->meta_pago() );

		$this->assertSame( 'socio_dia', $r['tipo'] );
		$this->assertSame( 7.0, $r['importe'] );
	}

	/**
	 * El socio que inscribe a un acompañante adulto paga socio de día.
	 */
	public function test_acompanante_paga_socio_de_dia(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, false, true, true, false, 'general', $this->meta_pago() );

		$this->assertSame( 'socio_dia', $r['tipo'] );
		$this->assertSame( 7.0, $r['importe'] );
	}

	/**
	 * Actividad gratuita: el socio va como socio y no se cobra.
	 */
	public function test_actividad_gratuita_para_el_socio(): void {
		$r = Form_Inscripcion::resolver_tarifa( true, false, false, false, false, 'general', array( 'requiere_pago' => false ) );

		$this->assertSame( 'socio', $r['tipo'] );
		$this->assertSame( 0.0, $r['importe'] );
	}

	/**
	 * Actividad gratuita para un anónimo: invitado.
	 */
	public function test_actividad_gratuita_para_un_anonimo(): void {
		$r = Form_Inscripcion::resolver_tarifa( false, false, false, false, false, 'general', array( 'requiere_pago' => false ) );

		$this->assertSame( 'invitado', $r['tipo'] );
		$this->assertSame( 0.0, $r['importe'] );
	}
}
