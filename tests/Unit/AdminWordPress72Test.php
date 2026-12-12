<?php
/**
 * El admin de WordPress 7.2: páginas que tienen que existir y márgenes que no deben quedar.
 *
 * Tres defectos que solo se ven con sesión y permisos reales, medidos en un WordPress 7.2 limpio:
 *
 * - enroll#208 · el escáner `/checkin/` seguía 46 px por debajo del viewport: la barra de
 *   administración no se pintaba, pero su hoja dejaba `margin-top: 46px` en `<html>`.
 * - enroll#209 · el monitor aterrizaba en `edit.php?post_type=actividad`, que desde core#148 le
 *   responde 403 (ya no tiene `edit_posts`, y WordPress valida esa pantalla con la primitiva).
 * - enroll#210 · «Asistencia» abría `admin.php?page=conv-monitor-crm` y daba 404: la página se
 *   registraba y se quitaba del menú, y WordPress 7.2 exige que exista antes de mirar permisos.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin_Handler;
use PHPUnit\Framework\TestCase;

/**
 * Contratos de las tres correcciones.
 */
final class AdminWordPress72Test extends TestCase {

	/**
	 * Ruta de la raíz del plugin.
	 *
	 * @return string
	 */
	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_query_vars']              = array();
		$GLOBALS['_wp_filters']                 = array();
		$GLOBALS['_convoca_acciones']           = array();
		$GLOBALS['_convoca_estilos_retirados']  = array();
	}

	/**
	 * #208 · fuera la hoja de la barra: dequeue **y** deregister, que es lo que se lleva el inline.
	 */
	public function test_el_escaner_retira_la_hoja_de_la_barra(): void {
		$GLOBALS['_wp_query_vars']['convoca_enroll_checkin_page'] = true;

		$handler = new Checkin_Handler();
		$handler->quitar_estilos_de_la_barra();

		$this->assertSame(
			array(
				array( 'dequeue', 'admin-bar' ),
				array( 'deregister', 'admin-bar' ),
			),
			$GLOBALS['_convoca_estilos_retirados'],
			'Tenía que quitar la hoja `admin-bar` y, con ella, su estilo inline.'
		);
	}

	/**
	 * #208 · y solo en el escáner: en el resto del sitio la barra sigue con su hoja.
	 */
	public function test_fuera_del_escaner_no_toca_las_hojas(): void {
		$handler = new Checkin_Handler();
		$handler->quitar_estilos_de_la_barra();

		$this->assertSame( array(), $GLOBALS['_convoca_estilos_retirados'] );
	}

	/**
	 * #208 · el enganche se coloca al desactivar la barra, y en `wp_print_styles`.
	 */
	public function test_el_enganche_de_las_hojas_se_registra_en_el_escaner(): void {
		$GLOBALS['_wp_query_vars']['convoca_enroll_checkin_page'] = true;

		$handler = new Checkin_Handler();
		$handler->desactivar_admin_bar_en_escaner();

		$this->assertArrayHasKey(
			'wp_print_styles',
			$GLOBALS['_convoca_acciones'],
			'Sin el enganche, la hoja se imprime después del filtro y el margen vuelve.'
		);
	}

	/**
	 * #209 · ninguna redirección ni enlace del plugin manda a un monitor a `edit.php`.
	 *
	 * Es la puerta que core#148 cerró: `edit.php?post_type=actividad` responde 403 sin `edit_posts`.
	 */
	public function test_ninguna_pantalla_de_monitor_apunta_a_edit_php(): void {
		$ficheros = array(
			'admin/class-admin-page.php',
			'includes/CPT_Inscripcion.php',
			'admin/class-admin-monitor-crm.php',
		);

		foreach ( $ficheros as $fichero ) {
			$codigo = (string) file_get_contents( $this->raiz() . '/' . $fichero );

			// Fuera comentarios: los dejamos explicando el defecto, y no cuentan como enlace.
			$codigo = (string) preg_replace( '#/\*.*?\*/#s', '', $codigo );
			$codigo = (string) preg_replace( '#^\s*//.*$#m', '', $codigo );

			$this->assertStringNotContainsString(
				"admin_url( 'edit.php?post_type=actividad' )",
				$codigo,
				"{$fichero}: el monitor no puede aterrizar en una pantalla que le da 403."
			);
		}
	}

	/**
	 * #210 · el detalle de actividad se registra como página oculta, no se registra y se borra.
	 */
	public function test_el_detalle_se_registra_con_padre_nulo(): void {
		$codigo = (string) file_get_contents( $this->raiz() . '/admin/class-admin-monitor-crm.php' );

		// Los espacios y saltos se normalizan: lo que importa es el padre vacío, no el formato.
		$compacto = (string) preg_replace( '/\s+/', ' ', $codigo );

		$this->assertStringContainsString(
			"add_submenu_page( ''",
			$compacto,
			'La página tiene que existir para WordPress, con padre vacío y sin entrada de menú.'
		);
		$sin_comentarios = (string) preg_replace( '#/\*.*?\*/#s', '', $codigo );

		$this->assertStringNotContainsString(
			'remove_submenu_page(',
			$sin_comentarios,
			'Registrar y quitar deja la URL en 404 desde WordPress 7.2.'
		);
	}
}
