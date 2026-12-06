<?php

/**
 * La caducidad compara la hora de la inscripción con la **local**, no con UTC.
 *
 * `post_date` se guarda en la hora del sitio. Con `gmdate()` la consulta comparaba contra UTC y en
 * España —una o dos horas por delante— la inscripción caducaba más tarde de lo configurado (enroll#175).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Caducidad;
use PHPUnit\Framework\TestCase;

/**
 * La fecha de corte, en la zona del sitio.
 */
final class CaducidadEnHoraLocalTest extends TestCase {

	/**
	 * Zona original, para devolverla al acabar.
	 *
	 * @var string
	 */
	private string $zona_original;

	/**
	 * Prepara el caso en una zona con desfase, que es donde se ve el defecto.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->zona_original = (string) date_default_timezone_get();
		date_default_timezone_set( 'Europe/Madrid' );

		$GLOBALS['_wp_stores']                  = array( 'options' => array(), 'post_meta' => array(), 'transients' => array(), 'posts' => array() );
		$GLOBALS['convoca_test_get_posts_args'] = array();
	}

	/**
	 * Una prueba no deja el proceso en otra zona.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		date_default_timezone_set( $this->zona_original );

		parent::tearDown();
	}

	/**
	 * La fecha de corte que se manda a la consulta lleva la hora local.
	 */
	public function test_la_fecha_de_corte_va_en_hora_local(): void {
		Caducidad::expirar();

		$antes = '';
		foreach ( (array) $GLOBALS['convoca_test_get_posts_args'] as $llamada ) {
			if ( isset( $llamada['date_query'][0]['before'] ) ) {
				$antes = (string) $llamada['date_query'][0]['before'];
				break;
			}
		}

		$this->assertNotSame( '', $antes, 'la consulta de candidatas lleva su fecha de corte' );

		$local = wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$utc   = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		$this->assertSame( $local, $antes, 'compara contra la hora del sitio' );
		$this->assertNotSame( $utc, $antes, 'y no contra UTC: con `gmdate` caducaba tarde' );
	}
}
