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
 * REST API for activities and inscriptions.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rest_API {


	private const NS = 'convoca-enroll/v1';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		/* Endpoints publicos: actividades. */
		register_rest_route(
			self::NS,
			'/actividades',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_activities' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'per_page' => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/actividades/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_activity' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/me/session-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_session_status' ),
				'permission_callback' => '__return_true',
			)
		);

		/* Admin: inscriptions */
		register_rest_route(
			self::NS,
			'/inscripciones',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_inscriptions' ),
				'permission_callback' => fn() => current_user_can( 'manage_inscripciones' ),
				'args'                => array(
					'actividad_id' => array( 'type' => 'integer' ),
					'estado'       => array( 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/inscripciones/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'update_inscription' ),
				'permission_callback' => fn() => current_user_can( 'manage_inscripciones' ),
				'args'                => array(
					'estado'     => array( 'type' => 'string' ),
					'asistencia' => array( 'type' => 'string' ),
				),
			)
		);

		/* Admin: stats */
		register_rest_route(
			self::NS,
			'/stats/(?P<actividad_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => fn() => current_user_can( 'manage_inscripciones' ),
			)
		);

		register_rest_route(
			self::NS,
			'/checkin',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_checkin' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_inscripciones' ) || in_array( 'voluntario_aprobado', (array) wp_get_current_user()->roles, true );
				},
			)
		);

		/* Public/Secure: ICS Download */
		register_rest_route(
			self::NS,
			'/ics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'download_ics' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'    => array(
						'required' => true,
						'type'     => 'integer',
					),
					'token' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		/* Admin: search users (for chips component) */
		register_rest_route(
			self::NS,
			'/admin/users/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'admin_search_users' ),
				'permission_callback' => fn() => current_user_can( 'manage_inscripciones' ),
				'args'                => array(
					'term' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Shared check for admin endpoints.
	 */
	private function check_permission_for_activity( int $actividad_id ): bool {
		return CPT_Actividad::is_user_responsible( get_current_user_id(), $actividad_id );
	}

	/* ── Public endpoints ──────────────────────── */

	public function list_activities( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! \Convoca\Core\Utils::check_rate_limit( 'convoca_enroll_list_activities', 30, 60 ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'Demasiadas peticiones.', 'convoca-enroll' ) ), 429 );
		}

		$per_page = $request->get_param( 'per_page' );
		$page     = $request->get_param( 'page' );

		$cache_key = "actividades_p{$page}_pp{$per_page}";
		$items     = \Convoca\Core\Utils::rest_cache_get(
			$cache_key,
			60,
			function () use ( $per_page, $page ) {
				$all   = CPT_Actividad::get_upcoming( 999 );
				$slice = array_slice( $all, ( $page - 1 ) * $per_page, $per_page );
				return array_map( array( $this, 'fmt_activity' ), $slice );
			}
		);

		// Total count varies by page — compute total outside cache.
		$total = count( CPT_Actividad::get_upcoming( 999 ) );

		$response = new \WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $per_page ) );

		return $response;
	}

	public function get_activity( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		if ( ! \Convoca\Core\Utils::check_rate_limit( 'convoca_enroll_get_activity', 30, 60 ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'Demasiadas peticiones.', 'convoca-enroll' ) ), 429 );
		}
		$id   = (int) $req['id'];
		$post = get_post( $id );

		// Un borrador no existe para quien no puede leerlo: responder «no encontrada» en vez de
		// «sin permiso» evita confirmar que ese ID está ocupado (enroll#165).
		if ( ! $post || $post->post_type !== 'actividad' ) {
			return new \WP_Error( 'not_found', __( 'Actividad no encontrada.', 'convoca-enroll' ), array( 'status' => 404 ) );
		}

		if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
			return new \WP_Error( 'not_found', __( 'Actividad no encontrada.', 'convoca-enroll' ), array( 'status' => 404 ) );
		}

		return new \WP_REST_Response( $this->fmt_activity( $post ) );
	}

	// Removed: inscribir method (unreachable/insecure).

	public function get_session_status(): \WP_REST_Response {
		if ( ! \Convoca\Core\Utils::check_rate_limit( 'session_status', 20, 60 ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'Too many requests', 'convoca-enroll' ) ), 429 );
		}

		if ( \Convoca\Core\Member_Identity::is_authenticated() ) {
			return new \WP_REST_Response(
				array(
					'authenticated' => true,
					'member_id'     => \Convoca\Core\Member_Identity::current_member_id(),
				),
				200
			);
		}
		return new \WP_REST_Response( array( 'authenticated' => false ), 200 );
	}

	/* ── Admin endpoints ───────────────────────── */

	public function list_inscriptions( \WP_REST_Request $req ): \WP_REST_Response {
		$args = array(
			'post_type'      => 'inscripcion',
			'posts_per_page' => 50,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$meta_query = array();

		// Lo que un monitor puede ver va **en la consulta**, no filtrando el resultado: al filtrar
		// después de paginar, una página podía quedarse vacía aunque hubiera inscripciones y el `total`
		// contaba solo lo que sobrevivía al filtro (enroll#174).
		if ( ! current_user_can( 'manage_options' ) ) {
			$permitidas = array_map( 'intval', (array) CPT_Actividad::get_allowed_activities_ids() );

			if ( empty( $permitidas ) ) {
				return new \WP_REST_Response(
					array(
						'items' => array(),
						'total' => 0,
					),
					200
				);
			}

			$meta_query[] = array(
				'key'     => CPT_Inscripcion::META_PREFIX . 'actividad_id',
				'value'   => $permitidas,
				'compare' => 'IN',
				'type'    => 'NUMERIC',
			);
		}

		if ( $req->get_param( 'actividad_id' ) ) {
			$meta_query[] = array(
				'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
				'value' => (int) $req['actividad_id'],
			);
		}
		if ( $req->get_param( 'estado' ) ) {
			$meta_query[] = array(
				'key'   => CPT_Inscripcion::META_PREFIX . 'estado',
				'value' => sanitize_text_field( $req['estado'] ),
			);
		}
		if ( $meta_query ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta_query );
		}

		$query = new \WP_Query( $args );
		$items = array_map(
			fn( $p ) => $this->fmt_inscription( $p ),
			array_filter( (array) $query->posts, static fn( $p ) => $p instanceof \WP_Post )
		);

		return new \WP_REST_Response(
			array(
				'items' => array_values( $items ),
				// El total de la consulta, no el de la página: con `count( $items )` un monitor veía
				// «3» cuando tenía 40 y la paginación no cuadraba (enroll#174).
				'total' => (int) $query->found_posts,
			)
		);
	}

	public function update_inscription( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$id     = (int) $req['id'];
		$act_id = (int) CPT_Inscripcion::get_meta( $id, 'actividad_id' );

		if ( ! $this->check_permission_for_activity( $act_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'No tienes permiso para gestionar esta actividad.', 'convoca-enroll' ), array( 'status' => 403 ) );
		}

		$estado = sanitize_text_field( $req['estado'] );

		if ( $estado === 'cancelada' ) {
			$result = Motor_Inscripcion::cancelar( $id );
		} elseif ( $estado === 'confirmada' ) {
			// Quien gestiona la actividad confirma a mano porque ha visto el cobro (transferencia,
			// efectivo): su permiso ES la prueba. El cobro automático también pasa `true`.
			$result = Motor_Inscripcion::confirmar( $id, true );
		} else {
			$result = $estado ? Estados::cambiar( $id, $estado, 'REST' ) : true;
		}

		$asistencia = sanitize_text_field( $req->get_param( 'asistencia' ) );
		if ( $asistencia ) {
			if ( 'si' === $asistencia ) {
				$marcado = Checkin::registrar( $id, get_current_user_id() );
				if ( is_wp_error( $marcado ) ) {
					return $marcado;
				}
			} else {
				Motor_Inscripcion::cambiar_asistencia( $id, $asistencia );
			}
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'convoca_not_found', __( 'Inscripción no encontrada.', 'convoca-enroll' ), array( 'status' => 404 ) );
		}

		return new \WP_REST_Response( $this->fmt_inscription( $post ) );
	}

	public function get_stats( \WP_REST_Request $req ): \WP_REST_Response|\WP_Error {
		$act_id = (int) $req['actividad_id'];
		if ( ! $this->check_permission_for_activity( $act_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'No tienes permiso para ver estadísticas de esta actividad.', 'convoca-enroll' ), array( 'status' => 403 ) );
		}

		$counts = CPT_Inscripcion::count_by_activity( $act_id );
		$meta   = CPT_Actividad::get_meta( $act_id );
		$total  = (int) ( $meta['plazas_totales'] ?? 0 );
		$disp   = (int) ( $meta['plazas_disponibles'] ?? 0 );
		$ocup   = $total > 0 ? round( ( ( $total - $disp ) / $total ) * 100 ) : 0;

		return new \WP_REST_Response(
			array(
				'counts'        => $counts,
				'plazas_total'  => $total,
				'plazas_disp'   => $disp,
				'ocupacion_pct' => $ocup,
			)
		);
	}

	public function handle_checkin( \WP_REST_Request $request ): \WP_REST_Response {
		$token      = sanitize_text_field( $request['code'] ?? $request['token'] ?? '' );
		$monitor_id = get_current_user_id();

		if ( empty( $token ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'Token required', 'convoca-enroll' ) ), 400 );
		}

		$posts = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'meta_query'     => array(
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'checkin_token',
						'value' => $token,
					),
				),
				'posts_per_page' => 1,
				'post_status'    => 'publish',
			)
		);

		if ( empty( $posts ) ) {
			// Sin el token: el registro lo lee quien administra y, si el escaneo falla por permisos o
			// por ventana, el token seguía siendo válido para marcar asistencia (enroll#172). El hash
			// permite cruzar dos intentos del mismo token sin poder usarlo.
			\Convoca\Core\Logger::info(
				'Intento de check-in fallido: token inválido (huella ' . substr( md5( (string) $token ), 0, 8 ) . ')',
				'Enroll/Checkin',
				$monitor_id
			);
			return new \WP_REST_Response( array( 'error' => __( 'Invalid token', 'convoca-enroll' ) ), 404 );
		}

		$insc    = $posts[0];
		$insc_id = $insc->ID;
		$act_id  = (int) CPT_Inscripcion::get_meta( $insc_id, 'actividad_id' );

		// Check permission.
		if ( ! $this->check_permission_for_activity( $act_id ) ) {
			\Convoca\Core\Logger::info( "Intento de check-in fallido: Usuario sin permisos para actividad #$act_id", 'Enroll/Checkin', $monitor_id, array( 'inscripcion_id' => $insc_id ) );
			return new \WP_REST_Response( array( 'error' => __( 'No tienes permiso para realizar check-in en esta actividad.', 'convoca-enroll' ) ), 403 );
		}

		// Verify status is confirmed y registrar con las reglas compartidas (estado, ventana, hora
		// y usuario). Antes esta ruta se saltaba la ventana y no sellaba la hora.
		$resultado = Checkin::registrar( $insc_id, $monitor_id );

		if ( is_wp_error( $resultado ) ) {
			\Convoca\Core\Logger::info( 'Intento de check-in fallido: ' . $resultado->get_error_message(), 'Enroll/Checkin', $monitor_id, array( 'inscripcion_id' => $insc_id ) );

			return new \WP_REST_Response(
				array(
					'error'   => $resultado->get_error_code(),
					'message' => $resultado->get_error_message(),
				),
				409
			);
		}

		$affected = $resultado['ya_marcada'] ? 0 : 1;
		$error    = false;

		if ( $affected > 0 ) {
			\Convoca\Core\Logger::info( "Check-in exitoso vía QR por usuario #$monitor_id", 'Enroll/Checkin', $monitor_id, array( 'inscripcion_id' => $insc_id ) );
		} else {
			\Convoca\Core\Logger::info( "Escaneo de QR repetido por usuario #$monitor_id", 'Enroll/Checkin', $monitor_id, array( 'inscripcion_id' => $insc_id ) );
		}

		// Fetch user data.
		$nombre       = CPT_Inscripcion::get_meta( $insc_id, 'nombre' );
		$es_menor     = CPT_Inscripcion::get_meta( $insc_id, 'es_menor' ) === '1';
		$participante = $es_menor ? CPT_Inscripcion::get_meta( $insc_id, 'nombre_participante' ) : $nombre;

		return new \WP_REST_Response(
			array(
				'success'         => true,
				'nombre'          => $participante,
				'already_checked' => ( $affected === 0 ),
				'message'         => ( $affected === 0 ) ? __( 'Esta reserva ya había sido escaneada.', 'convoca-enroll' ) : __( 'Check-in realizado correctamente.', 'convoca-enroll' ),
			)
		);
	}

	/**
	 * Public endpoint to download ICS.
	 */
	public function download_ics( \WP_REST_Request $req ): void {
		$id    = (int) $req['id'];
		$token = sanitize_text_field( $req['token'] );

		// Check if ID is activity or inscription.
		$post = get_post( $id );
		if ( ! $post ) {
			wp_die( esc_html__( 'No encontrado.', 'convoca-enroll' ), '', 404 );
		}

		if ( $post->post_type === 'actividad' ) {
			// For activities, token must match a hash of the activity ID or just be public if preferred.
			// But let's use checkin_token of any inscription if they want it for THEIR activity.
			// Actually, let's just use the activity ID hash for public activities.
			$expected = hash_hmac( 'sha256', (string) $id, \Convoca\Core\Utils::get_persistent_salt() );
			// En tiempo constante: un `!==` sobre un HMAC deja medir por tiempos cuántos bytes
			// acierta quien prueba (enroll#171).
			if ( ! hash_equals( $expected, (string) $token ) ) {
				wp_die( esc_html__( 'Acceso denegado.', 'convoca-enroll' ), '', 403 );
			}
			$calendar = new Google_Calendar();
			$calendar->serve_ics( $id );
		} elseif ( $post->post_type === 'inscripcion' ) {
			// Validate checkin token.
			$stored_token = CPT_Inscripcion::get_meta( $id, 'checkin_token' );
			if ( ! $stored_token || ! hash_equals( $stored_token, $token ) ) {
				wp_die( esc_html__( 'Token de seguridad inválido.', 'convoca-enroll' ), '', 403 );
			}
			$calendar = new Google_Calendar();
			$calendar->serve_ics( $id, true );
		} else {
			wp_die( esc_html__( 'Tipo de post no válido.', 'convoca-enroll' ), '', 400 );
		}
	}


	/**
	 * Campos de la actividad que puede ver cualquiera.
	 *
	 * Lo que no está aquí no sale por la API pública: ni responsables, ni `dni_modo`, ni los ajustes
	 * de recordatorios o de Google. Es una lista blanca a propósito, para que una clave nueva no se
	 * publique por olvido.
	 */
	private const CAMPOS_PUBLICOS = array(
		'fecha_inicio',
		'fecha_fin',
		'horas_actividad',
		'plazas_totales',
		'plazas_disponibles',
		'precio_socio',
		'precio_socio_dia',
		'requiere_pago',
		'ubicacion',
		'actividad_externa',
	);

	/* ── Formatters ────────────────────────────── */

	/**
	 * Formato de una actividad para la API.
	 *
	 * @return array<string, mixed>
	 */
	private function fmt_activity( \WP_Post $p ): array {
		$salida = array(
			'id'        => $p->ID,
			'titulo'    => $p->post_title,
			'extracto'  => $p->post_excerpt,
			'permalink' => get_permalink( $p ),
		);

		// Lista blanca, no `+ $meta`: la meta de una actividad incluye los IDs de sus responsables y
		// los ajustes internos de recordatorios. Devolverla entera exponía quién gestiona cada
		// actividad a cualquiera, y cualquier clave nueva que se añada mañana saldría sola
		// (enroll#165).
		foreach ( self::CAMPOS_PUBLICOS as $clave ) {
			$salida[ $clave ] = CPT_Actividad::get_meta_value( $p->ID, $clave );
		}

		return $salida;
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	private function fmt_inscription( \WP_Post $p ): array {
		$m = fn( $k ) => CPT_Inscripcion::get_meta( $p->ID, $k );
		return array(
			'id'           => $p->ID,
			'nombre'       => $m( 'nombre' ),
			'email'        => $m( 'email' ),
			'telefono'     => $m( 'telefono' ),
			'es_socio'     => CPT_Inscripcion::es_socio( $p->ID ),
			'estado'       => $m( 'estado' ),
			'asistencia'   => $m( 'asistencia' ) ?: 'no_registrada',
			'actividad_id' => (int) $m( 'actividad_id' ),
			'actividad'    => get_the_title( (int) $m( 'actividad_id' ) ),
			'fecha'        => get_the_date( 'Y-m-d H:i', $p ),
		);
	}

	/**
	 * Search users for chips component.
	 */
	public function admin_search_users( \WP_REST_Request $req ): \WP_REST_Response {
		$term = sanitize_text_field( $req->get_param( 'term' ) ?? '' );
		if ( strlen( $term ) < 2 ) {
			return new \WP_REST_Response( array(), 200 );
		}

		// El correo y la búsqueda por correo son de administración. La ruta pide
		// `manage_inscripciones`, que un monitor de actividades tiene: devolverle la lista de correos del
		// equipo le permite enumerarlos probando términos, y no los necesita para nada (enroll#173).
		$es_admin = current_user_can( 'manage_options' );

		$columnas = $es_admin
			? array( 'display_name', 'user_email', 'user_login' )
			: array( 'display_name', 'user_login' );

		$users   = get_users(
			array(
				'role__in'       => array( 'administrator', 'editor', 'monitor_actividad', 'monitor' ),
				'search'         => '*' . $term . '*',
				'search_columns' => $columnas,
				'number'         => 20,
				'orderby'        => 'display_name',
				'order'          => 'ASC',
			)
		);
		$results = array();
		foreach ( $users as $u ) {
			$fila = array(
				'id'   => $u->ID,
				'name' => $u->display_name,
			);

			if ( $es_admin ) {
				$fila['email'] = $u->user_email;
			}

			$results[] = $fila;
		}
		return new \WP_REST_Response( $results, 200 );
	}
}
