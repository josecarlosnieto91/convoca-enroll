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
 * Google Photos integration for activity albums.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Google_Photos {

	private const OPTION = 'convoca_enroll_settings';

	/**
	 * Cliente de Google.
	 *
	 * @var \Google\Client|null
	 */
	private $client = null;

	/**
	 * Servicio de Photos.
	 *
	 * @var \Google\Service\PhotosLibrary|null
	 */
	private $service = null;

	/**
	 * ¿Se ha intentado ya crear el cliente?
	 *
	 * @var bool
	 */
	private $intentado = false;

	public function __construct() {
		// Sin cliente en el constructor: esto se instancia en cada petición y, con credenciales,
		// cada carga del sitio hacía un refresco OAuth por HTTP (auditoría 2026-12, enroll#156).
	}

	/**
	 * Cliente creado una sola vez, y solo cuando hace falta.
	 *
	 * @return void
	 */
	private function servicio(): void {
		if ( $this->intentado ) {
			return;
		}

		$this->intentado = true;
		$this->init_client();
	}

	private function init_client(): void {
		$settings      = get_option( self::OPTION, array() );
		$client_id     = $settings['google_photos_client_id'] ?? '';
		$client_secret = $settings['google_photos_client_secret'] ?? '';
		$refresh_token = $settings['google_photos_refresh_token'] ?? '';

		if ( empty( $client_id ) || empty( $client_secret ) || empty( $refresh_token ) ) {
			return;
		}

		if ( ! class_exists( '\Google\Client' ) ) {
			return;
		}

		$clave   = 'convoca_enroll_gtoken_photos_' . md5( $client_id . $refresh_token );
		$cache   = get_transient( $clave );
		$cliente = new \Google\Client();

		if ( is_array( $cache ) && ! empty( $cache['token'] ) ) {
			$cliente->setAccessToken( $cache['token'] );
		}

		$cliente->setClientId( $client_id );
		$cliente->setClientSecret( $client_secret );

		if ( empty( $cache['token'] ) ) {
			self::obtener_token( $cliente, $clave, $refresh_token );
		}

		$this->client = $cliente;

		if ( $cliente->getAccessToken() ) {
			$this->service = new \Google\Service\PhotosLibrary( $cliente );
		}
	}

	/**
	 * Pide el token a Google y lo guarda hasta que caduque.
	 *
	 * @param \Google\Client $cliente       Cliente ya configurado.
	 * @param string          $clave         Clave de caché.
	 * @param string          $refresh_token Refresh token.
	 * @return void
	 */
	private static function obtener_token( $cliente, string $clave, string $refresh_token ): void {
		$cliente->refreshToken( $refresh_token );

		$token = $cliente->getAccessToken();
		if ( ! is_array( $token ) || empty( $token['access_token'] ) ) {
			return;
		}

		$vida = max( 60, (int) ( $token['expires_in'] ?? 3600 ) - 60 );
		set_transient(
			$clave,
			array(
				'token'  => $token,
				'expira' => time() + $vida,
			),
			$vida
		);
	}

	public function is_configured(): bool {
		$this->servicio();

		return $this->service !== null;
	}

	public function get_auth_url(): string {
		$settings  = get_option( self::OPTION, array() );
		$client_id = $settings['google_photos_client_id'] ?? '';

		if ( empty( $client_id ) ) {
			return '';
		}

		$this->client = new \Google\Client();
		$this->client->setClientId( $client_id );
		$this->client->setRedirectUri( admin_url( 'admin.php?page=conv-ajustes&tab=google_photos' ) );
		$this->client->addScope(
			array(
				'https://www.googleapis.com/auth/photoslibrary.appendonly',
				'https://www.googleapis.com/auth/photoslibrary.sharing',
			)
		);
		$this->client->setAccessType( 'offline' );
		$this->client->setPrompt( 'consent' );

		$state = wp_generate_password( 32, false );
		set_transient( 'convoca_enroll_oauth_state_' . get_current_user_id(), $state, HOUR_IN_SECONDS );
		$this->client->setState( $state );

		return $this->client->createAuthUrl();
	}

	public function handle_oauth_callback( string $code, string $received_state = '' ): bool {
		$settings      = get_option( self::OPTION, array() );
		$client_id     = $settings['google_photos_client_id'] ?? '';
		$client_secret = $settings['google_photos_client_secret'] ?? '';

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			return false;
		}

		$expected_state = get_transient( 'convoca_enroll_oauth_state_' . get_current_user_id() );
		delete_transient( 'convoca_enroll_oauth_state_' . get_current_user_id() );

		if ( empty( $expected_state ) || ! hash_equals( $expected_state, $received_state ) ) {
			\Convoca\Core\Logger::error( '[Google Photos] OAuth State mismatch or expired.', 'Google Photos' );
			return false;
		}

		$client = new \Google\Client();
		$client->setClientId( $client_id );
		$client->setClientSecret( $client_secret );
		$client->setRedirectUri( admin_url( 'admin.php?page=conv-ajustes&tab=google_photos' ) );

		$token = $client->fetchAccessTokenWithAuthCode( $code );

		if ( isset( $token['refresh_token'] ) ) {
			$settings['google_photos_refresh_token'] = $token['refresh_token'];
			update_option( self::OPTION, $settings );
			return true;
		}

		return false;
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public function create_album( int $actividad_id ): ?array {
		if ( ! $this->is_configured() ) {
			return null;
		}

		$album_id = get_post_meta( $actividad_id, '_convoca_google_album_id', true );
		if ( ! empty( $album_id ) ) {
			return array(
				'id'  => $album_id,
				'url' => get_post_meta( $actividad_id, '_convoca_google_album_url', true ),
			);
		}

		$actividad = get_post( $actividad_id );
		$settings  = get_option( self::OPTION, array() );
		$prefix    = $settings['google_photos_album_prefix'] ?? get_bloginfo( 'name' ) . ' - ';

		$fecha           = get_post_meta( $actividad_id, '_convoca_fecha_inicio', true );
		$fecha_formatted = $fecha ? wp_date( 'd/m/Y', strtotime( $fecha ) ) : '';

		$album_title = $prefix . ( $actividad->post_title ?? '' ) . ( $fecha_formatted ? ' - ' . $fecha_formatted : '' );

		$album = new \Google\Service\PhotosLibrary\Album();
		$album->setTitle( $album_title );

		try {
			$created = $this->service?->albums->create( $album );

			if ( ! $created instanceof \Google\Service\PhotosLibrary\Album ) {
				return array( 'error' => 'Sin álbum' );
			}
			update_post_meta( $actividad_id, '_convoca_google_album_id', $created->getId() );
			update_post_meta( $actividad_id, '_convoca_google_album_created_at', current_time( 'mysql' ) );

			return array(
				'id'  => $created->getId(),
				'url' => $created->getProductUrl(),
			);
		} catch ( \Exception $e ) {
			\Convoca\Core\Logger::error( '[Google Photos] Error creating album: ' . $e->getMessage(), 'Google Photos' );
			return null;
		}
	}

	public function share_album( int $actividad_id ): ?string {
		if ( ! $this->is_configured() ) {
			return null;
		}

		$album_id = get_post_meta( $actividad_id, '_convoca_google_album_id', true );
		if ( empty( $album_id ) ) {
			return null;
		}

		$already_shared = get_post_meta( $actividad_id, '_convoca_google_album_shared', true );
		if ( $already_shared ) {
			return get_post_meta( $actividad_id, '_convoca_google_album_url', true );
		}

		try {
			$share_request  = new \Google\Service\PhotosLibrary\ShareAlbumRequest();
			$share_response = $this->service?->albums->share( $album_id, $share_request );

			if ( ! is_object( $share_response ) ) {
				return null;
			}

			$shareable_url = $share_response->getShareInfo()->getShareableUrl();

			update_post_meta( $actividad_id, '_convoca_google_album_url', $shareable_url );
			update_post_meta( $actividad_id, '_convoca_google_album_shared', '1' );

			return $shareable_url;
		} catch ( \Exception $e ) {
			\Convoca\Core\Logger::error( '[Google Photos] Error sharing album: ' . $e->getMessage(), 'Google Photos' );
			return null;
		}
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	public function get_participants_emails( int $actividad_id ): array {
		$inscriptions = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key' => '_convoca_actividad_id', 'value' => $actividad_id
					),
					array(
						'key' => '_convoca_estado', 'value' => Estados::vigentes(), 'compare' => 'IN'
					),
				),
			)
		);

		$emails = array();
		foreach ( $inscriptions as $insc ) {
			$email = get_post_meta( $insc->ID, '_convoca_email', true );
			if ( $email && ! in_array( $email, $emails, true ) ) {
				$emails[] = $email;
			}
		}

		return $emails;
	}

	public function get_coordinator_email( int $actividad_id ): ?string {
		$responsables = get_post_meta( $actividad_id, '_convoca_responsables', true );
		if ( empty( $responsables ) ) {
			return null;
		}

		$ids      = array_map( 'trim', explode( ',', $responsables ) );
		$first_id = absint( $ids[0] );

		if ( $first_id > 0 ) {
			$user = get_userdata( $first_id );
			return $user ? $user->user_email : null;
		}

		return null;
	}

	public function notify_coordinator( int $actividad_id ): bool {
		$album_url = $this->share_album( $actividad_id );
		if ( ! $album_url ) {
			$album_url = get_post_meta( $actividad_id, '_convoca_google_album_url', true );
		}

		$coordinator_email = $this->get_coordinator_email( $actividad_id );
		if ( empty( $coordinator_email ) ) {
			return false;
		}

		$actividad = get_post( $actividad_id );
		$templates = Email_Automation::get_templates();
		$tpl       = $templates['google_photos_album_creado'] ?? array(
			'subject' => '[' . get_bloginfo( 'name' ) . '] ' . __( 'Álbum de fotos', 'convoca-enroll' ) . ' "{actividad}"',
			'body'    => __( "Hola,\n\nSe ha creado un álbum de Google Photos para la actividad \"{actividad}\".\n\nPuedes acceder y subir fotos aquí:\n{album_url}\n\nUna vez el evento haya terminado, puedes compartir el álbum con los participantes desde este mismo panel.\n\n— Equipo Convoca", 'convoca-enroll' ),
		);

		$vars = array(
			'{actividad}' => ( $actividad->post_title ?? '' ),
			'{album_url}' => $album_url ?: 'No disponible',
		);

		$subject = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['subject'] );
		$body    = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['body'] );

		$email_automation = new Email_Automation();
		$html_body        = $email_automation->get_html_layout( $body, $subject );

		Email_Queue::enqueue(
			array(
				'to'      => $coordinator_email,
				'subject' => $subject,
				'body'    => $html_body,
				'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
			)
		);

		return true;
	}

	public function notify_participants( int $actividad_id ): int {
		// 1. Concurrency lock to avoid spam if cron runs multiple times or manually
		$lock_key = "convoca_gp_notify_lock_{$actividad_id}";
		if ( get_transient( $lock_key ) ) {
			return 0;
		}
		set_transient( $lock_key, '1', HOUR_IN_SECONDS );

		try {
			$album_url = $this->share_album( $actividad_id );
			if ( empty( $album_url ) ) {
				delete_transient( $lock_key );
				return 0;
			}

			// Ensure meta is updated BEFORE the loop to avoid duplicates if script times out.
			update_post_meta( $actividad_id, '_convoca_google_album_shared', '1' );

			$emails = $this->get_participants_emails( $actividad_id );
			if ( empty( $emails ) ) {
				delete_transient( $lock_key );
				return 0;
			}

			$actividad = get_post( $actividad_id );
			$templates = Email_Automation::get_templates();
			$tpl       = $templates['google_photos_album_compartido'] ?? array(
				'subject' => '[' . get_bloginfo( 'name' ) . '] ' . __( 'Fotos de la actividad', 'convoca-enroll' ) . ' "{actividad}"',
				'body'    => __( "Hola,\n\n¡Ya puedes ver las fotos de la actividad \"{actividad}\"!\n\nHemos subido un álbum con los mejores momentos. Puedes verlo aquí:\n{album_url}\n\n¡Gracias por participar en nuestras actividades!\n\n— Equipo Convoca", 'convoca-enroll' ),
			);

			$vars = array(
				'{actividad}' => ( $actividad->post_title ?? '' ),
				'{album_url}' => $album_url,
			);

			$subject = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['subject'] );
			$body    = str_replace( array_keys( $vars ), array_values( $vars ), $tpl['body'] );

			$email_automation = new Email_Automation();
			$html_body        = $email_automation->get_html_layout( $body, $subject );

			$sent = 0;
			foreach ( $emails as $email ) {
				Email_Queue::enqueue(
					array(
						'to'      => $email,
						'subject' => $subject,
						'body'    => $html_body,
						'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
					)
				);
				++$sent;
			}

			delete_transient( $lock_key );
			return $sent;
		} catch ( \Throwable $e ) {
			delete_transient( $lock_key );
			\Convoca\Core\Logger::error( 'Error notificando participantes Google Photos: ' . $e->getMessage(), 'Enroll/GP' );
			return 0;
		}
	}

	public static function cron_share_albums(): void {
		$instance = new self();

		if ( ! $instance->is_configured() ) {
			return;
		}

		$yesterday = gmdate( 'Y-m-d\T00:00', strtotime( '-1 day' ) );
		$today     = gmdate( 'Y-m-d\T23:59', strtotime( '-1 day' ) );

		$activities = get_posts(
			array(
				'post_type'      => 'actividad',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => '_convoca_fecha_fin',
						'value'   => array( $yesterday, $today ),
						'compare' => 'BETWEEN',
						'type'    => 'DATETIME',
					),
					array(
						'key'     => '_convoca_google_album_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_convoca_google_album_shared',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $activities as $activity ) {
			$create_option = get_post_meta( $activity->ID, '_convoca_google_create_album', true );

			if ( $create_option !== '0' ) {
				$instance->notify_participants( $activity->ID );
			}
		}
	}
}
