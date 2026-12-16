<?php
/**
 * El mantenimiento diario: validar la integridad y repararla.
 *
 * `includes/Maintenance.php` estaba al 0 % (120 statements) y es el único sitio del plugin que **borra** datos
 * de socios en automático. Lo que se fija aquí, por orden de gravedad:
 *
 * 1. Solo se borra una inscripción huérfana (sin actividad válida). Una inscripción con actividad NO se toca,
 *    ni aunque su contador de plazas esté mal: el contador se recalcula, la inscripción no se borra.
 * 2. El recuento real manda sobre la meta: si la meta dice 5 y hay 3, se escribe 3.
 * 3. Los logs se limpian SOLO los de Enroll (`%Enroll%`) y con la retención configurada: la tabla es compartida.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Maintenance;
use PHPUnit\Framework\TestCase;

class MantenimientoTest extends TestCase {

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
		require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
		require_once dirname( __DIR__, 2 ) . '/includes/Maintenance.php';

		$GLOBALS['_wp_stores']         = array( 'options' => array(), 'post_meta' => array(), 'queries' => array(), 'get_var_mapa' => array() );
		$GLOBALS['convoca_test_posts'] = array();
		$GLOBALS['_wp_stores']['posts'] = array();
		$GLOBALS['_convoca_acciones']  = array();
		$GLOBALS['_wp_posts_borrados'] = array();
	}

	/**
	 * Limpia el caso.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores']         = array( 'options' => array() );
		$GLOBALS['convoca_test_posts'] = array();
		unset( $GLOBALS['_convoca_acciones'], $GLOBALS['_wp_posts_borrados'], $GLOBALS['convoca_test_lock'] );
	}

	/**
	 * Da de alta un post en los dos almacenes del arnés.
	 *
	 * @param int    $id    Identificador.
	 * @param string $tipo  Tipo de contenido.
	 * @param array  $meta  Meta.
	 */
	private function post( int $id, string $tipo, array $meta = array() ): void {
		$post              = new \stdClass();
		$post->ID          = $id;
		$post->post_type   = $tipo;
		$post->post_status = 'publish';
		$post->post_title  = 'Post ' . $id;

		$GLOBALS['convoca_test_posts'][ $id ]  = $post;
		$GLOBALS['_wp_stores']['posts'][ $id ] = $post;

		foreach ( $meta as $clave => $valor ) {
			$GLOBALS['_wp_stores']['post_meta'][ $id ][ '_convoca_' . $clave ] = $valor;
		}
	}

	/**
	 * El constructor engancha el mantenimiento y programa el cron si no estaba.
	 */
	public function test_el_constructor_programa_el_mantenimiento(): void {
		new Maintenance();

		$this->assertNotEmpty( $GLOBALS['_convoca_acciones']['convoca_enroll_daily_maintenance'] ?? array() );
		$this->assertCount( 3, $GLOBALS['_convoca_acciones']['convoca_enroll_daily_maintenance'], 'valida, repara y poda el registro de medios' );
	}

	/**
	 * El mantenimiento diario poda el registro de medios: `Media_Logger::purge()` no lo llamaba nadie y la
	 * tabla `convoca_media_logs` crecía sin límite (enroll#212).
	 */
	public function test_el_mantenimiento_poda_el_registro_de_medios(): void {
		require_once dirname( __DIR__, 2 ) . '/media/class-media-logger.php';
		$previo = $GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] ?? null;
		add_filter( 'convoca_enroll_media_log_retention_days', static fn(): int => 45 );

		try {
			Maintenance::podar_logs_medios();
		} finally {
			if ( null === $previo ) {
				unset( $GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] );
			} else {
				$GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] = $previo;
			}
		}

		$delete = array_values(
			array_filter(
				(array) $GLOBALS['_wp_stores']['queries'],
				static fn( $q ) => false !== stripos( (string) $q, 'DELETE FROM wp_convoca_media_logs' )
			)
		);

		$this->assertNotEmpty( $delete, 'se lanza la poda del registro de medios' );
		$this->assertStringContainsString( 'INTERVAL 45 DAY', $delete[0], 'con la retención configurada' );
	}

	/**
	 * Sin retención configurada se poda con el valor por defecto (90 días) y nunca con menos de 1 día.
	 */
	public function test_la_poda_de_medios_usa_el_valor_por_defecto(): void {
		require_once dirname( __DIR__, 2 ) . '/media/class-media-logger.php';

		Maintenance::podar_logs_medios();

		$delete = array_values(
			array_filter(
				(array) $GLOBALS['_wp_stores']['queries'],
				static fn( $q ) => false !== stripos( (string) $q, 'DELETE FROM wp_convoca_media_logs' )
			)
		);

		$this->assertNotEmpty( $delete );
		$this->assertStringContainsString( 'INTERVAL 90 DAY', $delete[0], 'valor por defecto de Media_Logger::purge()' );

		// Un valor no positivo no borra el registro entero: cae al de por defecto.
		$previo = $GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] ?? null;
		add_filter( 'convoca_enroll_media_log_retention_days', static fn(): int => 0 );
		$GLOBALS['_wp_stores']['queries'] = array();
		try {
			Maintenance::podar_logs_medios();
		} finally {
			if ( null === $previo ) {
				unset( $GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] );
			} else {
				$GLOBALS['_wp_filters']['convoca_enroll_media_log_retention_days'] = $previo;
			}
		}
		$delete = array_values(
			array_filter(
				(array) $GLOBALS['_wp_stores']['queries'],
				static fn( $q ) => false !== stripos( (string) $q, 'DELETE FROM wp_convoca_media_logs' )
			)
		);
		$this->assertStringContainsString( 'INTERVAL 90 DAY', $delete[0], 'un 0 se cambia por el valor por defecto' );
	}

	/**
	 * Una inscripción sin actividad válida se cuenta como huérfana y se explica cuál.
	 */
	public function test_validar_detecta_las_huerfanas(): void {
		$this->post( 10, 'inscripcion', array( 'actividad_id' => '999' ) );

		$resultado = Maintenance::validar_integridad();

		$this->assertSame( 1, $resultado['orphans'] );
		$this->assertNotEmpty( $resultado['errors'] );
		$this->assertStringContainsString( '#10', $resultado['errors'][0] );
	}

	/**
	 * El recuento real manda: si la meta dice otra cosa, se detecta la discrepancia.
	 */
	public function test_validar_detecta_el_descuadre_de_plazas(): void {
		$this->post( 20, 'actividad', array( 'plazas_totales' => '10', 'plazas_disponibles' => '5' ) );
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SELECT COUNT(*) FROM' => '3' );

		$resultado = Maintenance::validar_integridad();

		$this->assertSame( 1, $resultado['capacity_mismatch'] );
		$this->assertStringContainsString( 'deberían ser 7', $resultado['errors'][0] );
	}

	/**
	 * Sin problemas no hay avisos: ni errores ni ruido en el registro.
	 */
	public function test_sin_problemas_no_hay_errores(): void {
		$this->post( 30, 'actividad', array( 'plazas_totales' => '10', 'plazas_disponibles' => '8' ) );
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SELECT COUNT(*) FROM' => '2' );

		$resultado = Maintenance::validar_integridad();

		$this->assertSame( 0, $resultado['orphans'] );
		$this->assertSame( 0, $resultado['capacity_mismatch'] );
		$this->assertSame( array(), $resultado['errors'] );
	}

	/**
	 * Reparar borra SOLO las huérfanas: una inscripción con actividad válida no se toca aunque el contador esté mal.
	 */
	public function test_reparar_solo_borra_las_huerfanas(): void {
		$this->post( 40, 'actividad', array( 'plazas_totales' => '10', 'plazas_disponibles' => '1' ) );
		$this->post( 41, 'inscripcion', array( 'actividad_id' => '40' ) ); // Buena: su actividad existe.
		$this->post( 42, 'inscripcion', array( 'actividad_id' => '777' ) ); // Huérfana.
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SELECT COUNT(*) FROM' => '1' );

		$stats = Maintenance::reparar_integridad();

		$this->assertSame( 1, $stats['orphans_deleted'], 'solo la huérfana' );
		$this->assertContains( 42, (array) $GLOBALS['_wp_posts_borrados'], 'la huérfana se borra de verdad' );
		$this->assertNotContains( 41, (array) $GLOBALS['_wp_posts_borrados'], 'la inscripción con actividad NO se borra' );
		$this->assertNotContains( 40, (array) $GLOBALS['_wp_posts_borrados'], 'la actividad tampoco se toca' );
	}

	/**
	 * El contador se reescribe con el recuento real.
	 */
	public function test_reparar_corrige_las_plazas_disponibles_con_el_recuento_real(): void {
		$this->post( 50, 'actividad', array( 'plazas_totales' => '10', 'plazas_disponibles' => '9' ) );
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SELECT COUNT(*) FROM' => '4' );

		$stats = Maintenance::reparar_integridad();

		$this->assertSame( 1, $stats['capacities_repaired'] );
		$this->assertSame( '6', (string) $GLOBALS['_wp_stores']['post_meta'][50]['_convoca_plazas_disponibles'], 'totales menos ocupadas' );
	}

	/**
	 * Con el cerrojo ocupado no se repara nada: no se pisa una inscripción en curso (enroll#115).
	 */
	public function test_sin_cerrojo_no_repara(): void {
		$GLOBALS['convoca_test_lock'] = false;
		$this->post( 60, 'actividad', array( 'plazas_totales' => '10', 'plazas_disponibles' => '9' ) );
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SELECT COUNT(*) FROM' => '4' );

		$stats = Maintenance::reparar_integridad();

		$this->assertSame( 'locked', $stats['skipped'] );
		$this->assertSame( '9', (string) $GLOBALS['_wp_stores']['post_meta'][60]['_convoca_plazas_disponibles'], 'no se toca' );
	}

	/**
	 * Los logs se limpian solo los de Enroll y con la retención configurada.
	 */
	public function test_los_logs_se_limpian_solo_los_de_enroll(): void {
		$GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] = array( 'log_retention_days' => 90 );
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SHOW TABLES' => 'wp_convoca_logs' );
		$GLOBALS['convoca_test_query_retorno'] = array( 'DELETE FROM wp_convoca_logs' => 7 );

		$stats = Maintenance::reparar_integridad();

		$delete = array_values(
			array_filter(
				(array) $GLOBALS['_wp_stores']['queries'],
				static fn( $q ) => false !== strpos( (string) $q, 'DELETE FROM wp_convoca_logs' )
			)
		);

		$this->assertNotEmpty( $delete, 'se lanza la limpieza' );
		$this->assertStringContainsString( "'%Enroll%'", $delete[0], 'solo los registros de Enroll' );
		$this->assertStringContainsString( 'INTERVAL 90 DAY', $delete[0], 'con la retención configurada, no con el valor por defecto' );
		$this->assertSame( 7, $stats['logs_cleaned'], 'se informa de cuántos se borraron' );
	}

	/**
	 * Sin tabla de logs no se intenta borrar nada.
	 */
	public function test_sin_tabla_de_logs_no_se_borra(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'SHOW TABLES' => 'otra_tabla' );

		$stats = Maintenance::reparar_integridad();

		foreach ( (array) $GLOBALS['_wp_stores']['queries'] as $q ) {
			$this->assertStringNotContainsString( 'DELETE FROM', (string) $q );
		}
		$this->assertSame( 0, $stats['logs_cleaned'] );
	}
}
