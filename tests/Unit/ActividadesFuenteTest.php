<?php
/**
 * Fuente de actividades (enroll#185).
 *
 * Lo que se acredita aquí: una entrada que Core marca como evento cuenta como actividad inscribible y sus
 * fechas y su lugar se leen de la meta de Core; cualquier otro objeto sigue fuera.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests\Unit;

use Convoca\Enroll\Actividades_Fuente;
use PHPUnit\Framework\TestCase;

/**
 * Fuente de actividades.
 */
class ActividadesFuenteTest extends TestCase {

	/**
	 * Almacén limpio en cada prueba.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		// No se vacía el almacén entero: otras claves (opciones, atributos) las crea el arranque del arnés y
		// borrarlas dejaba a las pruebas siguientes con `null` donde esperaban un array.
		$GLOBALS['_wp_stores']                = is_array( $GLOBALS['_wp_stores'] ?? null ) ? $GLOBALS['_wp_stores'] : array();
		$GLOBALS['_wp_stores']['posts']       = array();
		$GLOBALS['_wp_stores']['post_meta']   = array();
	}

	/**
	 * Siembra un objeto con su tipo y su meta.
	 *
	 * @param int                  $id   Id.
	 * @param string               $tipo Tipo de contenido.
	 * @param array<string, mixed> $meta Meta.
	 * @return void
	 */
	private function sembrar( int $id, string $tipo, array $meta = array() ): void {
		// El doble de `WP_Post` de este arnés no tiene constructor: se rellenan las propiedades.
		$post            = new \WP_Post();
		$post->ID        = $id;
		$post->post_type = $tipo;

		$GLOBALS['_wp_stores']['posts'][ $id ]     = $post;
		$GLOBALS['_wp_stores']['post_meta'][ $id ] = $meta;
	}

	/**
	 * El CPT propio siempre es actividad.
	 *
	 * @return void
	 */
	public function test_el_cpt_es_actividad(): void {
		$this->sembrar( 10, 'actividad' );

		$this->assertTrue( Actividades_Fuente::es_actividad( 10 ) );
	}

	/**
	 * Una entrada marcada como evento también.
	 *
	 * @return void
	 */
	public function test_una_entrada_con_evento_es_actividad(): void {
		$this->sembrar( 11, 'post', array( '_convoca_has_event' => '1' ) );

		$this->assertTrue( Actividades_Fuente::es_actividad( 11 ) );
	}

	/**
	 * Una entrada normal no lo es.
	 *
	 * @return void
	 */
	public function test_una_entrada_sin_evento_no_es_actividad(): void {
		$this->sembrar( 12, 'post' );

		$this->assertFalse( Actividades_Fuente::es_actividad( 12 ) );
	}

	/**
	 * Ni una página, aunque tenga la meta.
	 *
	 * @return void
	 */
	public function test_una_pagina_no_es_actividad(): void {
		$this->sembrar( 13, 'page', array( '_convoca_has_event' => '1' ) );

		$this->assertFalse( Actividades_Fuente::es_actividad( 13 ) );
	}

	/**
	 * Sin objeto no hay actividad.
	 *
	 * @return void
	 */
	public function test_un_id_que_no_existe_no_es_actividad(): void {
		$this->assertFalse( Actividades_Fuente::es_actividad( 999 ) );
	}

	/**
	 * Las fechas y el lugar de una entrada salen de la meta de Core.
	 *
	 * @return void
	 */
	public function test_lee_la_fecha_y_el_lugar_de_core(): void {
		$this->sembrar(
			14,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_start_date'   => '2026-12-13T11:00',
				'_convoca_event_end_date'     => '2026-12-13T13:30',
				'_convoca_event_address'      => 'Playa de Vega, Ribadesella',
			)
		);

		$this->assertSame( '2026-12-13 11:00:00', Actividades_Fuente::inicio( 14 ) );
		$this->assertSame( '2026-12-13 13:30:00', Actividades_Fuente::fin( 14 ) );
		$this->assertSame( 'Playa de Vega, Ribadesella', Actividades_Fuente::lugar( 14 ) );
	}

	/**
	 * Si la actividad tiene meta propia, manda la suya.
	 *
	 * @return void
	 */
	public function test_la_meta_propia_tiene_prioridad(): void {
		$this->sembrar(
			15,
			'actividad',
			array(
				'_convoca_fecha_inicio' => '2027-01-10 09:00:00',
				'_convoca_ubicacion'    => 'Sede',
				'_convoca_event_start_date' => '2026-12-13T11:00',
				'_convoca_event_address'    => 'Otro sitio',
			)
		);

		$this->assertSame( '2027-01-10 09:00:00', Actividades_Fuente::inicio( 15 ) );
		$this->assertSame( 'Sede', Actividades_Fuente::lugar( 15 ) );
	}
}
