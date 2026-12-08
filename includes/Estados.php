<?php
/**
 * Qué inscripciones cuentan y para qué.
 *
 * Una sola fuente de verdad para dos preguntas que antes respondía cada clase por su cuenta:
 *
 * - `vigentes()`: quién tiene plaza (recordatorios, QR, check-in, álbum y encuesta). Filtraban por el
 *   literal `confirmada`, así que las inscripciones antiguas nacidas `pendiente` se quedaban sin
 *   recordatorios y el escáner las rechazaba.
 * - `ocupan_plaza()`: qué estados consumen cupo. Al cancelar y al recalcular el cupo se usaban listas
 *   distintas, y ampliar plazas devolvía al cupo plazas ya ocupadas.
 *
 * Vive fuera de `Motor_Inscripcion` porque esa clase ya está en el límite de métodos del ratchet: una
 * regla compartida no debe engordar la clase que la aplica.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estados de una inscripción.
 */
final class Estados {

	/**
	 * Estados que dan derecho a plaza: recordatorios, QR, check-in, álbum y encuesta.
	 *
	 * Solo `confirmada`. Decisión de producto: una `pendiente` no acredita nada —ni recordatorios ni
	 * check-in—; quien la gestiona la confirma a mano si debe asistir. `pendiente_pago` tampoco: sin
	 * cobro no hay plaza.
	 *
	 * @return string[]
	 */
	public static function vigentes(): array {
		return array( 'confirmada' );
	}

	/**
	 * Estados que consumen una plaza del cupo.
	 *
	 * `lista_espera` y `cancelada` no consumen. `pagada` se retiró: nada lo escribía y ahora mismo
	 * cualquier inscripción histórica con ese valor se migra a `confirmada`.
	 *
	 * @return string[]
	 */
	public static function ocupan_plaza(): array {
		// Una `pendiente` no reserva nada: si nadie la confirma, la plaza queda libre y la caducidad la
		// cierra del todo (#74). `pendiente_pago` sí mientras el cobro está en curso.
		return array( 'pendiente_pago', 'confirmada' );
	}

	/**
	 * ¿Confirmar una inscripción tiene que descontar una plaza del aforo?
	 *
	 * Depende de si el alta consumió plaza (bandera `plaza_consumida`), no solo del estado: una
	 * `pendiente` del formulario público sí ocupa y una `pendiente` forzada desde el panel no.
	 * Sin bandera (inscripciones antiguas) se mantiene la regla de siempre: solo la lista de espera
	 * y la cancelada descuentan al confirmarse.
	 *
	 * @param string $bandera        '1' si el alta ya descontó, '0' si no, '' si no hay dato.
	 * @param string $estado_actual  Estado antes de confirmar.
	 * @return bool
	 */
	public static function descuenta_al_confirmar( string $bandera, string $estado_actual ): bool {
		if ( '' !== $bandera ) {
			return '1' !== $bandera;
		}

		return in_array( $estado_actual, array( 'lista_espera', 'cancelada' ), true );
	}

	/**
	 * ¿Este estado da derecho a plaza?
	 *
	 * @param string $estado Estado de la inscripción.
	 * @return bool
	 */
	public static function es_vigente( string $estado ): bool {
		return in_array( $estado, self::vigentes(), true );
	}

	/**
	 * Cambia el estado ajustando el aforo con una sola regla para todos los estados.
	 *
	 * @param int    $inscripcion_id Inscripción.
	 * @param string $nuevo          Estado destino.
	 * @param string $motivo         Motivo para el registro.
	 * @return true|\WP_Error
	 */
	public static function cambiar( int $inscripcion_id, string $nuevo, string $motivo = '' ): true|\WP_Error {
		if ( ! in_array( $nuevo, CPT_Inscripcion::STATES, true ) ) {
			return new \WP_Error( 'invalid_state', __( 'Estado no válido.', 'convoca-enroll' ) );
		}

		$actual = (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'estado' );
		if ( $actual === $nuevo ) {
			return true;
		}

		$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );
		$ocupaba      = in_array( $actual, self::ocupan_plaza(), true );
		$ocupara      = in_array( $nuevo, self::ocupan_plaza(), true );

		$ajuste = self::ajustar_por_plazas( $inscripcion_id, $actividad_id, $ocupaba, $ocupara );

		if ( $ajuste instanceof \WP_Error ) {
			return $ajuste;
		}

		$por_plazas = true === $ajuste;

		CPT_Inscripcion::update_meta( $inscripcion_id, 'estado', $nuevo );

		if ( $por_plazas ) {
			Plazas_Enroll::espejo( $actividad_id, Plazas_Enroll::aforo_de( $actividad_id ) );
		}

		self::sellar_espera( $inscripcion_id, $actual, $nuevo );
		if ( 'cancelada' === $nuevo ) {
			CPT_Inscripcion::update_meta( $inscripcion_id, 'asistencia', 'no_registrada' );
			CPT_Inscripcion::update_meta( $inscripcion_id, 'checkin_token', '' );
		}

		\Convoca\Core\Logger::info(
			sprintf( 'Estado #%d: %s → %s%s', $inscripcion_id, $actual, $nuevo, '' !== $motivo ? ' (' . $motivo . ')' : '' ),
			'Enroll/Motor',
			$inscripcion_id
		);

		return true;
	}

	/**
	 * Sella cuándo empieza a esperar la inscripción.
	 *
	 * La caducidad cuenta desde aquí, no desde el alta (enroll#152). Solo se sella al entrar en un
	 * estado que espera; si ya estaba en uno, no se alarga la espera.
	 *
	 * @param int    $inscripcion_id Inscripción.
	 * @param string $actual         Estado anterior.
	 * @param string $nuevo          Estado nuevo.
	 * @return void
	 */
	private static function sellar_espera( int $inscripcion_id, string $actual, string $nuevo ): void {
		$espera = array( 'pendiente', 'pendiente_pago' );

		if ( in_array( $nuevo, $espera, true ) && ! in_array( $actual, $espera, true ) ) {
			CPT_Inscripcion::update_meta( $inscripcion_id, 'pendiente_desde', (string) time() );
		}
	}

	/**
	 * Ajusta el aforo cuando el estado cambia de «ocupa» a «no ocupa» o al revés.
	 *
	 * Con Core y plaza enlazada manda la tabla; sin enlace (inscripción antigua, o Core desactivado
	 * después) se sigue con el contador de siempre.
	 *
	 * @param int  $inscripcion_id Inscripción.
	 * @param int  $actividad_id   Actividad.
	 * @param bool $ocupaba        El estado anterior ocupaba plaza.
	 * @param bool $ocupara        El estado nuevo ocupa plaza.
	 * @return true|\WP_Error|null True si lo llevó la tabla, error si no hay hueco, null si no había que ajustar.
	 */
	private static function ajustar_por_plazas( int $inscripcion_id, int $actividad_id, bool $ocupaba, bool $ocupara ): true|\WP_Error|null {
		if ( $ocupaba && ! $ocupara ) {
			$liberada = Plazas_Enroll::liberar_de( $inscripcion_id );

			if ( null === $liberada ) {
				self::liberar_plaza( $actividad_id );
			}

			return null === $liberada ? null : true;
		}

		if ( $ocupaba || ! $ocupara ) {
			return null;
		}

		$confirmada = Plazas_Enroll::confirmar_de( $inscripcion_id );

		if ( null === $confirmada ) {
			$confirmada = self::descontar_plaza( $actividad_id );
		}

		if ( true !== $confirmada ) {
			return new \WP_Error( 'no_slots', __( 'No hay plazas disponibles para confirmar esta inscripción.', 'convoca-enroll' ) );
		}

		return true;
	}

	/**
	 * Libera una plaza: la ocupa el primero de la lista o sube el cupo.
	 *
	 * @param int $actividad_id Actividad.
	 * @return void
	 */
	private static function liberar_plaza( int $actividad_id ): void {
		if ( Motor_Inscripcion::promover_hasta_cubrir( $actividad_id, 1 ) > 0 ) {
			return;
		}

		global $wpdb;

		// Atómico: se suma al valor que haya en la fila, sin leerlo antes. Con lectura y escritura
		// separadas, dos procesos concurrentes perdían una actualización del aforo (enroll#153).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- meta propia, operación atómica.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
				$actividad_id,
				CPT_Actividad::META_PREFIX . 'plazas_disponibles'
			)
		);

		// El UPDATE va directo a la tabla: la caché de meta del post sigue con el valor viejo y la
		// ficha seguía enseñando plazas de antes (enroll#168).
		CPT_Actividad::invalidar_aforo( $actividad_id );
	}

	/**
	 * Descuenta una plaza si queda alguna.
	 *
	 * @param int $actividad_id Actividad.
	 * @return bool
	 */
	private static function descontar_plaza( int $actividad_id ): bool {
		global $wpdb;

		// Atómico y condicional: la condición va en el WHERE, así dos peticiones no pueden pasar a
		// la vez con la última plaza (enroll#153).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- meta propia, operación atómica.
		$affected = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) - 1 WHERE post_id = %d AND meta_key = %s AND CAST(meta_value AS SIGNED) > 0",
				$actividad_id,
				CPT_Actividad::META_PREFIX . 'plazas_disponibles'
			)
		);

		if ( $affected ) {
			CPT_Actividad::invalidar_aforo( $actividad_id );
		}

		return (int) $affected > 0;
	}
}
