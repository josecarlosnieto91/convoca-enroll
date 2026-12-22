<?php
/**
 * Guardar una actividad desde el editor propio.
 *
 * Es el camino real: `load-post.php` manda al editor propio y este formulario es el que guarda. Lo que se prueba aquí
 * es que no se guarde sin permiso, que las fechas y los importes lleguen bien, y sobre todo el **recálculo de plazas**:
 * ampliar un taller lleno tiene que dejar libres solo las plazas nuevas, contando también las pendientes (si no, se
 * vende dos veces la misma plaza).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Admin_Actividades;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/Motor_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/admin/class-admin-actividades.php';

/**
 * Guardado del editor propio.
 */
final class AdminActividadesSaveTest extends TestCase {

	/**
	 * Estado global previo.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Pantalla.
	 *
	 * @var Admin_Actividades
	 */
	private Admin_Actividades $pantalla;

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		$this->previo          = $GLOBALS['_wp_stores'] ?? array();
		$GLOBALS['_wp_stores'] = array(
			'options'      => array(),
			'post_meta'    => array(),
			'transients'   => array(),
			'posts'        => array(),
			'usuarios'     => array(),
			'results'      => array(),
			'results_mapa' => array(),
		);
		$GLOBALS['_convoca_redirects']  = array();
		$GLOBALS['nonces_invalidos']    = array();
		$GLOBALS['convoca_test_caps']   = array( 'manage_inscripciones' => true );
		$GLOBALS['convoca_test_user_can'] = array();
		$GLOBALS['_wp_posts_creados']   = array();
		$GLOBALS['_wp_post_updates']    = array();
		$_POST                          = array();

		$this->pantalla = new Admin_Actividades();
	}

	/**
	 * Devuelve el almacén a como estaba.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores']         = $this->previo;
		$GLOBALS['_convoca_redirects'] = array();
		$GLOBALS['nonces_invalidos']   = array();
		$GLOBALS['convoca_test_caps']  = array();
		$GLOBALS['convoca_test_user_can'] = array();
		$GLOBALS['_wp_posts_creados']  = array();
		$GLOBALS['_wp_post_updates']   = array();
		$_POST                         = array();

		// Lo que siembra esta suite y no limpiaba: la cola de `get_posts()` y el mapa de tipos se
		// los comía la siguiente clase. Antes lo tapaba otra suite que vaciaba el estado global;
		// al retirarla (enroll#206) el veneno salió a la luz: AdminInscripcionFormTest dejó de ver
		// sus actividades. Se limpia donde se ensucia.
		$GLOBALS['convoca_test_get_posts_cola'] = null;
		unset( $GLOBALS['convoca_test_tipos'][61] );
	}

	/**
	 * Guarda y devuelve con qué murió (o el destino si redirigió).
	 *
	 * @return string
	 */
	private function guardar(): string {
		try {
			$this->pantalla->handle_save_admin();
		} catch ( \Convoca_Json_Cortado $cortado ) {
			$r = $cortado->respuesta;

			return is_array( $r ) ? (string) ( $r['redirect'] ?? $r['die'] ?? '' ) : (string) $r;
		}

		return '';
	}

	/**
	 * El POST de una actividad.
	 *
	 * @param array $extra Campos extra.
	 * @return void
	 */
	private function enviar( array $extra = array() ): void {
		$_POST = array_merge(
			array(
				'convoca_enroll_save_actividad_nonce' => 'nonce',
				'post_title'                          => 'Ruta de otoño',
				'post_content'                        => '<p>Salida al monte</p>',
				'post_excerpt'                        => 'Salida corta',
				'fecha_inicio'                        => '2026-11-14T18:00',
				'fecha_fin'                           => '2026-11-14T20:30',
				'ubicacion'                           => 'Centro Social',
				'plazas_totales'                      => '10',
				'precio_socio'                        => '60,50',
				'responsables'                        => array( '7', '9' ),
			),
			$extra
		);
	}

	/**
	 * Sin nonce no se guarda nada.
	 */
	public function test_sin_nonce(): void {
		$GLOBALS['nonces_invalidos']['convoca_enroll_save_actividad_nonce'] = true;
		$this->enviar();

		$this->guardar();

		$this->assertSame( array(), $GLOBALS['_wp_posts_creados'], 'no se crea la actividad' );
	}

	/**
	 * Sin permiso para editar entradas, tampoco.
	 */
	public function test_sin_permiso(): void {
		$GLOBALS['convoca_test_caps'] = array( 'manage_inscripciones' => false );
		$this->enviar();

		$this->assertStringContainsString( 'No tienes permisos', $this->guardar() );
		$this->assertSame( array(), $GLOBALS['_wp_posts_creados'] );
	}

	/**
	 * Alta: la actividad se crea y sus datos quedan guardados con el formato del plugin.
	 */
	public function test_alta(): void {
		$this->enviar();

		$this->guardar();

		$this->assertCount( 1, $GLOBALS['_wp_posts_creados'], 'se crea' );
		$id = $GLOBALS['_wp_posts_creados'][0];

		$meta = $GLOBALS['_wp_stores']['post_meta'][ $id ];
		$this->assertSame( '2026-11-14 18:00', $meta['_convoca_fecha_inicio'], 'sin la T del formulario' );
		$this->assertSame( '2026-11-14 20:30', $meta['_convoca_fecha_fin'] );
		$this->assertSame( 'Centro Social', $meta['_convoca_ubicacion'] );
		$this->assertSame( 10, (int) $meta['_convoca_plazas_totales'] );
		$this->assertSame( '60,50', $meta['_convoca_precio_socio'] );
		$this->assertSame( '7,9', $meta['_convoca_responsables'], 'la lista de responsables' );
		$this->assertSame( 0, (int) $meta['_convoca_requiere_pago'], 'sin marcar' );
	}

	/**
	 * Ampliar las plazas de una actividad llena deja libres solo las nuevas.
	 *
	 * Las pendientes **no** ocupan plaza desde enroll#74: una inscripción sin confirmar no reserva nada, y
	 * la caducidad la cierra si nadie la confirma. Solo cuentan las confirmadas y las pendientes de pago.
	 */
	public function test_ampliar_plazas_no_sobrevende(): void {
		$GLOBALS['convoca_test_tipos'][61]             = 'actividad';
		$GLOBALS['_wp_stores']['post_meta'][61]        = array( '_convoca_plazas_totales' => '5' );

		// 3 confirmadas; las 2 pendientes ya no comprometen plaza (#74).
		$fila1         = new \stdClass();
		$fila1->estado = 'confirmada';
		$fila1->total  = '3';
		$fila2         = new \stdClass();
		$fila2->estado = 'pendiente';
		$fila2->total  = '2';
		$GLOBALS['_wp_stores']['results_mapa']['COUNT(*) AS total'] = array( $fila1, $fila2 );

		$this->enviar( array( 'id' => '61', 'plazas_totales' => '10' ) );
		$this->guardar();

		$this->assertSame(
			7,
			(int) $GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'],
			'10 plazas nuevas menos 3 confirmadas: las pendientes no reservan'
		);
	}

	/**
	 * Al ampliar se promueve la lista de espera hasta cubrir el hueco (enroll#114).
	 */
	public function test_ampliar_promueve_la_lista_de_espera(): void {
		$GLOBALS['convoca_test_tipos'][61]      = 'actividad';
		$GLOBALS['_wp_stores']['post_meta'][61] = array( '_convoca_plazas_totales' => '5' );

		$fila         = new \stdClass();
		$fila->estado = 'confirmada';
		$fila->total  = '3';
		$GLOBALS['_wp_stores']['results_mapa']['COUNT(*) AS total'] = array( $fila );

		$espera = array();
		foreach ( array( 81, 82, 83 ) as $id ) {
			$post                        = new \stdClass();
			$post->ID                    = $id;
			$post->post_type             = 'inscripcion';
			$post->post_title            = 'Espera ' . $id;
			$post->post_date             = '2026-11-01 10:00:00';
			$GLOBALS['_wp_stores']['posts'][ $id ] = $post;
			$GLOBALS['_wp_stores']['post_meta'][ $id ] = array(
				'_convoca_actividad_id' => 61,
				'_convoca_estado'       => 'lista_espera',
				'_convoca_es_socio'     => '0',
			);
			$espera[] = $post;
		}
		$GLOBALS['convoca_test_get_posts_cola'] = array( $espera, array_slice( $espera, 1 ), array_slice( $espera, 2 ) );

		$this->enviar( array( 'id' => '61', 'plazas_totales' => '8' ) );
		$this->guardar();

		$this->assertSame( 2, (int) $GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'], '8 − 3 confirmadas − 3 promovidas' );
		$updates = array_filter( (array) $GLOBALS['_wp_stores']['queries'], static fn( $q ) => false !== strpos( (string) $q, "meta_value = 'confirmada'" ) );
		$this->assertCount( 3, $updates, 'tres promociones' );
	}

	/**
	 * Si el número de plazas no cambia, no se toca el cupo.
	 */
	public function test_sin_cambio_de_plazas_no_toca_el_cupo(): void {
		$GLOBALS['convoca_test_tipos'][61]      = 'actividad';
		$GLOBALS['_wp_stores']['post_meta'][61] = array(
			'_convoca_plazas_totales'     => '10',
			'_convoca_plazas_disponibles' => '4',
		);

		$this->enviar( array( 'id' => '61', 'plazas_totales' => '10' ) );
		$this->guardar();

		$this->assertSame( '4', (string) $GLOBALS['_wp_stores']['post_meta'][61]['_convoca_plazas_disponibles'], 'el cupo no se toca' );
	}

	/**
	 * Al terminar, vuelve al listado de actividades con su aviso.
	 */
	public function test_vuelve_al_listado(): void {
		$this->enviar();

		$destino = $this->guardar();

		$this->assertStringContainsString( 'page=convoca-enroll-actividades', $destino );
		$this->assertStringContainsString( 'message=saved', $destino );
	}

	/**
	 * Un monitor con `manage_inscripciones` no puede guardar una actividad de la que no es
	 * responsable reutilizando el nonce de la suya (H-019).
	 */
	public function test_no_guarda_una_actividad_de_la_que_no_es_responsable(): void {
		$GLOBALS['convoca_test_user_can'] = array( 'manage_options' => false );

		$ajena                 = new \WP_Post();
		$ajena->ID             = 62;
		$ajena->post_type      = 'actividad';
		$ajena->post_status    = 'publish';
		$ajena->post_title     = 'Actividad ajena';
		$GLOBALS['_wp_stores']['posts'][62] = $ajena;
		$GLOBALS['_wp_stores']['post_meta'][62] = array(
			'_convoca_responsables'   => '7',
			'_convoca_plazas_totales' => '5',
		);

		$this->enviar(
			array(
				'id'            => '62',
				'post_title'    => 'Actividad secuestrada',
				'plazas_totales' => '99',
			)
		);

		$resultado = $this->guardar();

		$this->assertStringContainsString( 'No tienes permisos', $resultado );
		$this->assertSame( 'Actividad ajena', $GLOBALS['_wp_stores']['posts'][62]->post_title, 'no se guarda el título' );
		$this->assertSame( '5', (string) $GLOBALS['_wp_stores']['post_meta'][62]['_convoca_plazas_totales'], 'ni las plazas' );
		$this->assertSame( array(), $GLOBALS['_wp_post_updates'] ?? array(), 'no se llama a wp_update_post' );
	}

	/**
	 * Editar una actividad en borrador no la publica sola (H-019).
	 */
	public function test_editar_un_borrador_no_lo_publica(): void {
		$borrador                     = new \WP_Post();
		$borrador->ID                 = 63;
		$borrador->post_type          = 'actividad';
		$borrador->post_status        = 'draft';
		$borrador->post_title         = 'Borrador';
		$GLOBALS['_wp_stores']['posts'][63] = $borrador;

		$this->enviar(
			array(
				'id'            => '63',
				'post_title'    => 'Borrador revisado',
				'plazas_totales' => '10',
			)
		);

		$this->guardar();

		$this->assertSame( 'draft', $GLOBALS['_wp_stores']['posts'][63]->post_status, 'sigue en borrador' );
	}
}
