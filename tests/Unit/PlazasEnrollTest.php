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

			/**
			 * @param string $tipo   Tipo.
			 * @param int    $objeto Id.
			 * @return int
			 */
			public static function libres( string $tipo, int $objeto ): int {
				return (int) ( self::$libres[ $objeto ] ?? 0 );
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
			\Convoca\Core\Plazas::$libres      = array();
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
