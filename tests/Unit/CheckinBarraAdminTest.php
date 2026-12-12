<?php
/**
 * El escáner de asistencia no lleva barra de administración ni su margen.
 *
 * Medido en un WordPress 7.2 limpio con sesión iniciada (enroll#208): `/checkin/` a 390×844 daba
 * `scrollHeight` 890 frente a `innerHeight` 844, con `margin-top: 46px` en `<html>`. La barra no se
 * pintaba —`show_admin_bar` a `false`—, pero su hoja `admin-bar` se encolaba igual y dejaba el pie
 * del escáner fuera de la pantalla.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin_Barra_Admin;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Checkin_Barra_Admin.php';

/**
 * Contratos de la corrección.
 */
final class CheckinBarraAdminTest extends TestCase {

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_query_vars']             = array();
		$GLOBALS['_wp_filters']                = array();
		$GLOBALS['_convoca_acciones']          = array();
		$GLOBALS['_convoca_estilos_retirados'] = array();
	}

	/**
	 * En el escáner: fuera la hoja y, con ella, el inline que mete el margen.
	 */
	public function test_en_el_escaner_retira_la_hoja_de_la_barra(): void {
		$GLOBALS['_wp_query_vars']['convoca_enroll_checkin_page'] = true;

		( new Checkin_Barra_Admin() )->quitar_hoja();

		$this->assertSame(
			array(
				array( 'dequeue', 'admin-bar' ),
				array( 'deregister', 'admin-bar' ),
			),
			$GLOBALS['_convoca_estilos_retirados'],
			'Hay que quitar la hoja `admin-bar`: su inline es el que deja margin-top: 46px.'
		);
	}

	/**
	 * Fuera del escáner no se toca nada: la barra sigue con su hoja en el resto del sitio.
	 */
	public function test_fuera_del_escaner_no_toca_las_hojas(): void {
		( new Checkin_Barra_Admin() )->quitar_hoja();

		$this->assertSame( array(), $GLOBALS['_convoca_estilos_retirados'] );
	}

	/**
	 * En el escáner se apaga la barra.
	 */
	public function test_en_el_escaner_apaga_la_barra(): void {
		$GLOBALS['_wp_query_vars']['convoca_enroll_checkin_page'] = true;

		( new Checkin_Barra_Admin() )->desactivar();

		$registrados = (array) ( $GLOBALS['_wp_filters']['show_admin_bar'][10] ?? array() );

		$this->assertContains( '__return_false', $registrados );
	}

	/**
	 * Los dos enganches se colocan: el filtro en `template_redirect` prioridad 1 (el núcleo arranca
	 * la barra en esa acción con la 10) y la retirada de la hoja en `wp_print_styles`.
	 */
	public function test_los_dos_enganches_se_registran(): void {
		new Checkin_Barra_Admin();

		$this->assertArrayHasKey( 'template_redirect', $GLOBALS['_convoca_acciones'] );
		$this->assertArrayHasKey( 'wp_print_styles', $GLOBALS['_convoca_acciones'] );
	}
}
