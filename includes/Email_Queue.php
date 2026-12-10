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
 * Email Queue management.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Queue {

	private const TABLE_NAME = 'convoca_enroll_email_queue';

	public function __construct() {
		add_action( 'convoca_enroll_process_email_queue', array( $this, 'process_queue' ) );
	}

	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	public static function create_table(): void {
		global $wpdb;
		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// Using user suggested schema.
		$sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            recipient varchar(255) NOT NULL,
            subject varchar(255) NOT NULL,
            body_html longtext NOT NULL,
            body_text longtext DEFAULT NULL,
            attachments text DEFAULT NULL,
            inscripcion_id bigint(20) DEFAULT NULL,
            status enum('pending','sent','failed','sending') DEFAULT 'pending',
            retries tinyint(4) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            sent_at datetime DEFAULT NULL,
            next_retry_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY next_retry_at (next_retry_at)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Documentación del método.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function enqueue( array $data ): int|bool {
		global $wpdb;
		$table_name = self::get_table_name();

		$inserted = $wpdb->insert(
			$table_name,
			array(
				'recipient'      => $data['to'],
				'subject'        => $data['subject'],
				'body_html'      => $data['body'],
				'body_text'      => $data['body_text'] ?? wp_strip_all_tags( $data['body'] ),
				'attachments'    => wp_json_encode( $data['attachments'] ?? array() ),
				'inscripcion_id' => $data['inscripcion_id'] ?? null,
				'status'         => 'pending',
				// En UTC, igual que la consulta que los recoge (`gmdate`): con hora local la fila
				// quedaba una hora en el futuro y el aviso no salía hasta que el reloj la alcanzaba
				// (enroll#187).
				'created_at'     => current_time( 'mysql', true ),
				'next_retry_at'  => current_time( 'mysql', true ),
			)
		);

		if ( $inserted ) {
			\Convoca\Core\Logger::log( 'Email encolado para ' . $data['to'] . ' (' . $data['subject'] . ')', 'info', 'Enroll/Email', (int) ( $data['inscripcion_id'] ?? 0 ) );
			// Que salga ya: sin esto el correo esperaba al cron del minuto y quien se
			// inscribía no recibía nada hasta entonces (y nada, si el cron no corría).
			if ( ! wp_next_scheduled( 'convoca_enroll_process_email_queue' ) || wp_next_scheduled( 'convoca_enroll_process_email_queue' ) > time() + 5 ) {
				wp_schedule_single_event( time(), 'convoca_enroll_process_email_queue' );
			}
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Añade los `.ics` como invitación (`text/calendar; method=REQUEST`), no como adjunto cualquiera.
	 *
	 * `wp_mail()` no deja fijar el subtipo del adjunto, así que el fichero se saca de la lista y se añade
	 * aquí, en `phpmailer_init`. Es lo que hace que Gmail pinte «añadir al calendario» (issue #57).
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer Instancia de PHPMailer.
	 * @param array<int, string> $rutas Ficheros `.ics`.
	 * @return void
	 */
	public static function adjuntar_invitacion( $phpmailer, array $rutas ): void {
		foreach ( $rutas as $ruta ) {
			if ( ! is_file( $ruta ) ) {
				continue;
			}
			/**
			 * Instancia de PHPMailer que WordPress está montando para este envío.
			 *
			 * @var \PHPMailer\PHPMailer\PHPMailer $phpmailer
			 */
			$phpmailer->addStringAttachment(
				(string) file_get_contents( $ruta ),
				basename( $ruta ),
				'base64',
				'text/calendar; charset=UTF-8; method=REQUEST'
			);
		}
	}

	/**
	 * Añade las imágenes inline del correo (el QR del check-in) con su `Content-ID`.
	 *
	 * `wp_mail()` no permite marcar una imagen como inline, así que se hace en `phpmailer_init`:
	 * el cuerpo la referencia como `cid:…` y el cliente la pinta sin pedir nada al servidor.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer Instancia de PHPMailer.
	 * @param array<int, array<string, string>> $imagenes Imágenes con cid/path/name/mime.
	 * @return void
	 */
	public static function adjuntar_inline( $phpmailer, array $imagenes ): void {
		foreach ( $imagenes as $imagen ) {
			$ruta = (string) ( $imagen['path'] ?? '' );
			if ( '' === $ruta || ! is_file( $ruta ) ) {
				continue;
			}

			/**
			 * Instancia de PHPMailer que WordPress monta para este envío.
			 *
			 * @var \PHPMailer\PHPMailer\PHPMailer $phpmailer
			 */
			$phpmailer->addEmbeddedImage(
				$ruta,
				(string) $imagen['cid'],
				(string) ( $imagen['name'] ?? basename( $ruta ) ),
				'base64',
				(string) ( $imagen['mime'] ?? 'image/png' )
			);
		}
	}

	public function process_queue(): void {
		$start_time = microtime( true );
		$max_exec   = (int) ini_get( 'max_execution_time' );
		if ( $max_exec <= 0 ) {
			$max_exec = 30;
		}
		$limit = $max_exec - 5; // 5 second margin

		// 0. Acquire lock to prevent concurrent runs
		if ( ! \Convoca\Core\Utils::acquire_lock( 'convoca_enroll_email_queue_lock', 300 ) ) {
			return;
		}

		try {
			global $wpdb;
			$table_name = self::get_table_name();

			$settings     = get_option( 'convoca_enroll_settings', array() );
			$batch_size   = (int) ( $settings['email_batch_size'] ?? 20 );
			$max_retries  = (int) ( $settings['email_max_retries'] ?? 3 );
			$hourly_limit = (int) ( $settings['email_hourly_limit'] ?? 100 );

			// Rate limiting check.
			$hour_key      = 'convoca_enroll_email_hourly_count_' . gmdate( 'YmdH' );
			$current_count = (int) get_transient( $hour_key );
			if ( $current_count >= $hourly_limit ) {
				\Convoca\Core\Logger::log( 'Límite horario de envío de emails alcanzado (' . $hourly_limit . '). Suspendiendo procesamiento.', 'warning', 'Enroll/Email' );
				return;
			}

			// Adjust batch size if near limit.
			$remaining = $hourly_limit - $current_count;
			if ( $batch_size > $remaining ) {
				$batch_size = $remaining;
			}

			// 1. Mark expired emails as failed (older than 7 days)
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE $table_name SET status = 'failed' WHERE status = 'pending' AND created_at < %s",
					gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) )
				)
			);

			// 1b. Reset stuck 'sending' emails back to pending (older than 30 minutes)
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE $table_name SET status = 'pending', next_retry_at = NULL WHERE status = 'sending' AND created_at < %s",
					gmdate( 'Y-m-d H:i:s', strtotime( '-30 minutes' ) )
				)
			);

			// 2. Select pending emails and mark as sending (atomic under the outer lock)
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM $table_name
                WHERE status = 'pending' AND retries < %d
                AND (next_retry_at IS NULL OR next_retry_at <= %s) /* UTC, como al encolar */
                ORDER BY retries ASC, created_at ASC
                LIMIT %d",
					$max_retries,
					gmdate( 'Y-m-d H:i:s' ),
					$batch_size
				)
			);

			if ( empty( $ids ) ) {
				return;
			}

			// 3. Mark them as 'sending'
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE $table_name SET status = 'sending'
                 WHERE id IN ($placeholders)",
					$ids
				)
			);

			// 4. Retrieve locked rows
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $table_name is a trusted constant; $ids are intval'd
			$emails = $wpdb->get_results( "SELECT * FROM $table_name WHERE id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' );

			if ( empty( $emails ) ) {
				return;
			}

			$processed_ids      = array();
			$heartbeat_interval = 30; // Extend lock every 30 seconds.
			$last_heartbeat     = $start_time;

			foreach ( $emails as $email ) {
				// Heartbeat: extend lock while processing.
				if ( microtime( true ) - $last_heartbeat > $heartbeat_interval ) {
					\Convoca\Core\Utils::release_lock( 'convoca_enroll_email_queue_lock' );
					\Convoca\Core\Utils::acquire_lock( 'convoca_enroll_email_queue_lock', 300 );
					$last_heartbeat = microtime( true );
				}

				// Check time limit.
				if ( microtime( true ) - $start_time > $limit ) {
					\Convoca\Core\Logger::log( 'Procesamiento de cola de emails interrumpido por tiempo límite.', 'warning', 'Enroll/Email' );
					break;
				}

				$headers     = array( 'Content-Type: text/html; charset=UTF-8' );
				$attachments = json_decode( $email->attachments, true ) ?? array();

				// Un .ics de invitación tiene que viajar como `text/calendar; method=REQUEST`, no como
				// adjunto cualquiera: es lo que hace que el cliente de correo pinte «añadir al
				// calendario». `wp_mail()` no deja fijar el subtipo del adjunto, así que el fichero se
				// saca de la lista y se añade a mano en `phpmailer_init` (issue #57).
				$ics_paths   = array();
				$inline      = array();
				$attachments = array_values(
					array_filter(
						(array) $attachments,
						static function ( $item ) use ( &$ics_paths, &$inline ): bool {
							// Imagen inline (QR): no es un adjunto normal.
							if ( is_array( $item ) ) {
								if ( ! empty( $item['cid'] ) ) {
									$inline[] = $item;
								}
								return false;
							}
							if ( 'ics' === strtolower( (string) pathinfo( (string) $item, PATHINFO_EXTENSION ) ) ) {
								$ics_paths[] = (string) $item;
								return false;
							}
							return true;
						}
					)
				);

				$adjuntar_invitacion = static function ( $phpmailer ) use ( $ics_paths, $inline ): void {
					self::adjuntar_invitacion( $phpmailer, $ics_paths );
					self::adjuntar_inline( $phpmailer, $inline );
				};

				if ( array() !== $ics_paths || array() !== $inline ) {
					add_action( 'phpmailer_init', $adjuntar_invitacion );
				}

				$sent = wp_mail( $email->recipient, $email->subject, $email->body_html, $headers, $attachments );

				if ( array() !== $ics_paths || array() !== $inline ) {
					remove_action( 'phpmailer_init', $adjuntar_invitacion );
				}

				if ( $sent ) {
					$wpdb->update(
						$table_name,
						array(
							'status'  => 'sent',
							'sent_at' => current_time( 'mysql', true ),
						),
						array( 'id' => $email->id )
					);

					// Contador por la API de transients: si hay object cache persistente, la lectura
					// y la escritura pasan por la misma caché (enroll#120).
					$nuevo_contador = (int) get_transient( $hour_key ) + 1;
					$timeout        = (int) get_option( '_transient_timeout_' . $hour_key );
					$ttl            = $timeout > time() ? $timeout - time() : HOUR_IN_SECONDS;
					set_transient( $hour_key, $nuevo_contador, $ttl );

					\Convoca\Core\Logger::log( 'Email enviado: ' . $email->recipient . ' (ID: ' . $email->id . ')', 'info', 'Enroll/Email', (int) $email->inscripcion_id );

					// Copia informativa: si el correo es de una actividad, a sus monitores
					// (responsables); si no hay monitor, al correo de administración.
					$inscripcion_id = (int) $email->inscripcion_id;
					// La copia informativa no lleva las imágenes inline: un `cid:` sin adjunto se
					// pinta como imagen rota. Se quitan del cuerpo antes de reenviarla.
					$cuerpo_copia = (string) preg_replace( '/<img[^>]+src=["\']cid:[^"\']*["\'][^>]*>/i', '', (string) $email->body_html );
					\Convoca\Core\Email_Copy::maybe_copy(
						array(
							'to'              => array( (string) $email->recipient ),
							'subject'         => (string) $email->subject,
							'body'            => $cuerpo_copia,
							'plugin'          => 'convoca-enroll',
							'inscripcion_id'  => $inscripcion_id,
							'actividad_id'    => $inscripcion_id ? (int) get_post_meta( $inscripcion_id, '_convoca_actividad_id', true ) : 0,
							'has_attachments' => ! empty( $attachments ),
							'send'            => static function ( array $to, string $copy_subject, string $copy_body, array $copy_headers ): bool {
								return (bool) wp_mail( $to, $copy_subject, $copy_body, $copy_headers );
							},
						)
					);
				} else {
					$new_retries = $email->retries + 1;
					$status      = ( $new_retries >= $max_retries ) ? 'failed' : 'pending';

					// Exponential backoff: 1 min, 5 min, 15 min, 30 min, 1 hour...
					$delays     = array(
						1 => 60,
						2 => 300,
						3 => 900,
						4 => 1800,
						5 => 3600,
					);
					$delay      = $delays[ $new_retries ] ?? ( pow( 2, $new_retries ) * 60 );
					$next_retry = gmdate( 'Y-m-d H:i:s', time() + $delay );

					$wpdb->update(
						$table_name,
						array(
							'retries'       => $new_retries,
							'status'        => $status,
							'next_retry_at' => ( $status === 'pending' ) ? $next_retry : null,
						),
						array( 'id' => $email->id )
					);

					$log_level = ( $status === 'failed' ) ? 'error' : 'warning';
					\Convoca\Core\Logger::log( 'Fallo envío email (Intento ' . $new_retries . '/' . $max_retries . '): ' . $email->recipient, $log_level, 'Enroll/Email', (int) $email->inscripcion_id );
				}
				$processed_ids[] = $email->id;
			}

			// 5. Cleanup: revert any emails still in 'sending' status (unprocessed due to timeout)
			$remaining_ids = array_diff( $ids, $processed_ids );
			if ( ! empty( $remaining_ids ) ) {
				$rem_placeholders = implode( ',', array_fill( 0, count( $remaining_ids ), '%d' ) );
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE $table_name SET status = 'pending' WHERE id IN ($rem_placeholders) AND status = 'sending'",
						$remaining_ids
					)
				);
			}
		} finally {
			// Always release the lock using the proper mechanism.
			\Convoca\Core\Utils::release_lock( 'convoca_enroll_email_queue_lock' );
		}
	}
}
