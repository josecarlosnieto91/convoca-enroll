<?php
/**
 * Inscripción en entradas: los datos viven en la caja de evento de Core (opción C).
 *
 * Lo que se acredita: una entrada solo admite inscripción cuando Core la marcó como evento **y** su
 * casilla está abierta; sus plazas, su precio y su plazo se leen de la meta de Core; sin plazas no se
 * manda a nadie a la lista de espera; y el shortcode sin `id` resuelve la entrada que se está viendo.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests\Unit;

use Convoca\Enroll\Actividades_Fuente;
use Convoca\Enroll\CPT_Actividad;
use Convoca\Enroll\Form_Inscripcion;
use Convoca\Enroll\Motor_Inscripcion;
use PHPUnit\Framework\TestCase;

/**
 * Inscripción en entradas.
 */
class InscripcionEnEntradaTest extends TestCase {

	/**
	 * Almacén limpio en cada prueba.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores']              = is_array( $GLOBALS['_wp_stores'] ?? null ) ? $GLOBALS['_wp_stores'] : array();
		$GLOBALS['_wp_stores']['posts']     = array();
		$GLOBALS['_wp_stores']['post_meta'] = array();
		$GLOBALS['convoca_test_tipos'] = array();
		$GLOBALS['convoca_test_caps']       = array();
		$GLOBALS['_wp_current_id']          = 0;
		$GLOBALS['convoca_test_query']      = array(
			'es_singular' => false,
			'queried_id'  => 0,
		);
	}

	/**
	 * Siembra un objeto con su tipo y su meta.
	 *
	 * @param int                  $id   Id.
	 * @param string               $tipo Tipo de contenido.
	 * @param array<string, mixed> $meta Meta.
	 * @return void
	 */
	private function sembrar( int $id, string $tipo, array $meta = array() ): void {
		$post            = new \WP_Post();
		$post->ID        = $id;
		$post->post_type = $tipo;

		$GLOBALS['_wp_stores']['posts'][ $id ]     = $post;
		$GLOBALS['_wp_stores']['post_meta'][ $id ] = $meta;
		$GLOBALS['convoca_test_tipos'][ $id ] = $tipo;
	}

	/**
	 * La casilla de Core es el interruptor por entrada.
	 *
	 * @return void
	 */
	public function test_solo_admite_inscripcion_la_entrada_con_la_casilla_abierta(): void {
		$this->sembrar( 10, 'actividad' );
		$this->sembrar( 11, 'post', array( '_convoca_has_event' => '1' ) );
		$this->sembrar( 12, 'post', array( '_convoca_has_event' => '1', '_convoca_event_registration' => '1' ) );
		$this->sembrar( 13, 'page', array( '_convoca_has_event' => '1', '_convoca_event_registration' => '1' ) );

		$this->assertTrue( Actividades_Fuente::admite_inscripcion( 10 ), 'el CPT es su razón de ser' );
		$this->assertFalse( Actividades_Fuente::admite_inscripcion( 11 ), 'un anuncio sin casilla no lleva formulario' );
		$this->assertTrue( Actividades_Fuente::admite_inscripcion( 12 ), 'evento + casilla' );
		$this->assertFalse( Actividades_Fuente::admite_inscripcion( 13 ), 'una página no' );
	}

	/**
	 * Plazas: manda el meta propio del CPT; si no está, las de Core; 0 es sin límite.
	 *
	 * @return void
	 */
	public function test_las_plazas_salen_de_core(): void {
		$this->sembrar( 20, 'post', array( '_convoca_event_places' => '20' ) );
		$this->sembrar( 21, 'actividad', array( '_convoca_plazas_totales' => '8', '_convoca_event_places' => '20' ) );
		$this->sembrar( 22, 'post', array() );

		$this->assertSame( 20, Actividades_Fuente::plazas( 20 ) );
		$this->assertSame( 8, Actividades_Fuente::plazas( 21 ), 'la meta propia del CPT manda' );
		$this->assertSame( 0, Actividades_Fuente::plazas( 22 ), 'sin plazas = sin límite' );
	}

	/**
	 * Precio y plazo, también de Core.
	 *
	 * @return void
	 */
	public function test_el_precio_y_el_plazo_salen_de_core(): void {
		$this->sembrar(
			30,
			'post',
			array(
				'_convoca_event_price'    => '12.50',
				'_convoca_event_deadline' => '2026-12-20 18:00:00',
			)
		);

		$this->assertSame( 12.5, Actividades_Fuente::precio( 30 ) );
		$this->assertSame( '2026-12-20 18:00:00', Actividades_Fuente::limite( 30 ) );
	}

	/**
	 * La ficha de una entrada con evento no enseña «plazas agotadas» ni una actividad sin fecha.
	 *
	 * @return void
	 */
	public function test_la_ficha_de_una_entrada_se_rellena_desde_core(): void {
		$this->sembrar(
			40,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_start_date'   => '2026-12-13T11:00',
				'_convoca_event_address'      => 'Playa de Vega',
				'_convoca_event_price'        => '5.00',
			)
		);

		$meta = CPT_Actividad::get_meta( 40 );

		$this->assertSame( '0', (string) $meta['plazas_totales'], 'sin plazas declaradas' );
		$this->assertTrue( $meta['sin_limite'], 'sin plazas es «sin límite», no «agotada»' );
		$this->assertSame( '2026-12-13 11:00:00', $meta['fecha_inicio'] );
		$this->assertSame( 'Playa de Vega', $meta['ubicacion'] );
		$this->assertSame( '1', (string) $meta['requiere_pago'], 'con precio hay aportación' );
		$this->assertSame( '5.00', (string) $meta['precio_socio'] );
		$this->assertSame( '5.00', (string) $meta['precio_socio_dia'] );
	}

	/**
	 * Con plazas, la ficha las enseña y no marca «sin límite».
	 *
	 * @return void
	 */
	public function test_la_ficha_con_plazas_no_es_sin_limite(): void {
		$this->sembrar(
			41,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_places'       => '15',
			)
		);

		$meta = CPT_Actividad::get_meta( 41 );

		$this->assertSame( '15', (string) $meta['plazas_totales'] );
		$this->assertFalse( $meta['sin_limite'] );
		$this->assertSame( '15', (string) $meta['plazas_disponibles'] );
	}

	/**
	 * El plazo vencido cierra la inscripción aunque el evento sea en el futuro.
	 *
	 * @return void
	 */
	public function test_el_plazo_vencido_cierra(): void {
		$this->sembrar(
			50,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_start_date'   => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ),
				'_convoca_event_deadline'     => gmdate( 'Y-m-d H:i:s', time() - 3600 ),
			)
		);

		$this->assertFalse( Motor_Inscripcion::esta_abierta( 50 ), 'el plazo manda sobre la fecha del evento' );

		$this->sembrar(
			51,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_start_date'   => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ),
				'_convoca_event_deadline'     => gmdate( 'Y-m-d H:i:s', time() + 3600 ),
			)
		);

		$this->assertTrue( Motor_Inscripcion::esta_abierta( 51 ), 'con plazo vigente, abierta' );
	}

	/**
	 * El shortcode sin `id` resuelve la entrada que se está viendo.
	 *
	 * Se prueba por el aviso: con la entrada resuelta y el plazo vencido sale «está cerrada»; si no
	 * resolviera, saldría el aviso genérico de «aquí no hay ninguna actividad».
	 *
	 * @return void
	 */
	public function test_el_shortcode_sin_id_resuelve_la_entrada_actual(): void {
		$this->sembrar(
			60,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_deadline'     => gmdate( 'Y-m-d H:i:s', time() - 3600 ),
			)
		);
		$GLOBALS['_wp_current_id'] = 60;

		$salida = ( new Form_Inscripcion() )->shortcode( array() );

		$this->assertStringContainsString( 'La inscripción a esta actividad está cerrada', $salida );
		$this->assertStringNotContainsString( 'Aquí no hay ninguna actividad', $salida, 'la entrada se ha resuelto' );
	}

	/**
	 * Fuera de una entrada, el shortcode sin `id` sigue avisando de que falta la actividad.
	 *
	 * @return void
	 */
	public function test_el_shortcode_sin_id_fuera_de_una_entrada_avisa(): void {
		$salida = ( new Form_Inscripcion() )->shortcode( array() );

		$this->assertStringContainsString( 'Aquí no hay ninguna actividad', $salida );
	}
}
