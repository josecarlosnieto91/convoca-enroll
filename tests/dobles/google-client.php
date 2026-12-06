<?php
/**
 * Doble del SDK de Google.
 *
 * La pantalla de Google Photos construye el enlace de autorización con `Google\Client`. El SDK no está instalado en
 * el CI y no hace falta para comprobar qué pinta la pestaña: cualquier método encadenado se devuelve a sí mismo y
 * `createAuthUrl()` da una URL de autorización como la de verdad.
 *
 * @package Convoca\Enroll\Tests
 */

namespace Google;

if ( class_exists( 'Google\Client', false ) ) {
	return;
}

/**
 * Cliente de Google.
 */
class Client {

	/**
	 * Token puesto a mano.
	 *
	 * @var array|string
	 */
	private $token = array( 'access_token' => 'token-de-prueba', 'expires_in' => 3600 );

	/**
	 * Cuántas veces se ha creado un cliente (auditoría 2026-12, enroll#156).
	 *
	 * @var int
	 */
	public static $instancias = 0;

	/**
	 * Cuántos refrescos OAuth se han pedido.
	 *
	 * @var int
	 */
	public static $refrescos = 0;

	/**
	 * Cada instancia cuenta.
	 */
	public function __construct() {
		++self::$instancias;
	}

	/**
	 * Refresco OAuth: se cuenta y se devuelve un token como el de verdad.
	 *
	 * @param string $token Refresh token.
	 * @return array
	 */
	public function refreshToken( $token = '' ) {
		unset( $token );
		++self::$refrescos;

		return array( 'access_token' => 'token-de-prueba', 'expires_in' => 3600 );
	}

	/**
	 * Métodos encadenados del SDK (`setAuthConfig`, `addScope`, …): se aceptan y se devuelve el propio cliente.
	 *
	 * @param string $nombre Método.
	 * @param array  $args   Argumentos.
	 * @return self
	 */
	public function __call( $nombre, $args ) {
		unset( $nombre, $args );

		return $this;
	}

	/**
	 * Fija un token de acceso ya obtenido (el que viene de la caché).
	 *
	 * @param array|string $token Token.
	 * @return void
	 */
	public function setAccessToken( $token = '' ) {
		$this->token = $token;
	}

	/**
	 * Token de acceso: el producto solo pregunta si hay (truthy) para montar el servicio.
	 *
	 * @return array
	 */
	public function getAccessToken() {
		return $this->token;
	}

	/**
	 * URL de autorización.
	 *
	 * @return string
	 */
	public function createAuthUrl() {
		return 'https://accounts.google.com/o/oauth2/auth?client_id=cliente-photos&scope=photos';
	}
}
