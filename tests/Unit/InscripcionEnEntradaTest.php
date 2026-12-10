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
use Convoca\Enroll\Inscripcion_Entrada;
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

	/**
	 * La vista decide el tipo de ficha: CPT, entrada con la casilla abierta o nada.
	 *
	 * @return void
	 */
	public function test_el_tipo_de_ficha(): void {
		$this->sembrar( 70, 'actividad' );
		$this->sembrar( 71, 'post', array( '_convoca_has_event' => '1', '_convoca_event_registration' => '1' ) );
		$this->sembrar( 72, 'post', array( '_convoca_has_event' => '1' ) );
		$this->sembrar( 73, 'page' );

		$GLOBALS['convoca_test_query']['es_singular'] = false;
		$this->assertSame( '', Inscripcion_Entrada::tipo_ficha( 70 ), 'fuera de una ficha, nada' );

		$GLOBALS['convoca_test_query']['es_singular'] = true;
		$this->assertSame( 'actividad', Inscripcion_Entrada::tipo_ficha( 70 ) );
		$this->assertSame( 'post', Inscripcion_Entrada::tipo_ficha( 71 ), 'entrada con inscripción abierta' );
		$this->assertSame( '', Inscripcion_Entrada::tipo_ficha( 72 ), 'un anuncio no lleva formulario' );
		$this->assertSame( '', Inscripcion_Entrada::tipo_ficha( 73 ), 'una página no' );
		$this->assertSame( '', Inscripcion_Entrada::tipo_ficha( 0 ) );
	}

	/**
	 * El aforo solo se sincroniza al guardar una entrada inscribible, nunca en una revisión ni en
	 * otro tipo de contenido.
	 *
	 * @return void
	 */
	public function test_el_aforo_no_se_toca_fuera_de_una_entrada(): void {
		$this->sembrar( 80, 'page', array( '_convoca_has_event' => '1', '_convoca_event_registration' => '1' ) );
		Inscripcion_Entrada::al_guardar( 80, get_post( 80 ) );

		$this->sembrar( 81, 'post', array( '_convoca_has_event' => '1', '_convoca_event_registration' => '1' ) );
		$GLOBALS['_wp_stores']['revisiones'] = array( 81 );
		Inscripcion_Entrada::al_guardar( 81, get_post( 81 ) );

		$this->assertArrayNotHasKey( '_convoca_plazas_disponibles', (array) ( $GLOBALS['_wp_stores']['post_meta'][80] ?? array() ) );
		$this->assertArrayNotHasKey( '_convoca_plazas_disponibles', (array) ( $GLOBALS['_wp_stores']['post_meta'][81] ?? array() ) );
	}

	/** El puente se engancha al guardado de una entrada. */
	public function test_el_puente_se_engancha_al_guardado(): void {
		$GLOBALS['_convoca_acciones'] = array();
		Inscripcion_Entrada::enlazar();

		$this->assertArrayHasKey( 'save_post', $GLOBALS['_convoca_acciones'] );
		$this->assertContains( array( Inscripcion_Entrada::class, 'al_guardar' ), $GLOBALS['_convoca_acciones']['save_post'] );
	}

	/**
	 * La sección del formulario: cerrada no pinta, y un tema o un filtro pueden quitarla.
	 *
	 * @return void
	 */
	public function test_la_seccion_del_formulario(): void {
		$this->sembrar( 90, 'actividad', array( '_convoca_fecha_inicio' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ) );

		$this->assertSame( '', Inscripcion_Entrada::seccion( 90, false ), 'cerrada y sin CPT: nada' );

		$this->sembrar( 91, 'actividad', array( '_convoca_fecha_inicio' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ) );
		add_shortcode( 'convoca_inscripcion_actual', static fn(): string => 'FORM' );

		add_filter( 'convoca_enroll_form_en_ficha', '__return_false' );
		$this->assertSame( '', Inscripcion_Entrada::seccion( 91, true ), 'el filtro manda' );
		$GLOBALS['_wp_filters'] = array();

		$GLOBALS['convoca_test_query']['tema_soporta'] = true;
		$this->assertSame( '', Inscripcion_Entrada::seccion( 91, true ), 'un tema que lo pinta se queda el relevo' );
		$GLOBALS['convoca_test_query']['tema_soporta'] = false;

		$this->assertSame( 'FORM', Inscripcion_Entrada::seccion( 91, true ) );
	}

	/**
	 * El aforo se copia a la tabla de Core al guardar una entrada inscribible.
	 *
	 * El arnés no trae el plugin hermano: se dobla la primitiva con el mismo contrato.
	 *
	 * @return void
	 */
	public function test_el_aforo_se_sincroniza_con_la_tabla(): void {
		if ( ! class_exists( '\Convoca\Core\Plazas' ) ) {
			eval( 'namespace Convoca\Core; class Plazas { public static function aforo( $t, $o ) { return 0; } public static function fijar_aforo( $t, $o, $a ) { return true; } public static function libres( $t, $o ) { return 5; } }' );
		}

		$this->sembrar(
			100,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_places'       => '5',
			)
		);

		Inscripcion_Entrada::al_guardar( 100, get_post( 100 ) );

		// El aforo se fija en la tabla con las plazas de la caja; el espejo del panel lo prueba
		// PlazasEnrollTest, aquí lo que se acredita es que el guardado llegue a la primitiva.
		$this->assertSame( 5, \Convoca\Core\Plazas::$fijados[100] ?? null );
	}

	/** Detalles de lectura: fin propio, precio propio y fecha ilegible. */
	public function test_las_lecturas_de_la_fuente(): void {
		$this->sembrar( 110, 'actividad', array( '_convoca_fecha_fin' => '2027-01-10 12:00:00' ) );
		$this->sembrar( 111, 'actividad', array( '_convoca_precio_socio_dia' => '9.50' ) );
		$this->sembrar( 112, 'post', array( '_convoca_event_start_date' => 'un día de mayo' ) );
		$this->sembrar( 113, 'post', array( '_convoca_has_event' => '1' ) );

		$this->assertSame( '2027-01-10 12:00:00', Actividades_Fuente::fin( 110 ), 'la fecha de fin propia manda' );
		$this->assertSame( 9.5, Actividades_Fuente::precio( 111 ), 'el precio propio manda' );
		$this->assertSame( 'un día de mayo', Actividades_Fuente::inicio( 112 ), 'una fecha ilegible no se pierde' );
		$this->assertSame( 0, Actividades_Fuente::plazas( 113 ) );
		$this->assertSame( '', ( new \ReflectionMethod( Actividades_Fuente::class, 'normalizar' ) )->invoke( null, '' ) );
	}

	/** La ficha de una entrada sin evento no se toca. */
	public function test_rellenar_meta_no_toca_lo_que_no_es_entrada(): void {
		$this->sembrar( 120, 'actividad', array( '_convoca_plazas_totales' => '8' ) );
		$meta = array( 'plazas_totales' => '8' );

		$this->assertSame( $meta, Inscripcion_Entrada::rellenar_meta( $meta, 120 ) );
	}

	/**
	 * Si la tabla no deja fijar el aforo (hay plazas ocupadas), no se toca y se avisa en el registro.
	 *
	 * @return void
	 */
	public function test_un_aforo_imposible_se_avisa(): void {
		$this->sembrar(
			130,
			'post',
			array(
				'_convoca_has_event'          => '1',
				'_convoca_event_registration' => '1',
				'_convoca_event_places'       => '2',
			)
		);

		\Convoca\Core\Plazas::$error_fijar = true;
		$GLOBALS['_wp_logs']                = array();
		Inscripcion_Entrada::al_guardar( 130, get_post( 130 ) );
		\Convoca\Core\Plazas::$error_fijar = false;

		$this->assertArrayNotHasKey( 130, \Convoca\Core\Plazas::$fijados, 'no se fija un aforo por debajo de lo ocupado' );
		$this->assertSame( 'Enroll/Plazas', end( $GLOBALS['_wp_logs'] )['context'] ?? '' );
	}

	/** La plaza enlazada a una inscripción se lee de su meta. */
	public function test_la_plaza_de_una_inscripcion(): void {
		$this->sembrar( 140, 'inscripcion' );
		\Convoca\Enroll\CPT_Inscripcion::update_meta( 140, 'plaza_id', '501' );

		$this->assertSame( 501, \Convoca\Enroll\Plazas_Enroll::plaza_de( 140 ) );
	}
}
