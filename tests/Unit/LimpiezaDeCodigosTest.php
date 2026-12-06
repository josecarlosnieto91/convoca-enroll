<?php

/**
 * La limpieza de códigos no se lleva una reserva en curso.
 *
 * El código se reserva **antes** de crear el post de la inscripción. Con un `DELETE` que solo miraba
 * `post_id NOT IN (SELECT ID FROM wp_posts)`, si el cron coincidía con un alta en curso el código
 * recién reservado desaparecía y la inscripción fallaba (enroll#180).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;

/**
 * Solo se borra lo que lleva tiempo huérfano.
 */
final class LimpiezaDeCodigosTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_stores'] = array( 'options' => array(), 'post_meta' => array(), 'transients' => array(), 'posts' => array(), 'queries' => array() );
	}

	/**
	 * La tabla apunta cuándo se creó cada código, para poder distinguir lo viejo de lo reciente.
	 */
	public function test_la_tabla_guarda_la_fecha(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php' );

		$this->assertStringContainsString( 'created_at datetime NOT NULL', $fuente, 'la columna existe' );
		$this->assertStringContainsString( 'KEY created_at (created_at)', $fuente, 'y tiene índice, que la consulta lo usa' );
	}

	/**
	 * La limpieza exige antigüedad: sin eso, borra una reserva en curso.
	 */
	public function test_la_limpieza_no_toca_lo_recien_reservado(): void {
		Motor_Inscripcion::cleanup_orphan_codes();

		$borrados = array_values(
			array_filter(
				(array) ( $GLOBALS['_wp_stores']['queries'] ?? array() ),
				static fn( $q ) => false !== stripos( (string) $q, 'DELETE FROM' ) && false !== stripos( (string) $q, 'reservation_codes' )
			)
		);

		$this->assertNotEmpty( $borrados, 'hay una consulta de limpieza' );

		foreach ( $borrados as $sql ) {
			// Con `(?!>)`: la condición de «fila sin fecha» es `created_at <> …` y **contiene** la
			// subcadena `created_at <`. Buscar la cadena a secas daba por buena esta prueba incluso sin
			// la condición de edad — lo comprobé quitándola y viendo que seguía en verde.
			$this->assertMatchesRegularExpression(
				'/created_at <(?!>)/',
				(string) $sql,
				'solo se borra lo que lleva tiempo huérfano'
			);
			$this->assertStringContainsString( "created_at <> '0000-00-00 00:00:00'", $sql, 'y nunca una fila sin fecha, que es una migración a medias' );
		}
	}

	/**
	 * El alta apunta la fecha al reservar y al vincular.
	 */
	public function test_el_codigo_se_inserta_con_fecha(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php' );

		$this->assertSame(
			2,
			substr_count( $fuente, "'created_at' => current_time( 'mysql' )" ),
			'al generar el código y al vincularlo'
		);
	}
}
