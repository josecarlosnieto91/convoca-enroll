<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Listens for convoca_payment_completed to confirm enroll inscriptions.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Payment_Listener {


	private const TRANSIENT_KEY = 'convoca_enroll_payment_processed_';

	public function __construct() {
		// Only listen to the new unified hook to avoid duplication.
		add_action( 'convoca_gateway_payment_completed', array( $this, 'on_payment_completed' ), 10, 5 );
		add_action( 'convoca_gateway_payment_failed', array( $this, 'on_payment_failed' ), 10, 2 );
	}

	/**
	 * Handle successful payment from the gateway.
	 * Uses transient to prevent duplicate processing.
	 *
	 * @param int    $pago_id    Payment post ID.
	 * @param string $origin     Origin plugin key.
	 * @param int    $origin_id  Post ID of the inscription.
	 * @param array  $meta       Payment metadata.
	 * @param array<string, mixed> $meta
	 */
	public function on_payment_completed( $pago_id, $origin, $origin_id, $meta ): void {
		// Deduplication: check if this payment was already processed.
		$transient_key = self::TRANSIENT_KEY . $pago_id;
		if ( ! \Convoca\Core\Utils::acquire_lock( $transient_key, 60 ) ) {
			\Convoca\Core\Logger::info( "Payment $pago_id already processed, skipping (deduplicated)", 'Enroll/Payment' );
			return;
		}

		// Only handle enroll payments.
		if ( $origin !== 'enroll' ) {
			return;
		}

		$inscripcion = get_post( $origin_id );
		if ( ! $inscripcion || $inscripcion->post_type !== 'inscripcion' ) {
			\Convoca\Core\Logger::warning( "Pago $pago_id completado pero inscripción #$origin_id no existe o fue eliminada.", 'Enroll/Payment', $origin_id );
			return;
		}

		$current_estado = get_post_meta( $origin_id, '_convoca_estado', true );
		// E2E-9: dedupe contra el pago realmente APLICADO, no contra el pago
		// pre-vinculado al crear la inscripción (_convoca_pago_id). Como el
		// formulario escribe _convoca_pago_id ANTES de pagar, comparar con él
		// hacía skip SIEMPRE y la inscripción nunca se confirmaba.
		$applied_pago_id = (int) get_post_meta( $origin_id, '_convoca_pago_aplicado_id', true );

		if ( $current_estado !== 'pendiente_pago' || $applied_pago_id === (int) $pago_id ) {
			// El pago llegó cuando la inscripción ya no esperaba cobro: la caducidad la expiró o la
			// persona la canceló mientras pagaba. El dinero sí está cobrado, así que no puede
			// quedarse en un `info`: se marca para revisión y se avisa a quien gestiona
			// (auditoría 2026-12, enroll#151).
			if ( $applied_pago_id !== (int) $pago_id && in_array( $current_estado, array( 'expirada', 'cancelada' ), true ) ) {
				update_post_meta( $origin_id, '_convoca_needs_manual_review', '1' );
				update_post_meta(
					$origin_id,
					'_convoca_review_note',
					sprintf( 'Cobro %d sobre una inscripción %s: reembolsar o reactivar la plaza.', (int) $pago_id, $current_estado )
				);

				\Convoca\Core\Logger::error( "Pago $pago_id cobrado sobre inscripción #$origin_id en estado $current_estado: revisar y reembolsar o reactivar.", 'Enroll/Payment', $origin_id );

				$this->avisar_cobro_sin_plaza( $origin_id, (int) $pago_id, $current_estado );
			}

			\Convoca\Core\Logger::info( "Payment $pago_id skipped - already processed or state is $current_estado", 'Enroll/Payment', $origin_id );
			return;
		}

		// Set transient to prevent duplicate processing.
		set_transient( $transient_key, 1, HOUR_IN_SECONDS );

		// Update payment info before confirming.
		update_post_meta( $origin_id, '_convoca_metodo_pago', $meta['method'] ?? '' );
		update_post_meta( $origin_id, '_convoca_pago_id', $pago_id );
		// Cobrado por pasarela = pagado. Sin esto, «Ingresos» y la columna «Pagado» salían a cero
		// y vacías para todo lo cobrado online (auditoría 2026-12, enroll#155). Va ANTES de
		// confirmar porque el dinero ya está cobrado aunque no haya plaza.
		update_post_meta( $origin_id, '_convoca_pagado', '1' );

		// Confirm the inscription (this handles capacity decrement).
		$result = Motor_Inscripcion::confirmar( $origin_id, true );

		if ( is_wp_error( $result ) ) {
			// This could happen if capacity was exhausted while the user was paying.
			// Log for admin review but don't leave in inconsistent state.
			\Convoca\Core\Logger::error( "Enroll confirmation failed after payment (Pago: $pago_id, Inscripción: $origin_id): " . $result->get_error_message(), 'Enroll/Payment', $origin_id );

			// Mark as needs manual review.
			update_post_meta( $origin_id, '_convoca_needs_manual_review', '1' );
			update_post_meta( $origin_id, '_convoca_review_note', 'Error en confirmación automática tras pago: ' . $result->get_error_message() );

			// NO se marca como aplicado: si se marcaba antes de confirmar, el reintento del aviso
			// veía `aplicado === pago` y no volvía a intentarlo nunca. La inscripción se quedaba
			// pagada, sin plaza y sin que nadie la mirase (enroll#159).
			return;
		}

		// E2E-9: se marca aplicado SOLO cuando la confirmación ha ido bien (enroll#159).
		update_post_meta( $origin_id, '_convoca_pago_aplicado_id', $pago_id );
	}

	/**
	 * Avisa a quien gestiona de un cobro que se quedó sin plaza.
	 *
	 * @param int    $inscripcion_id Inscripción.
	 * @param int    $pago_id        Pago cobrado.
	 * @param string $estado         Estado en que estaba la inscripción.
	 * @return void
	 */
	private function avisar_cobro_sin_plaza( int $inscripcion_id, int $pago_id, string $estado ): void {
		$settings    = (array) get_option( 'convoca_enroll_settings', array() );
		$admin_email = ! empty( $settings['admin_email'] ) ? (string) $settings['admin_email'] : (string) get_option( 'admin_email' );

		if ( '' === $admin_email || ! is_email( $admin_email ) ) {
			return;
		}

		$nombre = (string) get_post_meta( $inscripcion_id, '_convoca_nombre', true );
		$email  = (string) get_post_meta( $inscripcion_id, '_convoca_email', true );

		\Convoca\Core\Mailer::send(
			$admin_email,
			sprintf( __( 'Cobro sin plaza: inscripción %1$d (%2$s)', 'convoca-enroll' ), $inscripcion_id, $estado ),
			sprintf(
				/* translators: 1: inscripción, 2: nombre, 3: correo, 4: pago, 5: estado */
				__( "Se ha cobrado el pago %4\$d de la inscripción %1\$d (%2\$s · %3\$s), que estaba %5\$s.\n\nHay que reembolsar el cobro o reactivar su plaza desde el panel.", 'convoca-enroll' ),
				$inscripcion_id,
				$nombre,
				$email,
				$pago_id,
				$estado
			),
			array(
				'plugin'   => 'convoca-enroll',
				'template' => 'cobro_sin_plaza',
				'copy'     => false,
			)
		);
	}

	/**
	 * Handle a failed payment from the gateway (D10).
	 *
	 * El hook convoca_gateway_payment_failed solo recibe ($pago_id, $response_code);
	 * el origin/origin_id se leen del propio post de pago. Si la inscripción sigue
	 * en 'pendiente_pago', liberamos la plaza y la pasamos a 'cancelada' con motivo
	 * 'pago fallido'.
	 *
	 * @param int    $pago_id       Payment post ID.
	 * @param string $response_code Código de respuesta/rechazo del gateway.
	 */
	public function on_payment_failed( $pago_id, $response_code ): void {
		$origin    = (string) get_post_meta( $pago_id, '_convoca_origin', true );
		$origin_id = (int) get_post_meta( $pago_id, '_convoca_origin_id', true );

		// Solo nos interesan los pagos de inscripciones de enroll.
		if ( 'enroll' !== $origin || ! $origin_id ) {
			return;
		}

		$inscripcion = get_post( $origin_id );
		if ( ! $inscripcion || $inscripcion->post_type !== 'inscripcion' ) {
			\Convoca\Core\Logger::warning( "Pago $pago_id fallido pero la inscripción #$origin_id no existe o fue eliminada.", 'Enroll/Payment', $origin_id );
			return;
		}

		$current_estado = get_post_meta( $origin_id, '_convoca_estado', true );
		if ( 'pendiente_pago' !== $current_estado ) {
			\Convoca\Core\Logger::info( "Pago $pago_id fallido (código $response_code) ignorado — estado actual de la inscripción: $current_estado.", 'Enroll/Payment', $origin_id );
			return;
		}

		// D10: liberar la plaza y cancelar con motivo 'pago fallido'.
		// $force=true evita que la ventana de cancelación bloquee la liberación de la plaza.
		$result = Motor_Inscripcion::cancelar( $origin_id, __( 'Cancelada automáticamente: pago fallido.', 'convoca-enroll' ), true, false );

		if ( is_wp_error( $result ) ) {
			\Convoca\Core\Logger::error( "No se pudo cancelar la inscripción #$origin_id tras pago $pago_id fallido (código $response_code): " . $result->get_error_message(), 'Enroll/Payment', $origin_id );
		}
	}
}
