<?php
/**
 * El aforo se mueve con SQL directo y hay que invalidar la caché.
 *
 * `UPDATE ... SET meta_value = CAST(...)` es atómico y con la condición en el `WHERE`, pero WordPress
 * no se entera: la caché de meta del post seguía sirviendo el valor de antes y la ficha de la
 * actividad enseñaba plazas viejas hasta que algo la limpiara (enroll#168).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\CPT_Inscripcion;
use Convoca\Enroll\Estados;
use PHPUnit\Framework\TestCase;

final class CacheAforoTest extends TestCase {

	/**
	 * Actividad con una inscripción pendiente.
	 *
	 * @param int $actividad Actividad.
	 * @param int $inscripcion Inscripción.
	 * @return void
	 */
	private function sembrar( int $actividad = 300, int $inscripcion = 700 ): void {
		$GLOBALS['_wp_stores']['post_meta'][ $actividad ]['plazas_disponibles'] = '5';
		$GLOBALS['_convoca_post_cache_limpias'] = array();

		CPT_Inscripcion::update_meta( $inscripcion, 'actividad_id', $actividad );
		CPT_Inscripcion::update_meta( $inscripcion, 'estado', 'pendiente' );
	}

	/**
	 * Confirmar una inscripción descuenta plaza e invalida la caché de la actividad.
	 */
	public function test_confirmar_invalida_la_cache_de_la_actividad(): void {
		$this->sembrar();

		$resultado = Estados::cambiar( 700, 'confirmada' );

		$this->assertTrue( $resultado );
		$this->assertContains( 300, (array) $GLOBALS['_convoca_post_cache_limpias'], 'la ficha no puede seguir enseñando las plazas de antes' );
	}

	/**
	 * Cancelar una confirmada devuelve la plaza e invalida la caché.
	 */
	public function test_liberar_plaza_invalida_la_cache(): void {
		$this->sembrar();
		CPT_Inscripcion::update_meta( 700, 'estado', 'confirmada' );

		$resultado = Estados::cambiar( 700, 'cancelada' );

		$this->assertTrue( $resultado );
		$this->assertContains( 300, (array) $GLOBALS['_convoca_post_cache_limpias'] );
	}

	/**
	 * Sin cambio de plazas no se invalida nada: no se toca la caché por gusto.
	 */
	public function test_sin_mover_plazas_no_se_invalida(): void {
		$this->sembrar();

		Estados::cambiar( 700, 'pendiente' );

		$this->assertSame( array(), (array) $GLOBALS['_convoca_post_cache_limpias'] );
	}
}
