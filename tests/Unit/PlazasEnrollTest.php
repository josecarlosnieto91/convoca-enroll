<?php
/**
 * Puente de plazas de `enroll` (core#140).
 *
 * Se prueba lo que decide el puente: que sin Core no toca nada, que con Core el contador del panel es
 * espejo de la tabla, y cómo se reconstruye el aforo cuando el total no está guardado.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Core {
	if ( ! class_exists( 'Convoca\Core\Plazas' ) ) {
		/**
		 * Doble de la primitiva de Core: solo lo que usa el puente.
		 */
		class Plazas {
			/** @var array<int, int> Plazas libres por actividad. */
			public static $libres = array();

			/** @var array<int, int> Aforo por actividad. */
			public static $aforos = array();

			/** @var array<int, int> Aforo fijado por la última llamada. */
			public static $fijados = array();

			/** @var bool Fuerza que `fijar_aforo()` devuelva un error. */
			public static $error_fijar = false;

			/**
			 * Doble de `Plazas::fijar_aforo()`.
			 *
			 * @param string $tipo   Tipo.
			 * @param int    $objeto Id.
			 * @param int    $aforo  Aforo.
			 * @return true|\WP_Error
			 */
			public static function fijar_aforo( string $tipo, int $objeto, int $aforo ) {
				if ( self::$error_fijar ) {
					return new \WP_Error( 'aforo_por_debajo', 'Hay plazas ocupadas.' );
				}

				self::$fijados[ $objeto ] = $aforo;
				self::$aforos[ $objeto ]  = $aforo;

				return true;
			}

			/** @var array<string, mixed> Última reserva pedida. */
			public static $ultima_reserva = array();

			/** @var array<int, bool> Plazas liberadas. */
			public static $liberadas = array();

			/** @var array<int, bool> Plazas confirmadas. */
			public static $confirmadas = array();

			/** @var array<int, string> Estado por plaza. */
			public static $estados = array();

			/**
			 * @param string $tipo   Tipo.
			 * @param int    $objeto Id.
			 * @return int
			 */
			public static function libres( string $tipo, int $objeto ): int {
				return (int) ( self::$libres[ $objeto ] ?? 0 );
			}

			/**
			 * @param string $tipo   Tipo.
			 * @param int    $objeto Id.
			 * @return int
			 */
			public static function aforo( string $tipo, int $objeto ): int {
				return (int) ( self::$aforos[ $objeto ] ?? 0 );
			}

			/**
			 * @param string $tipo     Tipo.
			 * @param int    $objeto   Id.
			 * @param int    $persona  Ficha.
			 * @param array  $args     Argumentos.
			 * @return int
			 */
			public static function reservar( string $tipo, int $objeto, int $persona, array $args = array() ): int {
				self::$ultima_reserva = array(
					'tipo'      => $tipo,
					'objeto'    => $objeto,
					'persona'   => $persona,
					'prioridad' => $args['prioridad'] ?? null,
					'espera'    => $args['espera'] ?? null,
				);

				return 501;
			}

			/**
			 * @param int $plaza Id.
			 * @return bool
			 */
			public static function confirmar( int $plaza ): bool {
				self::$confirmadas[ $plaza ] = true;

				return true;
			}

			/**
			 * @param int $plaza Id.
			 * @return array|null
			 */
			public static function estado( int $plaza ): ?array {
				return isset( self::$estados[ $plaza ] ) ? array( 'estado' => self::$estados[ $plaza ] ) : null;
			}

			/**
			 * @param int $plaza Id.
			 * @return bool
			 */
			public static function liberar( int $plaza ): bool {
				self::$liberadas[ $plaza ] = true;

				return true;
			}
		}
	}
}

namespace Convoca\Enroll\Tests\Unit {

	use Convoca\Enroll\CPT_Actividad;
	use Convoca\Enroll\Plazas_Enroll;
	use PHPUnit\Framework\TestCase;

	class PlazasEnrollTest extends TestCase {

		protected function setUp(): void {
			$GLOBALS['_wp_stores']['post_meta'] = array();
			\Convoca\Core\Plazas::$libres        = array();
			\Convoca\Core\Plazas::$liberadas     = array();
			\Convoca\Core\Plazas::$confirmadas   = array();
			\Convoca\Core\Plazas::$ultima_reserva = array();
			\Convoca\Core\Plazas::$aforos        = array();
			\Convoca\Core\Plazas::$estados       = array();
		}

		public function test_el_aviso_de_promocion_de_core_promueve_la_inscripcion_enlazada(): void {
			$GLOBALS['convoca_test_posts']          = array( (object) array( 'ID' => 500, 'post_type' => 'inscripcion' ) );
			$GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'estado' ]     = 'lista_espera';
			$GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'plaza_id' ]   = 9;
			$GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'actividad_id' ] = 7;

			Plazas_Enroll::al_promover( 9, 'actividad', 7 );

			// El doble no aplica el UPDATE literal, así que se acredita lo que sí es del producto: que se
			// intentó sacar a esa inscripción concreta de la cola y que se le reinició el pago.
			$intentos = array_filter(
				(array) $GLOBALS['_wp_stores']['queries'],
				static function ( $q ) {
					return false !== strpos( (string) $q, "meta_value = 'lista_espera'" )
						&& false !== strpos( (string) $q, 'post_id = 500' );
				}
			);

			$this->assertCount( 1, $intentos, 'se promueve la inscripción enlazada, no otra' );
			$this->assertSame( 0, (int) $GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'pagado' ] );
		}

		public function test_el_aviso_de_promocion_de_otro_tipo_no_toca_la_inscripcion(): void {
			$GLOBALS['convoca_test_posts']          = array( (object) array( 'ID' => 500, 'post_type' => 'inscripcion' ) );
			$GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'estado' ] = 'lista_espera';

			Plazas_Enroll::al_promover( 9, 'curso', 7 );

			$this->assertSame( 'lista_espera', $GLOBALS['_wp_stores']['post_meta'][500][ \Convoca\Enroll\CPT_Inscripcion::META_PREFIX . 'estado' ] );
		}

		public function test_sin_aforo_no_toca_el_panel(): void {
			$GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_disponibles' ] = '12';

			Plazas_Enroll::espejo( 7, 0 );

			$this->assertSame( '12', $GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_disponibles' ] );
		}

		public function test_el_panel_es_espejo_de_la_tabla(): void {
			\Convoca\Core\Plazas::$libres[7] = 4;

			Plazas_Enroll::espejo( 7, 10 );

			$this->assertSame( '4', $GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_disponibles' ] );
		}

		public function test_el_puente_pregunta_si_esta_core(): void {
			// Sin esa guarda, `enroll` reventaría en un sitio con Core desactivado.
			$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Plazas_Enroll.php' );

			$this->assertStringContainsString( "class_exists( '\\Convoca\\Core\\Plazas' )", $fuente );
		}

		public function test_reservar_guarda_el_enlace_y_la_prioridad(): void {
			$GLOBALS['_wp_stores']['post_meta'][40][ '_convoca_actividad_id' ] = '7';
			$GLOBALS['_wp_stores']['post_meta'][40][ '_convoca_member_id' ]   = '55';
			$GLOBALS['_wp_stores']['post_meta'][40][ '_convoca_es_socio' ]    = '1';

			$plaza = Plazas_Enroll::reservar_para( 40 );

			$this->assertSame( 501, $plaza );
			$this->assertSame( '501', $GLOBALS['_wp_stores']['post_meta'][40][ '_convoca_plaza_id' ], 'queda el enlace' );
			$this->assertSame( 'actividad', \Convoca\Core\Plazas::$ultima_reserva['tipo'] );
			$this->assertSame( 7, \Convoca\Core\Plazas::$ultima_reserva['objeto'] );
			$this->assertSame( 55, \Convoca\Core\Plazas::$ultima_reserva['persona'] );
			$this->assertTrue( \Convoca\Core\Plazas::$ultima_reserva['espera'], 'con el aforo lleno se espera, no se pierde la inscripción' );
		}

		public function test_confirmar_sin_enlace_no_hace_nada(): void {
			$this->assertNull( Plazas_Enroll::confirmar_de( 40 ), 'sin plaza enlazada no hay nada que confirmar' );
		}

		public function test_liberar_usa_el_enlace(): void {
			$GLOBALS['_wp_stores']['post_meta'][40][ '_convoca_plaza_id' ] = '501';

			$this->assertTrue( Plazas_Enroll::liberar_de( 40 ) );
			$this->assertArrayHasKey( 501, \Convoca\Core\Plazas::$liberadas );
		}

		public function test_cambiar_estado_libera_por_la_tabla_si_hay_enlace(): void {
			$GLOBALS['_wp_stores']['post_meta'][40] = array(
				'_convoca_estado'       => 'confirmada',
				'_convoca_actividad_id' => '7',
				'_convoca_plaza_id'     => '501',
			);

			$this->assertTrue( \Convoca\Enroll\Estados::cambiar( 40, 'cancelada', 'prueba' ) );
			$this->assertArrayHasKey( 501, \Convoca\Core\Plazas::$liberadas, 'libera su plaza, no una ajena' );
		}

		public function test_cambiar_estado_sin_enlace_usa_el_contador_de_siempre(): void {
			$GLOBALS['_wp_stores']['post_meta'][41] = array(
				'_convoca_estado'       => 'confirmada',
				'_convoca_actividad_id' => '7',
			);
			$GLOBALS['_wp_stores']['queries'] = array();

			\Convoca\Enroll\Estados::cambiar( 41, 'cancelada', 'prueba' );

			$sql = implode( "\n", $GLOBALS['_wp_stores']['queries'] );
			$this->assertStringContainsString( 'CAST(meta_value AS SIGNED) + 1', $sql, 'rama vieja intacta' );
			$this->assertSame( array(), \Convoca\Core\Plazas::$liberadas, 'no toca la tabla' );
		}

		public function test_sin_aforo_en_la_tabla_la_actividad_no_esta_inicializada(): void {
			$this->assertFalse( Plazas_Enroll::inicializada( 7 ), 'sin aforo fijado, el alta sigue por el contador' );
		}

		public function test_con_aforo_en_la_tabla_esta_inicializada(): void {
			\Convoca\Core\Plazas::$aforos[7] = 10;

			$this->assertTrue( Plazas_Enroll::inicializada( 7 ) );
		}

		public function test_en_espera_lo_dice_la_tabla(): void {
			\Convoca\Core\Plazas::$estados[501] = 'en_espera';
			\Convoca\Core\Plazas::$estados[502] = 'reservada';

			$this->assertTrue( Plazas_Enroll::en_espera( 501 ) );
			$this->assertFalse( Plazas_Enroll::en_espera( 502 ) );
			$this->assertFalse( Plazas_Enroll::en_espera( 0 ) );
		}

		public function test_el_aforo_sale_del_total(): void {
			$GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_totales' ]     = '10';
			$GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_disponibles' ] = '3';

			$this->assertSame( 10, Plazas_Enroll::aforo_de( 7 ) );
		}

		public function test_sin_total_el_aforo_es_lo_que_queda(): void {
			$GLOBALS['_wp_stores']['post_meta'][7][ CPT_Actividad::META_PREFIX . 'plazas_disponibles' ] = '3';

			$this->assertSame( 3, Plazas_Enroll::aforo_de( 7 ) );
		}

		public function test_sin_nada_no_hay_aforo(): void {
			$this->assertSame( 0, Plazas_Enroll::aforo_de( 7 ) );
		}
	}
}
