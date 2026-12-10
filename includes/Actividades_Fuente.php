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

		$propias = get_posts(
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

		$entradas = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limite,
				'meta_key'       => self::META_INICIO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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
				),
			)
		);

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
