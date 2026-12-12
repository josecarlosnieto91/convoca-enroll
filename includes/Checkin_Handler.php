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

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Checkin_Handler class.
 * Manages QR code check-in logic and endpoint.
 */
class Checkin_Handler {


	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		// El escáner no lleva barra de administración (enroll#208); va en su propia clase.
		new Checkin_Barra_Admin();
		add_action( 'template_redirect', array( $this, 'handle_checkin_page' ) );
		add_action( 'wp_ajax_convoca_qr_checkin', array( $this, 'ajax_qr_checkin' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkin_assets' ) );
	}

	/**
	 * Enqueue check-in scanner assets.
	 */
	public function enqueue_checkin_assets(): void {
		if ( ! get_query_var( 'convoca_enroll_checkin_page' ) && ! get_query_var( 'convoca_enroll_checkin' ) ) {
			return;
		}

		// Assets locales (requisito wp.org: prohibido offloading a CDNs externos).
		wp_enqueue_style( 'convoca-checkin-fonts', CONVOCA_ENROLL_URL . 'assets/css/convoca-checkin-fonts.css', array(), CONVOCA_ENROLL_VERSION );
		wp_enqueue_script( 'convoca-checkin-qrcode', CONVOCA_ENROLL_URL . 'assets/vendor/html5-qrcode.min.js', array(), '2.3.8', false );
	}

	/**
	 * Register rewrite rules for /checkin/ and /checkin/{id}/
	 */
	public function register_rewrite_rules(): void {
		// Los nombres tienen que ser EXACTAMENTE los de la query var registrada abajo
		// (`convoca_enroll_checkin*`). Estaban como `conv_enroll_checkin*`, así que
		// `/checkin/` y `/checkin/<token>/` no rellenaban ninguna query var, el handler
		// no se ejecutaba y la página del escáner —con su cámara y su PWA— era
		// inalcanzable por su propia URL (verificado: 200 con la web normal en vez del
		// 403 del handler).
		add_rewrite_rule( '^checkin/([^/]+)/?', 'index.php?convoca_enroll_checkin=$matches[1]', 'top' );
		add_rewrite_rule( '^checkin/?$', 'index.php?convoca_enroll_checkin_page=1', 'top' );

		add_filter(
			'query_vars',
			function ( $vars ) {
				$vars[] = 'convoca_enroll_checkin';
				$vars[] = 'convoca_enroll_checkin_page';
				return $vars;
			}
		);
	}

	/**
	 * Handle the check-in page or direct check-in link.
	 */
	public function handle_checkin_page(): void {
		$checkin_token   = (string) get_query_var( 'convoca_enroll_checkin' );
		$is_scanner_page = (bool) get_query_var( 'convoca_enroll_checkin_page' );

		if ( '' === $checkin_token && ! $is_scanner_page ) {
			return;
		}

		// El escáner es herramienta de trabajo: solo personal.
		if ( $is_scanner_page ) {
			if ( ! $this->es_personal() ) {
				$this->denegar();
			}

			( new Checkin_Vista_Scanner() )->render();
			exit;
		}

		// Check-in directo: solo personal. Antes bastaba la firma `h` que viajaba en el enlace del
		// correo, así que cualquiera con ese enlace se marcaba la asistencia a sí mismo, sin sesión
		// y semanas antes de la actividad (enroll#76). El QR sigue siendo el mismo; lo lee el
		// escáner del monitor, que exige sesión y responsabilidad sobre la actividad.
		$inscripcion_id = Checkin_Link::id_for_token( $checkin_token );

		switch ( $this->respuesta_checkin_directo( $inscripcion_id ) ) {
			case 200:
				// Un GET no escribe: el enlace del QR se puede cargar desde un `<img>` en un correo,
				// así que marcar la asistencia con solo visitarlo permitía a cualquiera con su propio
				// token hacer que un monitor con sesión abierta se la marcara (enroll#162). El GET
				// enseña una confirmación; el POST con nonce es el que marca.
				if ( ! $this->es_post_con_nonce( $inscripcion_id ) ) {
					$this->render_confirmacion_checkin( $checkin_token, $inscripcion_id );
					exit;
				}

				$this->process_direct_checkin( $checkin_token );
				exit;
			case 404:
				$this->no_encontrado();
				break;
			default:
				$this->denegar();
		}
	}

	/**
	 * Qué se responde a un intento de check-in directo.
	 *
	 * Decisión pura, sin consultas ni salidas, para poder probarla sin arrancar WordPress:
	 * un enlace que no corresponde a ninguna inscripción no es un problema de permisos —es
	 * que no existe—, y decir «Acceso Denegado» ahí confunde a quien lo recibe.
	 *
	 * @param int $inscripcion_id Inscripción del token (0 si no existe).
	 * @return int 200 se hace, 404 el enlace no existe, 403 no es personal.
	 */
	public function respuesta_checkin_directo( int $inscripcion_id ): int {
		if ( $inscripcion_id <= 0 ) {
			return 404;
		}

		return $this->puede_checkin_directo( $inscripcion_id ) ? 200 : 403;
	}

	/**
	 * ¿Es personal con permiso para el escáner de check-in?
	 *
	 * `convoca_manage_checkin` es la capacidad del módulo; `manage_inscripciones` se acepta para
	 * instalaciones antiguas y el rol `voluntario_aprobado` mientras la migración concede la
	 * capacidad (es lo que mantiene la puerta abierta en un sitio ya desplegado).
	 *
	 * @return bool
	 */
	public function es_personal(): bool {
		return current_user_can( 'convoca_manage_checkin' )
			|| current_user_can( 'manage_inscripciones' )
			|| in_array( 'voluntario_aprobado', (array) wp_get_current_user()->roles, true );
	}

	/**
	 * ¿Puede hacerse el check-in directo de esa inscripción?
	 *
	 * Solo el personal. La firma del enlace ya no autoriza nada: el enlace es una comodidad para
	 * el monitor, no una credencial del asistente (enroll#76).
	 *
	 * @param int $inscripcion_id Inscripción a la que pertenece el token (0 si no existe).
	 * @return bool
	 */
	public function puede_checkin_directo( int $inscripcion_id = 0 ): bool {
		if ( $inscripcion_id <= 0 || ! $this->es_personal() ) {
			return false;
		}

		$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );

		return $actividad_id > 0 && CPT_Actividad::is_user_responsible( get_current_user_id(), $actividad_id );
	}

	/**
	 * Código HTTP que corresponde a un error de check-in.
	 *
	 * Antes cualquier error salía como 500, que significa «el servidor se rompió» cuando en
	 * realidad lo que no valía era el enlace.
	 *
	 * @param WP_Error $error Error del motor.
	 * @return int
	 */
	public function status_para_error( WP_Error $error ): int {
		switch ( $error->get_error_code() ) {
			case 'invalid_token':
				return 404;
			case 'not_confirmed':
			case 'checkin_temprano':
			case 'checkin_cerrado':
				return 409;
			case 'no_user':
				return 403;
			default:
				return 400;
		}
	}

	/**
	 * Corta la petición por falta de permiso.
	 */
	private function denegar(): void {
		wp_die(
			esc_html__( 'No tienes permisos para realizar check-in.', 'convoca-enroll' ),
			esc_html__( 'Acceso Denegado', 'convoca-enroll' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Corta la petición porque el enlace no corresponde a ninguna inscripción.
	 */
	private function no_encontrado(): void {
		wp_die(
			esc_html__( 'Este enlace de check-in no corresponde a ninguna inscripción. Comprueba que has escaneado el código correcto.', 'convoca-enroll' ),
			esc_html__( 'Enlace no válido', 'convoca-enroll' ),
			array( 'response' => 404 )
		);
	}


	/**
	 * Marca la asistencia con el token del check-in, con bloqueo de la inscripción.
	 *
	 * La transacción y el `FOR UPDATE` evitan que dos escaneos simultáneos se pisen. Las reglas de
	 * verdad (estado, ventana, hora y usuario) viven en `Checkin::registrar()`, para que las tres
	 * rutas no puedan separarse otra vez.
	 *
	 * @param string $token   Token del QR.
	 * @param int    $user_id Quién lo registra (0 = sesión actual).
	 * @return array{inscripcion_id: int, cambiada: bool, anterior: string, hora: string, ya_marcada: bool}|\WP_Error
	 */
	public function mark_as_attended_by_token( string $token, int $user_id = 0 ): array|\WP_Error {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );

		try {
			// 1. Find and LOCK the inscription post row.
			$id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                 WHERE p.post_type = 'inscripcion'
                 AND pm.meta_key = '_convoca_checkin_token'
                 AND pm.meta_value = %s
                 LIMIT 1 FOR UPDATE",
					$token
				)
			);

			if ( ! $id ) {
				$wpdb->query( 'ROLLBACK' );
				return new \WP_Error( 'invalid_token', __( 'Token de check-in no válido.', 'convoca-enroll' ) );
			}

			// 2. Lock the relevant postmeta rows to prevent concurrent modifications.
			$wpdb->query(
				$wpdb->prepare(
					"SELECT meta_id FROM {$wpdb->postmeta}
                 WHERE post_id = %d AND meta_key IN ('_convoca_checkin_token', '_convoca_estado', '_convoca_asistencia', '_convoca_checkin_hora', '_convoca_checkin_by')
                 FOR UPDATE",
					$id
				)
			);

			// 3. Verify token (now safe from concurrent writes).
			$db_token = (string) get_post_meta( (int) $id, '_convoca_checkin_token', true );
			if ( ! hash_equals( $db_token, $token ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new \WP_Error( 'invalid_token', __( 'Token de check-in no válido.', 'convoca-enroll' ) );
			}

			// 4. Marcar con las reglas compartidas.
			$resultado = Checkin::registrar( (int) $id, $user_id );

			if ( is_wp_error( $resultado ) ) {
				$wpdb->query( 'ROLLBACK' );
				return $resultado;
			}

			$wpdb->query( 'COMMIT' );

			return $resultado;
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'checkin_error', __( 'Error al procesar el check-in.', 'convoca-enroll' ) );
		}
	}

	/**
	 * ¿Esta petición puede marcar la asistencia?
	 *
	 * Solo si es POST y trae un nonce válido para esta inscripción. Se comprueba aparte de la
	 * petición para poder fijarlo en una prueba sin arrancar WordPress (enroll#162).
	 *
	 * @param int $inscripcion_id Inscripción del token.
	 * @return bool
	 */
	public function es_post_con_nonce( int $inscripcion_id ): bool {
		$metodo = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );

		if ( 'POST' !== $metodo ) {
			return false;
		}

		$nonce = isset( $_POST['convoca_checkin_nonce'] ) ? (string) $_POST['convoca_checkin_nonce'] : '';

		if ( '' === $nonce ) {
			return false;
		}

		return (bool) wp_verify_nonce( $nonce, 'convoca_checkin_directo_' . $inscripcion_id );
	}

	/**
	 * Confirmación antes de marcar: el GET no escribe.
	 *
	 * @param string $token          Token del QR.
	 * @param int    $inscripcion_id Inscripción del token.
	 * @return void
	 */
	private function render_confirmacion_checkin( string $token, int $inscripcion_id ): void {
		unset( $token );

		$nombre = (string) get_post_meta( $inscripcion_id, '_convoca_nombre', true );
		$act_id = (int) get_post_meta( $inscripcion_id, '_convoca_actividad_id', true );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width,initial-scale=1">
			<meta name="robots" content="noindex,nofollow">
			<title><?php esc_html_e( 'Confirmar check-in', 'convoca-enroll' ); ?></title>
			<style>
				body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f6f7f9;color:#1d2327;margin:0;padding:24px;display:flex;align-items:center;justify-content:center;min-height:100vh;box-sizing:border-box}
				.tarjeta{background:#fff;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);max-width:420px;width:100%;padding:24px;text-align:center}
				h1{font-size:1.25rem;margin:0 0 .5rem}
				p{line-height:1.5;margin:.5rem 0}
				.persona{font-weight:700}
				button{margin-top:1rem;width:100%;padding:14px;border:0;border-radius:8px;background:#2271b1;color:#fff;font-size:1rem;font-weight:600;cursor:pointer}
				button:hover{background:#135e96}
				.nota{font-size:.82rem;color:#646970;margin-top:1rem}
				.aviso{background:#fcf0d4;border:1px solid #f0c33c;border-radius:8px;padding:.75rem;font-size:.95rem;color:#1d2327}
			</style>
		</head>
		<body>
			<div class="tarjeta">
				<h1><?php esc_html_e( 'Confirmar check-in', 'convoca-enroll' ); ?></h1>
				<p><?php esc_html_e( 'Vas a registrar la asistencia de:', 'convoca-enroll' ); ?></p>
				<p class="persona"><?php echo esc_html( '' !== $nombre ? $nombre : __( 'Participante', 'convoca-enroll' ) ); ?></p>
				<?php if ( $act_id > 0 ) : ?>
					<p><?php echo esc_html( get_the_title( $act_id ) ); ?></p>
				<?php endif; ?>
				<?php
				// Fuera de ventana no se ofrece un botón que va a responder 409: la pantalla decía
				// «Registrar asistencia» y el POST contestaba «todavía no es la hora» (enroll#202).
				$veredicto = $act_id > 0 ? Checkin::validar_ventana( $act_id, time() ) : true;
				?>

				<?php if ( is_wp_error( $veredicto ) ) : ?>
					<p class="aviso"><?php echo esc_html( $veredicto->get_error_message() ); ?></p>
					<p class="nota"><?php esc_html_e( 'No se puede registrar la asistencia todavía. Cierra esta página y vuelve a escanear el QR cuando corresponda.', 'convoca-enroll' ); ?></p>
				<?php else : ?>
					<form method="post">
						<?php wp_nonce_field( 'convoca_checkin_directo_' . $inscripcion_id, 'convoca_checkin_nonce' ); ?>
						<button type="submit"><?php esc_html_e( 'Registrar asistencia', 'convoca-enroll' ); ?></button>
					</form>
					<p class="nota"><?php esc_html_e( 'Si no eres tú, cierra esta página sin pulsar el botón.', 'convoca-enroll' ); ?></p>
				<?php endif; ?>
			</div>
		</body>
		</html>
		<?php
	}

	/**
	 * Process a direct check-in (token from the staff's link).
	 *
	 * Solo llega aquí personal: `handle_checkin_page()` corta al resto antes.
	 *
	 * @param string $token Token del QR.
	 */
	private function process_direct_checkin( string $token ): void {
		$result = $this->mark_as_attended_by_token( $token );

		if ( is_wp_error( $result ) ) {
			// El estado se calcula aparte: el comprobador de WordPress.org marca `$this`
			// en `wp_die` como salida sin escapar, aunque el valor sea un entero (el
			// código HTTP) y no haya nada que escapar.
			$estado = $this->status_para_error( $result );

			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Error de Check-in', 'convoca-enroll' ),
				array( 'response' => absint( $estado ) )
			);
		}

		$id        = (int) $result['inscripcion_id'];
		$nombre    = get_post_meta( $id, '_convoca_nombre', true );
		$act_id    = (int) get_post_meta( $id, '_convoca_actividad_id', true );
		$act_title = get_the_title( $act_id );

		if ( $result['ya_marcada'] ) {
			wp_die(
				sprintf(
					/* translators: %1$s: participant name, %2$s: activity title, %3$s: first check-in time */
					esc_html__( 'La asistencia de %1$s en "%2$s" ya estaba registrada a las %3$s.', 'convoca-enroll' ),
					'<strong>' . esc_html( $nombre ) . '</strong>',
					esc_html( $act_title ),
					esc_html( Checkin::hora_legible( (string) $result['hora'] ) )
				),
				esc_html__( 'Check-in ya registrado', 'convoca-enroll' ),
				array(
					'response'  => 200,
					'back_link' => true,
				)
			);
		}

		wp_die(
			sprintf(
				/* translators: %1$s: participant name, %2$s: activity title */
				esc_html__( 'Check-in confirmado para %1$s en "%2$s".', 'convoca-enroll' ),
				'<strong>' . esc_html( $nombre ) . '</strong>',
				esc_html( $act_title )
			),
			esc_html__( 'Check-in Exitoso', 'convoca-enroll' ),
			array(
				'response'  => 200,
				'back_link' => true,
			)
		);
	}

	/**
	 * Valida el token y el permiso sobre la actividad ANTES de marcar nada.
	 *
	 * Antes se marcaba y luego se respondía «sin permisos», así que el intento quedaba registrado
	 * igual. Corta con `wp_send_json_error` (que en producción termina la petición).
	 *
	 * @param string $token   Token del QR.
	 * @param int    $user_id Quién escanea.
	 * @return int Inscripción autorizada.
	 */
	private function inscripcion_autorizada( string $token, int $user_id ): int {
		$inscripcion_id = Checkin_Link::id_for_token( $token );

		if ( $inscripcion_id <= 0 ) {
			\Convoca\Core\Logger::info( 'Intento de check-in fallido (AJAX): token no válido', 'Enroll/Checkin', $user_id );
			wp_send_json_error( __( 'Token de check-in no válido.', 'convoca-enroll' ), 404 );
		}

		$act_id = (int) get_post_meta( $inscripcion_id, '_convoca_actividad_id', true );

		if ( ! CPT_Actividad::is_user_responsible( $user_id, $act_id ) ) {
			\Convoca\Core\Logger::info( "Intento de check-in fallido (AJAX): Sin permisos para actividad #$act_id", 'Enroll/Checkin', $user_id, array( 'inscripcion_id' => $inscripcion_id ) );
			wp_send_json_error( __( 'No tienes permiso para gestionar esta actividad.', 'convoca-enroll' ), 403 );
		}

		return $inscripcion_id;
	}

	/**
	 * AJAX handler for scanner check-in.
	 */
	public function ajax_qr_checkin(): void {
		check_ajax_referer( 'convoca_enroll_qr_checkin', 'nonce' );

		$user_id = get_current_user_id();
		if ( ! $this->es_personal() ) {
			wp_send_json_error( __( 'No tienes permisos para realizar check-in.', 'convoca-enroll' ), 403 );
		}

		$token = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );

		$inscripcion_id = $this->inscripcion_autorizada( $token, $user_id );
		$act_id         = (int) get_post_meta( $inscripcion_id, '_convoca_actividad_id', true );

		$result = $this->mark_as_attended_by_token( $token, $user_id );

		if ( is_wp_error( $result ) ) {
			\Convoca\Core\Logger::info( 'Intento de check-in fallido (AJAX): ' . $result->get_error_message(), 'Enroll/Checkin', $user_id, array( 'inscripcion_id' => $inscripcion_id ) );
			wp_send_json_error( $result->get_error_message(), $this->status_para_error( $result ) );
		}

		$nombre  = get_post_meta( $inscripcion_id, '_convoca_nombre', true );
		$ya      = (bool) $result['ya_marcada'];
		$mensaje = $ya
			? sprintf(
				/* translators: %s: hora del primer check-in */
				__( 'Esta reserva ya se había escaneado a las %s', 'convoca-enroll' ),
				Checkin::hora_legible( (string) $result['hora'] )
			)
			: __( 'Asistencia confirmada', 'convoca-enroll' );

		\Convoca\Core\Logger::info(
			$ya
				? "Check-in repetido (AJAX) por usuario #$user_id; primera marca a las {$result['hora']}"
				: "Check-in exitoso vía QR (AJAX) por usuario #$user_id",
			'Enroll/Checkin',
			$user_id,
			array( 'inscripcion_id' => $inscripcion_id )
		);

		wp_send_json_success(
			array(
				'message'         => $mensaje,
				'already_checked' => $ya,
				'details'         => array(
					'nombre'    => $nombre,
					'actividad' => get_the_title( $act_id ),
				),
			)
		);
	}
}
