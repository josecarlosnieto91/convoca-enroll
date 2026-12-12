<?php
/**
 * Asistencia: el control vive en el detalle de la actividad del panel de monitores (enroll#206) y el
 * listado único es el del CPT (enroll#207).
 *
 * Antes había tres puertas al mismo circuito (la pantalla «Asistencia», «Mis actividades» y el
 * «Check-in» de cada fila) y dos listados de lo mismo. Aquí se fija el contrato de la que queda.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Panel de monitores y aterrizaje del monitor.
 */
final class AsistenciaHubTest extends TestCase {

	/**
	 * Fuente del panel de monitores.
	 *
	 * @return string
	 */
	private function panel(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-monitor-crm.php' );
	}

	/**
	 * Fuente del menú y del aterrizaje.
	 *
	 * @return string
	 */
	private function menu(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-page.php' );
	}

	/**
	 * El escáner es la acción primaria del detalle, con la actividad ya elegida.
	 */
	public function test_el_escaner_es_la_accion_primaria(): void {
		$src = $this->panel();

		$this->assertStringContainsString( "home_url( '/checkin/' )", $src, 'la ruta del escáner' );
		$this->assertStringContainsString( 'Abrir escáner', $src );
		$this->assertStringContainsString( "add_query_arg( 'actividad_id', \$actividad_id", $src, 'con la actividad en la URL' );
	}

	/**
	 * Los contadores dicen cómo va la puerta: confirmados, asistieron, faltaron y pendientes.
	 */
	public function test_los_contadores_del_detalle(): void {
		$src = $this->panel();

		$this->assertStringContainsString( 'Confirmados', $src );
		$this->assertStringContainsString( 'Asistieron', $src );
		$this->assertStringContainsString( 'Faltaron', $src );
		$this->assertStringContainsString( 'Pendientes', $src );
	}

	/**
	 * Una actividad que no existe o ajena se explica; no se pinta una tabla vacía sin motivo.
	 */
	public function test_actividad_inexistente_o_ajena_se_explica(): void {
		$src = $this->panel();

		$this->assertStringContainsString( 'Actividad no encontrada.', $src );
		$this->assertStringContainsString( 'No tienes permiso para ver esta actividad.', $src );
	}

	/**
	 * El monitor aterriza en el listado de actividades, que ya le enseña solo las suyas.
	 */
	public function test_el_monitor_aterriza_en_el_listado_de_actividades(): void {
		$src = $this->menu();

		$this->assertStringContainsString( "'login_redirect'", $src );
		$this->assertStringContainsString( "in_array( 'monitor_actividad', (array) \$usuario->roles, true )", $src );
		// A la pantalla propia, no a `edit.php?post_type=actividad`: desde core#148 esa URL le
		// responde 403 al monitor (enroll#209).
		$this->assertStringContainsString( "admin_url( 'admin.php?page=convoca-enroll-actividades' )", $src );
		$this->assertStringNotContainsString( "admin_url( 'edit.php?post_type=actividad' )", $src );
		$this->assertStringNotContainsString( 'page=conv-checkin', $src, 'la pantalla retirada no se enlaza' );
	}

	/**
	 * La pantalla «Asistencia» ya no se registra en el menú: una sola entrada al control.
	 */
	public function test_no_queda_submenu_de_asistencia(): void {
		$src = $this->menu();

		$this->assertStringNotContainsString( "'conv-checkin'", $src );
		$this->assertStringNotContainsString( 'Admin_Checkin', $src );
	}

	/**
	 * La pantalla «Mis actividades» tampoco está en el menú: el detalle es página oculta.
	 */
	public function test_el_detalle_no_pinta_entrada_de_menu(): void {
		$src = $this->panel();

		// Página oculta **registrada**: `add_submenu_page( '', … )`. Registrarla y quitarla dejaba la
		// URL en 404 en WordPress 7.2 (enroll#210).
		$this->assertStringContainsString( "add_submenu_page(", $src );
		// Fuera comentarios: el docblock cuenta el defecto y nombra la función retirada.
		$sin_comentarios = (string) preg_replace( '#/\*.*?\*/#s', '', $src );
		$this->assertStringNotContainsString( 'remove_submenu_page(', $sin_comentarios );
		$this->assertStringContainsString( "__(" . " 'Actividad', 'convoca-enroll' )", $src );
		$this->assertStringNotContainsString( 'render_activities_list', $src );
		$this->assertStringNotContainsString( 'conv-activity-grid', $src, 'sin rejilla de tarjetas: el listado es el del CPT' );
	}

	/**
	 * Las redirecciones de las URLs viejas están en `admin_init`, no en el callback de la página.
	 */
	public function test_las_urls_viejas_redirigen_desde_admin_init(): void {
		$src = $this->panel();

		$this->assertStringContainsString( "add_action( 'admin_init', array( \$this, 'redirigir_pantallas_retiradas' ) )", $src );
		$this->assertStringContainsString( 'page=conv-monitor-crm&actividad_id=', $src );
		$this->assertStringContainsString( "admin_url( 'admin.php?page=convoca-enroll-actividades' )", $src );
	}
}
