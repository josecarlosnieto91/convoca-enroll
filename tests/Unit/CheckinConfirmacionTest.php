<?php
/**
 * El check-in directo no escribe con un GET.
 *
 * El enlace del QR es una URL (`/checkin/<token>/`). Marcaba la asistencia con solo visitarla, así
 * que quien conocía su propio token podía poner un `<img src="…/checkin/<token>/">` en un correo:
 * si un monitor abría ese correo con la sesión del sitio abierta, la asistencia quedaba registrada
 * sin que nadie hubiera ido (enroll#162).
 *
 * Ahora el GET enseña una confirmación y solo el POST con nonce marca.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin_Handler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class CheckinConfirmacionTest extends TestCase {

	/**
	 * Deja el método y el cuerpo de la petición limpios.
	 */
	protected function setUp(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_POST['convoca_checkin_nonce'], $GLOBALS['nonce_invalido'] );
		$GLOBALS['_wp_stores']['post_meta'] = array();
	}

	/**
	 * Monta un handler sin pasar por el constructor (que engancha ganchos).
	 *
	 * @return Checkin_Handler
	 */
	private function handler(): Checkin_Handler {
		return ( new \ReflectionClass( Checkin_Handler::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Un GET no marca nada, aunque el nonce esté en la URL.
	 */
	public function test_un_get_no_marca(): void {
		$_SERVER['REQUEST_METHOD']     = 'GET';
		$_POST['convoca_checkin_nonce'] = 'nonce-convoca_checkin_directo_410';

		$this->assertFalse(
			$this->handler()->es_post_con_nonce( 410 ),
			'cargar el enlace no puede escribir: es lo que permite el <img> en un correo'
		);
	}

	/**
	 * Un POST sin nonce tampoco.
	 */
	public function test_un_post_sin_nonce_no_marca(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';

		$this->assertFalse( $this->handler()->es_post_con_nonce( 410 ) );
	}

	/**
	 * Un POST con nonce caducado tampoco.
	 */
	public function test_un_post_con_nonce_invalido_no_marca(): void {
		$_SERVER['REQUEST_METHOD']      = 'POST';
		$_POST['convoca_checkin_nonce'] = 'nonce-viejo';
		$GLOBALS['nonce_invalido']      = true;

		$this->assertFalse( $this->handler()->es_post_con_nonce( 410 ) );
	}

	/**
	 * Un POST con nonce válido sí marca.
	 */
	public function test_un_post_con_nonce_valido_marca(): void {
		$_SERVER['REQUEST_METHOD']      = 'POST';
		$_POST['convoca_checkin_nonce'] = 'nonce-convoca_checkin_directo_410';

		$this->assertTrue( $this->handler()->es_post_con_nonce( 410 ) );
	}

	/**
	 * La confirmación trae un formulario POST con el nonce ligado a esa inscripción.
	 */
	public function test_la_confirmacion_lleva_formulario_post_con_su_nonce(): void {
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_nombre']       = 'Ana Pérez';
		$GLOBALS['_wp_stores']['post_meta'][410]['_convoca_actividad_id'] = '61';

		ob_start();
		( new ReflectionMethod( Checkin_Handler::class, 'render_confirmacion_checkin' ) )
			->invoke( $this->handler(), 'token-de-prueba', 410 );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'method="post"', $html, 'el botón tiene que enviar un POST' );
		$this->assertStringContainsString( 'name="convoca_checkin_nonce"', $html );
		$this->assertStringContainsString( 'value="nonce-convoca_checkin_directo_410"', $html, 'el nonce va ligado a la inscripción' );
		$this->assertStringContainsString( 'Ana Pérez', $html, 'se confirma a quién se le marca' );
		$this->assertStringContainsString( 'noindex', $html, 'la página no se indexa' );
	}

	/**
	 * Fuera de la ventana no hay botón: la pantalla no invita a una acción que responde 409
	 * (enroll#202).
	 */
	public function test_fuera_de_ventana_no_hay_boton(): void {
		$GLOBALS['_wp_stores']['post_meta'][411]['_convoca_nombre']       = 'Ana Pérez';
		$GLOBALS['_wp_stores']['post_meta'][411]['_convoca_actividad_id'] = '62';
		// Actividad dentro de tres días: el check-in abre dos horas antes.
		$GLOBALS['_wp_stores']['post_meta'][62]['_convoca_fecha_inicio'] = gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS );

		$_SERVER['REQUEST_METHOD'] = 'GET';

		ob_start();
		( new ReflectionMethod( Checkin_Handler::class, 'render_confirmacion_checkin' ) )
			->invoke( $this->handler(), 'token-de-prueba', 411 );
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<button', $html, 'fuera de ventana no se ofrece el botón' );
		$this->assertStringNotContainsString( '<form', $html, 'y tampoco el formulario' );
		$this->assertStringContainsString( 'check-in abre a las', $html, 'se explica cuándo abre' );
	}
}
