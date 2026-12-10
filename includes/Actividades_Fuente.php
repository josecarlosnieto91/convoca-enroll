<?php
/**
 * De dónde salen las actividades que se pueden inscribir.
 *
 * Core modela «entrada con evento» (`_convoca_has_event`, fecha y dirección) para sitios que publican sus
 * actividades como entradas normales. Enroll solo miraba el CPT `actividad`, así que en esos sitios el
 * listado salía vacío y el motor rechazaba la inscripción con «Actividad no encontrada» aunque la actividad
 * existiera y estuviera anunciada. Esta clase es el único sitio que decide qué es una actividad inscribible.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fuente única de actividades inscribibles.
 */
final class Actividades_Fuente {

	/** Tipo de contenido propio de las actividades. */
	public const CPT = 'actividad';

	/** Clave con la que Core marca una entrada como evento. */
	public const META_EVENTO = '_convoca_has_event';

	/** Inicio del evento en Core. */
	public const META_INICIO = '_convoca_event_start_date';

	/** Fin del evento en Core. */
	public const META_FIN = '_convoca_event_end_date';

	/** Dirección del evento en Core. */
	public const META_DIRECCION = '_convoca_event_address';

	/** Casilla de inscripción de la entrada, en la caja de evento de Core (opción C). */
	public const META_INSCRIPCION = '_convoca_event_registration';

	/** Plazas de la inscripción en Core. Ausente = sin límite. */
	public const META_PLAZAS = '_convoca_event_places';

	/** Fecha límite de inscripción en Core. */
	public const META_LIMITE = '_convoca_event_deadline';

	/** Precio por persona del evento, en Core. */
	public const META_PRECIO = '_convoca_event_price';

	/**
	 * ¿Es una entrada que Core marcó como evento?
	 *
	 * @param int $id Id del objeto.
	 * @return bool
	 */
	/**
	 * Momento de fin de una actividad, sea del CPT o una entrada-evento.
	 *
	 * @param int $id Actividad o entrada.
	 * @return int Timestamp; 0 si no tiene fecha legible.
	 */
	public static function fin_ts( int $id ): int {
		$fecha = (string) get_post_meta( $id, '_convoca_fecha_fin', true );

		if ( '' === $fecha ) {
			$fecha = (string) get_post_meta( $id, self::META_FIN, true );
		}

		$ts = strtotime( $fecha );

		return false === $ts ? 0 : $ts;
	}

	/**
	 * Ids de todas las actividades inscribibles: las del CPT y las entradas con evento e inscripción.
	 *
	 * Es la lista que necesitan los crons y los recordatorios: la misma regla que usa el front
	 * (enroll#194). Antes cada cron consultaba solo el CPT y una entrada-evento no recibía ni un
	 * correo.
	 *
	 * @param array<int,string> $estados Estados a incluir; por defecto, solo publicadas.
	 * @return array<int,int>
	 */
	public static function ids_inscribibles( array $estados = array( 'publish' ) ): array {
		$cpt = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => $estados,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$entradas = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => $estados,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- la regla del front: evento con inscripción.
				'meta_query'     => array(
					array(
						'key'   => self::META_EVENTO,
						'value' => '1',
					),
					array(
						'key'     => self::META_INSCRIPCION,
						'value'   => '1',
						'compare' => '=',
					),
				),
			)
		);

		// `fields => 'ids'` devuelve ids, pero un filtro de terceros puede colar objetos: se acepta
		// cualquiera de las dos formas antes de unir.
		$a_id = static function ( $elemento ): int {
			return (int) ( is_object( $elemento ) ? ( $elemento->ID ?? 0 ) : $elemento );
		};

		return array_values( array_unique( array_merge( array_map( $a_id, (array) $cpt ), array_map( $a_id, (array) $entradas ) ) ) );
	}

	/**
	 * Momento de inicio de una actividad, sea del CPT o una entrada-evento.
	 *
	 * @param int $id Actividad o entrada.
	 * @return int Timestamp; 0 si no tiene fecha legible.
	 */
	public static function inicio_ts( int $id ): int {
		// La meta del CPT manda; si no está, la del evento. Orden independiente del tipo: hay entradas
		// que se convierten a actividad y conservan las dos.
		$fecha = (string) get_post_meta( $id, '_convoca_fecha_inicio', true );

		if ( '' === $fecha ) {
			$fecha = (string) get_post_meta( $id, self::META_INICIO, true );
		}

		$ts = strtotime( $fecha );

		return false === $ts ? 0 : $ts;
	}

	public static function es_entrada_con_evento( int $id ): bool {
		$post = get_post( $id );

		return $post instanceof \WP_Post
			&& 'post' === $post->post_type
			&& '1' === (string) get_post_meta( $id, self::META_EVENTO, true );
	}

	/**
	 * ¿Admite inscripción ahora mismo?
	 *
	 * El CPT siempre (es su razón de ser). Una entrada, solo si Core la marcó como evento y su
	 * casilla de inscripción está abierta: un anuncio no debe llevar formulario. El plazo caducado
	 * lo corta `Motor_Inscripcion::esta_abierta()`.
	 *
	 * @param int $id Id del objeto.
	 * @return bool
	 */
	public static function admite_inscripcion( int $id ): bool {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( self::CPT === $post->post_type ) {
			return true;
		}

		if ( ! self::es_entrada_con_evento( $id ) ) {
			return false;
		}

		return '1' === (string) get_post_meta( $id, self::META_INSCRIPCION, true );
	}

	/**
	 * Plazas totales de una actividad.
	 *
	 * Manda el meta propio del CPT; si no está, las plazas de la caja de Core. 0 = sin límite.
	 *
	 * @param int $id Id del objeto.
	 * @return int
	 */
	public static function plazas( int $id ): int {
		$propias = (int) get_post_meta( $id, CPT_Actividad::META_PREFIX . 'plazas_totales', true );

		if ( $propias > 0 ) {
			return $propias;
		}

		return max( 0, (int) get_post_meta( $id, self::META_PLAZAS, true ) );
	}

	/**
	 * Fecha límite de inscripción (vacío si no tiene).
	 *
	 * @param int $id Id del objeto.
	 * @return string
	 */
	public static function limite( int $id ): string {
		return (string) get_post_meta( $id, self::META_LIMITE, true );
	}

	/**
	 * Precio por persona (0 si es gratuito).
	 *
	 * @param int $id Id del objeto.
	 * @return float
	 */
	public static function precio( int $id ): float {
		$propio = (string) get_post_meta( $id, CPT_Actividad::META_PREFIX . 'precio_socio_dia', true );

		if ( '' !== $propio ) {
			return max( 0.0, (float) $propio );
		}

		return max( 0.0, (float) get_post_meta( $id, self::META_PRECIO, true ) );
	}

	/**
	 * Aportación del socio en esta actividad.
	 *
	 * En el CPT manda su tarifa. En una entrada-evento se puede fijar una aportación de socio propia
	 * (`_convoca_precio_socio`); si no está, el socio paga lo mismo que un invitado, que es lo que
	 * hacía siempre (enroll#196). Un `0` explícito es «gratis para socios», no «sin configurar».
	 *
	 * @param int $id Actividad o entrada.
	 * @return float
	 */
	public static function precio_socio( int $id ): float {
		$propio = get_post_meta( $id, CPT_Actividad::META_PREFIX . 'precio_socio', true );

		if ( '' !== (string) $propio && null !== $propio ) {
			return max( 0.0, (float) $propio );
		}

		return self::precio( $id );
	}

	/**
	 * ¿Se puede inscribir a alguien en este objeto?
	 *
	 * Sí para el CPT propio; también para una entrada publicada que Core marcó como evento. Cualquier otra
	 * cosa (un curso, una página) sigue rechazándose.
	 *
	 * @param int $id Id del objeto.
	 * @return bool
	 */
	public static function es_actividad( int $id ): bool {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( self::CPT === $post->post_type ) {
			return true;
		}

		return 'post' === $post->post_type && '1' === (string) get_post_meta( $id, self::META_EVENTO, true );
	}

	/**
	 * Fecha de inicio en formato `Y-m-d H:i:s` (vacío si no tiene).
	 *
	 * @param int $id Id del objeto.
	 * @return string
	 */
	public static function inicio( int $id ): string {
		$propia = (string) get_post_meta( $id, CPT_Actividad::META_PREFIX . 'fecha_inicio', true );

		if ( '' !== $propia ) {
			return $propia;
		}

		return self::normalizar( (string) get_post_meta( $id, self::META_INICIO, true ) );
	}

	/**
	 * Fecha de fin en formato `Y-m-d H:i:s` (vacío si no tiene).
	 *
	 * @param int $id Id del objeto.
	 * @return string
	 */
	public static function fin( int $id ): string {
		$propia = (string) get_post_meta( $id, CPT_Actividad::META_PREFIX . 'fecha_fin', true );

		if ( '' !== $propia ) {
			return $propia;
		}

		return self::normalizar( (string) get_post_meta( $id, self::META_FIN, true ) );
	}

	/**
	 * Lugar (vacío si no tiene).
	 *
	 * @param int $id Id del objeto.
	 * @return string
	 */
	public static function lugar( int $id ): string {
		$propio = (string) get_post_meta( $id, CPT_Actividad::META_PREFIX . 'ubicacion', true );

		if ( '' !== $propio ) {
			return $propio;
		}

		return (string) get_post_meta( $id, self::META_DIRECCION, true );
	}

	/**
	 * Próximas actividades inscribibles, en orden de fecha.
	 *
	 * @param int $limite Máximo de resultados.
	 * @return array<int, \WP_Post>
	 */
	public static function proximas( int $limite = 100 ): array {
		$ahora = current_time( 'Y-m-d H:i:s' );

		$propias = self::actividades_propias( $limite );

		$entradas = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limite,
				'meta_key'       => self::META_INICIO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => self::meta_query_entrada( $ahora ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		return self::mezclar( (array) $propias, (array) $entradas, $limite );
	}

	/**
	 * Actividades del CPT que todavía no han empezado.
	 *
	 * @param int $limite Máximo de resultados.
	 * @return array<int, \WP_Post>
	 */
	private static function actividades_propias( int $limite ): array {
		return (array) get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => $limite,
				'meta_key'       => CPT_Actividad::META_PREFIX . 'fecha_inicio', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => CPT_Actividad::META_PREFIX . 'fecha_inicio',
						'value'   => current_time( 'Y-m-d H:i' ),
						'compare' => '>=',
						'type'    => 'DATETIME',
					),
				),
			)
		);
	}

	/**
	 * Filtro de las entradas con evento y fecha futura.
	 *
	 * No se exige la casilla de inscripción de Convoca: hay sitios que publican sus actividades como
	 * entradas con su propio formulario en el contenido, y el listado es su puerta de entrada. La
	 * casilla solo decide si además se pinta el formulario del plugin.
	 *
	 * @param string $ahora Fecha actual del sitio.
	 * @return array<int, array<string, mixed>>
	 */
	private static function meta_query_entrada( string $ahora ): array {
		return array(
			array(
				'key'     => self::META_EVENTO,
				'value'   => '1',
				'compare' => '=',
			),
			array(
				'key'     => self::META_INICIO,
				'value'   => $ahora,
				'compare' => '>=',
				'type'    => 'DATETIME',
			),
		);
	}

	/**
	 * Une las dos fuentes sin repetidos y en orden de fecha.
	 *
	 * @param array<int, \WP_Post> $propias  Actividades del CPT.
	 * @param array<int, \WP_Post> $entradas Entradas con evento.
	 * @param int                  $limite   Máximo de resultados.
	 * @return array<int, \WP_Post>
	 */
	private static function mezclar( array $propias, array $entradas, int $limite ): array {
		$posts  = array();
		$vistos = array();

		foreach ( array_merge( (array) $propias, (array) $entradas ) as $post ) {
			$id = (int) $post->ID;

			if ( $id <= 0 || isset( $vistos[ $id ] ) ) {
				continue;
			}

			$vistos[ $id ] = true;
			$posts[]       = $post;
		}

		usort(
			$posts,
			static function ( $a, $b ) {
				return strcmp( self::inicio( (int) $a->ID ), self::inicio( (int) $b->ID ) );
			}
		);

		return array_slice( $posts, 0, $limite );
	}

	/**
	 * Pasa `2026-12-13T11:00` (o ISO con zona) a `Y-m-d H:i:s`. Si no se entiende, devuelve tal cual.
	 *
	 * @param string $valor Fecha de origen.
	 * @return string
	 */
	private static function normalizar( string $valor ): string {
		$valor = trim( $valor );

		if ( '' === $valor ) {
			return '';
		}

		try {
			$zona  = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			$fecha = new \DateTimeImmutable( $valor, $zona );

			return $fecha->format( 'Y-m-d H:i:s' );
		} catch ( \Exception $e ) {
			return $valor;
		}
	}
}
