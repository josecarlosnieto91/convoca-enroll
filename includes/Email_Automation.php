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
 * Email automation: 4 triggers + cron for reminders and feedback.
 *
 * All emails use the premium Convoca HTML layout
 * (los colores del sitio, con el neutro como respaldo) desde Core\Email_Layout.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

use Convoca\Core\Email_Layout;
use Convoca\Core\Logger;
use Convoca\Enroll\Media\QR_Generator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Automation {


	private const OPTION = 'convoca_enroll_email_templates';

	public const TEMPLATES = array(
		'recepcion',
		'lista_espera',
		'promocion_lista_espera',
		'confirmacion_plaza',
		'cancelacion_reserva',
		'recordatorio_7dias',
		'recordatorio_24h',
		'recordatorio_1hora',
		'feedback_post',
		'google_photos_album_creado',
		'google_photos_album_compartido',
	);

	public const REMINDER_SLUGS = array(
		'recordatorio_7dias',
		'recordatorio_24h',
		'recordatorio_1hora',
		'feedback_post',
	);

	// Slugs that support attachments (can be extended via filter or settings).
	private const ATTACHMENT_SLUGS = array( 'confirmacion_plaza' );

	public const VARIABLES = array(
		'{nombre}',
		'{email}',
		'{actividad}',
		'{fecha}',
		'{hora}',
		'{ubicacion}',
		'{estado}',
		'{importe}',
		'{plazas_restantes}',
		'{codigo_reserva}',
		'{panel_reservas}',
		'{enlace_pago}',
		'{plazo_pago}',
		'{qr_code}',
		'{url_checkin}',
		'{album_url}',
		'{calendario_link}',
	);

	public function __construct() {
		// Event-driven triggers.
		add_action( 'convoca_enroll_inscripcion_nueva', array( $this, 'on_nueva' ), 10, 3 );
		add_action( 'convoca_enroll_inscripcion_confirmada', array( $this, 'on_confirmada' ), 10, 2 );
		add_action( 'convoca_enroll_inscripcion_promovida', array( $this, 'on_promovida' ), 10, 2 );
		add_action( 'convoca_enroll_inscripcion_cancelada', array( $this, 'on_cancelada' ), 10, 2 );

		// Cron triggers.
		add_action( 'convoca_enroll_reminder_7dias', array( $this, 'cron_reminder_7dias' ) );
		add_action( 'convoca_enroll_reminder_24h', array( $this, 'cron_reminder_24h' ) );
		add_action( 'convoca_enroll_reminder_1hora', array( $this, 'cron_reminder_1hora' ) );
		add_action( 'convoca_enroll_feedback', array( $this, 'cron_feedback' ) );
		add_action( 'convoca_enroll_google_photos_share', array( Google_Photos::class, 'cron_share_albums' ) );

		// Cache cleanup.
		add_action( 'updated_post_meta', array( $this, 'clear_panel_cache' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'clear_panel_cache' ), 10, 3 );

		// Corrección de plantillas guardadas por versiones anteriores.
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate' ) );
	}

	/**
	 * Clear panel page ID cache when meta is updated or deleted.
	 * Note: deleted_post_meta passes $meta_id as an array of IDs.
	 *
	 * @param array<string, mixed> $meta_id
	 */
	public function clear_panel_cache( int|array $meta_id, int $post_id, string $meta_key ): void {
		if ( $meta_key === '_convoca_panel_page' ) {
			delete_option( 'convoca_enroll_panel_reservas_page_id' );
		}
	}

	/* Default templates */

	/**
	 * Plantillas por defecto.
	 *
	 * @return array<string, mixed>
	 */
	/**
	 * Plantillas por defecto.
	 *
	 * @return array<string, mixed>
	 */
	/**
	 * Plantillas por defecto.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_templates_array(): array {
		return require __DIR__ . '/plantillas-defecto.php';
	}

	public static function install_defaults(): void {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		update_option( self::OPTION, self::get_default_templates_array() );
	}

	/* Event handlers */

	public function on_nueva( int $inscripcion_id, int $actividad_id, string $estado ): void {
		$this->send( self::plantilla_de_nueva( $estado ), $inscripcion_id, $actividad_id );
	}

	/**
	 * Qué correo corresponde a una inscripción recién creada.
	 *
	 * La decisión vive aparte para poder probarla sin montar la cola: espera, plaza confirmada (con QR)
	 * o recepción. Antes solo había dos ramas y todo lo que no era espera recibía el «pendiente de
	 * validación», también las gratuitas que ya tenían plaza.
	 *
	 * @param string $estado Estado con el que nace la inscripción.
	 * @return string Slug de la plantilla.
	 */
	public static function plantilla_de_nueva( string $estado ): string {
		if ( 'lista_espera' === $estado ) {
			return 'lista_espera';
		}

		return Estados::es_vigente( $estado ) ? 'confirmacion_plaza' : 'recepcion';
	}

	/**
	 * Fires when an inscription is confirmed (e.g. after payment completion).
	 */
	public function on_confirmada( int $inscripcion_id, int $actividad_id ): void {
		$this->send( 'confirmacion_plaza', $inscripcion_id, $actividad_id );
	}

	public function on_promovida( int $inscripcion_id, int $actividad_id ): void {
		$this->send( 'promocion_lista_espera', $inscripcion_id, $actividad_id );
	}

	public function on_cancelada( int $inscripcion_id, int $actividad_id ): void {
		$this->send( 'cancelacion_reserva', $inscripcion_id, $actividad_id );
	}

	/**
	 * Public method to resend a confirmation email.
	 */
	public function resend_confirmation( int $inscripcion_id ): bool {
		$actividad_id = (int) get_post_meta( $inscripcion_id, '_convoca_actividad_id', true );
		if ( ! $actividad_id ) {
			return false;
		}

		$this->send( 'confirmacion_plaza', $inscripcion_id, $actividad_id );
		return true;
	}

	/* Cron: 7 days before */

	public function cron_reminder_7dias(): void {
		// Ventana de dos días completos con cron diario: cubre cualquier hora y un retraso de un día;
		// `Recordatorios` marca el envío y evita repetirlo (#99).
		$target_start = (string) wp_date( 'Y-m-d\T00:00', (int) strtotime( '+7 days' ) );
		$target_end   = (string) wp_date( 'Y-m-d\T23:59', (int) strtotime( '+8 days' ) );

		$activities = $this->get_activities_for_reminder( 'reminder_7dias', $target_start, $target_end, '_convoca_fecha_inicio' );

		foreach ( $activities as $activity ) {
			// Con horas propias, la actividad la gobierna el recordatorio configurable: los fijos
			// no mandan nada (enroll#87).
			if ( 'flags' !== Recordatorios::modo( (int) $activity->ID ) ) {
				continue;
			}

			$inscriptions = $this->get_confirmed_inscriptions( $activity->ID );
			foreach ( $inscriptions as $insc ) {
				$this->send( 'recordatorio_7dias', $insc->ID, $activity->ID );
			}
		}
	}

	/* Cron: 24h before */

	public function cron_reminder_24h(): void {
		$target_start = (string) wp_date( 'Y-m-d\TH:i', (int) strtotime( '+23 hours' ) );
		$target_end   = (string) wp_date( 'Y-m-d\TH:i', (int) strtotime( '+25 hours' ) );

		$activities = $this->get_activities_for_reminder( 'reminder_1dia', $target_start, $target_end, '_convoca_fecha_inicio' );

		foreach ( $activities as $activity ) {
			if ( 'flags' !== Recordatorios::modo( (int) $activity->ID ) ) {
				continue;
			}

			$inscriptions = $this->get_confirmed_inscriptions( $activity->ID );
			foreach ( $inscriptions as $insc ) {
				$this->send( 'recordatorio_24h', $insc->ID, $activity->ID );
			}
		}
	}

	/* Cron: 1 hour before */

	public function cron_reminder_1hora(): void {
		$target_start = (string) wp_date( 'Y-m-d\TH:i', (int) strtotime( '+1 hour' ) );
		$target_end   = (string) wp_date( 'Y-m-d\TH:i', (int) strtotime( '+2 hours' ) );

		$activities = $this->get_activities_for_reminder( 'reminder_1hora', $target_start, $target_end, '_convoca_fecha_inicio' );

		foreach ( $activities as $activity ) {
			if ( 'flags' !== Recordatorios::modo( (int) $activity->ID ) ) {
				continue;
			}

			$inscriptions = $this->get_confirmed_inscriptions( $activity->ID );
			foreach ( $inscriptions as $insc ) {
				$this->send( 'recordatorio_1hora', $insc->ID, $activity->ID );
			}
		}
	}

	/* Cron: post-event feedback (7 days after) */

	public function cron_feedback(): void {
		$target_start = (string) wp_date( 'Y-m-d\T00:00', (int) strtotime( '-7 days' ) );
		$target_end   = (string) wp_date( 'Y-m-d\T23:59', (int) strtotime( '-7 days' ) );

		$activities = $this->get_activities_for_reminder( 'reminder_post_evento', $target_start, $target_end, '_convoca_fecha_fin' );

		foreach ( $activities as $activity ) {
			$inscriptions = $this->get_confirmed_inscriptions( $activity->ID );
			foreach ( $inscriptions as $insc ) {
				$this->send( 'feedback_post', $insc->ID, $activity->ID );
			}
		}
	}

	/* Helper methods for configurable reminders */

	/**
	 * Actividades para un recordatorio.
	 *
	 * @return array<int, mixed>
	 */
	private function get_activities_for_reminder( string $reminder_key, string $start, string $end, string $date_field ): array {
		// La ventana se mide sobre la fecha que pide cada aviso: el de seguimiento va por el fin.
		$por_el_fin = '_convoca_fecha_fin' === $date_field;

		// Las dos fuentes (CPT + entradas con evento) y el aviso activo según `Recordatorios`
		// (enroll#194): antes se filtraba por la meta de la casilla, que una entrada nunca tenía.
		$ids = Actividades_Fuente::ids_inscribibles();
		if ( array() === $ids ) {
			return array();
		}

		$desde = (int) strtotime( $start );
		$hasta = (int) strtotime( $end );

		$dentro = array();
		foreach ( $ids as $id ) {
			$momento = $por_el_fin ? Actividades_Fuente::fin_ts( (int) $id ) : Actividades_Fuente::inicio_ts( (int) $id );
			if ( $momento >= $desde && $momento <= $hasta && Recordatorios::activo( (int) $id, $reminder_key ) ) {
				$dentro[] = (int) $id;
			}
		}

		if ( array() === $dentro ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => array( Actividades_Fuente::CPT, 'post' ),
				'post__in'       => $dentro,
				'posts_per_page' => -1,
				'post_status'    => 'publish',
			)
		);
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	private function get_confirmed_inscriptions( int $actividad_id ): array {
		return get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => '_convoca_actividad_id',
						'value' => $actividad_id,
					),
					array(
						'key'     => '_convoca_estado',
						'value'   => Estados::vigentes(),
						'compare' => 'IN',
					),
				),
			)
		);
	}

	/* Core send */

	private function send( string $slug, int $inscripcion_id, int $actividad_id ): void {
		$templates = self::get_templates();
		$tpl       = $templates[ $slug ] ?? null;
		if ( ! $tpl ) {
			return;
		}

		// Marcador común entre los dos sistemas de recordatorio (enroll#87).
		if ( in_array( $slug, self::REMINDER_SLUGS, true ) && Recordatorios::ya_enviado( $inscripcion_id, $slug ) ) {
			Logger::debug( "Recordatorio $slug ya marcado como enviado; no se repite.", 'Enroll/Emails' );
			return;
		}

		// Antiduplicado atómico (enroll#85). El `INSERT … ON DUPLICATE KEY UPDATE` anterior iba
		// sobre `wp_postmeta`, que NO tiene índice único en (post_id, meta_key): la cláusula no se
		// disparaba nunca, cada pasada insertaba una fila más y el correo salía repetido.
		// `wp_options.option_name` sí es único, así que el INSERT decide quién gana la carrera.
		global $wpdb;
		$dedup_key = 'convoca_enroll_mail_' . $inscripcion_id . '_' . sanitize_key( $slug );
		$ahora     = time();
		$ventana   = 300;
		$ganado    = (int) $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
				 VALUES (%s, %d, 'no')",
				$dedup_key,
				$ahora
			)
		);

		if ( 0 === $ganado ) {
			$ganado = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %d
					 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
					$ahora,
					$dedup_key,
					$ahora - $ventana
				)
			);
		}

		wp_cache_delete( $dedup_key, 'options' );

		// Solo el proceso que movió la marca envía.
		if ( 0 === $ganado ) {
			Logger::debug( "Email $slug ya enviado recientemente a inscripción #$inscripcion_id, omitiendo.", 'Enroll/Emails' );
			return;
		}

		$email = get_post_meta( $inscripcion_id, '_convoca_email', true );
		if ( ! $email ) {
			return;
		}

		$vars    = $this->build_vars( $inscripcion_id, $actividad_id );
		$subject = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['subject'] );
		$body    = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['body'] );

		// Wrap in premium Convoca HTML layout.
		$layout_opts = array(
			'footer_text' => __( 'Has recibido este email porque estás inscrito en una de nuestras actividades.', 'convoca-enroll' ),
		);

		// CTA: si la plantilla no trae botón, se añade uno (varias plantillas
		// guardadas vienen de versiones anteriores sin acción).
		if ( false === strpos( $body, 'email-btn' ) ) {
			$cta = self::default_cta( $slug );
			if ( $cta ) {
				$cta_url  = strtr( (string) $cta[0], $vars );
				$cta_text = (string) $cta[1];

				if ( '' === trim( $cta_url ) || '#' === trim( $cta_url ) ) {
					$cta_url = (string) ( $vars['{panel_reservas}'] ?? '' );
				}

				if ( '' !== trim( $cta_url ) && '' !== $cta_text ) {
					$layout_opts['button_url']  = $cta_url;
					$layout_opts['button_text'] = $cta_text;
				}
			}
		}

		$html_body = Email_Layout::render( $body, $subject, $layout_opts );

		$attachments = array();
		if ( in_array( $slug, self::ATTACHMENT_SLUGS, true ) ) {
			$attachments = $this->get_attachments( $slug );
		}

		// QR incrustado (cid:) cuando la plantilla lo usa. Viaja en el mismo correo, no como URL
		// remota que se puede borrar con un `rm -rf uploads` (enroll#75).
		if ( str_contains( $html_body, 'cid:' ) ) {
			$qr = $this->qr_inline( $inscripcion_id );
			if ( null !== $qr ) {
				$attachments[] = $qr;
			}
		}

		// Un solo .ics por correo: si el mailer o un filtro del sitio ya puso uno, no se añade el segundo.
		// En la confirmación de plaza va una invitación iTIP de verdad (METHOD:REQUEST, ORGANIZER y
		// ATTENDEE), que es lo que hace que Gmail ofrezca «añadir al calendario» (issue #57).
		if ( 'confirmacion_plaza' === $slug ) {
			$calendar = new Google_Calendar();
			$ics_path = $calendar->generate_invite_ics(
				$actividad_id,
				(string) ( $vars['{nombre}'] ?? '' ),
				$email
			);
			if ( $ics_path ) {
				$attachments = Utils::adjuntar_ics( $attachments, $ics_path );
			}
		}

		Email_Queue::enqueue(
			array(
				'to'             => $email,
				'subject'        => $subject,
				'body'           => $html_body,
				'inscripcion_id' => $inscripcion_id,
				'attachments'    => $attachments,
				'headers'        => array(
					'Content-Type: text/html; charset=UTF-8',
					'X-BDE-Type: ' . $slug,
				),
			)
		);

		// Copia al admin: solo si se pide; por defecto cada inscripción no genera un duplicado (enroll#124).
		$settings    = get_option( 'convoca_enroll_settings', array() );
		$admin_email = $settings['admin_email'] ?? get_option( 'admin_email' );
		if ( ! empty( $settings['admin_copy_emails'] ) && $admin_email !== $email ) {
			Email_Queue::enqueue(
				array(
					'to'             => $admin_email,
					'subject'        => '[Admin] ' . $subject,
					'body'           => $html_body,
					'inscripcion_id' => $inscripcion_id,
					'attachments'    => $attachments,
					'headers'        => array( 'Content-Type: text/html; charset=UTF-8' ),
				)
			);
		}

		// Log the event and update last contact meta.
		update_post_meta( $inscripcion_id, '_convoca_last_contact', wp_date( 'Y-m-d H:i:s' ) );
		update_post_meta( $inscripcion_id, '_convoca_last_contact_type', 'email' );
		update_post_meta( $inscripcion_id, '_convoca_last_email_sent', $slug );

		if ( in_array( $slug, self::REMINDER_SLUGS, true ) ) {
			Recordatorios::marcar( $inscripcion_id, $slug );
		}

		\Convoca\Core\Logger::info(
			sprintf( 'Email automatizado encolado: %s', $slug ),
			'Enroll/Emails',
			$inscripcion_id
		);
	}

	/**
	 * Wrap plain text in a responsive HTML layout. (Deprecated — use Email_Layout::render().)
	 *
	 * @deprecated 2.7.0 Use \Convoca\Core\Email_Layout::render().
	 */
	public function get_html_layout( string $body, string $subject = '' ): string {
		return Email_Layout::render(
			$body,
			$subject,
			array(
				'footer_text' => __( 'Has recibido este email porque estás inscrito en una de nuestras actividades.', 'convoca-enroll' ),
			)
		);
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	private function get_attachments( string $slug ): array {
		$templates = self::get_templates();
		$tpl       = $templates[ $slug ] ?? null;

		if ( $tpl && ! empty( $tpl['attachment_id'] ) ) {
			$path = get_attached_file( (int) $tpl['attachment_id'] );
			if ( $path && file_exists( $path ) ) {
				return array( $path );
			}
		}

		return array();
	}

	/**
	 * URL del panel de reservas.
	 *
	 * Se resuelve una vez y se guarda. Si el sitio no tiene esa página, no se inventa una ruta —la
	 * anterior, `/panel-reservas/`, daba 404 en los sitios que la llaman de otra forma—: se enlaza la
	 * ficha de la actividad, que siempre existe (#66).
	 *
	 * @param int $actividad_id Actividad de la inscripción.
	 * @return string
	 */
	public static function panel_url( int $actividad_id ): string {
		$panel_page_id = (int) get_option( 'convoca_enroll_panel_reservas_page_id' );
		if ( ! $panel_page_id ) {
			$panel_page = get_pages(
				array(
					'meta_key'   => '_convoca_panel_page',
					'meta_value' => '1',
					'number'     => 1,
				)
			);
			if ( ! empty( $panel_page ) ) {
				$panel_page_id = (int) $panel_page[0]->ID;
				update_option( 'convoca_enroll_panel_reservas_page_id', $panel_page_id );
			}
		}

		$url = $panel_page_id ? get_permalink( $panel_page_id ) : get_permalink( $actividad_id );

		return $url ? (string) $url : home_url( '/' );
	}

	/**
	 * Marcadores del correo con los datos de la inscripción.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @param int $actividad_id   Actividad.
	 * @return array<string, string>
	 */
	private function build_vars( int $inscripcion_id, int $actividad_id ): array {
		$m         = fn( $key ) => get_post_meta( $inscripcion_id, '_convoca_' . $key, true );
		$am        = function ( $key ) use ( $actividad_id ) {
			$value = get_post_meta( $actividad_id, '_convoca_' . $key, true );
			// Fallback: 'ubicacion' can also be stored as '_convoca_lugar '
			if ( empty( $value ) && $key === 'ubicacion' ) {
				$value = get_post_meta( $actividad_id, '_convoca_lugar', true );
			}
			return $value;
		};
		$fecha_raw = $am( 'fecha_inicio' );
		$fecha     = $fecha_raw ? \Convoca\Core\Utils::format_date( $fecha_raw, 'd/m/Y' ) : '—';
		$hora      = $fecha_raw ? \Convoca\Core\Utils::format_date( $fecha_raw, 'H:i' ) : '—';

		$panel_url = self::panel_url( $actividad_id );

		$importe_cents = (int) $m( 'importe_pagado' );
		$importe       = $importe_cents > 0 ? number_format( $importe_cents / 100, 2, ',', '.' ) . '€' : 'Gratuito / Voluntaria';

		return array(
			'{nombre}'           => $m( 'nombre' ),
			'{email}'            => $m( 'email' ),
			'{actividad}'        => get_the_title( $actividad_id ),
			'{fecha}'            => $fecha,
			'{hora}'             => $hora,
			'{ubicacion}'        => $am( 'ubicacion' ) ?: '—',
			'{estado}'           => CPT_Inscripcion::labels()[ $m( 'estado' ) ] ?? $m( 'estado' ),
			'{importe}'          => $importe,
			'{plazas_restantes}' => $am( 'plazas_disponibles' ) ?: '0',
			'{codigo_reserva}'   => $m( 'codigo_reserva' ) ?: '—',
			'{enlace_pago}'      => self::enlace_pago( (int) $m( 'pago_id' ) ),
			'{plazo_pago}'       => self::plazo_pago( $actividad_id ),
			'{panel_reservas}'   => $panel_url,
			'{qr_code}'          => Estados::es_vigente( (string) $m( 'estado' ) ) && null !== $this->qr_inline( $inscripcion_id ) ? 'cid:' . self::qr_cid( $inscripcion_id ) : '',
			// El enlace de check-in ya no se ofrece a la persona: la ruta directa es solo del
			// personal y el asistente no debe marcarse la asistencia a sí mismo (enroll#76).
			'{url_checkin}'      => '',
			'{album_url}'        => $am( 'google_album_url' ) ?: '—',
			'{calendario_link}'  => $this->get_ics_link( $inscripcion_id ),
		);
	}

	/**
	 * Identificador `Content-ID` del QR de una inscripción.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return string
	 */
	public static function qr_cid( int $inscripcion_id ): string {
		return QR_Generator::inline_cid( $inscripcion_id );
	}

	/**
	 * Datos del QR incrustado en el correo (enroll#75).
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return array{cid: string, path: string, name: string, mime: string}|null
	 */
	private function qr_inline( int $inscripcion_id ): ?array {
		return QR_Generator::inline_for( $inscripcion_id, $this->get_checkin_url( $inscripcion_id ) );
	}


	private function get_checkin_url( int $inscripcion_id ): string {
		return Checkin_Link::url( $inscripcion_id );
	}

	private function get_ics_link( int $inscripcion_id ): string {
		$token = get_post_meta( $inscripcion_id, '_convoca_checkin_token', true );
		if ( ! $token ) {
			return '#';
		}
		return rest_url( 'convoca-enroll/v1/ics?id=' . $inscripcion_id . '&token=' . $token );
	}



	/* CTA por defecto y migración */

	/**
	 * Acción por defecto de cada plantilla: [url_placeholder, texto].
	 * Se usa solo si el cuerpo no incluye ya un botón.
	 *
	 * @return array<int,string>
	 */
	/**
	 * Dominios de correo que se consideran del equipo: los que las plantillas nombran a mano
	 * («escribe a coordinacion@…») y hay que sustituir por el email configurado en WordPress.
	 *
	 * Se configuran en Convoca → Inscripciones → Ajustes. El valor por defecto reproduce el que
	 * estaba fijo en el código, así que una instalación que no lo toque no cambia de comportamiento.
	 */
	private static function dominios_de_correo(): string {
		$s        = get_option( 'convoca_enroll_settings', array() );
		$dominios = trim( (string) ( $s['admin_email_domains'] ?? '' ) );

		if ( '' === $dominios ) {
			// Por defecto, el dominio del propio sitio (el del email configurado arriba): así cada
			// instalación reconoce los suyos y el código no lleva el nombre de ninguna asociación.
			$correo   = (string) ( $s['admin_email'] ?? get_option( 'admin_email' ) );
			$arroba   = strrchr( $correo, '@' );
			$propio   = false === $arroba ? '' : substr( $arroba, 1 );
			$dominios = 'getconvoca.app' . ( '' !== $propio ? '|' . $propio : '' );
		}

		// Solo lo que puede formar parte del patrón: fuera metacaracteres.
		$dominios = (string) preg_replace( '/[^a-z0-9._|\-]/i', '', $dominios );
		$dominios = trim( $dominios, '|' );
		if ( '' === $dominios ) {
			$dominios = 'getconvoca.app';
		}

		// El punto separa dominios: en un patrón tiene que ir escapado.
		return str_replace( '.', '\.', $dominios );
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	/**
	 * Plazo que tiene una promoción para completar el pago.
	 *
	 * @param int $actividad_id Actividad.
	 * @return string
	 */
	private static function plazo_pago( int $actividad_id ): string {
		$horas = Caducidad::horas( $actividad_id );

		return $horas > 0 ? $horas . ' h' : __( 'sin plazo fijado', 'convoca-enroll' );
	}

	/**
	 * URL de pago de una inscripción, si tiene un pago creado y el gateway está disponible.
	 *
	 * @param int $pago_id Pago.
	 * @return string
	 */
	private static function enlace_pago( int $pago_id ): string {
		if ( $pago_id <= 0 || ! class_exists( '\\Convoca\\Gateway\\Payment_Handler' ) ) {
			return '';
		}

		return (string) \Convoca\Gateway\Payment_Handler::build_payment_url( $pago_id );
	}

	/**
	 * CTA por defecto de una plantilla.
	 *
	 * @param string $slug Plantilla.
	 * @return array<int, string>
	 */
	private static function default_cta( string $slug ): array {
		$panel = array( '{panel_reservas}', __( 'Ver mis reservas', 'convoca-enroll' ) );
		$ctas  = array(
			'lista_espera'                   => array( '{panel_reservas}', __( 'Ver mi inscripción', 'convoca-enroll' ) ),
			'promocion_lista_espera'         => array( '{enlace_pago}', __( 'Pagar mi plaza', 'convoca-enroll' ) ),
			'confirmacion_plaza'             => array( '{panel_reservas}', __( 'Ver mi reserva', 'convoca-enroll' ) ),
			'google_photos_album_creado'     => array( '{album_url}', __( 'Subir fotos', 'convoca-enroll' ) ),
			'google_photos_album_compartido' => array( '{album_url}', __( 'Ver fotos', 'convoca-enroll' ) ),
		);

		return $ctas[ $slug ] ?? $panel;
	}

	const TEMPLATES_VERSION_OPTION = 'convoca_enroll_email_templates_version';
	const TEMPLATES_VERSION        = '2026-11-08';

	/**
	 * Corrige las plantillas ya guardadas: enlaces con el placeholder sin llaves
	 * (`http://panel_reservas` → `{panel_reservas}`), que dejaban los botones
	 * apuntando a una URL inexistente, y emails fijos → variable del email del
	 * sitio.
	 */
	public static function maybe_migrate(): void {
		if ( self::TEMPLATES_VERSION === get_option( self::TEMPLATES_VERSION_OPTION ) ) {
			return;
		}

		$templates = get_option( self::OPTION );
		if ( is_array( $templates ) && ! empty( $templates ) ) {
			// Normaliza marcadores viejos y completa los críticos que falten (issue #57).
			$templates = Plantillas::migrar( $templates, self::dominios_de_correo() );
			$templates = Plantillas::fusionar_todas( self::get_default_templates_array(), $templates );
			update_option( self::OPTION, $templates );
		}

		update_option( self::TEMPLATES_VERSION_OPTION, self::TEMPLATES_VERSION );
	}

	/* Admin getters */

	/**
	 * Plantillas guardadas.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_templates(): array {
		$saved    = get_option( self::OPTION, array() );
		$defaults = self::get_default_templates_array();

		// La guardada manda, pero si le falta un marcador crítico que la de serie sí trae, se le añade
		// el párrafo: el texto del usuario no se toca, solo se completa lo que prometía y no enviaba.
		return Plantillas::fusionar_todas( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Documentación del método.
	 *
	 * @param array<string, mixed> $templates
	 */
	public static function save_templates( array $templates ): void {
		update_option( self::OPTION, $templates );
	}

	/**
	 * Get preview HTML for a template.
	 */
	public static function preview_html( string $slug ): string {
		$templates = self::get_templates();
		$tpl       = $templates[ $slug ] ?? array(
			'subject' => '',
			'body'    => '',
		);

		$body = $tpl['body'];

		// Mock variables. `{importe}` sin símbolo: el € (si va) lo añade la plantilla,
		// incluirlo aquí lo duplicaba en la vista previa (`5,00€€`).
		$vars = array(
			'{nombre}'           => 'Usuario de Prueba',
			'{email}'            => 'prueba@ejemplo.com',
			'{telefono}'         => '600000000',
			'{actividad}'        => 'Taller de Bosque Comestible',
			'{fecha}'            => '15 de Mayo, 10:00h',
			'{hora}'             => '10:00',
			'{ubicacion}'        => get_bloginfo( 'name' ) . ' - Vivero',
			'{notas}'            => 'Alguna nota de ejemplo.',
			'{estado}'           => 'Confirmada',
			'{plazas_restantes}' => '4',
			'{url_cancelar}'     => '#',
			'{url_panel}'        => 'https://ejemplo.test/mi-panel/',
			'{panel_reservas}'   => 'https://ejemplo.test/mis-reservas/',
			'{codigo_reserva}'   => 'ABC12345',
			'{qr_code}'          => 'https://ejemplo.test/qr/ABC12345',
			'{url_checkin}'      => 'https://ejemplo.test/checkin/ABC12345',
			'{album_url}'        => 'https://photos.app.goo.gl/ejemplo',
			'{calendario_link}'  => 'https://ejemplo.test/calendario.ics',
			'{importe}'          => '5,00',
		);

		$body = str_replace( array_keys( $vars ), array_values( $vars ), $body );
		$body = wpautop( $body );

		// Mismo layout que el email real (antes era un HTML propio: el ejemplo no
		// se parecía al email ni incluía el CTA).
		$opts = array(
			'footer_text' => __( 'Has recibido este email porque estás inscrito en una de nuestras actividades.', 'convoca-enroll' ),
		);

		if ( false === strpos( $body, 'email-btn' ) ) {
			$cta = self::default_cta( $slug );
			if ( $cta ) {
				$cta_url = strtr( (string) $cta[0], $vars );
				if ( '' === trim( $cta_url ) || '#' === trim( $cta_url ) ) {
					// El mock de la vista previa siempre define el panel, así que
					// no hace falta un ?? defensivo aquí.
					$cta_url = (string) $vars['{panel_reservas}'];
				}
				if ( '' !== trim( $cta_url ) ) {
					$opts['button_url']  = $cta_url;
					$opts['button_text'] = (string) $cta[1];
				}
			}
		}

		return Email_Layout::render(
			$body,
			str_replace( array_keys( $vars ), array_values( $vars ), (string) ( $tpl['subject'] ?? '' ) ),
			$opts
		);
	}
}
