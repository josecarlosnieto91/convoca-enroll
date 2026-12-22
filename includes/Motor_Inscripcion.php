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
 * Core enrollment engine — inscription, cancellation, waitlist promotion.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

use Convoca\Core\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Motor_Inscripcion {

	/**
	 * Stores the last PDF generation error message, if any.
	 *
	 * @var string|null
	 */
	public static ?string $last_pdf_error = null;

	/**
	 * Cuántas inscripciones de la lista de espera se miran en una pasada.
	 *
	 * No es un tope de negocio —las plazas mandan—, sino de trabajo: cargar la lista entera de una
	 * actividad con años de historia dentro de una transacción no aporta nada (enroll#179).
	 */
	private const LOTE_PROMOCION = 100;



	public function __construct() {
		// Nothing to hook — methods are called directly.
	}

	/**
	 * ¿Se puede inscribir todavía en esta actividad?
	 *
	 * Una sola regla, compartida por el motor y por la ficha: se inscribe hasta que
	 * empieza la actividad (`fecha_inicio`). Sin fecha, no se bloquea. Se pintaba el
	 * formulario en actividades ya terminadas, así que el visitante lo rellenaba entero
	 * para recibir «Esta actividad ya ha finalizado.».
	 *
	 * @param int $actividad_id ID de la actividad.
	 * @return bool
	 */
	public static function esta_abierta( int $actividad_id ): bool {
		// El plazo de inscripción manda sobre la fecha del evento: se puede anunciar una actividad
		// para enero y cerrar las inscripciones el 20 de diciembre.
		$limite = Actividades_Fuente::limite( $actividad_id );

		if ( '' !== $limite ) {
			$fin_plazo = Fechas::instante( $limite );

			if ( null !== $fin_plazo && $fin_plazo < time() ) {
				return false;
			}
		}

		$fecha_inicio = Actividades_Fuente::inicio( $actividad_id );

		if ( empty( $fecha_inicio ) ) {
			return true;
		}

		$inicio = Fechas::instante( (string) $fecha_inicio );

		return null === $inicio || $inicio >= time();
	}

	/**
	 * Estados en los que una inscripción OCUPA una plaza del cupo.
	 *
	 * Una sola regla para todo el plugin. Antes cada sitio decidía la suya: al inscribir se descontaba
	 * por 'pendiente' y 'pendiente_pago'; al cancelar se devolvía por 'confirmada', 'pendiente' y
	 * 'pendiente_pago'; y el panel de administración, al cambiar las plazas totales, recalculaba el
	 * cupo restando **solo** las 'confirmada'. Con dos reglas distintas para el mismo concepto, ampliar
	 * las plazas de una actividad llena devolvía al cupo plazas que ya estaban ocupadas por
	 * inscripciones pendientes (medido en la pasada 11 del gauntlet: 7 personas con plaza reservada en
	 * una actividad de 5 plazas).
	 *
	 * 'lista_espera' y 'cancelada' no ocupan plaza.
	 *
	 * @return string[]
	 */
	public static function estados_que_ocupan_plaza(): array {
		return Estados::ocupan_plaza();
	}

	/**
	 * Inscripciones de una actividad que coinciden con un dato del socio, con lectura CON BLOQUEO.
	 *
	 * Va por SQL directo a propósito. WordPress cachea el resultado de las consultas, así que pedir la
	 * misma consulta dos veces dentro de una petición devuelve **la primera respuesta**: si esa
	 * comprobación se hizo antes de abrir la transacción, la re-verificación de dentro lee un «no hay
	 * duplicados» ya viejo y no verifica nada. Medido en la pasada 11 del gauntlet: tres peticiones
	 * simultáneas con el mismo correo creaban tres inscripciones, daban tres códigos de reserva y
	 * consumían tres plazas del cupo de una sola persona.
	 *
	 * Con bloqueo, además, la segunda petición espera a que la primera confirme y ve su fila.
	 *
	 * @param int    $actividad_id        Actividad.
	 * @param string $campo               'email' o 'dni'.
	 * @param string $valor               Valor buscado.
	 * @param string $nombre_participante Nombre del menor, si la inscripción es de un menor.
	 * @return int[] Identificadores encontrados (sin las canceladas).
	 */
	private static function buscar_duplicados_con_bloqueo( int $actividad_id, string $campo, string $valor, string $nombre_participante = '' ): array {
		global $wpdb;

		if ( '' === $valor ) {
			return array();
		}

		$prefijo = CPT_Inscripcion::META_PREFIX;

		$sql = "SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} dato ON dato.post_id = p.ID AND dato.meta_key = %s
			INNER JOIN {$wpdb->postmeta} estado ON estado.post_id = p.ID AND estado.meta_key = %s
			INNER JOIN {$wpdb->postmeta} actividad ON actividad.post_id = p.ID AND actividad.meta_key = %s
			WHERE p.post_type = 'inscripcion' AND p.post_status = 'publish'
			  AND dato.meta_value = %s AND estado.meta_value NOT IN ('cancelada') AND actividad.meta_value = %d";

		$args = array( $prefijo . $campo, $prefijo . 'estado', $prefijo . 'actividad_id', $valor, $actividad_id );

		if ( '' !== $nombre_participante ) {
			$sql   .= " AND p.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s)";
			$args[] = $prefijo . 'nombre_participante';
			$args[] = $nombre_participante;
		}

		$sql .= ' LIMIT 5 FOR UPDATE';

		// La plantilla se compone aquí arriba; los valores van por prepare().
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );

		return array_map( 'intval', (array) $filas );
	}

	/**
	 * Create a new inscription.
	 *
	 * @param int   $actividad_id  Activity post ID.
	 * @param array $datos         { nombre, email, telefono, es_socio, notas }
	 * @return int|\WP_Error  Inscription post ID or error.
	 * @param array<string, mixed> $datos
	 */
	public static function inscribir( int $actividad_id, array $datos ): int|\WP_Error {
		// Sin límite de peticiones aquí a propósito. Lo pone el controlador público
		// (`Form_Inscripcion`, 5 por hora y por IP); en el motor frenaba también el alta manual del
		// mostrador, y tras cinco altas en una hora la recepción se quedaba bloqueada (enroll#167).
		// Un límite por IP no distingue a la persona del mostrador de un visitante anónimo.
		$actividad = get_post( $actividad_id );

		// El CPT propio y, además, las entradas que Core marca como evento: hay sitios que publican sus
		// actividades como entradas normales y hasta ahora el motor las rechazaba con «Actividad no
		// encontrada» aunque estuvieran anunciadas y abiertas (enroll#185).
		if ( ! $actividad instanceof \WP_Post || ! Actividades_Fuente::es_actividad( $actividad_id ) ) {
			return new \WP_Error( 'invalid_activity', __( 'Actividad no encontrada.', 'convoca-enroll' ) );
		}

		// Una entrada con evento pero sin la casilla de inscripción no admite altas, aunque llegue un
		// POST a mano: el formulario no se pinta, pero el endpoint es público.
		if ( ! Actividades_Fuente::admite_inscripcion( $actividad_id ) ) {
			return new \WP_Error( 'registration_closed', __( 'La inscripción a esta actividad está cerrada.', 'convoca-enroll' ) );
		}

		// Un borrador o una actividad privada no se puede inscribir por un POST directo (#116).
		if ( 'publish' !== $actividad->post_status ) {
			return new \WP_Error( 'invalid_activity', __( 'Actividad no disponible.', 'convoca-enroll' ) );
		}

		// Prevent enrollment in past activities.
		if ( ! self::esta_abierta( $actividad_id ) ) {
			return new \WP_Error( 'activity_ended', __( 'Esta actividad ya ha finalizado.', 'convoca-enroll' ) );
		}

		// Quién es el socio lo dice el contrato del núcleo, no una clase de otro plugin con su código de
		// reserva detrás: sin gestión de socios, el contrato contesta «nadie» y el camino es el mismo.
		$tipo_admin_solicitado = (string) ( $datos['tipo_inscripcion'] ?? 'general' );
		$is_member             = \Convoca\Core\Member_Identity::is_authenticated();
		$member_data           = $is_member ? \Convoca\Core\Member_Identity::current_member_data() : null;

		// El formulario ofrece inscribir a un menor o persona a cargo («Estoy inscribiendo a un menor o
		// persona a mi cargo» → `es_menor`), así que la sesión de socio no basta para decidir de quién es
		// la inscripción: hay que mirar qué dice el formulario. Antes, con la sesión abierta, TODA
		// inscripción se atribuía al socio —nombre, email, teléfono y DNI de su ficha— y el tipo se
		// forzaba a «socio», así que el camino de inscribir a un tercero no existía: el duplicado se
		// comprobaba contra el email del socio y la inscripción del menor se rechazaba con «Ya estás
		// inscrito/a en esta actividad». Issue #17.
		$es_tercero = ! empty( $datos['es_menor'] );

		// Y tampoco basta con «no es menor»: un socio puede inscribir a un acompañante adulto. Si el
		// correo o el nombre que llegan del formulario no son los de su ficha, es otra persona y mandan
		// los datos del formulario (issue #17). Sin esto, el acompañante quedaba registrado a nombre del
		// socio, con su correo y su DNI, y la plaza se le cobraba/atribuía a quien no iba.
		if ( $is_member && $member_data && ! $es_tercero ) {
			$email_form  = sanitize_email( (string) ( $datos['email'] ?? '' ) );
			$nombre_form = sanitize_text_field( (string) ( $datos['nombre'] ?? '' ) );

			$mismo_correo = '' === $email_form || 0 === strcasecmp( $email_form, (string) ( $member_data['email'] ?? '' ) );
			$mismo_nombre = '' === $nombre_form || 0 === strcasecmp( $nombre_form, (string) ( $member_data['name'] ?? '' ) );

			if ( ! $mismo_correo || ! $mismo_nombre ) {
				$es_tercero = true;
			}
		}

		if ( $is_member && $member_data && ! $es_tercero ) {
			$nombre                    = sanitize_text_field( $member_data['name'] );
			$email                     = sanitize_email( $member_data['email'] );
			$tel                       = sanitize_text_field( $member_data['phone'] );
			$dni                       = sanitize_text_field( $member_data['dni'] );
			$datos['tipo_inscripcion'] = 'socio';
			$datos['es_socio']         = true;
		} else {
			// Los datos del formulario, en los dos casos restantes: quien no ha iniciado sesión y el socio
			// que inscribe a un tercero. La tarifa es la de «socio de día»: quien se inscribe no es la
			// persona socia (para el socio inscribiéndose a sí mismo se entra por la rama de arriba).
			$nombre = sanitize_text_field( $datos['nombre'] ?? '' );
			$email  = sanitize_email( $datos['email'] ?? '' );
			$tel    = sanitize_text_field( $datos['telefono'] ?? '' );
			$dni    = strtoupper( str_replace( array( ' ', '-' ), '', sanitize_text_field( $datos['dni'] ?? '' ) ) );

			// Modo «no pedirlo»: no se guarda el documento (minimización de datos, issue #64).
			if ( 'no' === \Convoca\Enroll\Utils::dni_modo( $actividad_id ) ) {
				$dni = '';
			}

			if ( empty( $nombre ) ) {
				return new \WP_Error( 'missing_nombre', __( 'El nombre es obligatorio.', 'convoca-enroll' ) );
			}
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'invalid_email', __( 'El email no es válido.', 'convoca-enroll' ) );
			}

			// Validar que el dominio del email tenga registros MX/A, pero solo si el propio DNS
			// responde. Un fallo global de resolución (contenedor sin DNS, caída del resolutor)
			// no puede bloquear todas las inscripciones (enroll#88): se comprueba primero un
			// dominio de control y, si no resuelve, se degrada a la validación sintáctica.
			$arroba         = strrchr( $email, '@' );
			$domain         = false === $arroba ? '' : substr( $arroba, 1 );
			$dns_disponible = get_transient( 'convoca_enroll_dns_disponible' );
			if ( false === $dns_disponible ) {
				$control        = (string) apply_filters( 'convoca_enroll_dns_control', 'example.com' );
				$dns_disponible = checkdnsrr( $control, 'A' ) || checkdnsrr( $control, 'MX' );
				set_transient( 'convoca_enroll_dns_disponible', $dns_disponible ? 1 : 0, 300 );
			}

			$exigir_dominio = (bool) apply_filters( 'convoca_enroll_exigir_dominio_email', true, $domain, $email );
			if ( $exigir_dominio && $dns_disponible && ! checkdnsrr( $domain, 'MX' ) && ! checkdnsrr( $domain, 'A' ) ) {
				return new \WP_Error( 'invalid_email_domain', __( 'El dominio del email no es válido.', 'convoca-enroll' ) );
			}

			if ( ! empty( $dni ) && ! self::validar_dni( $dni ) ) {
				return new \WP_Error( 'invalid_dni', __( 'El DNI/NIE no es válido.', 'convoca-enroll' ) );
			}

			// Sin sesión de socio: en una actividad de pago la tarifa es la de «socio de día»; en una
			// gratuita no hay tarifa que aplicar y se guarda «invitado», para que las estadísticas de
			// socios no mezclen una visita con quien viene como socio de día.
			$meta_tarifa               = CPT_Actividad::get_meta( $actividad_id );
			$datos['tipo_inscripcion'] = empty( $meta_tarifa['requiere_pago'] ) ? 'invitado' : 'socio_dia';
			$datos['es_socio']         = false;
		}

		// Alta manual desde el panel: el tipo elegido manda, también «socio» (enroll#109).
		if ( ! empty( $datos['alta_admin'] ) && current_user_can( 'manage_inscripciones' ) ) {
			$tipo_admin                = $tipo_admin_solicitado;
			$tipos_admin               = array( 'socio', 'socio_dia', 'general' );
			$datos['tipo_inscripcion'] = in_array( $tipo_admin, $tipos_admin, true ) ? $tipo_admin : 'general';
			$datos['es_socio']         = 'socio' === $datos['tipo_inscripcion'];
		}

		// Validate RGDP consent.
		$rgpd = $datos['rgpd'] ?? '';
		if ( empty( $rgpd ) ) {
			return new \WP_Error( 'missing_rgpd', __( 'Debes aceptar la política de privacidad.', 'convoca-enroll' ) );
		}

		// Minor/dependent fields.
		$es_menor            = ! empty( $datos['es_menor'] );
		$nombre_participante = sanitize_text_field( $datos['nombre_participante'] ?? '' );
		$edad_participante   = (int) ( $datos['edad_participante'] ?? 0 );

		// Validate minor age is reasonable (0-17).
		if ( $es_menor && ( $edad_participante < 0 || $edad_participante > 17 ) ) {
			return new \WP_Error( 'invalid_edad', __( 'La edad del menor debe estar entre 0 y 17 años.', 'convoca-enroll' ) );
		}

		// Check global one-reservation-per-person rule.
		$settings      = get_option( 'convoca_enroll_settings', array() );
		$limite_activo = ! empty( $settings['limite_una_reserva'] );

		if ( $limite_activo && ! $es_menor ) {
			$limit_error = self::check_limite_reservas( $email, $actividad_id );
			if ( is_wp_error( $limit_error ) ) {
				return $limit_error;
			}
		}

		// Check duplicate in same activity.
		$dup_query = array(
			'post_type'      => 'inscripcion',
			'posts_per_page' => 1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
					'value' => $actividad_id,
				),
				array(
					'key'   => CPT_Inscripcion::META_PREFIX . 'email',
					'value' => $email,
				),
				array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'estado',
					'value'   => array( 'cancelada' ),
					'compare' => 'NOT IN',
				),
			),
		);

		// If registering a minor, also match participant name to avoid true duplicates.
		if ( $es_menor && ! empty( $nombre_participante ) ) {
			$dup_query['meta_query'][] = array(
				'key'   => CPT_Inscripcion::META_PREFIX . 'nombre_participante',
				'value' => $nombre_participante,
			);
		}

		$existing = get_posts( $dup_query );

		if ( ! empty( $existing ) ) {
			return new \WP_Error( 'duplicate', __( 'Ya estás inscrito/a en esta actividad.', 'convoca-enroll' ) );
		}

		// Check duplicate by DNI in same activity if enabled or by default.
		$bloquear_dni = $settings['bloquear_dni_duplicado'] ?? '1';
		$dni_query    = array();
		if ( $bloquear_dni === '1' && ! empty( $dni ) ) {
			$dni_query    = array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
						'value' => $actividad_id,
					),
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'dni',
						'value' => $dni,
					),
					array(
						'key'     => CPT_Inscripcion::META_PREFIX . 'estado',
						'value'   => array( 'cancelada' ),
						'compare' => 'NOT IN',
					),
				),
			);
			$existing_dni = get_posts( $dni_query );
			if ( ! empty( $existing_dni ) ) {
				return new \WP_Error( 'duplicate_dni', __( 'Ya existe una inscripción activa para este DNI en esta actividad.', 'convoca-enroll' ) );
			}
		}

		// Generate unique reservation code.
		$codigo_reserva = self::generar_codigo();

		// Start transaction for atomicity.
		global $wpdb;
		self::abrir_transaccion();

		// Serializar inscripciones concurrentes sobre la misma actividad: se bloquea la fila de la
		// actividad (FOR UPDATE) para que dos peticiones simultáneas del mismo email/DNI no pasen
		// las dos la re-verificación. El bloqueo se mantiene hasta COMMIT/ROLLBACK.
		$wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $actividad_id ) );

		// La re-verificación va por SQL directo CON BLOQUEO, no por get_posts(). Motivo medido
		// (pasada 11 del gauntlet): WordPress cachea el resultado de las consultas, así que la misma
		// consulta pedida dos veces en una petición devuelve la PRIMERA respuesta. La comprobación
		// previa —la de más arriba, fuera de la transacción— ya había dejado «no hay duplicados» en
		// la caché, de modo que aquí se volvía a leer ese «no hay duplicados» aunque otra petición
		// acabara de confirmar su fila: tres peticiones simultáneas con el mismo correo creaban tres
		// inscripciones, le mandaban tres códigos de reserva y le comían tres plazas del cupo.
		// Con lectura directa y bloqueo, la segunda petición espera al bloqueo y ve la fila ya
		// confirmada. Es el mismo patrón que usa el alta de socio, que sí aguanta la concurrencia.
		$duplicados = self::buscar_duplicados_con_bloqueo( $actividad_id, 'email', $email, $es_menor ? $nombre_participante : '' );
		if ( ! empty( $duplicados ) ) {
			self::cerrar_transaccion( false );
			return new \WP_Error( 'duplicate', __( 'Ya estás inscrito/a en esta actividad.', 'convoca-enroll' ) );
		}
		if ( $bloquear_dni === '1' && ! empty( $dni ) ) {
			$duplicados_dni = self::buscar_duplicados_con_bloqueo( $actividad_id, 'dni', $dni );
			if ( ! empty( $duplicados_dni ) ) {
				self::cerrar_transaccion( false );
				return new \WP_Error( 'duplicate_dni', __( 'Ya existe una inscripción activa para este DNI en esta actividad.', 'convoca-enroll' ) );
			}
		}

		try {
			// Create inscription post FIRST to get an ID.
			$title_name = $es_menor && $nombre_participante ? $nombre_participante : $nombre;
			$post_id    = wp_insert_post(
				array(
					'post_type'   => 'inscripcion',
					'post_title'  => $title_name . ' — ' . $actividad->post_title,
					'post_status' => 'publish',
				)
			);

			if ( ! $post_id ) {
				self::cerrar_transaccion( false );
				return new \WP_Error( 'insert_failed', __( 'No se pudo crear la inscripción.', 'convoca-enroll' ) );
			}

			if ( ! self::registrar_codigo( $codigo_reserva, (int) $post_id ) ) {
				self::cerrar_transaccion( false );
				return new \WP_Error( 'code_failed', __( 'No se pudo reservar el código de inscripción. Inténtalo de nuevo.', 'convoca-enroll' ) );
			}

			$estado = $datos['estado_forzado'] ?? null;

			// La actividad se lee SIEMPRE, fuera del if: el estado final también depende de ella
			// (antes, con estado_forzado la variable quedaba sin definir y PHP 8 avisaba).
			$meta_actividad = CPT_Actividad::get_meta( $actividad_id );

			// Check capacity atomically - only for states that consume a spot.
			$estados_que_consumen_plaza = self::estados_que_ocupan_plaza();

			// Bandera de plaza: al confirmar solo se descuenta si el alta NO la consumió. El estado
			// no basta: una `pendiente` del formulario público sí ocupa, y una `pendiente` forzada
			// desde el panel no (auditoría 2026-12, enroll#154).
			$plaza_consumida = '0';
			$por_plazas      = false;

			if ( empty( $datos['estado_forzado'] ) || in_array( $datos['estado_forzado'], $estados_que_consumen_plaza, true ) ) {
				// Con la actividad traspasada, la plaza la decide la tabla y se reserva al final, cuando la
				// ficha ya tiene sus datos (y su socio). Sin traspasar, contador de siempre: preguntar a la
				// primitiva sin aforo fijado mandaría a lista de espera las actividades ilimitadas.
				if ( Plazas_Enroll::inicializada( $actividad_id ) ) {
					$por_plazas = true;
				} elseif ( ! empty( $meta_actividad['sin_limite'] ) ) {
					// Sin tope: no hay contador que descontar ni cola que abrir. Es el «aforo 0 =
					// sin límite» de la primitiva (core#142), aplicado a las entradas con evento.
					$plaza_consumida = '0';
				} else {
					$plazas_disponibles = (int) ( $meta_actividad['plazas_disponibles'] ?? 0 );

					if ( $plazas_disponibles <= 0 ) {
						$estado = 'lista_espera';
					} else {
						// Atomically decrement plazas for states that consume a spot.
						$affected = $wpdb->query(
							$wpdb->prepare(
								"UPDATE {$wpdb->postmeta}
                         SET meta_value = CAST(meta_value AS SIGNED) - 1
                         WHERE post_id = %d AND meta_key = %s
                         AND CAST(meta_value AS SIGNED) > 0",
								$actividad_id,
								CPT_Actividad::META_PREFIX . 'plazas_disponibles'
							)
						);

						if ( ! $affected ) {
							self::cerrar_transaccion( false );
							return new \WP_Error( 'no_slots', __( 'No hay plazas disponibles.', 'convoca-enroll' ) );
						}

						$plaza_consumida = '1';
					}
				}
			}

			// Regla única: sin plaza, lista de espera; con pago, pendiente de pago; gratuita, confirmada
			// desde ya. Antes toda inscripción nacía 'pendiente' y no había ningún camino que la
			// confirmara: se quedaba sin recordatorios, sin QR y el check-in la rechazaba.
			if ( ! $estado ) {
				if ( ! empty( $meta_actividad['requiere_pago'] ?? false ) ) {
					$estado = 'pendiente_pago';
				} else {
					$estado = 'confirmada';
				}
			}

			// Cuenta de la persona: por correo (fiable también en altas de mostrador) o la sesión si coincide (#100).
			$usuario      = get_user_by( 'email', $email );
			$user_id      = $usuario ? (int) $usuario->ID : 0;
			$sesion       = wp_get_current_user();
			$email_sesion = isset( $sesion->user_email ) ? (string) $sesion->user_email : '';
			if ( ! $user_id && '' !== $email_sesion && strtolower( $email_sesion ) === strtolower( $email ) ) {
				$user_id = (int) $sesion->ID;
			}

			// Save meta.
			$meta = array(
				'actividad_id'             => $actividad_id,
				'nombre'                   => $nombre,
				'email'                    => $email,
				'telefono'                 => $tel,
				'dni'                      => $dni,
				'whatsapp'                 => sanitize_text_field( $datos['whatsapp'] ?? 'si' ),
				'es_socio'                 => $datos['es_socio'] ? '1' : '0',
				'tipo_inscripcion'         => $datos['tipo_inscripcion'],
				'estado'                   => $estado,
				'asistencia'               => 'no_registrada',
				'notas'                    => sanitize_textarea_field( $datos['notas'] ?? '' ),
				'consentimiento_timestamp' => current_time( 'mysql' ),
				'consentimiento_version'   => $settings['rgpd_version'] ?? '1.0',
				'codigo_reserva'           => $codigo_reserva,
				'user_id'                  => $user_id,
				'es_menor'                 => $es_menor ? '1' : '0',
				'nombre_participante'      => $nombre_participante,
				'edad_participante'        => $edad_participante,
				'nombre_responsable'       => $es_menor ? $nombre : '',
				'checkin_token'            => self::generar_token_unico(),
				'plaza_consumida'          => $plaza_consumida,
				'pendiente_desde'          => (string) time(),
			);

			foreach ( $meta as $key => $val ) {
				CPT_Inscripcion::update_meta( $post_id, $key, $val );
			}

			// Las metas ya existen: ahora sí se puede resolver la ficha por correo (#101).
			CPT_Inscripcion::vincular_miembro( (int) $post_id, $email );

			if ( $por_plazas ) {
				$reserva = Plazas_Enroll::reservar_para( (int) $post_id );

				if ( is_wp_error( $reserva ) ) {
					self::cerrar_transaccion( false );
					return $reserva;
				}

				if ( Plazas_Enroll::en_espera( (int) $reserva ) ) {
					$estado          = 'lista_espera';
					$plaza_consumida = '0';
					CPT_Inscripcion::update_meta( (int) $post_id, 'estado', $estado );
					CPT_Inscripcion::update_meta( (int) $post_id, 'plaza_consumida', $plaza_consumida );
				} else {
					$plaza_consumida = '1';
					CPT_Inscripcion::update_meta( (int) $post_id, 'plaza_consumida', $plaza_consumida );

					if ( in_array( $estado, $estados_que_consumen_plaza, true ) ) {
						Plazas_Enroll::confirmar_de( (int) $post_id );
					}
				}

				Plazas_Enroll::espejo( $actividad_id, Plazas_Enroll::aforo_de( $actividad_id ) );
			}

			self::cerrar_transaccion( true );

			// Fire hooks.
			\Convoca\Core\Utils::do_action( 'convoca_enroll_inscripcion_nueva', 'convoca_inscripcion_nueva', $post_id, $actividad_id, $estado );

			return $post_id;
		} catch ( \Throwable $e ) {
			self::cerrar_transaccion( false );
			\Convoca\Core\Logger::error( 'Transaction failed in inscribir: ' . $e->getMessage(), 'Enroll/Motor' );
			return new \WP_Error( 'inscription_failed', __( 'Error al procesar la inscripción.', 'convoca-enroll' ) );
		}
	}

	/**
	 * Cancel an inscription and promote waitlist.
	 *
	 * @param int    $inscripcion_id Inscription post ID.
	 * @param string $nota           Optional note stored on the inscription.
	 * @param bool   $force          Bypass the cancellation window (D9).
	 * @param bool   $contar_tardia  Whether a late cancellation increments the counter (D9).
	 * @return bool|\WP_Error
	 */
	public static function cancelar( int $inscripcion_id, string $nota = '', bool $force = false, bool $contar_tardia = true ): bool|\WP_Error {

		$post = get_post( $inscripcion_id );
		if ( ! $post || $post->post_type !== 'inscripcion' ) {
			return new \WP_Error( 'not_found', __( 'Inscripción no encontrada.', 'convoca-enroll' ) );
		}

		// Un cerrojo por inscripción: dos cancelaciones simultáneas de la misma fila no pueden
		// promover dos personas para una sola plaza (issue #98).
		$lock_key = 'convoca_enroll_cancel_' . $inscripcion_id;
		if ( ! \Convoca\Core\Utils::acquire_lock( $lock_key, 30 ) ) {
			return new \WP_Error( 'cancel_busy', __( 'Ya hay una cancelación en curso para esta inscripción.', 'convoca-enroll' ) );
		}

		try {
			$estado_actual = CPT_Inscripcion::get_meta( $inscripcion_id, 'estado' );
			if ( $estado_actual === 'cancelada' ) {
				return true; // Already cancelled.
			}

			$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );

			// D9: ventana de cancelación configurable (convoca_enroll_settings.cancel_window_hours).
			$settings     = get_option( 'convoca_enroll_settings', array() );
			$window_hours = absint( $settings['cancel_window_hours'] ?? 24 );
			$fecha_inicio = (string) get_post_meta( $actividad_id, '_convoca_fecha_inicio', true );
			$now          = time();
			$privilegiado = $force || current_user_can( 'manage_options' ) || current_user_can( 'convoca_manage_enroll' );

			$ventana = self::validar_ventana_cancelacion( $fecha_inicio, $window_hours, $now, $privilegiado );
			if ( is_wp_error( $ventana ) ) {
				return $ventana;
			}

			// ¿La cancelación ocurre dentro de la ventana (cancelación tardía)?
			$es_tardia = self::es_cancelacion_tardia( $fecha_inicio, $window_hours, $now );

			$asistencia_previa = (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'asistencia' );

			// Use transaction for atomicity.
			global $wpdb;
			self::abrir_transaccion();

			try {
				// E2E-10: liberar la plaza para CUALQUIER estado que la consumió al
				// inscribirse ('confirmada', 'pendiente', 'pendiente_pago' — todos
				// decrementan plazas_disponibles en inscribir()). Antes solo
				// 'confirmada' liberaba, así que cancelar una 'pendiente' dejaba la
				// plaza ocupada para siempre.
				$estados_que_consumen_plaza = self::estados_que_ocupan_plaza();
				if ( in_array( $estado_actual, $estados_que_consumen_plaza, true ) ) {
					$promovido_id = self::promote_waitlist( $actividad_id );

					// If nobody was promoted from waitlist, we officially have +1 capacity.
					if ( ! $promovido_id ) {
						$affected = $wpdb->query(
							$wpdb->prepare(
								"UPDATE {$wpdb->postmeta}
                        SET meta_value = CAST(meta_value AS SIGNED) + 1
                        WHERE post_id = %d AND meta_key = %s",
								$actividad_id,
								CPT_Actividad::META_PREFIX . 'plazas_disponibles'
							)
						);
					}
				}

				// Update state.
				CPT_Inscripcion::update_meta( $inscripcion_id, 'estado', 'cancelada' );

				// Una cancelada no puede seguir contando como asistente en el informe ni en las horas
				// de voluntariado (enroll#77). Se limpia también el rastro horario y quién lo marcó.
				CPT_Inscripcion::update_meta( $inscripcion_id, 'asistencia', 'no_registrada' );
				delete_post_meta( $inscripcion_id, '_convoca_checkin_hora' );
				delete_post_meta( $inscripcion_id, '_convoca_checkin_by' );

				// IMPORTANT: Invalidate QR token on cancellation for security.
				CPT_Inscripcion::update_meta( $inscripcion_id, 'checkin_token', '' );

				if ( $nota ) {
					CPT_Inscripcion::update_meta( $inscripcion_id, 'notas', $nota );
				}

				// D9: contador de cancelaciones tardías por persona (avisa al admin al llegar a 3/año).
				if ( $es_tardia && $contar_tardia ) {
					self::registrar_cancelacion_tardia( $inscripcion_id, $now );
				}

				self::cerrar_transaccion( true );

				// El aviso de asistencia va DESPUÉS del commit: el libro de horas abre su propia
				// transacción y una anidada confirmaría la de fuera antes de tiempo.
				if ( 'no_registrada' !== $asistencia_previa ) {
					\Convoca\Core\Utils::do_action( 'convoca_enroll_asistencia_cambiada', 'convoca_asistencia_cambiada', $inscripcion_id, 'no_registrada' );
				}

				\Convoca\Core\Utils::do_action( 'convoca_enroll_inscripcion_cancelada', 'convoca_inscripcion_cancelada', $inscripcion_id, $actividad_id );

				return true;
			} catch ( \Throwable $e ) {
				self::cerrar_transaccion( false );
				\Convoca\Core\Logger::error( 'Transaction failed in cancelar: ' . $e->getMessage(), 'Enroll/Motor', $inscripcion_id );
				return new \WP_Error( 'cancel_failed', __( 'Error al cancelar la inscripción.', 'convoca-enroll' ) );
			}
		} finally {
			\Convoca\Core\Utils::release_lock( $lock_key );
		}
	}

	/**
	 * ¿La cancelación ocurre dentro de la ventana configurada (cancelación tardía)?
	 *
	 * @param string $fecha_inicio Fecha/hora de inicio de la actividad.
	 * @param int    $window_hours Ventana en horas.
	 * @param int    $now          Timestamp actual.
	 * @return bool
	 */
	public static function es_cancelacion_tardia( string $fecha_inicio, int $window_hours, int $now ): bool {
		if ( empty( $fecha_inicio ) ) {
			return false;
		}

		$start_ts = Fechas::instante( $fecha_inicio );
		if ( null === $start_ts ) {
			return false;
		}

		return ( $start_ts - $now ) < ( $window_hours * HOUR_IN_SECONDS );
	}

	/**
	 * Valida si una cancelación está permitida según la ventana configurada (D9).
	 *
	 * @param string $fecha_inicio Fecha/hora de inicio de la actividad.
	 * @param int    $window_hours Ventana en horas.
	 * @param int    $now          Timestamp actual.
	 * @param bool   $privilegiado True si el llamante es admin o se fuerza la cancelación.
	 * @return true|\WP_Error
	 */
	public static function validar_ventana_cancelacion( string $fecha_inicio, int $window_hours, int $now, bool $privilegiado ): true|\WP_Error {
		if ( $privilegiado || ! self::es_cancelacion_tardia( $fecha_inicio, $window_hours, $now ) ) {
			return true;
		}

		return new \WP_Error(
			'cancel_window_closed',
			sprintf(
				/* translators: %d: horas mínimas de antelación */
				__( 'No se puede cancelar a menos de %d horas del inicio. Contacta con la organización.', 'convoca-enroll' ),
				$window_hours
			)
		);
	}

	/**
	 * Registra una cancelación tardía para la persona y avisa al admin al llegar a 3 en el año natural.
	 *
	 * @param int $inscripcion_id Inscription post ID.
	 * @param int $now            Timestamp actual.
	 * @return int Número de cancelaciones tardías acumuladas este año.
	 */
	public static function registrar_cancelacion_tardia( int $inscripcion_id, int $now ): int {
		$year   = gmdate( 'Y', $now );
		$key    = '_convoca_late_cancellations_' . $year;
		$anchor = (int) get_post_meta( $inscripcion_id, '_convoca_member_id', true );
		$target = $anchor ? $anchor : $inscripcion_id;

		$count = (int) get_post_meta( $target, $key, true );
		++$count;
		update_post_meta( $target, $key, $count );

		if ( $count >= 3 ) {
			self::notificar_admin_cancelaciones_tardias( $inscripcion_id, $count );
		}

		return $count;
	}

	/**
	 * Avisa por email al administrador cuando una persona acumula cancelaciones tardías.
	 *
	 * @param int $inscripcion_id Inscription post ID.
	 * @param int $count          Número de cancelaciones tardías acumuladas.
	 */
	private static function notificar_admin_cancelaciones_tardias( int $inscripcion_id, int $count ): void {
		$settings    = get_option( 'convoca_enroll_settings', array() );
		$admin_email = ! empty( $settings['admin_email'] ) ? $settings['admin_email'] : get_option( 'admin_email' );
		$admin_email = apply_filters( 'convoca_enroll_late_cancel_admin_email', $admin_email, $inscripcion_id, $count );

		if ( empty( $admin_email ) || ! is_email( $admin_email ) ) {
			return;
		}

		$nombre = CPT_Inscripcion::get_meta( $inscripcion_id, 'nombre' );
		$email  = CPT_Inscripcion::get_meta( $inscripcion_id, 'email' );

		/* translators: %1$s: nombre, %2$d: número de cancelaciones tardías */
		$subject = sprintf( __( 'Aviso: %1$s acumula %2$d cancelaciones tardías este año', 'convoca-enroll' ), $nombre, $count );

		$body = sprintf(
			/* translators: %1$s: nombre, %2$s: email, %3$d: número de cancelaciones tardías */
			__( 'La persona %1$s (%2$s) ha acumulado %3$d cancelaciones tardías en el año natural. Revisa su historial de inscripciones.', 'convoca-enroll' ),
			$nombre,
			$email,
			$count
		);

		// Sale con la identidad de Convoca. Sin copia: el destinatario ya es la asociación (issue convoca-core#6).
		\Convoca\Core\Mailer::send(
			$admin_email,
			$subject,
			$body,
			array(
				'plugin'   => 'convoca-enroll',
				'template' => 'cancelaciones_tardias_admin',
				'copy'     => false,
			)
		);
	}

	/**
	 * Manually confirm a pending inscription.
	 */
	public static function confirmar( int $inscripcion_id, bool $pago_verificado = false ): bool|\WP_Error {
		// Cerrojo por inscripción, no por actividad: dos clics en el mismo botón (o el aviso del
		// banco y el clic a la vez) leían los dos `pendiente`, los dos pasaban la comprobación y
		// los dos descontaban aforo. El `> 0` del UPDATE solo protege la última plaza
		// (enroll#158).
		$clave = 'enroll_confirmar_' . $inscripcion_id;
		$dueno = \Convoca\Core\Utils::acquire_lock( $clave, 15 );

		if ( false === $dueno ) {
			return new \WP_Error( 'busy', __( 'La inscripción se está confirmando ahora mismo. Inténtalo en unos segundos.', 'convoca-enroll' ) );
		}

		try {
			return self::confirmar_con_cerrojo( $inscripcion_id, $pago_verificado );
		} finally {
			\Convoca\Core\Utils::release_lock( $clave, (string) $dueno );
		}
	}

	/**
	 * Confirma con el cerrojo ya tomado.
	 *
	 * @param int  $inscripcion_id Inscripción.
	 * @param bool $pago_verificado Si el cobro está comprobado.
	 * @return bool|\WP_Error
	 */
	private static function confirmar_con_cerrojo( int $inscripcion_id, bool $pago_verificado ): bool|\WP_Error {
		$estado_actual = CPT_Inscripcion::get_meta( $inscripcion_id, 'estado' );
		if ( $estado_actual === 'confirmada' ) {
			return true;
		}

		if ( ! in_array( $estado_actual, array( 'pendiente', 'lista_espera', 'pendiente_pago' ), true ) ) {
			return new \WP_Error( 'invalid_state', __( 'Solo se pueden confirmar inscripciones pendientes o en lista de espera.', 'convoca-enroll' ) );
		}

		$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );
		$meta_act     = CPT_Actividad::get_meta( $actividad_id );

		// Una inscripción de una actividad de pago no se confirma por la cara, venga de
		// `pendiente_pago` o de `lista_espera`: solo el cobro, que ya lo ha comprobado, pasa
		// `$pago_verificado`. Antes la lista de espera se colaba y regalaba la plaza.
		if ( ! $pago_verificado && ( 'pendiente_pago' === $estado_actual || ! empty( $meta_act['requiere_pago'] ) ) ) {
			return new \WP_Error( 'payment_required', __( 'Esta actividad requiere pago: no se puede confirmar sin cobro.', 'convoca-enroll' ) );
		}

		// Use transaction for atomicity.
		global $wpdb;
		self::abrir_transaccion();

		try {
			// Se descuenta si el estado de origen NO ocupaba plaza (lista de espera, cancelada,
			// pendiente de validar): al confirmar, esa plaza se ocupa por primera vez. Antes solo
			// se miraba 'lista_espera', así que una `pendiente` dada de alta desde el panel se
			// confirmaba sin descontar aforo y el curso se sobrevendía (auditoría 2026-12,
			// enroll#154).
			$plaza_consumida = (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'plaza_consumida' );

			if ( Estados::descuenta_al_confirmar( $plaza_consumida, $estado_actual ) ) {
				$affected = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->postmeta}
				SET meta_value = CAST(meta_value AS SIGNED) - 1
				WHERE post_id = %d AND meta_key = %s AND CAST(meta_value AS SIGNED) > 0",
						$actividad_id,
						CPT_Actividad::META_PREFIX . 'plazas_disponibles'
					)
				);

				if ( ! $affected ) {
					self::cerrar_transaccion( false );
					return new \WP_Error( 'no_slots', __( 'No hay plazas disponibles para confirmar esta inscripción.', 'convoca-enroll' ) );
				}
			}

			// Generar o regenerar token único de check-in.
			$token = CPT_Inscripcion::get_meta( $inscripcion_id, 'checkin_token' );
			if ( empty( $token ) ) {
				$token = wp_generate_password( 32, false );
				CPT_Inscripcion::update_meta( $inscripcion_id, 'checkin_token', $token );
			}

			CPT_Inscripcion::update_meta( $inscripcion_id, 'estado', 'confirmada' );

			self::cerrar_transaccion( true );

			\Convoca\Core\Utils::do_action( 'convoca_enroll_inscripcion_confirmada', 'convoca_inscripcion_confirmada', $inscripcion_id, $actividad_id );

			return true;
		} catch ( \Throwable $e ) {
			self::cerrar_transaccion( false );
			\Convoca\Core\Logger::error( 'Transaction failed in confirmar: ' . $e->getMessage(), 'Enroll/Motor', $inscripcion_id );
			return new \WP_Error( 'confirm_failed', __( 'Error al confirmar la inscripción.', 'convoca-enroll' ) );
		}
	}

	/**
	 * Promueve la primera inscripción de la lista de espera al estado que toque.
	 *
	 * NO avisa: el correo sale fuera de la transacción, cuando el COMMIT ya ha pasado. Antes se
	 * enviaba dentro y, si el COMMIT fallaba, el socio recibía el aviso de una plaza que no existía.
	 *
	 * @param int $actividad_id Actividad.
	 * @return int ID de la inscripción promovida, o 0.
	 */
	/**
	 * Transacciones abiertas por este proceso.
	 *
	 * MySQL no anida: un `START TRANSACTION` dentro de otra confirma la de fuera y se pierde el
	 * ROLLBACK. El libro de horas abre la suya, así que confirmar desde un check-in dejaba la
	 * transacción exterior cerrada sin que nadie lo supiera (enroll#160).
	 *
	 * @var int
	 */
	private static int $transaccion_abierta = 0;

	/**
	 * Pagos de promoción que esperan a que la transacción cierre.
	 *
	 * Crear el pago dentro de la transacción dejaba un cobro en la pasarela si luego se revertía
	 * (enroll#163). Se apuntan aquí y se crean cuando el COMMIT ya ha pasado.
	 *
	 * @var array<int, array{0:int, 1:int, 2:string}>
	 */
	private static array $pagos_pendientes = array();

	/**
	 * Avisos de promoción que esperan a que la transacción cierre.
	 *
	 * Lanzar el gancho dentro de la transacción construía el correo antes de crear el pago
	 * (sin enlace de pago) y avisaba de promociones que luego revertían (H-018). Se apuntan aquí
	 * y se disparan cuando el COMMIT ya ha pasado y el pago existe.
	 *
	 * @var array<int, array{0:int, 1:int}>
	 */
	private static array $avisos_promocion = array();

	/**
	 * Abre una transacción si no hay otra en curso.
	 *
	 * @return void
	 */
	private static function abrir_transaccion(): void {
		global $wpdb;

		if ( 0 === self::$transaccion_abierta ) {
			$wpdb->query( 'START TRANSACTION' );
		}

		++self::$transaccion_abierta;
	}

	/**
	 * Cierra la transacción de este nivel.
	 *
	 * Solo la última decide: si queda una abierta por fuera, no se confirma ni se revierte nada.
	 *
	 * @param bool $confirmar True para COMMIT, false para ROLLBACK.
	 * @return void
	 */
	private static function cerrar_transaccion( bool $confirmar ): void {
		global $wpdb;

		if ( self::$transaccion_abierta <= 0 ) {
			// Un cierre sin apertura no manda SQL: un COMMIT suelto confirmaría una transacción que
			// este código no abrió.
			return;
		}

		--self::$transaccion_abierta;

		if ( 0 === self::$transaccion_abierta ) {
			try {
				$wpdb->query( $confirmar ? 'COMMIT' : 'ROLLBACK' );
			} catch ( \Throwable $e ) {
				self::$pagos_pendientes  = array();
				self::$avisos_promocion  = array();
				throw $e;
			}

			if ( $confirmar ) {
				self::cobrar_promociones_pendientes();
				self::avisar_promociones_pendientes();
			} else {
				// Revertido: no se crea ningún cobro en la pasarela ni se avisa de la promoción.
				self::$pagos_pendientes = array();
				self::$avisos_promocion = array();
			}
		}
	}

	/**
	 * Dispara los avisos de promoción que esperaban al cierre de la transacción.
	 *
	 * @return void
	 */
	private static function avisar_promociones_pendientes(): void {
		if ( empty( self::$avisos_promocion ) ) {
			return;
		}

		$avisos                = self::$avisos_promocion;
		self::$avisos_promocion = array();

		foreach ( $avisos as $aviso ) {
			\Convoca\Core\Utils::do_action( 'convoca_enroll_inscripcion_promovida', 'convoca_inscripcion_promovida', (int) $aviso[0], (int) $aviso[1] );
		}
	}

	/**
	 * Crea los pagos de promoción que esperaban al COMMIT.
	 *
	 * @return void
	 */
	public static function cobrar_promociones_pendientes(): void {
		if ( empty( self::$pagos_pendientes ) ) {
			return;
		}

		$pendientes             = self::$pagos_pendientes;
		self::$pagos_pendientes = array();

		foreach ( $pendientes as $pago ) {
			Promocion_Pago::crear( $pago[0], $pago[1], $pago[2] );
		}
	}

	/**
	 * Promueve de la lista de espera hasta cubrir los huecos indicados.
	 *
	 * Lo usa ampliar plazas: las plazas nuevas no pueden quedarse libres mientras hay gente esperando.
	 *
	 * @param int $actividad_id Actividad.
	 * @param int $huecos       Plazas libres que se pueden cubrir.
	 * @return int Promovidos.
	 */
	public static function promover_hasta_cubrir( int $actividad_id, int $huecos ): int {
		$promovidos = 0;
		while ( $promovidos < $huecos && self::promote_waitlist( $actividad_id ) > 0 ) {
			++$promovidos;
		}

		// Fuera de una transacción no hay COMMIT que esperar: se cobra y se avisa aquí mismo.
		if ( 0 === self::$transaccion_abierta ) {
			self::cobrar_promociones_pendientes();
			self::avisar_promociones_pendientes();
		}

		return $promovidos;
	}

	private static function promote_waitlist( int $actividad_id ): int {
		// `-1` traía la lista de espera **entera** de la actividad, y con ella toda su historia. En una
		// pasada no tiene sentido promover más que un lote: el resto sigue en espera y entra en la
		// siguiente (enroll#179).
		$waitlist = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => self::LOTE_PROMOCION,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'actividad_id',
						'value' => $actividad_id,
					),
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'estado',
						'value' => 'lista_espera',
					),
				),
			)
		);

		if ( ! empty( $waitlist ) ) {
			// D8: prioridad de socio (es_socio DESC) y, dentro del mismo grupo,
			// por orden de inscripción (post_date ASC).
			$waitlist = self::sort_waitlist( $waitlist );

			foreach ( $waitlist as $promoted ) {
				if ( self::promover_inscripcion( (int) $promoted->ID, $actividad_id ) ) {
					return (int) $promoted->ID;
				}
			}
		}

		return 0;
	}

	/**
	 * Saca una inscripción de la lista de espera y la deja con plaza.
	 *
	 * Atómico: solo cambia el estado si sigue en `lista_espera`, así dos procesos no suben a la misma
	 * persona. Lo usan la promoción de `enroll` y la de Core cuando la plaza la lleva la tabla
	 * (`convoca_plaza_promovida`): Core mueve la plaza, pero el estado de la inscripción y el aviso a la
	 * persona son de este plugin.
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @param int $actividad_id   Actividad.
	 * @return bool True si se promovió ahora.
	 */
	public static function promover_inscripcion( int $inscripcion_id, int $actividad_id ): bool {
		global $wpdb;

		$nuevo_estado = Promocion_Pago::estado_de_promocion( $inscripcion_id, $actividad_id );

		$affected = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s AND meta_value = 'lista_espera'", $nuevo_estado, $inscripcion_id, CPT_Inscripcion::META_PREFIX . 'estado' ) );

		if ( $affected <= 0 ) {
			return false;
		}

		CPT_Inscripcion::update_meta( $inscripcion_id, 'pagado', 0 ); // Reset payment just in case.

		// El plazo de caducidad corre desde que empieza a esperar, no desde el alta: un promovido
		// desde la lista de espera puede llevar semanas apuntado y, si no se sella aquí, la
		// siguiente pasada horaria lo cierra en cascada (H-017).
		if ( in_array( $nuevo_estado, array( 'pendiente', 'pendiente_pago' ), true ) ) {
			CPT_Inscripcion::update_meta( $inscripcion_id, 'pendiente_desde', (string) time() );
		}

		// Promover deja la plaza en `reservada` con caducidad de un día. Si la promoción no espera pago,
		// la inscripción queda confirmada y la plaza tiene que quedar igual: si no, el barrido de
		// caducadas liberaría dentro de 24 h una plaza que el plugin ya daba por confirmada.
		if ( 'confirmada' === $nuevo_estado ) {
			Plazas_Enroll::confirmar_de( $inscripcion_id );
		}

		// El pago se crea al cerrar la transacción, no aquí: si se revertía, quedaba un
		// cobro en la pasarela sin promoción (enroll#163).
		self::$pagos_pendientes[] = array( $inscripcion_id, $actividad_id, $nuevo_estado );
		self::$avisos_promocion[] = array( $inscripcion_id, $actividad_id );

		// Quien llama fuera de una transacción (p. ej. Core) no tiene COMMIT que esperar.
		if ( 0 === self::$transaccion_abierta ) {
			self::cobrar_promociones_pendientes();
			self::avisar_promociones_pendientes();
		}

		return true;
	}

	/**
	 * Ordena la lista de espera: socios activos primero (es_socio DESC) y, dentro
	 * del mismo grupo, por orden de inscripción (post_date ASC).
	 *
	 * @param \WP_Post[] $waitlist Lista de inscripciones en lista_espera.
	 * @return \WP_Post[]
	 */
	public static function sort_waitlist( array $waitlist ): array {
		// La condición de socio se calculaba **dentro del comparador**: `usort` lo llama O(n log n)
		// veces y cada llamada resolvía la ficha del socio y su cuota. Con 200 en espera eran más de
		// mil consultas para ordenar una lista, y encima dentro de una transacción abierta
		// (enroll#179). Se resuelve una vez por inscripción.
		$prioridad = array();

		foreach ( $waitlist as $inscripcion ) {
			$prioridad[ (int) $inscripcion->ID ] = self::es_socio_activo( (int) $inscripcion->ID ) ? 1 : 0;
		}

		usort(
			$waitlist,
			static function ( $a, $b ) use ( $prioridad ): int {
				$socio_a = $prioridad[ (int) $a->ID ] ?? 0;
				$socio_b = $prioridad[ (int) $b->ID ] ?? 0;

				if ( $socio_a === $socio_b ) {
					return strcmp( (string) $a->post_date, (string) $b->post_date );
				}

				return $socio_b - $socio_a;
			}
		);

		return $waitlist;
	}

	/**
	 * ¿Es la inscripción de un socio con prioridad (cuota al día)?
	 *
	 * @param int $inscripcion_id Inscription post ID.
	 * @return bool
	 */
	public static function es_socio_activo( int $inscripcion_id ): bool {
		$es_socio = CPT_Inscripcion::get_meta( $inscripcion_id, 'es_socio' );
		if ( '1' !== (string) $es_socio ) {
			return false;
		}

		// El resto lo decide quien gestiona los socios —resolver la ficha y mirar el estado de la cuota—,
		// y por defecto se concede: sin gestión de socios no hay cuota que verificar y `es_socio = 1` ya
		// daba prioridad. Era un `class_exists( '\Convoca\Members\Process_Member' )` con la lógica dentro;
		// ahora es un contrato y Enroll deja de saber cómo se llama la clase de nadie.
		return \Convoca\Core\Member_Identity::prioridad_de_socio( (int) $inscripcion_id );
	}

	/**
	 * ¿Esta persona ya tiene una reserva activa en ESTA actividad?
	 *
	 * Los menores no cuentan (van a cargo de quien los inscribe) y el límite es por actividad: antes
	 * contaba en toda la instalación y bloqueaba apuntarse a un segundo taller.
	 *
	 * @param string $email        Correo.
	 * @param int    $actividad_id Actividad (0 = cualquiera; solo para llamadas de sistema).
	 * @return true|\WP_Error
	 */
	public static function check_limite_reservas( string $email, int $actividad_id = 0 ): true|\WP_Error {
		$meta_query = array(
			'relation' => 'AND',
			array(
				'key' => CPT_Inscripcion::META_PREFIX . 'email', 'value' => $email
			),
			array(
				'key' => CPT_Inscripcion::META_PREFIX . 'estado', 'value' => array( 'confirmada', 'pendiente', 'pendiente_pago', 'lista_espera' ), 'compare' => 'IN'
			),
			array(
				'relation' => 'OR',
				array(
					'key' => CPT_Inscripcion::META_PREFIX . 'es_menor', 'value' => '1', 'compare' => '!='
				),
				array(
					'key' => CPT_Inscripcion::META_PREFIX . 'es_menor', 'compare' => 'NOT EXISTS'
				),
			),
		);

		if ( $actividad_id > 0 ) {
			$meta_query[] = array(
				'key' => CPT_Inscripcion::META_PREFIX . 'actividad_id', 'value' => $actividad_id
			);
		}

		$existing = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
				'meta_query'     => $meta_query,
			)
		);

		if ( ! empty( $existing ) ) {
			return new \WP_Error(
				'limite_reservas',
				__( 'Ya tienes una reserva activa. Cada persona solo puede realizar una única reserva de taller. Si quieres inscribir a un menor o persona a tu cargo, marca la opción correspondiente.', 'convoca-enroll' )
			);
		}

		return true;
	}

	/**
	 * Generate unique 8-character alphanumeric reservation code.
	 */
	public static function generar_codigo( int $attempt = 0 ): string {
		// Safety limit to prevent infinite recursion.
		if ( $attempt >= 10 ) {
			// Fallback to timestamp-based unique code.
			return strtoupper( substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 ) );
		}

		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // No I,O,0,1 to avoid confusion.
		$code  = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}

		global $wpdb;
		$tabla = $wpdb->prefix . 'convoca_reservation_codes';

		// La clave primaria es la que garantiza unicidad; si choca, se reintenta (enroll#110).
		$insertado = $wpdb->insert(
			$tabla,
			array(
				'code'       => $code,
				'post_id'    => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%s' )
		);

		return $insertado ? $code : self::generar_codigo( $attempt + 1 );
	}

	/**
	 * Vincula un código reservado con su inscripción.
	 *
	 * @param string $codigo Código.
	 * @param int    $post_id Inscripción.
	 * @return bool
	 */
	public static function registrar_codigo( string $codigo, int $post_id ): bool {
		global $wpdb;
		$tabla = $wpdb->prefix . 'convoca_reservation_codes';

		$afectadas = $wpdb->update(
			$tabla,
			array(
				'post_id'    => $post_id,
				'created_at' => current_time( 'mysql' ),
			),
			array( 'code' => $codigo ),
			array( '%d', '%s' ),
			array( '%s' )
		);

		return false !== $afectadas && $afectadas > 0;
	}

	/**
	 * Find an inscription by email + reservation code (panel access).
	 */
	public static function buscar_por_codigo( string $email, string $codigo ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'email',
						'value' => sanitize_email( $email ),
					),
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'codigo_reserva',
						'value' => strtoupper( sanitize_text_field( $codigo ) ),
					),
				),
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * Get all active reservations for an email address.
	 *
	 * @return array<int, mixed> mixed>
	 */
	public static function get_reservas_por_email( string $email ): array {
		return get_posts(
			array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => 50,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => CPT_Inscripcion::META_PREFIX . 'email',
						'value' => sanitize_email( $email ),
					),
					array(
						'key'     => CPT_Inscripcion::META_PREFIX . 'estado',
						'value'   => 'cancelada',
						'compare' => '!=',
					),
				),
			)
		);
	}

	/**
	 * Validate Spanish DNI/NIE checksum.
	 * Delegates to Convoca\Core\Utils to avoid duplication.
	 *
	 * @deprecated Use Utils::validar_dni() instead
	 */
	public static function validar_dni( string $dni ): bool {
		return Utils::validar_dni( $dni );
	}

	/**
	 * Set the attendance status for an inscription.
	 *
	 * @param int    $inscripcion_id Inscription ID.
	 * @param string $asistencia     'si', 'no', or 'no_registrada '
	 * @return bool|\WP_Error
	 */
	public static function set_asistencia( int $inscripcion_id, string $asistencia ): bool|\WP_Error {
		$resultado = self::cambiar_asistencia( $inscripcion_id, $asistencia );

		return is_wp_error( $resultado ) ? $resultado : true;
	}

	/**
	 * Marca la asistencia y dice si hubo cambio real.
	 *
	 * `set_asistencia()` es idempotente por diseño —devuelve `true` tanto si acaba de marcar como si ya estaba en
	 * `si`—, y con eso el endpoint de check-in no podía distinguir un escaneo nuevo de uno repetido: `$affected`
	 * era siempre 1 y `already_checked` nunca llegaba a true, así que el mensaje «Esta reserva ya había sido
	 * escaneada» era inalcanzable (enroll#42).
	 *
	 * Este método hace lo mismo y devuelve además si el valor cambió, sin tocar el contrato del otro.
	 *
	 * @param int    $inscripcion_id Inscripción.
	 * @param string $asistencia     'si', 'no' o 'no_registrada'.
	 * @return array{cambiada: bool, anterior: string}|\WP_Error
	 */
	public static function cambiar_asistencia( int $inscripcion_id, string $asistencia ): array|\WP_Error {
		$post = get_post( $inscripcion_id );
		if ( ! $post || $post->post_type !== 'inscripcion' ) {
			return new \WP_Error( 'not_found', __( 'Inscripción no encontrada.', 'convoca-enroll' ) );
		}

		$valid_states = array( 'si', 'no', 'no_registrada' );
		if ( ! in_array( $asistencia, $valid_states, true ) ) {
			return new \WP_Error( 'invalid_state', __( 'Estado de asistencia no válido. Valores permitidos: si, no, no_registrada.', 'convoca-enroll' ) );
		}

		$anterior = (string) CPT_Inscripcion::get_meta( $inscripcion_id, 'asistencia' );

		$user_id = get_current_user_id();
		CPT_Inscripcion::update_meta( $inscripcion_id, 'asistencia', $asistencia );
		CPT_Inscripcion::update_meta( $inscripcion_id, 'checkin_by', $user_id );

		\Convoca\Core\Logger::info(
			sprintf( 'Asistencia actualizada a "%s" por usuario #%d', $asistencia, $user_id ),
			'Enroll/Motor',
			$inscripcion_id
		);

		\Convoca\Core\Utils::do_action( 'convoca_enroll_asistencia_cambiada', 'convoca_asistencia_cambiada', $inscripcion_id, $asistencia );

		return array(
			'cambiada' => $anterior !== $asistencia,
			'anterior' => $anterior,
		);
	}

	/**
	 * Generate a unique check-in token (unpredictable).
	 */
	public static function generar_token_unico(): string {
		return bin2hex( random_bytes( 24 ) ); // 48 chars
	}

	/**
	 * Regenerates the check-in token for an inscription.
	 * Use this if a token is leaked or after moving from 'cancelada' to another state.
	 */
	public static function regenerar_token_checkin( int $inscripcion_id ): string {
		$token = self::generar_token_unico();
		CPT_Inscripcion::update_meta( $inscripcion_id, 'checkin_token', $token );
		return $token;
	}

	/**
	 * Create the convoca_reservation_codes table for atomic unique code storage.
	 * Called during plugin activation and upgrade.
	 */
	public static function create_reservation_codes_table(): void {
		global $wpdb;
		$table_name      = $wpdb->prefix . 'convoca_reservation_codes';
		$charset_collate = $wpdb->get_charset_collate();

		// `created_at` existe para que la limpieza pueda distinguir un código huérfano de uno que acaba
		// de reservarse y cuyo post aún no se ha creado (enroll#180). Sin esa columna, la única forma de
		// saberlo era que el post existiera, y ahí el cron podía borrar una reserva en curso.
		$sql = "CREATE TABLE IF NOT EXISTS $table_name (
            code varchar(12) NOT NULL,
            post_id bigint(20) NOT NULL,
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (code),
            KEY post_id (post_id),
            KEY created_at (created_at)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Migrate existing codes from post_meta.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO $table_name (code, post_id)
             SELECT meta_value, post_id FROM {$wpdb->postmeta}
             WHERE meta_key = %s AND meta_value != ''",
				'_convoca_codigo_reserva'
			)
		);
	}

	/**
	 * Clean up orphan reservation codes (posts deleted or no longer exist).
	 * Hooked to the daily 'convoca_enroll_cleanup_orphan_codes' cron event.
	 */
	public static function cleanup_orphan_codes(): void {
		global $wpdb;
		$table_name = $wpdb->prefix . 'convoca_reservation_codes';

		self::asegurar_columna_fecha( $table_name );

		// Solo se borran códigos que llevan más de una hora apuntando a un post que no existe. Un
		// `post_id` que todavía no está puede ser una inscripción **en curso**: el código se reserva
		// antes de crear el post, y con el `DELETE` a secas el cron se llevaba la reserva y el alta
		// fallaba con «código no válido» (enroll#180).
		$limite = wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombre de tabla interno.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table_name}
             WHERE post_id NOT IN (
                 SELECT ID FROM {$wpdb->posts}
             )
             AND created_at < %s
             AND created_at <> '0000-00-00 00:00:00'",
				$limite
			)
		);
	}

	/**
	 * Añade `created_at` a una tabla creada antes de que existiera.
	 *
	 * `dbDelta` no la pone en instalaciones que ya tienen la tabla con el esquema viejo.
	 *
	 * @param string $table_name Nombre completo de la tabla.
	 * @return void
	 */
	private static function asegurar_columna_fecha( string $table_name ): void {
		global $wpdb;

		$existe = $wpdb->get_var( "SHOW COLUMNS FROM {$table_name} LIKE 'created_at'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( empty( $existe ) ) {
			$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table_name} ADD KEY created_at (created_at)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			// Las filas que ya estaban no tienen fecha. Se les pone la de ahora en vez de dejarlas en
			// cero: así no se borran de golpe al desplegar —que sería justo el susto que este cambio
			// viene a evitar— y entran en la limpieza dentro de una hora, como cualquier otra.
			$wpdb->query(
				"UPDATE {$table_name} SET created_at = NOW() WHERE created_at = '0000-00-00 00:00:00'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}
	}
}
