<?php
/**
 * El socio paga su tarifa también en una entrada-evento (enroll#196).
 *
 * `rellenar_meta()` copiaba el precio del evento a las dos tarifas: el socio pagaba igual que un
 * invitado y no había forma de ponerle aportación reducida ni dejarla gratis.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Actividades_Fuente;
use Convoca\Enroll\Inscripcion_Entrada;
use PHPUnit\Framework\TestCase;

/**
 * Tarifa de socio en entradas.
 */
final class PrecioSocioEntradasTest extends TestCase {

	/**
	 * Estado previo.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Guarda los dobles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->previo = array(
			'meta'  => $GLOBALS['_wp_stores']['post_meta'] ?? array(),
			'store' => $GLOBALS['_wp_stores']['posts'] ?? array(),
		);
		unset( $GLOBALS['convoca_test_get_posts_cola'] );
	}

	/**
	 * Restaura.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores']['post_meta'] = $this->previo['meta'];
		$GLOBALS['_wp_stores']['posts']     = $this->previo['store'];
		parent::tearDown();
	}

	/**
	 * Alta de una entrada-evento con su precio general.
	 *
	 * @param float $precio Precio del evento.
	 * @return int
	 */
	private function entrada( float $precio ): int {
		$id = 950;
		$p  = new \WP_Post();
		$p->ID        = $id;
		$p->post_type = 'post';

		$GLOBALS['_wp_stores']['posts'][ $id ] = $p;
		update_post_meta( $id, '_convoca_has_event', '1' );
		update_post_meta( $id, '_convoca_event_registration', '1' );
		update_post_meta( $id, '_convoca_event_price', number_format( $precio, 2, '.', '' ) );

		return $id;
	}

	/**
	 * Sin tarifa propia, el socio paga lo mismo que un invitado (como antes).
	 */
	public function test_sin_tarifa_propia_el_socio_paga_igual(): void {
		$id = $this->entrada( 2.0 );

		$this->assertSame( 2.0, Actividades_Fuente::precio_socio( $id ) );

		$datos = Inscripcion_Entrada::rellenar_meta( array(), $id );
		$this->assertSame( '2.00', $datos['precio_socio'] );
		$this->assertSame( '2.00', $datos['precio_socio_dia'] );
	}

	/**
	 * Con tarifa propia, el socio paga la suya; el invitado sigue pagando la general (H-072).
	 */
	public function test_con_tarifa_propia_el_socio_paga_la_suya(): void {
		$id = $this->entrada( 2.0 );
		update_post_meta( $id, '_convoca_precio_socio', '1.00' );

		$datos = Inscripcion_Entrada::rellenar_meta( array(), $id );

		$this->assertSame( '1.00', $datos['precio_socio'] );
		$this->assertSame( '2.00', $datos['precio_socio_dia'], 'la tarifa general no se sobrescribe con la de socio' );
	}

	/**
	 * La inscripción anónima de una entrada-evento cobra el precio general, no la tarifa de socio.
	 */
	public function test_el_invitado_paga_la_tarifa_general_en_una_entrada(): void {
		$id = $this->entrada( 10.0 );
		update_post_meta( $id, '_convoca_precio_socio', '5.00' );

		$datos = Inscripcion_Entrada::rellenar_meta( array(), $id );

		$this->assertSame( '5.00', $datos['precio_socio'] );
		$this->assertSame( '10.00', $datos['precio_socio_dia'] );

		$tarifa = \Convoca\Enroll\Form_Inscripcion::resolver_tarifa( false, false, false, true, true, 'general', $datos );

		$this->assertIsArray( $tarifa );
		$this->assertSame( 'socio_dia', $tarifa['tipo'] );
		$this->assertSame( 10.0, $tarifa['importe'], '1000 céntimos, no 500' );
	}

	/**
	 * Un 0 explícito es «gratis para socios», no «sin configurar».
	 */
	public function test_cero_es_gratis_para_socios(): void {
		$id = $this->entrada( 5.0 );
		update_post_meta( $id, '_convoca_precio_socio', '0.00' );

		$this->assertSame( 0.0, Actividades_Fuente::precio_socio( $id ) );
		$this->assertSame( '0.00', Inscripcion_Entrada::rellenar_meta( array(), $id )['precio_socio'] );
	}

	/**
	 * La caja de la entrada ofrece el campo.
	 */
	public function test_la_caja_ofrece_el_campo(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		$fuente = (string) file_get_contents( __DIR__ . '/../../includes/Metabox_Recordatorios_Entrada.php' );

		$this->assertStringContainsString( 'name="convoca_precio_socio"', $fuente );
		$this->assertStringContainsString( "'_convoca_precio_socio'", $fuente );
	}
}
