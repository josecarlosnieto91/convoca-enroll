<?php
/**
 * Pago de una promoción desde la lista de espera.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea el pago de una promoción cuando la actividad es de pago.
 */
class Promocion_Pago {

	/**
	 * Crea el pago si hay gateway y la inscripción quedó pendiente de pago.
	 *
	 * @param int    $inscripcion_id Inscripción promovida.
	 * @param int    $actividad_id   Actividad.
	 * @param string $estado         Estado tras la promoción.
	 * @return void
	 */
	/**
	 * Importe de la promoción, en céntimos.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @param int $actividad_id   Actividad.
	 * @return int
	 */
	public static function importe_cents( int $inscripcion_id, int $actividad_id ): int {
		$meta_actividad = CPT_Actividad::get_meta( $actividad_id );
		$tipo           = (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'tipo_inscripcion' );

		// `precio_general` se eliminó de la base con la migración a precios de socio
		// (`WP_CLI_Migration`), así que leerlo devolvía 0 y **nunca** se creaba el pago de una
		// promoción de tipo general: subía con plaza y caducaba sin poder pagar (enroll#163).
		$precio = match ( $tipo ) {
			'socio_dia' => (float) ( $meta_actividad['precio_socio_dia'] ?? 0 ),
			default     => (float) ( $meta_actividad['precio_socio'] ?? 0 ),
		};

		return (int) round( $precio * 100 );
	}

	/**
	 * ¿Hay pasarela para cobrar?
	 *
	 * @return bool
	 */
	public static function hay_pasarela(): bool {
		return class_exists( '\\Convoca\\Core\\Features' )
			&& \Convoca\Core\Features::is_gateway_active()
			&& class_exists( '\\Convoca\\Gateway\\Payment_Handler' );
	}

	/**
	 * Estado al que se promueve a quien sube de la lista de espera.
	 *
	 * Si la actividad no es de pago —o es de pago pero el importe es 0— se promueve a `confirmada`.
	 * Antes siempre se ponía `pendiente_pago` cuando la actividad requería pago, y con importe 0 no
	 * se creaba ningún pago: la persona subía con plaza y caducaba sin poder pagar nada (enroll#163).
	 *
	 * @param int $inscripcion_id Inscripción promovida.
	 * @param int $actividad_id   Actividad.
	 * @return string
	 */
	public static function estado_de_promocion( int $inscripcion_id, int $actividad_id ): string {
		$meta_actividad = CPT_Actividad::get_meta( $actividad_id );

		if ( empty( $meta_actividad['requiere_pago'] ) ) {
			return 'confirmada';
		}

		if ( self::importe_cents( $inscripcion_id, $actividad_id ) <= 0 ) {
			return 'confirmada';
		}

		// Con importe y sin pasarela se queda pendiente: lo gestiona el mostrador, como hasta ahora.
		return 'pendiente_pago';
	}

	public static function crear( int $inscripcion_id, int $actividad_id, string $estado ): void {
		if ( 'pendiente_pago' !== $estado ) {
			return;
		}
		if ( ! self::hay_pasarela() ) {
			return;
		}
		if ( (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'pago_id' ) > 0 ) {
			return;
		}

		$importe = self::importe_cents( $inscripcion_id, $actividad_id );
		if ( $importe <= 0 ) {
			return;
		}

		$pago = \Convoca\Gateway\Payment_Handler::create_payment(
			array(
				'amount_cents' => $importe,
				'origin'       => 'enroll',
				'origin_id'    => $inscripcion_id,
				'payer_email'  => (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'email' ),
				'method'       => 'any',
				'product_desc' => mb_substr( 'Aportación para ' . get_the_title( $actividad_id ), 0, 125 ),
			)
		);

		if ( is_wp_error( $pago ) || empty( $pago['pago_id'] ) ) {
			\Convoca\Core\Logger::warning( 'No se pudo crear el pago de la promoción #' . $inscripcion_id, 'Enroll/Motor', $inscripcion_id );
			return;
		}

		CPT_Inscripcion::update_meta( $inscripcion_id, 'pago_id', (int) $pago['pago_id'] );
		CPT_Inscripcion::update_meta( $inscripcion_id, 'importe_pagado', $importe );
	}
}
