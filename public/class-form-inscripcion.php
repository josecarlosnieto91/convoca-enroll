<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Public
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
 * Public form: shortcode [convoca_inscripcion] + render_callback for block.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Form_Inscripcion {

	/**
	 * ¿Hay que abrir pasarela para esta inscripción?
	 *
	 * Solo cuando el motor la dejó pendiente de pago y hay importe. Una lista de espera
	 * de una actividad de pago no se cobra.
	 *
	 * @param string $estado       Estado real devuelto por el motor.
	 * @param int    $amount_cents Importe en céntimos.
	 * @return bool
	 */
	public static function debe_cobrar( string $estado, int $amount_cents ): bool {
		return 'pendiente_pago' === $estado && $amount_cents > 0;
	}

	/**
	 * Estado que fuerza el formulario. Una actividad marcada de pago pero con importe 0
	 * se trata como gratuita: antes quedaba en `pendiente_pago` sin pasarela (#113).
	 *
	 * @param bool  $requiere_pago Actividad de pago.
	 * @param float $amount_eur    Importe calculado.
	 * @return string|null
	 */
	public static function estado_inicial( bool $requiere_pago, float $amount_eur ): ?string {
		if ( ! $requiere_pago ) {
			return null;
		}

		return $amount_eur > 0 ? 'pendiente_pago' : 'confirmada';
	}

	/**
	 * Decide en el servidor el tipo de inscripción y el importe.
	 *
	 * El formulario público no manda `tipo_inscripcion`; cuando lo mandaba, un socio que se
	 * inscribía a sí mismo con `general` caía en el `default` del precio (0 €) y el estado salía
	 * «confirmada»: plaza gratis en una actividad de pago. El tipo lo fija esta función, y un tipo
	 * enviado fuera de la lista blanca es un error, no un importe de cero.
	 *
	 * @param bool                 $es_socio_real   Hay sesión de socio.
	 * @param bool                 $es_menor        La inscripción es de un menor o persona a cargo.
	 * @param bool                 $es_acompanante  El socio inscribe a otra persona adulta.
	 * @param bool                 $requiere_pago   La actividad se cobra.
	 * @param bool                 $tipo_enviado    La petición traía `tipo_inscripcion`.
	 * @param string               $tipo_solicitado Valor recibido.
	 * @param array<string, mixed> $meta            Meta de la actividad.
	 * @return array{tipo: string, importe: float}|\WP_Error
	 */
	public static function resolver_tarifa(
		bool $es_socio_real,
		bool $es_menor,
		bool $es_acompanante,
		bool $requiere_pago,
		bool $tipo_enviado,
		string $tipo_solicitado,
		array $meta
	) {
		if ( ! $es_socio_real || $es_menor || $es_acompanante ) {
			// Misma regla que el motor: «socio de día» si hay tarifa, «invitado» si es gratuita.
			$tipo = $requiere_pago ? 'socio_dia' : 'invitado';
		} else {
			if ( $tipo_enviado && ! in_array( $tipo_solicitado, array( 'socio', 'socio_dia' ), true ) ) {
				return new \WP_Error( 'invalid_tipo_inscripcion', __( 'Tipo de inscripción no válido.', 'convoca-enroll' ) );
			}

			// El socio que se inscribe a sí mismo va por la tarifa de socio, la diga el
			// formulario o no.
			$tipo = 'socio';
		}

		$importe = 0.0;
		if ( $requiere_pago ) {
			$importe = 'socio' === $tipo
				? (float) ( $meta['precio_socio'] ?? 0 )
				: (float) ( $meta['precio_socio_dia'] ?? 0 );
		}

		return array(
			'tipo'    => $tipo,
			'importe' => $importe,
		);
	}


	public function __construct() {
		add_shortcode( 'convoca_form_inscripcion', array( $this, 'shortcode' ) );
		add_action( 'wp_ajax_convoca_inscribir', array( $this, 'handle_ajax' ) );
		add_action( 'wp_ajax_nopriv_convoca_inscribir', array( $this, 'handle_ajax' ) );
	}

	/**
	 * Shortcode handler.
	 *
	 * Sin `id` resuelve el contenido que se está viendo: una entrada con la inscripción abierta en
	 * su caja de evento (opción C) o la ficha de una actividad. Así nadie tiene que pegar un número
	 * en cada anuncio, que era la causa de que el módulo no tuviera por dónde entrar (enroll#185).
	 */
	public function shortcode( mixed $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'              => 0,
				'mostrar_plazas'  => true,
				'mostrar_precios' => true,
			),
			$atts,
			'convoca_inscripcion'
		);

		$actividad_id = (int) $atts['id'];

		if ( ! $actividad_id ) {
			$actual = (int) get_the_ID();

			if ( $actual > 0 && Actividades_Fuente::admite_inscripcion( $actual ) ) {
				$actividad_id = $actual;
			}
		}

		return $this->render_form( $actividad_id, $atts );
	}

	/**
	 * Render the inscription form.
	 *
	 * @param array<string, mixed> $attrs
	 */
	public function render_form( int $actividad_id, array $attrs = array() ): string {
		if ( ! $actividad_id ) {
			return $this->aviso_sin_actividad();
		}

		$actividad = get_post( $actividad_id );
		if ( ! Actividades_Fuente::es_actividad( (int) $actividad_id ) ) {
			return $this->aviso_sin_actividad();
		}

		// Una actividad que no admite inscripción (una entrada sin la casilla de Core, o con el plazo
		// vencido) no pinta formulario: se explica por qué, en vez de dejar un hueco.
		if ( ! Actividades_Fuente::admite_inscripcion( (int) $actividad_id ) ) {
			return $this->aviso_cerrado();
		}

		if ( ! Motor_Inscripcion::esta_abierta( (int) $actividad_id ) ) {
			return $this->aviso_cerrado();
		}

		$meta = CPT_Actividad::get_meta( $actividad_id );

		wp_enqueue_style( 'conv-public', CONVOCA_ENROLL_URL . 'assets/css/convoca-enroll-public.css', array( 'convoca-core' ), CONVOCA_ENROLL_VERSION );
		wp_enqueue_script( 'conv-public', CONVOCA_ENROLL_URL . 'assets/js/convoca-enroll-public.js', array( 'convoca-common-js' ), CONVOCA_ENROLL_VERSION, true );
		list( $banner, $banner_auth ) = $this->banners_de_socio( $actividad_id, ! empty( $meta['requiere_pago'] ) );

		wp_localize_script(
			'conv-public',
			'bdeEnroll',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'apiRoot' => esc_url_raw( rest_url() ),
				'nonce'   => wp_create_nonce( 'convoca_enroll_inscribir_nonce' ),
				'i18n'    => array(
					'requierePago' => ! empty( $meta['requiere_pago'] ),
					'banner'       => $banner,
					'autenticado'  => $banner_auth,
				),
			)
		);

		// Con la sesión de socio abierta, sus datos viajan al formulario ya puestos (issue members#30,
		// requisito 3: «sin volver a escribir sus datos»). Se leen de la ficha, que es la fuente de
		// verdad; el motor ya fuerza el precio de socio cuando la sesión está abierta.
		$miembro = null;
		if ( \Convoca\Core\Member_Identity::is_authenticated() ) {
			$miembro_id = \Convoca\Core\Member_Identity::current_member_id();
			$ficha      = $miembro_id ? get_post( $miembro_id ) : null;
			if ( $ficha ) {
				$miembro = array(
					'id'       => $miembro_id,
					'nombre'   => (string) $ficha->post_title,
					'email'    => (string) get_post_meta( $miembro_id, '_convoca_email', true ),
					'dni'      => class_exists( '\\Convoca\\Members\\Datos_Socio' )
						? (string) \Convoca\Members\Datos_Socio::leer_meta( $miembro_id, 'dni' )
						: (string) get_post_meta( $miembro_id, '_convoca_dni', true ),
					'telefono' => (string) get_post_meta( $miembro_id, '_convoca_telefono', true ),
				);
			}
		}

		ob_start();
		include CONVOCA_ENROLL_DIR . 'templates/form-inscripcion.php';
		return (string) ob_get_clean();
	}

	/**
	 * Aviso cuando el formulario no apunta a ninguna actividad: dice QUÉ HACER.
	 *
	 * Antes devolvía «Actividad no encontrada.» y, si faltaba el `id`, **nada en absoluto**:
	 * el visitante veía un error que no puede seguir (o una página vacía) y quien lo
	 * administra no sabía que el shortcode estaba mal puesto. Medido en `/inscribete/`
	 * (en la demo y en un sitio de cliente): la página existía y no había forma de inscribirse
 * ni de saber por qué.
	 *
	 * @return string HTML del aviso.
	 */
	/**
	 * Aviso público cuando no hay actividad que inscribir.
	 *
	 * Es `public` a propósito: el bloque del formulario lo reutiliza cuando no tiene actividad, en vez de
	 * enseñarle a un visitante una instrucción de editor («Selecciona una actividad en el editor»), que no
	 * puede hacer nada con ella (theme#10).
	 */
	public function aviso_sin_actividad(): string {
		$archivo = get_post_type_archive_link( 'actividad' );
		$salida  = '<div class="convoca-alert convoca-alert--warning" role="status">';
		$salida .= '<p>' . esc_html__( 'Aquí no hay ninguna actividad abierta a inscripción.', 'convoca-enroll' ) . '</p>';

		if ( $archivo ) {
			$salida .= '<p><a class="convoca-btn convoca-btn-primary" href="' . esc_url( $archivo ) . '">' . esc_html__( 'Ver las actividades disponibles', 'convoca-enroll' ) . '</a></p>';
		}

		$salida .= '<p>' . esc_html__( 'Si has llegado por un enlace de la asociación, avísanos: ese enlace está mal.', 'convoca-enroll' ) . '</p>';

		// Quien puede editar ve la causa y el arreglo; el visitante, no.
		if ( current_user_can( 'edit_posts' ) ) {
			$salida .= '<p class="description">' . esc_html__( 'Para quien administra: esta página no tiene actividad asignada. Abre la ficha de la actividad que quieras y pega en ella el bloque o el shortcode con su id, por ejemplo [convoca_form_inscripcion id="123"]. Para listar todas las inscripciones abiertas, usa [convoca_inscripcion_page].', 'convoca-enroll' ) . '</p>';
		}

		return $salida . '</div>';
	}

	/**
	 * Aviso cuando la actividad existe pero su inscripción no está abierta.
	 *
	 * @return string HTML del aviso.
	 */
	public function aviso_cerrado(): string {
		$salida  = '<div class="convoca-alert convoca-alert--info" role="status">';
		$salida .= '<p>' . esc_html__( 'La inscripción a esta actividad está cerrada.', 'convoca-enroll' ) . '</p>';
		$salida .= '<p>' . esc_html__( 'Si crees que es un error, escríbenos y lo miramos.', 'convoca-enroll' ) . '</p>';

		if ( current_user_can( 'edit_posts' ) ) {
			$salida .= '<p class="description">' . esc_html__( 'Para quien administra: abre esta entrada y marca «Abrir inscripción» en la caja del evento; si está marcada, revisa la fecha límite de inscripción.', 'convoca-enroll' ) . '</p>';
		}

		return $salida . '</div>';
	}

	/**
	 * AJAX handler.
	 */
	/**
	 * Textos del aviso de socio, con las URLs de WordPress (no las de un sitio concreto).
	 *
	 * @param int  $actividad_id  Actividad.
	 * @param bool $requiere_pago Si hay tarifa.
	 * @return array{0: string, 1: string}
	 */
	private function banners_de_socio( int $actividad_id, bool $requiere_pago ): array {
		$volver     = get_permalink( $actividad_id ) ?: home_url( '/' );
		$login_url  = wp_login_url( $volver );
		$logout_url = wp_logout_url( $volver );
		$etiqueta   = \Convoca\Core\Utils::get_aportacion_label( 'trasgu' );

		$banner = $requiere_pago
			? sprintf(
				/* translators: 1: login URL, 2: daily-rate label. */
				__( 'Identifícate <strong><a href="%1$s">como socio/a</a></strong> para autocompletar tus datos y aplicar tu aportación reducida. (De lo contrario, se aplica la aportación %2$s).', 'convoca-enroll' ),
				esc_url( $login_url ),
				esc_html( $etiqueta )
			)
			: sprintf(
				/* translators: %s: login URL. */
				__( 'Identifícate <strong><a href="%s">como socio/a</a></strong> para autocompletar tus datos.', 'convoca-enroll' ),
				esc_url( $login_url )
			);

		$auth = sprintf(
			/* translators: 1: member name placeholder, 2: logout URL. */
			__( '<strong>Autenticado como socio/a:</strong> %1$s. Tus datos están puestos en el formulario. Opcionalmente puedes <a href="%2$s">cerrar sesión</a>.', 'convoca-enroll' ),
			'%s',
			esc_url( $logout_url )
		);

		return array( $banner, $auth );
	}

	/**
	 * Qué se le dice a la persona cuando el anti-bot corta el envío.
	 *
	 * Un «no se ha podido procesar» a secas no sirve: si el sello caducó o ya se usó, recargar la
	 * página lo arregla, y eso hay que decirlo (core#143).
	 *
	 * @param string $motivo Motivo devuelto por `Anti_Bot::motivo()`.
	 * @return string
	 */
	private static function mensaje_bot( string $motivo ): string {
		switch ( $motivo ) {
			case 'caducado':
				return __( 'El formulario ha caducado. Recarga la página y vuelve a enviarlo.', 'convoca-enroll' );
			case 'sello_repetido':
				return __( 'Este formulario ya se envió. Recarga la página para inscribir a otra persona.', 'convoca-enroll' );
			case 'rapido':
				return __( 'Un momento: espera un segundo y vuelve a enviar.', 'convoca-enroll' );
			default:
				return __( 'No se ha podido procesar la solicitud. Vuelve a intentarlo desde el formulario.', 'convoca-enroll' );
		}
	}

	public function handle_ajax(): void {
		check_ajax_referer( 'convoca_enroll_inscribir_nonce', 'nonce' );

		$post_data   = wp_unslash( $_POST );
		$email_traza = sanitize_email( (string) ( $post_data['email'] ?? '' ) );
		$act_traza   = (int) ( $post_data['actividad_id'] ?? 0 );

		// Anti-bot antes de nada (#73): honeypot y sello de tiempo del core. Si el sitio lleva un core
		// anterior (sin `Anti_Bot`), el formulario sigue funcionando: no se puede dejar de admitir
		// inscripciones por una actualización a medias.
		$hay_anti_bot = class_exists( '\Convoca\Core\Anti_Bot' );
		$senal_bot    = $hay_anti_bot ? \Convoca\Core\Anti_Bot::motivo( $post_data ) : null;
		if ( null !== $senal_bot ) {
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				'bot',
				array(
					'email'      => $email_traza,
					'motivo'     => $senal_bot,
					'referencia' => $act_traza,
				)
			);
			wp_send_json_error( array( 'errors' => array( self::mensaje_bot( (string) $senal_bot ) ) ), 400 );
		}
		if ( $hay_anti_bot && \Convoca\Core\Anti_Bot::sin_sello( $post_data ) ) {
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				'sin_sello',
				array(
					'email'      => $email_traza,
					'referencia' => $act_traza,
				)
			);
		}

		if ( ! \Convoca\Core\Utils::check_rate_limit( 'inscribir', 5, 3600 ) ) {
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				'bloqueo',
				array(
					'email'      => $email_traza,
					'referencia' => $act_traza,
				)
			);
			wp_send_json_error( array( 'errors' => array( 'Demasiados intentos de inscripción. Inténtalo de nuevo en una hora.' ) ), 429 );
		}

		$actividad_id        = (int) ( $post_data['actividad_id'] ?? 0 );
		$nombre              = sanitize_text_field( $post_data['nombre'] ?? '' );
		$email               = sanitize_email( $post_data['email'] ?? '' );
		$telefono            = sanitize_text_field( $post_data['telefono'] ?? '' );
		$dni                 = sanitize_text_field( $post_data['dni'] ?? '' );
		$whatsapp            = sanitize_text_field( $post_data['whatsapp'] ?? 'si' );
		$tipo_inscripcion    = sanitize_text_field( $post_data['tipo_inscripcion'] ?? 'general' );
		$consentimiento      = ! empty( $post_data['consentimiento'] );
		$es_menor            = ! empty( $post_data['es_menor'] );
		$nombre_participante = sanitize_text_field( $post_data['nombre_participante'] ?? '' );
		$edad_participante   = absint( $post_data['edad_participante'] ?? 0 );

		// Determine es_socio (legacy).
		$es_socio = ( $tipo_inscripcion === 'socio' );

		// Validate.
		$errors = array();
		if ( ! $actividad_id ) {
			$errors[] = 'Actividad no especificada.';
		}
		if ( empty( $nombre ) ) {
			$errors[] = 'El nombre es obligatorio.';
		}
		// Solo se exige si la actividad (o el ajuste global) lo pide: en un taller gratuito el DNI no
		// hace falta para nada y pedirlo disuade a quien no quiere darlo (issue #64).
		$dni_modo = \Convoca\Enroll\Utils::dni_modo( (int) $actividad_id );
		if ( 'no' === $dni_modo ) {
			$dni = '';
		} elseif ( 'obligatorio' === $dni_modo && empty( $dni ) ) {
			$errors[] = 'El documento de identificación es obligatorio.';
		}
		if ( ! is_email( $email ) ) {
			$errors[] = 'El email no es válido.';
		}
		if ( ! $consentimiento ) {
			$errors[] = 'Debes aceptar la política de privacidad.';
		}
		if ( $es_menor && empty( $nombre_participante ) ) {
			$errors[] = 'El nombre del participante (menor) es obligatorio.';
		}
		if ( $es_menor && $edad_participante <= 0 ) {
			$errors[] = 'La edad del participante es obligatoria.';
		}

		if ( ! empty( $errors ) ) {
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				'validacion',
				array(
					'email'      => $email_traza,
					'referencia' => $act_traza,
					'motivo'     => mb_substr( implode( ' ', $errors ), 0, 191 ),
				)
			);
			wp_send_json_error( array( 'errors' => $errors ) );
		}

		// El tipo de inscripción lo decide el SERVIDOR, no el formulario. El motor ya lo corrige
		// —sin sesión de socio, toda inscripción es de «socio de día» (Trasgu)—, pero el importe se
		// calculaba antes con el tipo que venía en la petición: una petición anónima podía pedir
		// «socio» y pagar la tarifa de socio (medido en la pasada 11: 2,50 € en vez de 5,00 €). Se
		// corrige aquí, antes de calcular el importe, con la misma condición que usa el motor.
		//
		// Y con la misma condición de «tercero»: un socio que inscribe a un menor o persona a su cargo no
		// está inscribiéndose a sí mismo, así que el importe es el de socio de día, igual que lo que guarda
		// el motor. Sin esto la página cobraba la tarifa de socio y la ficha quedaba como socio de día:
		// dos precios para la misma inscripción. Issue #17.
		$es_socio_real = \Convoca\Core\Member_Identity::is_authenticated();
		$act_meta      = CPT_Actividad::get_meta( $actividad_id );
		$requiere_pago = ! empty( $act_meta['requiere_pago'] );

		// Un socio puede inscribir a un acompañante adulto: si el correo o el nombre del formulario no
		// son los de su ficha, es otra persona y paga la tarifa de socio de día (o va como invitado en
		// una actividad gratuita). La misma regla que el motor, para que el importe y el tipo guardado
		// no se separen (issue #17).
		$es_acompanante = false;
		if ( $es_socio_real ) {
			$miembro        = \Convoca\Core\Member_Identity::current_member_data();
			$correo_socio   = (string) ( $miembro['email'] ?? '' );
			$nombre_socio   = (string) ( $miembro['name'] ?? '' );
			$es_acompanante = ( '' !== $email && '' !== $correo_socio && 0 !== strcasecmp( $email, $correo_socio ) )
				|| ( '' !== $nombre && '' !== $nombre_socio && 0 !== strcasecmp( $nombre, $nombre_socio ) );
		}

		$tarifa = self::resolver_tarifa(
			$es_socio_real,
			$es_menor,
			$es_acompanante,
			$requiere_pago,
			isset( $post_data['tipo_inscripcion'] ),
			$tipo_inscripcion,
			$act_meta
		);

		if ( is_wp_error( $tarifa ) ) {
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				'validacion',
				array(
					'email'      => $email_traza,
					'referencia' => $act_traza,
					'motivo'     => 'tipo_inscripcion no válido',
				)
			);
			wp_send_json_error( array( 'errors' => array( $tarifa->get_error_message() ) ), 400 );
		}

		$tipo_inscripcion = $tarifa['tipo'];
		$es_socio         = 'socio' === $tipo_inscripcion;
		$amount_eur       = $tarifa['importe'];

		$amount_cents   = (int) round( $amount_eur * 100 );
		$estado_forzado = self::estado_inicial( $requiere_pago, $amount_eur );

		$result = Motor_Inscripcion::inscribir(
			$actividad_id,
			array(
				'nombre'                => $nombre,
				'email'                 => $email,
				'telefono'              => $telefono,
				'dni'                   => $dni,
				'whatsapp'              => $whatsapp,
				'es_socio'              => $es_socio,
				'tipo_inscripcion'      => $tipo_inscripcion,
				'es_menor'              => $es_menor,
				'nombre_participante'   => $nombre_participante,
				'edad_participante'     => $edad_participante,
				'estado_forzado'        => $estado_forzado,
				'rgpd'                  => $consentimiento,
				'compromiso_voluntario' => ! empty( $post_data['compromiso_voluntario'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			// Un duplicado no es un error de la persona: se anota aparte para poder distinguirlo.
			$codigo = $result->get_error_code();
			\Convoca\Core\Intentos::registrar(
				'inscripcion',
				in_array( $codigo, array( 'duplicate', 'already_enrolled', 'duplicada' ), true ) ? 'duplicado' : 'validacion',
				array(
					'email'      => $email_traza,
					'referencia' => $act_traza,
					'motivo'     => mb_substr( $result->get_error_message(), 0, 191 ),
				)
			);
			wp_send_json_error( array( 'errors' => array( $result->get_error_message() ) ) );
		}

		// El envío se ha aceptado: aquí sí se gasta el sello (core#143). Antes se gastaba al validarlo
		// y un correo mal escrito dejaba el formulario muerto hasta recargar la página.
		if ( $hay_anti_bot ) {
			\Convoca\Core\Anti_Bot::consumir( $post_data );
		}

		\Convoca\Core\Intentos::registrar(
			'inscripcion',
			'ok',
			array(
				'email'      => $email_traza,
				'referencia' => (int) $result,
			)
		);

		// El cupo se descuenta con SQL directo sobre postmeta, así que la meta cacheada sigue con el
		// valor de antes: el visitante veía «12/12» justo después de inscribirse. Se tira esa caché y
		// se relee para devolver el contador real.
		wp_cache_delete( (int) $actividad_id, 'post_meta' );
		$act_meta = CPT_Actividad::get_meta( $actividad_id );

		// El estado real manda: si el motor dejó la inscripción en lista de espera, no se cobra.
		$estado = (string) get_post_meta( $result, '_convoca_estado', true );

		// If payment is needed and amount > 0, create payment and redirect.
		if ( self::debe_cobrar( $estado, $amount_cents ) ) {
			$actividad = get_post( $actividad_id );

			// 1. Prevenir doble creación de pago por race condition (doble clic)
			$lock_key = 'convoca_enroll_payment_creating_' . $result;
			if ( ! \Convoca\Core\Utils::acquire_lock( $lock_key, 30 ) ) {
				wp_send_json_error( array( 'errors' => array( 'Ya hay un proceso de pago en curso para esta inscripción. Por favor, espera un momento.' ) ), 429 );
			}

			// El cerrojo se liberaba dentro del `if` de la pasarela activa, así que sin pasarela —y en
			// las dos salidas de error— se quedaba 30 s colgando y el siguiente intento recibía un 429
			// (enroll#176). Al cierre del proceso se libera por cualquier camino, incluidos los
			// `wp_send_json_*`, que terminan con `exit`. Liberar dos veces es inocuo: solo borra si el
			// dueño sigue siendo este proceso.
			register_shutdown_function(
				static function () use ( $lock_key ) {
					\Convoca\Core\Utils::release_lock( $lock_key );
				}
			);
			// Set inscription the mount paid to the requested one.
			update_post_meta( $result, '_convoca_importe_pagado', $amount_cents );

			// Check if gateway plugin is available.
			if ( \Convoca\Core\Features::is_gateway_active() ) {
				// 2. Verificar si ya existe un pago asociado que no sea fallido
				$pago_id_existente = (int) get_post_meta( $result, '_convoca_pago_id', true );
				$payment           = null;

				if ( $pago_id_existente ) {
					$pago_status = get_post_meta( $pago_id_existente, '_convoca_status', true );
					if ( $pago_status !== 'failed' ) {
						$payment = array(
							'pago_id'     => $pago_id_existente,
							'payment_url' => \Convoca\Gateway\Payment_Handler::build_payment_url( $pago_id_existente ),
						);
						\Convoca\Core\Logger::info( "Reutilizando pago existente #$pago_id_existente para inscripción #$result.", 'Enroll/Form', $result );
					}
				}

				if ( ! $payment ) {
					$payment = \Convoca\Gateway\Payment_Handler::create_payment(
						array(
							'amount_cents' => $amount_cents,
							'origin'       => 'enroll',
							'origin_id'    => $result,
							// El correo del formulario: con él se envía el recibo y se avisa de la caducidad.
							'payer_email'  => $email,
							'method'       => 'any', // El inscrito elige metodo en la pagina de pago.
							'product_desc' => mb_substr( 'Aportación para ' . ( $actividad->post_title ?? '' ), 0, 125 ),
						)
					);
				}

				if ( ! is_wp_error( $payment ) ) {
					update_post_meta( $result, '_convoca_pago_id', $payment['pago_id'] );

					$success_data = array(
						'estado'         => 'pendiente_pago',
						'estado_label'   => __( 'Pendiente de aportación', 'convoca-enroll' ),
						'plazas'         => (int) $act_meta['plazas_disponibles'],
						'redirect'       => $payment['payment_url'],
						'codigo_reserva' => get_post_meta( $result, '_convoca_codigo_reserva', true ),
					);

					if ( ! empty( Motor_Inscripcion::$last_pdf_error ) ) {
						$success_data['warning'] = sprintf(
							/* translators: %s: PDF generation error message */
							__( 'La inscripción se ha iniciado, pero hubo un problema al generar el documento de compromiso: %s. Podrás completarlo más tarde.', 'convoca-enroll' ),
							Motor_Inscripcion::$last_pdf_error
						);
					}

					wp_send_json_success( $success_data );
				} else {
					// Error en pasarela: marcar para revisión manual.
					\Convoca\Core\Logger::error( 'Error al crear el pago en la pasarela (Inscripción): ' . $payment->get_error_message(), 'Enroll/Form', $result );
					update_post_meta( $result, '_convoca_needs_manual_review', '1' );
					update_post_meta( $result, '_convoca_review_note', 'Error en pasarela de pago: ' . $payment->get_error_message() );

					// Devolver éxito con flag de error de pasarela para que el usuario vea que se registró.
					wp_send_json_success(
						array(
							'gateway_error'  => true,
							'error_message'  => __( 'La inscripción está registrada pero el pago no se pudo procesar automáticamente. Por favor, contacta con nosotros para completar la aportación.', 'convoca-enroll' ),
							'estado'         => 'pendiente_pago',
							'codigo_reserva' => get_post_meta( $result, '_convoca_codigo_reserva', true ),
							'plazas'         => (int) $act_meta['plazas_disponibles'],
						)
					);
				}
			}
		}

		$success_data = array(
			'estado'         => $estado,
			'estado_label'   => CPT_Inscripcion::labels()[ $estado ] ?? $estado,
			'plazas'         => (int) $act_meta['plazas_disponibles'],
			'codigo_reserva' => get_post_meta( $result, '_convoca_codigo_reserva', true ),
			'redirect'       => add_query_arg( 'enroll_success', '1', home_url() ),
		);

		if ( ! empty( Motor_Inscripcion::$last_pdf_error ) ) {
			$success_data['warning'] = sprintf(
				/* translators: %s: PDF generation error message */
				__( 'Inscripción realizada, pero hubo un problema al generar el documento de compromiso: %s. Por favor, contacta con nosotros si lo necesitas.', 'convoca-enroll' ),
				Motor_Inscripcion::$last_pdf_error
			);
		}

		wp_send_json_success( $success_data );
	}
}
