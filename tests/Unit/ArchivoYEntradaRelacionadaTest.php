<?php
/**
 * El archivo del CPT se puede apagar y la ficha puede apuntar a la entrada del sitio (enroll#192).
 *
 * Un sitio con su propia sección de actividades tenía el archivo del plugin vivo y redirigido, y dos
 * URL públicas por actividad (la ficha y la entrada). Aquí se fija el contrato de las dos cosas.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\CPT_Actividad;
use PHPUnit\Framework\TestCase;

/**
 * Archivo del CPT y entrada relacionada.
 */
final class ArchivoYEntradaRelacionadaTest extends TestCase {

	/**
	 * Ajustes originales.
	 *
	 * @var mixed
	 */
	private $previos;

	/**
	 * Guarda los ajustes y limpia los dobles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->previos = $GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] ?? null;
	}

	/**
	 * Restaura.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ( null === $this->previos ) {
			unset( $GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] );
		} else {
			$GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] = $this->previos;
		}
		unset( $GLOBALS['convoca_test_head_codigo'], $GLOBALS['convoca_test_head_location'] );

		parent::tearDown();
	}

	/**
	 * Sin ajuste, el archivo sigue publicándose (comportamiento de siempre).
	 */
	public function test_por_defecto_el_archivo_se_publica(): void {
		$this->assertTrue( CPT_Actividad::archivo_publico() );
		$this->assertSame( 'actividades', CPT_Actividad::slug_base() );
	}

	/**
	 * El ajuste manda, y el slug se sanea.
	 */
	public function test_los_ajustes_mandan(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] = array(
			'cpt_archivo' => 0,
			'cpt_slug'    => 'Talleres del Huerto',
		);

		$this->assertFalse( CPT_Actividad::archivo_publico(), 'archivo apagado' );
		$this->assertSame( 'talleres-del-huerto', CPT_Actividad::slug_base(), 'slug saneado' );
	}

	/**
	 * El registro del CPT obedece a los dos ajustes.
	 */
	public function test_el_registro_usa_los_ajustes(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$fuente = (string) file_get_contents( __DIR__ . '/../../includes/CPT_Actividad.php' );

		$this->assertStringContainsString( "'has_archive'     => self::archivo_publico()", $fuente );
		$this->assertStringContainsString( "'rewrite'         => array( 'slug' => self::slug_base() )", $fuente );
	}

	/**
	 * La redirección de la ficha solo actúa con una entrada publicada.
	 */
	public function test_la_ficha_redirige_a_la_entrada_publicada(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$fuente = (string) file_get_contents( __DIR__ . '/../../includes/CPT_Actividad.php' );

		$this->assertStringContainsString( 'template_redirect', $fuente );
		$this->assertStringContainsString( "'publish' !== get_post_status( \$entrada_id )", $fuente, 'no redirige a un borrador' );
		$this->assertStringContainsString( 'wp_safe_redirect( $destino, 301 )', $fuente );
	}

	/**
	 * La pantalla de actividades guarda el campo.
	 */
	public function test_el_editor_guarda_la_entrada_relacionada(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$editor = (string) file_get_contents( __DIR__ . '/../../admin/class-admin-actividades.php' );

		$this->assertStringContainsString( 'name="entrada_relacionada"', $editor );
		$this->assertStringContainsString( "'_convoca_entrada_relacionada'", $editor );
	}

	/**
	 * El ajuste no puede usar `flush_rewrite_rules()` en la misma petición: el CPT ya está registrado
	 * con los valores viejos y escribiría las reglas antiguas (enroll#192).
	 */
	public function test_el_ajuste_obliga_a_regenerar_las_reglas(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$ajustes = (string) file_get_contents( __DIR__ . '/../../admin/class-admin-settings.php' );

		$this->assertStringContainsString( "delete_option( 'rewrite_rules' )", $ajustes );
		$this->assertStringNotContainsString( 'flush_rewrite_rules( false );', $ajustes, 'sin flush en el guardado' );
	}
}
