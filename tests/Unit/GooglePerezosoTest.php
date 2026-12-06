<?php
/**
 * Los clientes de Google no se crean en cada carga del sitio.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/dobles/google-client.php';
require_once dirname( __DIR__, 2 ) . '/tests/dobles/google-sdk.php';

use Convoca\Enroll\Google_Calendar;
use Convoca\Enroll\Google_Photos;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría 2026-12 (enroll#156): con credenciales, cada petición del sitio instanciaba los
 * clientes (y con ellos un refresco OAuth por HTTP). Ahora se crean la primera vez que se usan.
 */
class GooglePerezosoTest extends TestCase {

	/**
	 * Arnés limpio con credenciales de mentira.
	 */
	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'posts'      => array(),
		);
		$GLOBALS['_wp_stores']['options']['convoca_enroll_settings'] = array(
			'google_photos_client_id'     => 'id.apps.googleusercontent.com',
			'google_photos_client_secret' => 'secreto',
			'google_photos_refresh_token' => 'refresh',
			'google_calendar_client_id'   => 'id.apps.googleusercontent.com',
			'google_calendar_client_secret' => 'secreto',
			'google_calendar_refresh_token' => 'refresh',
		);
		\Google\Client::$instancias = 0;
		\Google\Client::$refrescos  = 0;
	}

	/**
	 * El constructor no toca Google.
	 */
	public function test_el_constructor_no_crea_el_cliente(): void {
		new Google_Photos();
		new Google_Calendar();

		$this->assertSame( 0, \Google\Client::$instancias, 'nada de clientes al construir' );
		$this->assertSame( 0, \Google\Client::$refrescos, 'nada de OAuth al construir' );
	}

	/**
	 * Se crea al preguntar si está configurado, y solo una vez.
	 */
	public function test_se_crea_al_usarlo_y_una_sola_vez(): void {
		$photos = new Google_Photos();

		$photos->is_configured();
		$photos->is_configured();

		$this->assertSame( 1, \Google\Client::$instancias, 'un cliente, no uno por llamada' );
	}
}
