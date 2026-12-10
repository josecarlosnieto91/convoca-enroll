<?php
/**
 * Hub de Asistencia: la lista, el escáner y el aterrizaje del monitor en un solo sitio (enroll#188).
 *
 * «Check-in» era un informe sin acciones y el escáner vivía tras un botón pequeño de otra pantalla.
 * Aquí se fija el contrato del hub: acción primaria de escáner, contadores y estado vacío que explica.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Pantalla de Asistencia.
 */
final class AsistenciaHubTest extends TestCase {

	/**
	 * Fuente de la pantalla.
	 *
	 * @return string
	 */
	private function pantalla(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-checkin.php' );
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
	 * El escáner es la acción primaria, con la actividad ya elegida.
	 */
	public function test_el_escaner_es_la_accion_primaria(): void {
		$src = $this->pantalla();

		$this->assertStringContainsString( "home_url( '/checkin/' )", $src, 'la ruta del escáner' );
		$this->assertStringContainsString( 'Abrir escáner', $src );
		$this->assertStringContainsString( 'button-primary button-hero', $src, 'botón grande, no un enlace escondido' );
		$this->assertStringContainsString( "add_query_arg( 'actividad_id'", $src, 'con la actividad en la URL' );
	}

	/**
	 * Los contadores dicen cómo va la puerta: asistidos, inscritos y en espera.
	 */
	public function test_los_contadores_incluyen_la_espera(): void {
		$src = $this->pantalla();

		$this->assertStringContainsString( 'Asistidos:', $src );
		$this->assertStringContainsString( 'inscritos', $src );
		$this->assertStringContainsString( 'en espera', $src );
		$this->assertStringContainsString( "'lista_espera'", $src, 'la espera se cuenta de su estado' );
	}

	/**
	 * Sin actividades asignadas, la pantalla explica qué hacer.
	 */
	public function test_sin_actividades_hay_estado_vacio(): void {
		$src = $this->pantalla();

		$this->assertStringContainsString( 'No tienes actividades asignadas', $src );
	}

	/**
	 * La pantalla se llama Asistencia y ya no promete cerrar la PWA con una licencia.
	 */
	public function test_el_nombre_y_el_aviso_de_licencia(): void {
		$this->assertStringContainsString( "__( 'Asistencia', 'convoca-enroll' )", $this->menu() );
		$this->assertStringNotContainsString( 'funcionalidad PRO', $this->pantalla(), 'el aviso de licencia se fue con la puerta' );
	}

	/**
	 * El monitor aterriza en Asistencia al entrar.
	 */
	public function test_el_monitor_aterriza_en_asistencia(): void {
		$src = $this->menu();

		$this->assertStringContainsString( "'login_redirect'", $src );
		$this->assertStringContainsString( "in_array( 'monitor_actividad', (array) \$usuario->roles, true )", $src );
		$this->assertStringContainsString( "admin.php?page=conv-checkin", $src );
	}
}
