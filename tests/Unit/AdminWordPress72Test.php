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
		$GLOBALS['_wp_query_vars']    = array();
		$GLOBALS['_wp_filters']       = array();
		$GLOBALS['_convoca_acciones'] = array();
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

	/**
	 * #210 · la URL vieja «Asistencia» también existe como página oculta que reenvía.
	 *
	 * Sin registrarla, WordPress 7.2 responde 404 antes de `admin_init` y el redirect no llega.
	 */
	public function test_la_url_vieja_de_asistencia_existe_y_reenvia(): void {
		$codigo = (string) file_get_contents( $this->raiz() . '/admin/class-admin-monitor-crm.php' );

		$this->assertStringContainsString(
			"'conv-checkin'",
			$codigo,
			'La página tiene que estar registrada para que no dé 404.'
		);
		$this->assertStringContainsString(
			"'load-admin_page_conv-checkin'",
			$codigo,
			'El redirect va en `load-…`, donde las cabeceras todavía no se han enviado.'
		);
		$this->assertStringContainsString( 'conv-monitor-crm&actividad_id=', $codigo );
	}
}
