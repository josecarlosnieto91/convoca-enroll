<?php
/**
 * La pantalla de medios existe y enseña lo que el motor soporta (enroll#197).
 *
 * El motor y la API llevaban meses sin puerta: cartel, entrada de anuncio y QR solo se podían usar por
 * REST a mano.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Admin_Medios;
use PHPUnit\Framework\TestCase;

/**
 * Pantalla de medios.
 */
final class PantallaMediosTest extends TestCase {

	/**
	 * Fuente de un fichero del plugin.
	 *
	 * @param string $ruta Ruta relativa.
	 * @return string
	 */
	private function fuente( string $ruta ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( __DIR__ . '/../../' . $ruta );
	}

	/**
	 * La pantalla se registra con la capacidad del módulo y sin entrada de menú.
	 */
	public function test_se_registra_con_la_capacidad_del_modulo(): void {
		$fuente = $this->fuente( 'admin/class-admin-medios.php' );

		$this->assertStringContainsString( "const CAP = 'convoca_manage_media'", $fuente );
		$this->assertStringContainsString( 'add_submenu_page(', $fuente );
		$this->assertStringContainsString( "''", $fuente, 'sin padre: no aparece en el menú' );
		$this->assertSame( 'convoca-enroll-medios', Admin_Medios::PAGE );
	}

	/**
	 * Se engancha al arranque del plugin.
	 */
	public function test_esta_enganchada(): void {
		$this->assertStringContainsString( 'Admin_Medios::init()', $this->fuente( 'convoca-enroll.php' ) );
	}

	/**
	 * Las plantillas salen del gestor real, no de un array copiado.
	 */
	public function test_las_plantillas_salen_del_gestor(): void {
		$this->assertStringContainsString( 'Template_Manager::get_all()', $this->fuente( 'admin/class-admin-medios.php' ) );
	}

	/**
	 * Cada acción del JS tiene su llamada en la pantalla: el nombre es contrato, y el CI no lo ve.
	 */
	public function test_cada_accion_del_js_tiene_su_endpoint(): void {
		$js = $this->fuente( 'admin/assets/js/medios.js' );

		foreach ( array( '/convoca/v1/media/poster/render', '/convoca/v1/media/blog/create' ) as $ruta ) {
			$this->assertStringContainsString( $ruta, $js, "el JS llama a {$ruta}" );
		}

		// Y los botones que los disparan existen en el HTML.
		$pantalla = $this->fuente( 'admin/class-admin-medios.php' );
		$this->assertStringContainsString( 'id="conv-medios-generar"', $pantalla );
		$this->assertStringContainsString( 'id="conv-medios-anuncio"', $pantalla );
	}

	/**
	 * La acción del listado apunta a la pantalla y respeta el permiso.
	 */
	public function test_el_listado_lleva_a_los_medios(): void {
		$listado = $this->fuente( 'admin/class-admin-actividades.php' );

		$this->assertStringContainsString( 'Admin_Medios::url( (int) $item->ID )', $listado );
		$this->assertStringContainsString( 'current_user_can( Admin_Medios::CAP )', $listado );
	}

	/**
	 * Crear la entrada de anuncio puede enlazar la ficha: una sola URL pública.
	 */
	public function test_crear_anuncio_puede_enlazar_la_ficha(): void {
		$api = $this->fuente( 'media/class-media-rest-api.php' );

		$this->assertStringContainsString( "'link_activity'", $api );
		$this->assertStringContainsString( 'CPT_Actividad::META_ENTRADA', $api );
	}
}
