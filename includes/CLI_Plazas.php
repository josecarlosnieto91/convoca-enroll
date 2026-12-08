<?php
/**
 * Traspaso de las plazas de `enroll` a la tabla de Core (core#140).
 *
 * Se ejecuta **una vez** por sitio, y siempre primero con `--dry-run`. Rellena el aforo y las plazas de cada
 * actividad desde lo que hoy vive en las inscripciones, y comprueba que el resultado cuadra con el contador
 * del panel antes de dejar la actividad traspasada.
 *
 * Lo que no cuadre **no se toca**: se lista y se queda como estaba, para mirarlo a mano. Un traspaso que
 * «arregla» diferencias a ciegas es cómo se pierden plazas.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Comando de traspaso.
 */
class CLI_Plazas extends \WP_CLI_Command {

	/**
	 * Pasa las plazas de las actividades a la tabla de Core.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Cuenta lo que haría y no escribe nada.
	 *
	 * [--actividad=<id>]
	 * : Solo esa actividad.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bde plazas migrar --dry-run
	 *     wp bde plazas migrar --actividad=123
	 *
	 * @param array<int, string>   $args       Argumentos posicionales.
	 * @param array<string, mixed> $assoc_args Opciones.
	 * @return void
	 */
	public function migrar( array $args, array $assoc_args ): void {
		$dry      = ! empty( $assoc_args['dry-run'] );
		$una_sola = isset( $assoc_args['actividad'] ) ? (int) $assoc_args['actividad'] : 0;

		if ( ! Plazas_Enroll::disponible() ) {
			\WP_CLI::error( 'Convoca Core con la primitiva de plazas no está activo: no hay dónde traspasar.' );
		}

		$ids = $una_sola > 0
			? array( $una_sola )
			: get_posts(
				array(
					'post_type'   => 'actividad',
					'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			);

		$total = array(
			'traspasadas' => 0,
			'plazas'      => 0,
			'ilimitadas'  => 0,
			'descuadres'  => 0,
		);

		foreach ( $ids as $actividad_id ) {
			$r = $this->traspasar( (int) $actividad_id, $dry );

			++$total[ $r['estado'] ];
			$total['plazas'] += $r['plazas'];
		}

		$this->resumir( $total, $dry );
	}

	/**
	 * Traspasa una actividad.
	 *
	 * @param int  $actividad_id Actividad.
	 * @param bool $dry          Simulación.
	 * @return array{estado: string, plazas: int}
	 */
	private function traspasar( int $actividad_id, bool $dry ): array {
		$aforo = Plazas_Enroll::aforo_de( $actividad_id );

		// Sin aforo no hay nada que traspasar: la actividad es ilimitada y debe seguir siéndolo.
		if ( $aforo <= 0 ) {
			return array(
				'estado' => 'ilimitadas',
				'plazas' => 0,
			);
		}

		$inscripciones = $this->inscripciones_que_ocupan( $actividad_id );

		if ( ! $this->cuadra( $actividad_id, $aforo, count( $inscripciones ) ) ) {
			\WP_CLI::warning( sprintf( 'actividad %d: el aforo no cuadra con el contador; se deja como está.', $actividad_id ) );

			return array(
				'estado' => 'descuadres',
				'plazas' => 0,
			);
		}

		if ( $dry ) {
			\WP_CLI::log( sprintf( 'actividad %d: aforo %d, %d inscripción(es) que ocupan', $actividad_id, $aforo, count( $inscripciones ) ) );

			return array(
				'estado' => 'traspasadas',
				'plazas' => count( $inscripciones ),
			);
		}

		$puestas = $this->volcar_plazas( $inscripciones );

		// El aforo se fija con las plazas que hay DE VERDAD en la tabla, no con las inscripciones: dos
		// inscripciones de la misma persona se colapsan en una plaza (la deduplicación por persona), y
		// contar inscripciones dejaba el aforo dos plazas por encima —medido en la demo: aforo 5 con 1
		// ocupada y 2 disponibles—, o sea, sobreventa servida.
		$disponibles = (int) get_post_meta( $actividad_id, CPT_Actividad::META_PREFIX . 'plazas_disponibles', true );

		Plazas_Enroll::fijar_aforo( $actividad_id, $disponibles + $this->ocupadas_en_tabla( $actividad_id ) );
		Plazas_Enroll::espejo( $actividad_id, $disponibles + $this->ocupadas_en_tabla( $actividad_id ) );

		return array(
			'estado' => 'traspasadas',
			'plazas' => $puestas,
		);
	}

	/**
	 * Plazas ocupadas que hay en la tabla de Core.
	 *
	 * Es lectura directa a la tabla de la primitiva a propósito: el comando es de una sola pasada y necesita
	 * el número real, no el derivado (`libres()` exige un aforo que es justo lo que estamos fijando).
	 *
	 * @param int $actividad_id Actividad.
	 * @return int
	 */
	private function ocupadas_en_tabla( int $actividad_id ): int {
		global $wpdb;

		$tabla = $wpdb->prefix . 'convoca_plazas';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- lectura de traspaso.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM $tabla WHERE objeto_tipo = 'actividad' AND objeto_id = %d
				 AND estado IN ('reservada','confirmada','asistida')",
				$actividad_id
			)
		);
	}

	/**
	 * Crea y confirma la plaza de cada inscripción que ocupa.
	 *
	 * @param int[] $inscripciones Inscripciones.
	 * @return int Plazas puestas.
	 */
	private function volcar_plazas( array $inscripciones ): int {
		$puestas = 0;

		foreach ( $inscripciones as $inscripcion_id ) {
			$plaza = Plazas_Enroll::reservar_para( (int) $inscripcion_id );

			if ( is_wp_error( $plaza ) || null === $plaza ) {
				continue;
			}

			Plazas_Enroll::confirmar_de( (int) $inscripcion_id );
			++$puestas;
		}

		return $puestas;
	}

	/**
	 * Resumen del comando.
	 *
	 * @param array<string, int> $total Cuentas.
	 * @param bool               $dry   Simulación.
	 * @return void
	 */
	private function resumir( array $total, bool $dry ): void {
		$resumen = sprintf(
			'%s: %d actividad(es) traspasada(s), %d plaza(s), %d ilimitada(s), %d descuadre(s).',
			$dry ? 'Simulación' : 'Hecho',
			$total['traspasadas'],
			$total['plazas'],
			$total['ilimitadas'],
			$total['descuadres']
		);

		if ( $total['descuadres'] > 0 ) {
			\WP_CLI::warning( $resumen . ' Los descuadres no se han tocado.' );
			return;
		}

		\WP_CLI::success( $resumen );
	}

	/**
	 * Inscripciones de la actividad en estados que ocupan plaza.
	 *
	 * @param int $actividad_id Actividad.
	 * @return int[]
	 */
	private function inscripciones_que_ocupan( int $actividad_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'inscripcion',
					'post_status' => array( 'publish', 'private' ),
					'numberposts' => -1,
					'fields'      => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- traspaso de una vez.
					'meta_query'  => array(
						array(
							'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
							'value' => (string) $actividad_id,
						),
						array(
							'key'     => CPT_Inscripcion::META_PREFIX . 'estado',
							'value'   => Motor_Inscripcion::estados_que_ocupan_plaza(),
							'compare' => 'IN',
						),
					),
				)
			)
		);
	}

	/**
	 * ¿El aforo reconstruido explica el contador del panel?
	 *
	 * `disponibles + ocupadas` tiene que dar el aforo que ya conoce `enroll`; si no, alguien tocó el contador
	 * a mano y el traspaso no puede adivinar qué quería decir.
	 *
	 * @param int $actividad_id Actividad.
	 * @param int $aforo        Aforo calculado.
	 * @param int $ocupadas     Inscripciones que ocupan (ya contadas por el llamador).
	 * @return bool
	 */
	private function cuadra( int $actividad_id, int $aforo, int $ocupadas ): bool {
		$disponibles = get_post_meta( $actividad_id, CPT_Actividad::META_PREFIX . 'plazas_disponibles', true );

		return '' !== (string) $disponibles && (int) $disponibles + $ocupadas === $aforo;
	}
}
