<?php
/**
 * El botón «Ir a mi Panel de Reservas» tiene que llevar a algún sitio (enroll#190).
 *
 * Se pintaba con `href=""` porque `??` no sustituye una opción **vacía** —y lo normal es tenerla
 * vacía—, y el respaldo apuntaba a `/panel-de-reservas/`, que da 404. Aquí se fija la resolución:
 * ajuste informado, si no la página del shortcode del panel, y si no hay ninguna, ningún botón.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Pagina_Inscripcion;
use PHPUnit\Framework\TestCase;

/**
 * URL del panel de reservas.
 */
final class UrlPanelReservasTest extends TestCase {

	/**
	 * Posts previos del doble.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Guarda el estado del doble.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->previo = array(
			'posts' => $GLOBALS['convoca_test_posts'] ?? array(),
			'cola'  => $GLOBALS['convoca_test_get_posts_cola'] ?? null,
		);
		unset( $GLOBALS['convoca_test_get_posts_cola'] );
	}

	/**
	 * Devuelve el doble a su sitio.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['convoca_test_posts'] = $this->previo['posts'];
		if ( null !== $this->previo['cola'] ) {
			$GLOBALS['convoca_test_get_posts_cola'] = $this->previo['cola'];
		}

		parent::tearDown();
	}

	/**
	 * Si el ajuste trae una URL, manda esa.
	 */
	public function test_manda_el_ajuste_si_esta_informado(): void {
		$url = Pagina_Inscripcion::url_panel( array( 'url_panel_reservas' => 'https://sitio.test/mis-reservas/' ) );

		$this->assertSame( 'https://sitio.test/mis-reservas/', $url );
	}

	/**
	 * Con el ajuste **vacío** (el caso real) se resuelve la página del shortcode del panel.
	 */
	public function test_con_el_ajuste_vacio_resuelve_la_pagina_del_panel(): void {
		$pagina            = new \stdClass();
		$pagina->ID        = 501;
		$pagina->post_type = 'page';
		$pagina->post_content = '[convoca_panel_reservas]';

		$GLOBALS['convoca_test_posts'] = array( $pagina );

		$url = Pagina_Inscripcion::url_panel( array( 'url_panel_reservas' => '' ) );

		$this->assertNotSame( '', $url, 'nunca un href vacío' );
		$this->assertStringContainsString( '501', $url, 'es la página del panel, por su id' );
	}

	/**
	 * Y si no hay página del panel, cadena vacía: el shortcode no pinta el botón.
	 */
	public function test_sin_pagina_no_devuelve_url(): void {
		$GLOBALS['convoca_test_posts'] = array();

		$this->assertSame( '', Pagina_Inscripcion::url_panel( array( 'url_panel_reservas' => '' ) ) );
	}
}
