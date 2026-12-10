<?php
/**
 * La inscripción de una entrada vivida en la caja de evento de Core (opción C).
 *
 * Core guarda la casilla, las plazas, el precio y el plazo; `enroll` decide si eso es una ficha
 * inscribible y mantiene el aforo de la tabla al día. Vive aparte de `CPT_Actividad` y de
 * `Plazas_Enroll` para no engordar dos clases que ya están en el techo de tamaño.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puente de la inscripción en entradas.
 */
final class Inscripcion_Entrada {

	/**
	 * Rellena los metadatos de la ficha con lo que vive en la caja de evento de Core.
	 *
	 * Una entrada con evento guarda sus plazas y su precio en Core (inscripción en entradas,
	 * opción C). Se rellenan aquí para que la ficha, el correo y el panel enseñen lo mismo que el
	 * motor va a usar, sin que nadie tenga que duplicar el dato.
	 *
	 * @param array<string, mixed> $data    Metadatos de la actividad.
	 * @param int                  $post_id Entrada.
	 * @return array<string, mixed>
	 */
	public static function rellenar_meta( array $data, int $post_id ): array {
		if ( ! Actividades_Fuente::es_entrada_con_evento( $post_id ) ) {
			return $data;
		}

		$plazas = Actividades_Fuente::plazas( $post_id );

		if ( '' === (string) ( $data['plazas_totales'] ?? '' ) || 0 === (int) ( $data['plazas_totales'] ?? 0 ) ) {
			$data['plazas_totales'] = $plazas;
		}

		// Sin plazas es «sin límite», no «agotada»: la ficha lo dice y el motor no manda a nadie a la
		// lista de espera. En el CPT este indicador no se pone y todo sigue como siempre.
		$data['sin_limite'] = $plazas <= 0;

		if ( $plazas > 0 && '' === (string) ( $data['plazas_disponibles'] ?? '' ) ) {
			$data['plazas_disponibles'] = $plazas;
		}

		$precio = Actividades_Fuente::precio( $post_id );

		if ( $precio <= 0.0 ) {
			return $data;
		}

		$data['requiere_pago'] = '1';

		// Tarifa del socio: la propia si se configuró, y si no la del invitado (enroll#196). Antes se
		// copiaba el precio del evento a las dos tarifas y el socio pagaba igual que un invitado.
		if ( '' === (string) ( $data['precio_socio'] ?? '' ) ) {
			$data['precio_socio'] = number_format( Actividades_Fuente::precio_socio( $post_id ), 2, '.', '' );
		}

		if ( '' === (string) ( $data['precio_socio_dia'] ?? '' ) ) {
			$data['precio_socio_dia'] = number_format( Actividades_Fuente::precio_socio( $post_id ), 2, '.', '' );
		}

		return $data;
	}

	/**
	 * ¿El contenido de la ficha ya trae el formulario de inscripción?
	 *
	 * Mira el texto filtrado **y el crudo**: en un tema de bloques, `do_blocks` ya convirtió el bloque
	 * de shortcode en HTML antes de que el filtro `the_content` reciba el texto, así que
	 * `has_shortcode( $content )` dice que no y el plugin añadía un segundo formulario con el mismo
	 * `id` (enroll#186).
	 *
	 * @param string $content      Contenido tal y como llega al filtro.
	 * @param int    $actividad_id Actividad o entrada.
	 * @return bool
	 */
	public static function contenido_trae_formulario( string $content, int $actividad_id ): bool {
		$crudo  = (string) get_post_field( 'post_content', $actividad_id );
		$marcas = array( 'convoca_inscripcion_actual', 'convoca_form_inscripcion' );

		foreach ( $marcas as $marca ) {
			if ( has_shortcode( $content, $marca ) || has_shortcode( $crudo, $marca ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Engancha el guardado de una entrada.
	 *
	 * @return void
	 */
	public static function enlazar(): void {
		add_action( 'save_post', array( __CLASS__, 'al_guardar' ), 20, 2 );
	}

	/**
	 * Tipo de ficha que se está viendo: `actividad`, `post` o cadena vacía.
	 *
	 * Es la única respuesta a «¿esta vista lleva formulario?». Una entrada solo cuenta si su caja
	 * de evento tiene la inscripción abierta; sin eso es un anuncio y no se toca su contenido.
	 *
	 * @param int $id Objeto consultado.
	 * @return string
	 */
	public static function tipo_ficha( int $id ): string {
		if ( ! is_singular() || $id <= 0 ) {
			return '';
		}

		$tipo = (string) get_post_type( $id );

		if ( 'actividad' === $tipo ) {
			return 'actividad';
		}

		if ( 'post' === $tipo && Actividades_Fuente::admite_inscripcion( $id ) ) {
			return 'post';
		}

		return '';
	}

	/**
	 * La sección de inscripción que se añade al final de la ficha ('' si no hay que pintar nada).
	 *
	 * Vive aquí, y no en `CPT_Actividad`, porque esa clase ya está en el techo de métodos.
	 *
	 * @param int  $actividad_id Actividad o entrada.
	 * @param bool $es_cpt       Si es el CPT propio (para el aviso de actividad terminada).
	 * @return string
	 */
	public static function seccion( int $actividad_id, bool $es_cpt ): string {
		// Una actividad ya empezada o con el plazo de inscripción vencido no ofrece un formulario que
		// siempre va a fallar: se explica con el mismo aviso del shortcode.
		if ( ! Motor_Inscripcion::esta_abierta( $actividad_id ) ) {
			return $es_cpt ? do_shortcode( '[convoca_inscripcion_actual]' ) : '';
		}

		if ( ! apply_filters( 'convoca_enroll_form_en_ficha', true, $actividad_id )
			|| current_theme_supports( 'convoca-actividad-form' )
			|| ! shortcode_exists( 'convoca_inscripcion_actual' ) ) {
			return '';
		}

		$html = do_shortcode( '[convoca_inscripcion_actual]' );

		return '' === trim( $html ) ? '' : (string) $html;
	}

	/**
	 * Copia las plazas de la entrada al aforo de la tabla al guardarla.
	 *
	 * `fijar_aforo()` es idempotente y no deja bajar el aforo por debajo de lo ocupado: si la
	 * persona editora pone menos plazas de las que ya hay, se conserva el aforo anterior y se
	 * avisa en el registro.
	 *
	 * @param int           $post_id Entrada guardada.
	 * @param \WP_Post|null $post    Objeto de la entrada.
	 * @return void
	 */
	public static function al_guardar( int $post_id, $post = null ): void {
		if ( ! self::es_entrada_inscribible( $post_id, $post ) || ! Plazas_Enroll::disponible() ) {
			return;
		}

		$plazas    = Actividades_Fuente::plazas( $post_id );
		$resultado = Plazas_Enroll::fijar_aforo( $post_id, $plazas );

		if ( is_wp_error( $resultado ) ) {
			\Convoca\Core\Logger::warning(
				sprintf( 'No se pudo fijar el aforo de la entrada #%1$d: %2$s', $post_id, $resultado->get_error_message() ),
				'Enroll/Plazas',
				$post_id
			);

			return;
		}

		if ( $plazas > 0 ) {
			Plazas_Enroll::espejo( $post_id, $plazas );
		}
	}

	/**
	 * ¿El guardado es el de una entrada con la inscripción abierta?
	 *
	 * @param int           $post_id Entrada.
	 * @param \WP_Post|null $post    Objeto.
	 * @return bool
	 */
	private static function es_entrada_inscribible( int $post_id, $post ): bool {
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return false;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return false;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		return Actividades_Fuente::es_entrada_con_evento( $post_id )
			&& Actividades_Fuente::admite_inscripcion( $post_id );
	}
}
