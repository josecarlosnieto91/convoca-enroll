<?php
/**
 * Tanda de issues de diciembre: el escáner a pantalla completa, las etiquetas de las tablas en móvil
 * y el ancho de las tarjetas de asistencia.
 *
 * Los tres defectos se midieron en un móvil real (390×844) y el verde de la suite no los veía: dos
 * son de CSS y uno de la barra de administración, que el arnés no pinta. Aquí se vigila el contrato
 * que sí se puede medir sin navegador —el HTML y el CSS que recibe la persona— para que no vuelva.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin_Handler;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/CPT_Inscripcion.php';
require_once dirname( __DIR__, 2 ) . '/includes/CPT_Actividad.php';
require_once dirname( __DIR__, 2 ) . '/includes/Checkin_Link.php';
require_once dirname( __DIR__, 2 ) . '/includes/Checkin_Handler.php';

/**
 * Regresiones de la tanda de diciembre.
 */
final class TandaDiciembreTest extends TestCase {

	/**
	 * Estado global previo.
	 *
	 * @var array<string, mixed>
	 */
	private array $previo = array();

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		$this->previo = array(
			'filters' => $GLOBALS['_wp_filters'] ?? array(),
			'query'   => $GLOBALS['_wp_query_vars'] ?? array(),
			'stores'  => $GLOBALS['_wp_stores'] ?? array(),
		);

		$GLOBALS['_wp_filters'] = array();
		$GLOBALS['_wp_query_vars'] = array();
		$GLOBALS['_wp_stores']  = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
			'usuarios'   => array(),
		);
	}

	/**
	 * Devuelve el estado global.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_filters']    = $this->previo['filters'];
		$GLOBALS['_wp_query_vars'] = $this->previo['query'];
		$GLOBALS['_wp_stores']     = $this->previo['stores'];
	}

	/**
	 * El escáner es una pantalla de app y no hereda la barra de administración (enroll#203).
	 *
	 * La barra añade un `margin-top: 46px` al documento y deja el pie del escáner fuera del
	 * viewport. El filtro va enganchado antes de que el núcleo arranque la barra.
	 */
	public function test_el_escaner_no_lleva_barra_de_administracion(): void {
		$GLOBALS['_wp_query_vars'] = array( 'convoca_enroll_checkin_page' => 1 );

		// La lógica vive en `Checkin_Barra_Admin` (enroll#208): la clase del check-in ya pasaba de
		// mil líneas y su vista se movió a un rasgo.
		require_once dirname( __DIR__, 2 ) . '/includes/Checkin_Barra_Admin.php';
		( new \Convoca\Enroll\Checkin_Barra_Admin() )->desactivar();

		$registrados = (array) ( $GLOBALS['_wp_filters']['show_admin_bar'][10] ?? array() );

		$this->assertContains( '__return_false', $registrados, 'el escáner no debe pintar la barra' );
	}

	/**
	 * El filtro de la barra solo se cierra en el escáner: en el resto del sitio se queda como está.
	 */
	public function test_la_barra_no_se_toca_fuera_del_escaner(): void {
		$GLOBALS['_wp_query_vars'] = array();

		require_once dirname( __DIR__, 2 ) . '/includes/Checkin_Barra_Admin.php';
		( new \Convoca\Enroll\Checkin_Barra_Admin() )->desactivar();

		$this->assertArrayNotHasKey( 'show_admin_bar', (array) $GLOBALS['_wp_filters'] );
	}

	/**
	 * El escáner se mide en `dvh` y el flex tiene permiso para encoger (enroll#203).
	 */
	public function test_el_escaner_cabe_en_el_viewport(): void {
		$metodo = new \ReflectionMethod( \Convoca\Enroll\Checkin_Vista_Scanner::class, 'render' );

		ob_start();
		try {
			$metodo->invoke( new \Convoca\Enroll\Checkin_Vista_Scanner() );
		} finally {
			$html = (string) ob_get_clean();
		}

		$this->assertStringContainsString( 'height: 100dvh', $html, 'con la barra del navegador, 100vh desborda' );
		$this->assertStringContainsString( 'min-height: 0', $html, 'sin min-height el flex no encoge' );
		$this->assertStringContainsString( 'env(safe-area-inset-bottom', $html, 'los controles respetan el área segura' );
	}

	/**
	 * Todas las celdas de los informes llevan su etiqueta: en móvil la cabecera desaparece (enroll#204).
	 */
	public function test_las_tablas_de_informes_etiquetan_sus_celdas(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-reports.php' );

		preg_match_all( '/<td\b([^>]*)>/', $fuente, $coincidencias );

		$sin_etiqueta = array();
		foreach ( $coincidencias[1] as $atributos ) {
			if ( false !== strpos( $atributos, 'colspan' ) ) {
				continue; // La fila de «sin datos» ocupa la tabla entera: no es una columna.
			}
			if ( false === strpos( $atributos, 'data-etiqueta' ) ) {
				$sin_etiqueta[] = trim( $atributos );
			}
		}

		$this->assertSame( array(), $sin_etiqueta, 'hay celdas que en móvil se quedan sin nombre' );
	}

	/**
	 * El CSS convierte la tabla en tarjetas a ancho completo y pinta la etiqueta solo si existe (enroll#205).
	 */
	public function test_el_css_de_tarjetas_ocupa_el_ancho_y_etiqueta_solo_lo_que_la_tiene(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/convoca-enroll-admin.css' );

		$this->assertMatchesRegularExpression(
			'/\.conv-admin table\.wp-list-table tbody\s*\{[^}]*display:\s*block/s',
			$css,
			'sin esto el tbody se queda a 258 de 368 px'
		);
		$this->assertStringContainsString( 'td[data-etiqueta]::before', $css, 'una fila sin datos no debe empezar por «: »' );
		$this->assertMatchesRegularExpression(
			'/\.conv-checkin-stats a\s*\{[^}]*color:\s*#fff/s',
			$css,
			'los enlaces de la cabecera de cifras eran ilegibles (1,22:1)'
		);
	}

	/**
	 * El teléfono del inscrito se anuncia como teléfono y no se pega al enlace (enroll#205).
	 *
	 * La tabla vive ahora en el detalle del panel de monitores (enroll#206).
	 */
	public function test_el_telefono_lleva_etiqueta_en_la_tarjeta(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/admin/class-admin-monitor-crm.php' );

		$this->assertStringContainsString( 'Tel. %s', $fuente, 'el número sin rótulo se lee como parte del enlace' );
		$this->assertStringContainsString( 'data-etiqueta="' . "' . esc_attr__( 'Contacto'", $fuente, 'la celda lleva su etiqueta en móvil' );
	}

	/**
	 * Una fila sembrada sin configuración no deja `get_config()` a null: se sirve la de fábrica.
	 *
	 * La siembra antigua escribía el array de formatos sobre el `config` y dejaba la columna vacía;
	 * `validate_config()` recibía null y reventaba en la suite de integración.
	 */
	public function test_la_configuracion_de_fabrica_del_cartel(): void {
		require_once dirname( __DIR__, 2 ) . '/media/class-template-defaults.php';
		require_once dirname( __DIR__, 2 ) . '/media/class-template-manager.php';

		$config = \Convoca\Enroll\Media\Template_Manager::config_de_fabrica( 'actividad' );

		$this->assertIsArray( $config, 'el cartel editorial tiene configuración de fábrica' );
		$this->assertArrayHasKey( 'layers', $config );
		$this->assertArrayHasKey( 'design_tokens', $config );
		$this->assertNull( \Convoca\Enroll\Media\Template_Manager::config_de_fabrica( 'no-existe' ) );
	}

	/**
	 * La sincronización de plantillas corre una vez por versión y no repite trabajo.
	 *
	 * Colgaba del `DB_VERSION`, así que en un sitio con el esquema al día no volvía a correr: se
	 * quedaba con las plantillas retiradas y sin el cartel. Aquí se fija que siembre el cartel con
	 * `is_system = 1` y que la segunda llamada no toque nada.
	 */
	public function test_la_sincronizacion_de_plantillas_corre_una_vez_por_version(): void {
		require_once dirname( __DIR__, 2 ) . '/media/class-template-defaults.php';
		require_once dirname( __DIR__, 2 ) . '/media/class-media-upgrade-manager.php';

		$GLOBALS['_wp_stores']['options'] = array();
		$GLOBALS['db_inserts']            = array();
		$GLOBALS['_wp_stores']['get_var_cola'] = array( 0, 0 );

		$gestor = new \Convoca\Enroll\Media\Media_Upgrade_Manager();
		$gestor->sincronizar_plantillas_de_fabrica();

		$this->assertNotEmpty( $GLOBALS['db_inserts'], 'siembra la plantilla de fábrica' );
		$fila = $GLOBALS['db_inserts'][0]['datos'];
		$this->assertSame( 'actividad', $fila['slug'] );
		$this->assertSame( 1, $fila['is_system'] );
		$this->assertIsString( $fila['config'], 'el config va como JSON, no como array' );
		$this->assertNotSame( '', $fila['config'] );

		$sembradas = count( $GLOBALS['db_inserts'] );
		$gestor->sincronizar_plantillas_de_fabrica();
		$this->assertCount( $sembradas, $GLOBALS['db_inserts'], 'la segunda vez no vuelve a sembrar' );
	}

	/**
	 * La actividad usa capacidades propias mapeadas al vocabulario del producto (core#148).
	 *
	 * Con las de `post`, el rol de monitor necesitaba `edit_posts` y las de borrado, y por ahí
	 * entraba también al blog del sitio.
	 */
	public function test_la_actividad_tiene_capacidades_propias(): void {
		$GLOBALS['_convoca_tipos_registrados'] = array();

		\Convoca\Enroll\CPT_Actividad::register();

		$args = $GLOBALS['_convoca_tipos_registrados']['actividad'] ?? array();

		$this->assertSame( array( 'actividad', 'actividades' ), $args['capability_type'] ?? null );
		$this->assertTrue( ! empty( $args['map_meta_cap'] ) );
		$this->assertSame( 'manage_inscripciones', $args['capabilities']['edit_posts'] ?? null );
		// Las tres POR ENTRADA van con nombre propio, nunca con una capacidad global: si el valor es
		// `manage_inscripciones` o `read`, WordPress lo mete en $post_type_meta_caps y la comprobación
		// global se resuelve como do_not_allow para todo el sitio (medido en la demo el 12/12/2026).
		$this->assertSame( \Convoca\Enroll\CPT_Actividad::CAP_EDIT_ACTIVIDAD, $args['capabilities']['edit_post'] ?? null );
		$this->assertSame( \Convoca\Enroll\CPT_Actividad::CAP_READ_ACTIVIDAD, $args['capabilities']['read_post'] ?? null );
		$this->assertSame( \Convoca\Enroll\CPT_Actividad::CAP_DELETE_ACTIVIDAD, $args['capabilities']['delete_post'] ?? null );
		foreach ( array( 'edit_post', 'read_post', 'delete_post' ) as $por_entrada ) {
			$this->assertNotContains(
				$args['capabilities'][ $por_entrada ],
				array( 'read', 'manage_inscripciones' ),
				"{$por_entrada} no puede apuntar a una capacidad global"
			);
		}
		$this->assertArrayNotHasKey( 'post', (array) ( $args['capability_type'] ?? array() ) );
	}

	/**
	 * Enroll aporta al panel las inscripciones pendientes, contadas como las cuenta el listado.
	 *
	 * core#150: misma meta, mismo tipo de entrada y mismo estado que el filtro de la pantalla; y el
	 * enlace va ya filtrado, para que el número y el listado no puedan discrepar.
	 */
	public function test_las_inscripciones_pendientes_llegan_al_panel(): void {
		$GLOBALS['_wp_stores']['get_var_cola'] = array( 7 );

		$items = \Convoca\Enroll\CPT_Inscripcion::anunciar_pendientes( array() );

		$this->assertArrayHasKey( 'inscripciones_pendientes', $items );
		$this->assertSame( 7, $items['inscripciones_pendientes']['cuenta'] );
		$this->assertStringContainsString( 'estado_filter=pendiente', $items['inscripciones_pendientes']['url'] );
		$this->assertStringContainsString( 'pendientes de confirmar', $items['inscripciones_pendientes']['texto'] );

		$consultas = implode( "\n", (array) ( $GLOBALS['db_prepares'] ?? array() ) );
		$this->assertStringContainsString( 'pm.meta_key', $consultas, 'cuenta por la meta del estado' );
		$this->assertStringContainsString( "post_type = 'inscripcion'", $consultas, 'mismo tipo que el listado' );
		$this->assertStringContainsString( "post_status = 'publish'", $consultas, 'mismo estado de entrada' );

		// Segunda vía: actividades de hoy sin pasar lista. Cuenta ACTIVIDADES, y solo aquellas sin
		// ninguna asistencia marcada (si/no): es un «te faltan listas por pasar», no un recuento de
		// asistencias sueltas.
		$this->assertArrayHasKey( 'actividades_sin_pasar_lista', $items );
		$this->assertStringContainsString( 'HAVING COUNT(ass.post_id) = 0', $consultas, 'ninguna asistencia marcada' );
		$this->assertStringContainsString( 'DATE(f.meta_value)', $consultas, 'solo las de hoy' );
		// Listado propio: `edit.php?post_type=actividad` da 403 al monitor (enroll#209).
		$this->assertStringContainsString( 'page=convoca-enroll-actividades', $items['actividades_sin_pasar_lista']['url'] );
	}
}
