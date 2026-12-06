<?php

/**
 * Pintar el listado no escribe en la base.
 *
 * `column_doc_voluntario` buscaba el documento de cada fila y, si lo encontraba, hacía
 * `update_post_meta()` sobre la inscripción. Un GET con efectos secundarios: dos consultas y una
 * escritura por fila, y el vínculo dependía de que alguien abriera la pantalla (enroll#177).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Inscriptions_List;
use PHPUnit\Framework\TestCase;

/**
 * El render, de solo lectura.
 */
final class ListadoSinEscriturasTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_stores'] = array( 'options' => array(), 'post_meta' => array(), 'transients' => array(), 'posts' => array() );
	}

	/*
	 * Aquí había un caso funcional —llamar a `column_doc_voluntario()` y exigir que no escribiera—, y
	 * resultó **vacuo**: al inyectar de nuevo el `update_post_meta`, seguía en verde, porque en el arnés
	 * el camino no se ejerce (`get_user_by` no devuelve el usuario). Un test que no recorre el camino no
	 * prueba nada, y en verde es peor que ninguno. Se queda la comprobación del fuente, que sí muerde:
	 * con el `update_post_meta` puesto, falla.
	 */

	/**
	 * Y el vínculo sí se pone donde toca: al crear el documento.
	 */
	public function test_el_documento_vincula_la_inscripcion_al_crearse(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/PDF_Compromiso.php' );

		$this->assertStringContainsString( 'vincular_inscripcion(', $fuente, 'el vínculo se pone al crear' );
		$this->assertStringNotContainsString(
			'update_post_meta( $item->ID',
			(string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-inscripciones.php' ),
			'y no al pintar'
		);
	}
}
