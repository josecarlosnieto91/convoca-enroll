<?php
/**
 * La API pública no enseña lo que no es público.
 *
 * `fmt_activity()` devolvía `array(...) + $meta`, y la meta de una actividad incluye los IDs de sus
 * responsables, el modo de DNI y los ajustes de recordatorios. Además `get_activity()` no miraba el
 * estado: con un ID cualquiera se leía el título de un borrador (enroll#165).
 *
 * @package Convoca\Enroll\Tests
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Rest_API;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class ApiCamposPublicosTest extends TestCase {

	/**
	 * Actividad sembrada con meta pública y privada.
	 *
	 * @param string $estado Estado del post.
	 * @return \WP_Post
	 */
	private function actividad( string $estado = 'publish' ): \WP_Post {
		$post              = new \WP_Post();
		$post->ID          = 61;
		$post->post_type   = 'actividad';
		$post->post_status = $estado;
		$post->post_title  = 'Limpieza de playa';
		$post->post_excerpt = 'Recogida de residuos.';

		$GLOBALS['_wp_stores']['posts'][61]      = $post;
		$GLOBALS['convoca_test_posts']           = array( $post );
		$GLOBALS['_wp_stores']['post_meta'][61]  = array(
			'_convoca_fecha_inicio'      => '2026-11-20 10:00',
			'_convoca_plazas_totales'    => '20',
			'_convoca_plazas_disponibles' => '12',
			'_convoca_ubicacion'         => 'Playa de San Lorenzo',
			'_convoca_responsables'      => '5,7',
			'_convoca_dni_modo'          => 'obligatorio',
			'_convoca_reminder_7dias'    => '1',
			'_convoca_google_album_id'   => 'ALBUM-SECRETO',
		);

		return $post;
	}

	/**
	 * Formatea una actividad con el método privado.
	 *
	 * @param \WP_Post $post Actividad.
	 * @return array<string, mixed>
	 */
	private function formato( \WP_Post $post ): array {
		$metodo = new ReflectionMethod( Rest_API::class, 'fmt_activity' );

		return (array) $metodo->invoke( ( new \ReflectionClass( Rest_API::class ) )->newInstanceWithoutConstructor(), $post );
	}

	/**
	 * La respuesta lleva los datos del cartel, no la trastienda.
	 */
	public function test_la_actividad_publica_no_lleva_los_responsables(): void {
		$datos = $this->formato( $this->actividad() );

		$this->assertSame( 61, $datos['id'] );
		$this->assertSame( 'Limpieza de playa', $datos['titulo'] );
		$this->assertSame( '12', (string) $datos['plazas_disponibles'] );
		$this->assertSame( 'Playa de San Lorenzo', $datos['ubicacion'] );

		foreach ( array( 'responsables', 'dni_modo', 'reminder_7dias', 'google_album_id' ) as $privado ) {
			$this->assertArrayNotHasKey( $privado, $datos, "«{$privado}» no puede salir por la API pública" );
		}
	}

	/**
	 * Y no aparece ningún ID de usuario en la respuesta serializada.
	 */
	public function test_ningun_id_de_usuario_en_la_respuesta(): void {
		$json = (string) wp_json_encode( $this->formato( $this->actividad() ) );

		$this->assertStringNotContainsString( '5,7', $json );
		$this->assertStringNotContainsString( 'ALBUM-SECRETO', $json );
		$this->assertStringNotContainsString( 'obligatorio', $json );
	}

	/**
	 * Una actividad sin publicar no se sirve.
	 */
	public function test_un_borrador_no_se_sirve(): void {
		$post = $this->actividad( 'draft' );

		$GLOBALS['convoca_test_caps'] = array( 'read_post' => false );

		$api    = ( new \ReflectionClass( Rest_API::class ) )->newInstanceWithoutConstructor();
		$metodo = new ReflectionMethod( Rest_API::class, 'get_activity' );

		$request = new class( 61 ) extends \WP_REST_Request {

			/** @var array<string, mixed> */
			private array $params;

			/**
			 * Constructor.
			 *
			 * @param int $id Identificador.
			 */
			public function __construct( int $id ) {
				$this->params = array( 'id' => $id );
			}

			/**
			 * Parámetro.
			 *
			 * @param string $clave Clave.
			 * @return mixed
			 */
			public function get_param( $clave ) {
				return $this->params[ $clave ] ?? null;
			}

			/**
			 * Acceso como array.
			 *
			 * @param string $clave Clave.
			 * @return mixed
			 */
			public function offsetGet( $clave ): mixed {
				return $this->params[ $clave ] ?? null;
			}
		};

		$resultado = $metodo->invoke( $api, $request );

		$this->assertInstanceOf( \WP_Error::class, $resultado, 'un borrador no se sirve a quien no puede leerlo' );
		$this->assertSame( 'not_found', $resultado->get_error_code(), 'y no confirma que el ID exista' );
		unset( $post );
	}
}
