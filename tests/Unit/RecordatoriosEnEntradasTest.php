<?php
/**
 * Una entrada con evento recibe los mismos avisos que una actividad (enroll#194).
 *
 * Los crons y los recordatorios recorrían solo el CPT y filtraban por una meta de casilla que una
 * entrada nunca tenía. Aquí se fija el contrato: las dos fuentes, la fecha de cada una y la regla
 * «sin casilla, encendido» en las entradas.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Actividades_Fuente;
use Convoca\Enroll\Recordatorios;
use PHPUnit\Framework\TestCase;

/**
 * Recordatorios de entradas con evento.
 */
final class RecordatoriosEnEntradasTest extends TestCase {

	/**
	 * Estado previo de los dobles.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Guarda y limpia los dobles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->previo = array(
			'tipos' => $GLOBALS['convoca_test_tipos'] ?? array(),
			'posts' => $GLOBALS['convoca_test_posts'] ?? array(),
			'cola'  => $GLOBALS['convoca_test_get_posts_cola'] ?? null,
			'meta'  => $GLOBALS['_wp_stores']['post_meta'] ?? array(),
			'store' => $GLOBALS['_wp_stores']['posts'] ?? array(),
		);
		unset( $GLOBALS['convoca_test_get_posts_cola'] );
	}

	/**
	 * Devuelve los dobles a su sitio.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['convoca_test_posts'] = $this->previo['posts'];
		if ( null !== $this->previo['cola'] ) {
			$GLOBALS['convoca_test_get_posts_cola'] = $this->previo['cola'];
		}
		$GLOBALS['_wp_stores']['post_meta'] = $this->previo['meta'];
		$GLOBALS['_wp_stores']['posts']     = $this->previo['store'];
		$GLOBALS['convoca_test_tipos']       = $this->previo['tipos'];

		parent::tearDown();
	}

	/**
	 * Una entrada sin casilla envía; una actividad del CPT sin casilla, no.
	 */
	public function test_sin_casilla_la_entrada_envia_y_el_cpt_no(): void {
		// `get_post()` devuelve el objeto: sin él, `es_entrada_con_evento()` no reconoce la entrada.
		$obj901 = new \WP_Post();
		$obj901->ID = 901;
		$obj901->post_type = 'post';
		$GLOBALS['_wp_stores']['posts'][901] = $obj901;
		$obj902 = new \WP_Post();
		$obj902->ID = 902;
		$obj902->post_type = 'actividad';
		$GLOBALS['_wp_stores']['posts'][902] = $obj902;
		$GLOBALS['convoca_test_tipos'][901]  = 'post';
		$GLOBALS['convoca_test_tipos'][902]  = 'actividad';
		update_post_meta( 901, '_convoca_has_event', '1' );
		update_post_meta( 901, '_convoca_event_registration', '1' );

		$this->assertTrue( Recordatorios::activo( 901, 'reminder_7dias' ), 'la entrada va encendida por defecto' );
		$this->assertFalse( Recordatorios::activo( 902, 'reminder_7dias' ), 'el CPT sigue necesitando la casilla' );
	}

	/**
	 * Y una casilla explícita manda en los dos casos, incluido el «no».
	 */
	public function test_la_casilla_explicita_manda(): void {
		$obj903 = new \WP_Post();
		$obj903->ID = 903;
		$obj903->post_type = 'post';
		$GLOBALS['_wp_stores']['posts'][903] = $obj903;
		$GLOBALS['convoca_test_tipos'][903] = 'post';
		update_post_meta( 903, '_convoca_has_event', '1' );
		update_post_meta( 903, '_convoca_event_registration', '1' );
		update_post_meta( 903, '_convoca_reminder_7dias', '0' );

		$this->assertFalse( Recordatorios::activo( 903, 'reminder_7dias' ), 'apagado a mano' );
	}

	/**
	 * Las fechas salen de la meta que toca en cada tipo.
	 */
	public function test_las_fechas_por_tipo(): void {
		$obj904 = new \WP_Post();
		$obj904->ID = 904;
		$obj904->post_type = 'post';
		$GLOBALS['_wp_stores']['posts'][904] = $obj904;
		$GLOBALS['convoca_test_tipos'][904] = 'post';
		update_post_meta( 904, '_convoca_event_start_date', '2026-12-15T17:00' );
		update_post_meta( 904, '_convoca_event_end_date', '2026-12-15T19:00' );

		$obj905 = new \WP_Post();
		$obj905->ID = 905;
		$obj905->post_type = 'actividad';
		$GLOBALS['_wp_stores']['posts'][905] = $obj905;
		$GLOBALS['convoca_test_tipos'][905] = 'actividad';
		update_post_meta( 905, '_convoca_fecha_inicio', '2026-12-15 17:00' );
		update_post_meta( 905, '_convoca_fecha_fin', '2026-12-15 19:00' );

		$this->assertSame( strtotime( '2026-12-15 17:00' ), Actividades_Fuente::inicio_ts( 904 ) );
		$this->assertSame( strtotime( '2026-12-15 19:00' ), Actividades_Fuente::fin_ts( 904 ) );
		$this->assertSame( strtotime( '2026-12-15 17:00' ), Actividades_Fuente::inicio_ts( 905 ) );
		$this->assertSame( strtotime( '2026-12-15 19:00' ), Actividades_Fuente::fin_ts( 905 ) );
	}

	/**
	 * Los tres crons piden las dos fuentes: ninguna consulta se queda en el CPT.
	 */
	public function test_los_crons_cubren_las_dos_fuentes(): void {
		foreach ( array( 'Activity_Reminder_Cron', 'Eval_Reminder_Cron', 'Email_Automation' ) as $fichero ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
			$src = (string) file_get_contents( __DIR__ . '/../../includes/' . $fichero . '.php' );
			$this->assertStringContainsString( 'Actividades_Fuente::', $src, "{$fichero} usa la fuente única" );
			$this->assertStringNotContainsString( "'post_type'      => 'actividad',", $src, "{$fichero} ya no consulta solo el CPT" );
		}
	}
}
