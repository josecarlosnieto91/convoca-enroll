<?php
/**
 * Puente entre `enroll` y la mecánica única de plazas de Core (core#140).
 *
 * `enroll` tiene que seguir funcionando sin Core: si `Convoca\Core\Plazas` no está, esta clase no hace
 * nada y el plugin sigue con su contador de siempre. Con Core, la tabla manda y el metadato
 * `_convoca_plazas_disponibles` pasa a ser un espejo derivado, para que el panel, los informes y el CRM
 * no cambien ni una línea.
 *
 * Esta primera pieza no la llama nadie todavía: entra sola, con sus pruebas, antes de tocar el motor de
 * inscripciones.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

/**
 * Adaptador de plazas.
 */
class Plazas_Enroll {

	/** Tipo de objeto con plazas que usa `enroll`. */
	const TIPO = 'actividad';

	/**
	 * Meta de la inscripción que apunta a su plaza. Es el enlace entre los dos mundos.
	 *
	 * Sin prefijo: `CPT_Inscripcion::get_meta/update_meta` ya ponen `_convoca_`.
	 */
	const META_PLAZA = 'plaza_id';

	/**
	 * ¿Está Core con la primitiva de plazas?
	 *
	 * @return bool
	 */
	public static function disponible(): bool {
		return class_exists( '\Convoca\Core\Plazas' );
	}

	/**
	 * ¿La actividad está dada de alta en la tabla?
	 *
	 * Es la puerta que impide el desastre: `libres()` devuelve 0 tanto con el aforo lleno como en un objeto
	 * que no tiene aforo fijado, así que preguntar «¿hay plazas?» sin esto mandaría a lista de espera todas
	 * las actividades ilimitadas.
	 *
	 * @param int $actividad_id Actividad.
	 * @return bool
	 */
	public static function inicializada( int $actividad_id ): bool {
		return self::disponible() && \Convoca\Core\Plazas::aforo( self::TIPO, $actividad_id ) > 0;
	}

	/**
	 * Deja el contador del panel igual que la tabla.
	 *
	 * Sin Core no hace nada: el contador sigue siendo la única verdad, como hasta ahora. Con Core se
	 * recalcula desde `libres()` y se invalida la caché del aforo, que es la trampa de `enroll#168` (el
	 * `UPDATE` directo dejaba el panel enseñando plazas de antes).
	 *
	 * @param int $actividad_id Actividad.
	 * @param int $aforo        Aforo total configurado (0 o menos = sin aforo: no se toca el panel).
	 * @return void
	 */
	public static function espejo( int $actividad_id, int $aforo ): void {
		if ( $aforo <= 0 || ! self::disponible() ) {
			return;
		}

		$libres = (int) \Convoca\Core\Plazas::libres( self::TIPO, $actividad_id );

		update_post_meta( $actividad_id, CPT_Actividad::META_PREFIX . 'plazas_disponibles', $libres );
		CPT_Actividad::invalidar_aforo( $actividad_id );
	}

	/**
	 * Id de la plaza de una inscripción (0 si no tiene).
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return int
	 */
	public static function plaza_de( int $inscripcion_id ): int {
		return (int) CPT_Inscripcion::get_meta( $inscripcion_id, self::META_PLAZA );
	}

	/**
	 * Reserva la plaza de una inscripción y guarda el enlace.
	 *
	 * Con el aforo lleno la deja en espera (el estado de la inscripción sigue decidiéndolo `enroll`). La
	 * prioridad es la de `enroll`: socio activo primero.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return int|\WP_Error|null Id de la plaza, error de Core, o null si no hay Core.
	 */
	public static function reservar_para( int $inscripcion_id ) {
		if ( ! self::disponible() ) {
			return null;
		}

		$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );
		$persona      = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'member_id' );
		$prioridad    = Motor_Inscripcion::es_socio_activo( $inscripcion_id ) ? 1 : 0;

		$plaza = \Convoca\Core\Plazas::reservar(
			self::TIPO,
			$actividad_id,
			$persona,
			array(
				'espera'    => true,
				'prioridad' => $prioridad,
			)
		);

		if ( is_int( $plaza ) && $plaza > 0 ) {
			CPT_Inscripcion::update_meta( $inscripcion_id, self::META_PLAZA, $plaza );
		}

		return $plaza;
	}

	/**
	 * Confirma la plaza de una inscripción.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return bool|null True si quedó confirmada; null si no hay Core o no hay plaza enlazada.
	 */
	public static function confirmar_de( int $inscripcion_id ): ?bool {
		$plaza = self::plaza_de( $inscripcion_id );

		if ( ! self::disponible() || $plaza <= 0 ) {
			return null;
		}

		return true === \Convoca\Core\Plazas::confirmar( $plaza );
	}

	/**
	 * Libera la plaza de una inscripción.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return bool|null True si se liberó; null si no hay Core o no hay plaza enlazada.
	 */
	public static function liberar_de( int $inscripcion_id ): ?bool {
		$plaza = self::plaza_de( $inscripcion_id );

		if ( ! self::disponible() || $plaza <= 0 ) {
			return null;
		}

		return true === \Convoca\Core\Plazas::liberar( $plaza );
	}

	/**
	 * Fija el aforo de la actividad en la tabla.
	 *
	 * @param int $actividad_id Actividad.
	 * @param int $aforo        Aforo total.
	 * @return true|\WP_Error|null Null si no hay Core.
	 */
	public static function fijar_aforo( int $actividad_id, int $aforo ) {
		if ( ! self::disponible() ) {
			return null;
		}

		return \Convoca\Core\Plazas::fijar_aforo( self::TIPO, $actividad_id, $aforo );
	}

	/**
	 * ¿Esa plaza quedó en la cola?
	 *
	 * @param int $plaza Id de la plaza.
	 * @return bool
	 */
	public static function en_espera( int $plaza ): bool {
		if ( ! self::disponible() || $plaza <= 0 ) {
			return false;
		}

		$fila = \Convoca\Core\Plazas::estado( $plaza );

		return is_array( $fila ) && 'en_espera' === (string) ( $fila['estado'] ?? '' );
	}

	/**
	 * Escucha las promociones de Core.
	 *
	 * Cuando la plaza la lleva la tabla, quien libera una plaza es `Plazas::liberar()` de Core, y Core
	 * promueve a la siguiente persona de la cola sin saber que detrás hay una inscripción. Si nadie
	 * recoge ese aviso, la persona promovida se queda «en lista de espera» con la plaza ya reservada: no
	 * cuenta para aforo, no recibe el correo y no se le puede cobrar.
	 *
	 * @return void
	 */
	public static function enlazar_promociones(): void {
		add_action( 'convoca_plaza_promovida', array( self::class, 'al_promover' ), 10, 3 );
	}

	/**
	 * Recoge el aviso de Core y promueve la inscripción que hay detrás de la plaza.
	 *
	 * @param int    $plaza  Plaza promovida.
	 * @param string $tipo   Tipo de objeto.
	 * @param int    $objeto Actividad.
	 * @return void
	 */
	public static function al_promover( int $plaza, string $tipo, int $objeto ): void {
		if ( self::TIPO !== $tipo ) {
			return;
		}

		$inscripcion = self::inscripcion_de_la_plaza( $plaza );

		if ( $inscripcion > 0 ) {
			Motor_Inscripcion::promover_inscripcion( $inscripcion, $objeto );
		}
	}

	/**
	 * Inscripción enlazada a una plaza (0 si no hay).
	 *
	 * @param int $plaza Id de la plaza.
	 * @return int
	 */
	private static function inscripcion_de_la_plaza( int $plaza ): int {
		$encontradas = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . self::META_PLAZA,
						'value' => $plaza,
					),
				),
			)
		);

		return empty( $encontradas ) ? 0 : (int) $encontradas[0];
	}

	/**
	 * Enlaza el alta/edición de una entrada con el aforo de la tabla.
	 *
	 * La caja de evento de Core guarda las plazas en `save_post`; a esta prioridad ya están
	 * escritas. Sin esto, una entrada con 20 plazas se quedaría sin aforo en la tabla y el motor
	 * mandaría a la lista de espera a la primera persona.
	 *
	 * @return void
	 */
	public static function enlazar_aforos(): void {
		add_action( 'save_post', array( self::class, 'sincronizar_aforo' ), 20, 2 );
	}

	/**
	 * Copia las plazas de la entrada al aforo de la tabla.
	 *
	 * @param int          $post_id Entrada guardada.
	 * @param \WP_Post|null $post    Objeto de la entrada.
	 * @return void
	 */
	public static function sincronizar_aforo( int $post_id, $post = null ): void {
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		if ( ! self::disponible() || ! Actividades_Fuente::es_entrada_con_evento( $post_id ) ) {
			return;
		}

		if ( ! Actividades_Fuente::admite_inscripcion( $post_id ) ) {
			return;
		}

		$plazas    = Actividades_Fuente::plazas( $post_id );
		$resultado = self::fijar_aforo( $post_id, $plazas );

		if ( is_wp_error( $resultado ) ) {
			// No se toca la tabla: sigue el aforo anterior, que es el que respeta lo ya ocupado.
			\Convoca\Core\Logger::warning(
				sprintf( 'No se pudo fijar el aforo de la entrada #%1$d: %2$s', $post_id, $resultado->get_error_message() ),
				'Enroll/Plazas',
				$post_id
			);

			return;
		}

		if ( $plazas > 0 ) {
			self::espejo( $post_id, $plazas );
		}
	}

	/**
	 * Aforo tal y como lo conoce `enroll` hoy.
	 *
	 * Se prefiere el total (propio del CPT o de la caja de evento de Core); si no está, se
	 * reconstruye con lo disponible más lo ocupado, que es como quedará la tabla en el traspaso.
	 *
	 * @param int $actividad_id Actividad.
	 * @return int
	 */
	public static function aforo_de( int $actividad_id ): int {
		$totales     = Actividades_Fuente::plazas( $actividad_id );
		$disponibles = get_post_meta( $actividad_id, CPT_Actividad::META_PREFIX . 'plazas_disponibles', true );

		if ( $totales > 0 ) {
			return $totales;
		}

		return '' === (string) $disponibles ? 0 : (int) $disponibles;
	}
}
