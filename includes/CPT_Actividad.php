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
 * CPT: actividad — public, editable in Gutenberg with metabox.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CPT_Actividad {

	public const META_PREFIX = '_convoca_';

	/** Slug del tipo de contenido. */
	public const TYPE = 'actividad';

	public const META_KEYS = array(
		'fecha_inicio',
		'fecha_fin',
		'horas_actividad',
		'plazas_totales',
		'plazas_disponibles',
		'precio_socio',
		'precio_socio_dia',
		'ubicacion',
		'requiere_pago',
		'actividad_externa',
		'dni_modo',
		'responsables',
		'entrada_relacionada',
		'reminder_7dias',
		'reminder_1dia',
		'reminder_1hora',
		'reminder_hours',       // Horas de antelación del recordatorio configurable (D27).
		'reminder_post_evento',
		'google_create_album',
		'google_calendar_sync',
		'google_album_id',
		'google_album_url',
		'google_album_shared',
		'google_album_created_at',
		'funciones',
		'obligaciones',
	);

	/**
	 * Invalida la caché del aforo de una actividad.
	 *
	 * Los cambios de plazas se hacen con `UPDATE` directo sobre `postmeta` (atómico, condición en
	 * el `WHERE`), así que WordPress no se entera y sigue sirviendo el valor anterior desde la
	 * caché de meta (enroll#168).
	 *
	 * @param int $actividad_id Actividad.
	 * @return void
	 */
	public static function invalidar_aforo( int $actividad_id ): void {
		if ( $actividad_id <= 0 ) {
			return;
		}

		wp_cache_delete( $actividad_id, 'post_meta' );
		clean_post_cache( $actividad_id );
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function reminder_types(): array {
		return array(
			'reminder_7dias'       => __( '7 días antes', 'convoca-enroll' ),
			'reminder_1dia'        => __( '1 día antes', 'convoca-enroll' ),
			'reminder_1hora'       => __( '1 hora antes', 'convoca-enroll' ),
			'reminder_post_evento' => __( 'Seguimiento post-evento', 'convoca-enroll' ),
		);
	}

	/**
	 * Capacidades POR ENTRADA de la actividad.
	 *
	 * No pueden ser capacidades globales: WordPress mete el valor de `edit_post`/`read_post`/
	 * `delete_post` en `$post_type_meta_caps`, y a partir de ahí cualquier `current_user_can()` de esa
	 * capacidad SIN id de entrada se resuelve como `do_not_allow`. Medido en la demo el 12/12/2026:
	 * al mapearlas a `manage_inscripciones`, el administrador se quedó sin `read` ni
	 * `manage_options` y el panel entero dejó de abrirse. Van con nombre propio y se traducen a la
	 * puerta real en `bridge_meta_caps()`.
	 */
	public const CAP_EDIT_ACTIVIDAD   = 'convoca_edit_actividad';
	public const CAP_READ_ACTIVIDAD   = 'convoca_read_actividad';
	public const CAP_DELETE_ACTIVIDAD = 'convoca_delete_actividad';

	/** Evita pintar el formulario de inscripción dos veces en la misma petición. */
	private static bool $formulario_pintado = false;

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirigir_a_entrada' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		add_action( 'save_post_actividad', array( $this, 'save_metabox' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_google_photos_metabox' ) );
		add_action( 'save_post_actividad', array( $this, 'maybe_create_google_album' ) );
		add_action( 'wp_ajax_convoca_google_photos_share', array( $this, 'ajax_share_google_album' ) );
		add_action( 'wp_ajax_convoca_google_calendar_sync', array( $this, 'ajax_sync_google_calendar' ) );
		add_action( 'wp_ajax_convoca_google_calendar_delete', array( $this, 'ajax_delete_google_calendar' ) );
		add_action( 'wp_ajax_convoca_google_photos_create', array( $this, 'ajax_create_google_album' ) );
		add_filter( 'map_meta_cap', array( $this, 'bridge_meta_caps' ), 9, 4 );
		add_filter( 'map_meta_cap', array( $this, 'map_monitor_caps' ), 10, 4 );
		add_filter( 'manage_actividad_posts_columns', array( $this, 'list_columns' ) );
		add_action( 'manage_actividad_posts_custom_column', array( $this, 'list_custom_column' ), 10, 2 );
		add_filter( 'manage_edit-actividad_sortable_columns', array( $this, 'list_sortable_columns' ) );
		add_filter( 'render_block', array( $this, 'render_activity_placeholders' ), 10, 2 );
		add_filter( 'pre_get_posts', array( $this, 'archive_future_only' ) );
		add_action( 'wp_head', array( $this, 'output_event_schema' ) );
		add_shortcode( 'convoca_actividad_meta', array( $this, 'shortcode_actividad_meta' ) );
		add_shortcode( 'convoca_inscripcion_actual', array( $this, 'shortcode_inscripcion_actual' ) );
		// El formulario de inscripción viaja con el PLUGIN, no con el tema: si depende
		// de una plantilla, en un sitio cuyo tema sea otro (Ejemplo usa `el tema del sitio`) la ficha
		// de la actividad se queda sin ninguna forma de apuntarse.
		add_filter( 'the_content', array( $this, 'append_registration_form' ), 20 );
	}

	/**
	 * Añade la sección de inscripción a la ficha de una actividad.
	 *
	 * Verificado en la demo: la ficha servía la actividad sin formulario ni enlace para
	 * inscribirse, porque la sección vivía solo en un patrón del tema.
	 *
	 * Un tema que ya pinte el formulario puede desactivarlo con
	 * `add_theme_support( 'convoca-actividad-form' )`; un sitio, con el filtro
	 * `convoca_enroll_form_en_ficha` (recibe el ID de la actividad).
	 *
	 * @param string $content Contenido de la entrada.
	 * @return string
	 */
	public function append_registration_form( $content ) {
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$actividad_id = (int) get_queried_object_id();
		$tipo         = Inscripcion_Entrada::tipo_ficha( $actividad_id );

		// Sin ficha inscribible no se toca el contenido (una entrada sin la casilla de Core es un
		// anuncio). Y si el texto ya trae el formulario, no se duplica.
		if ( '' === $tipo || Inscripcion_Entrada::contenido_trae_formulario( (string) $content, $actividad_id ) ) {
			return $content;
		}

		$formulario = Inscripcion_Entrada::seccion( $actividad_id, 'actividad' === $tipo );

		return '' === $formulario ? $content : $content . '<div class="convoca-ficha-form">' . $formulario . '</div>';
	}

	/* ── Register CPT ──────────────────────────── */

	public static function register(): void {
		register_post_type(
			'actividad',
			array(
				'labels'          => array(
					'name'          => __( 'Actividades', 'convoca-enroll' ),
					'singular_name' => __( 'Actividad', 'convoca-enroll' ),
					'add_new'       => __( 'Añadir actividad', 'convoca-enroll' ),
					'add_new_item'  => __( 'Añadir nueva actividad', 'convoca-enroll' ),
					'edit_item'     => __( 'Editar actividad', 'convoca-enroll' ),
					'view_item'     => __( 'Ver actividad', 'convoca-enroll' ),
					'search_items'  => __( 'Buscar actividades', 'convoca-enroll' ),
					'not_found'     => __( 'No se encontraron actividades', 'convoca-enroll' ),
				),
				'public'          => true,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'thumbnail', 'excerpt' ),
				// Archivo y slug, configurables (enroll#192): hay sitios con su propia sección de
				// actividades donde el archivo del CPT quedaba vivo y redirigido.
				'has_archive'     => self::archivo_publico(),
				'rewrite'         => array( 'slug' => self::slug_base() ),
				'menu_icon'       => 'dashicons-calendar-alt',
				'menu_position'   => 25,
				// Capacidades propias, mapeadas al vocabulario del producto (core#148). Antes eran
				// las de `post`, así que el rol de monitor necesitaba `edit_posts`, `publish_posts` y
				// las de borrado — y con ellas entraba también al blog del sitio. El reparto es el de
				// siempre visto desde fuera: quien gestiona inscripciones gestiona actividades.
				'capability_type' => array( 'actividad', 'actividades' ),
				'map_meta_cap'    => true,
				'capabilities'    => array(
					'edit_post'              => self::CAP_EDIT_ACTIVIDAD,
					'read_post'              => self::CAP_READ_ACTIVIDAD,
					'delete_post'            => self::CAP_DELETE_ACTIVIDAD,
					'edit_posts'             => 'manage_inscripciones',
					'edit_others_posts'      => 'manage_inscripciones',
					'edit_published_posts'   => 'manage_inscripciones',
					'edit_private_posts'     => 'manage_inscripciones',
					'publish_posts'          => 'manage_inscripciones',
					'read_private_posts'     => 'manage_inscripciones',
					'delete_posts'           => 'manage_inscripciones',
					'delete_others_posts'    => 'manage_inscripciones',
					'delete_published_posts' => 'manage_inscripciones',
					'delete_private_posts'   => 'manage_inscripciones',
				),
			)
		);

		foreach ( self::META_KEYS as $key ) {
			register_post_meta(
				'actividad',
				'_convoca_' . $key,
				array(
					'show_in_rest' => true,
					'single'       => true,
					'type'         => in_array( $key, array( 'plazas_totales', 'plazas_disponibles', 'requiere_pago', 'actividad_externa', 'reminder_7dias', 'reminder_1dia', 'reminder_1hora', 'reminder_hours', 'reminder_post_evento', 'google_create_album', 'google_calendar_sync' ), true ) ? 'integer' : 'string',
				)
			);
		}

		// Ensure price is registered as number if possible, or just string.
		register_post_meta(
			'actividad',
			'_convoca_precio_general',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string', // Usually stored as string/float.
			)
		);
	}

	/* ── Metabox ───────────────────────────────── */

	public function add_metabox(): void {
		add_meta_box(
			'convoca_enroll_actividad_datos',
			__( 'Datos de la actividad', 'convoca-enroll' ),
			array( $this, 'render_metabox' ),
			'actividad',
			'normal',
			'high'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'convoca_enroll_actividad_meta', 'convoca_enroll_actividad_nonce' );
		$m = fn( string $key ) => get_post_meta( $post->ID, '_convoca_' . $key, true );
		?>
		<div class="convoca-grid-2">
			<div class="convoca-field">
				<label for="conv_enroll_fecha_inicio">
					<?php esc_html_e( 'Fecha y Hora Inicio *', 'convoca-enroll' ); ?>
				</label>
				<input type="datetime-local" id="conv_enroll_fecha_inicio" name="conv_enroll_fecha_inicio"
					value="<?php echo esc_attr( $m( 'fecha_inicio' ) ); ?>" required>
			</div>
			<div class="convoca-field">
				<label for="conv_enroll_fecha_fin">
					<?php esc_html_e( 'Fecha y Hora Fin', 'convoca-enroll' ); ?>
				</label>
				<input type="datetime-local" id="conv_enroll_fecha_fin" name="conv_enroll_fecha_fin"
					value="<?php echo esc_attr( $m( 'fecha_fin' ) ); ?>">
			</div>
			<div class="convoca-field">
				<label for="conv_enroll_horas_actividad">
					<?php esc_html_e( 'Horas que acredita', 'convoca-enroll' ); ?>
				</label>
				<input type="number" step="0.5" min="0" id="conv_enroll_horas_actividad" name="conv_enroll_horas_actividad"
					value="<?php echo esc_attr( $m( 'horas_actividad' ) ); ?>" placeholder="4">
				<p class="description">
					<?php esc_html_e( 'Horas de voluntariado que suma la actividad a quien participa y a quien la imparte. Si lo dejas vacío se estiman los días de la actividad × 4 h (ajustable en los ajustes de Enroll).', 'convoca-enroll' ); ?>
				</p>
			</div>
			<div class="convoca-field" style="grid-column: 1 / -1;">
				<label for="conv_enroll_ubicacion">
					<?php esc_html_e( 'Ubicación / Punto de encuentro', 'convoca-enroll' ); ?>
				</label>
				<input type="text" id="conv_enroll_ubicacion" name="conv_enroll_ubicacion" value="<?php echo esc_attr( $m( 'ubicacion' ) ); ?>" style="width:100%;">
			</div>
			<div class="convoca-field">
				<label for="conv_enroll_plazas_totales">
					<?php esc_html_e( 'Plazas Totales', 'convoca-enroll' ); ?>
				</label>
				<input type="number" id="conv_enroll_plazas_totales" name="conv_enroll_plazas_totales" min="0"
					value="<?php echo esc_attr( $m( 'plazas_totales' ) ); ?>">
			</div>
			<div class="convoca-field">
				<label for="conv_enroll_reminder_hours">
					<?php esc_html_e( 'Recordatorio (horas antes)', 'convoca-enroll' ); ?>
				</label>
				<input type="number" id="conv_enroll_reminder_hours" name="conv_enroll_reminder_hours" min="0"
					value="<?php echo esc_attr( $m( 'reminder_hours' ) ?: '24' ); ?>">
				<p class="description" style="margin-top:4px;"><?php esc_html_e( 'Horas de antelación para el recordatorio automático de actividad (0 = 24h por defecto).', 'convoca-enroll' ); ?></p>
			</div>
			<div class="convoca-field">
				<label for="conv_enroll_precio_socio">
					<?php echo esc_html( \Convoca\Core\Utils::get_aportacion_label( 'sugerida_socio' ) ); ?> (€)
				</label>
				<input type="number" id="conv_enroll_precio_socio" name="conv_enroll_precio_socio" min="0" step="0.01"
					value="<?php echo esc_attr( $m( 'precio_socio' ) ); ?>" placeholder="0">
			</div>
			<div class="convoca-field">
				<div class="convoca-check-group" style="margin-top:1.8rem;">
					<input type="checkbox" id="conv_enroll_requiere_pago" name="conv_enroll_requiere_pago" value="1" <?php checked( $m( 'requiere_pago' ), '1' ); ?>>
					<label for="conv_enroll_requiere_pago"><?php esc_html_e( 'Requiere pago previo', 'convoca-enroll' ); ?></label>
				</div>
			</div>
			<div class="convoca-field">
				<div class="convoca-check-group" style="margin-top:1.8rem;">
					<input type="checkbox" id="conv_enroll_actividad_externa" name="conv_enroll_actividad_externa" value="1" <?php checked( $m( 'actividad_externa' ), '1' ); ?>>
					<label for="conv_enroll_actividad_externa"><?php esc_html_e( 'Es una actividad externa', 'convoca-enroll' ); ?></label>
				</div>
			</div>
			<div class="convoca-field" style="grid-column: 1 / -1; margin-top: 0.5rem; padding-top: 1rem; border-top: 1px solid var(--conv-border, #ddd);">
				<label for="conv_enroll_responsables" style="font-weight:600;">
					<?php esc_html_e( 'Monitores / Responsables', 'convoca-enroll' ); ?>
				</label>
				<?php
				$current_responsables = array_map( 'trim', explode( ',', $m( 'responsables' ) ?: '' ) );
				$users                = get_users(
					array(
						'role__in' => array( 'administrator', 'editor', 'author', 'monitor_actividad' ),
						'orderby'  => 'display_name',
						'order'    => 'ASC',
					)
				);
				?>
				<select id="conv_enroll_responsables" name="conv_enroll_responsables[]" multiple style="width:100%;height:120px;margin-top:5px;">
					<?php foreach ( $users as $user ) : ?>
						<option value="<?php echo (int) $user->ID; ?>" <?php echo in_array( (string) $user->ID, $current_responsables, true ) ? 'selected' : ''; ?>>
							<?php echo esc_html( $user->display_name ); ?> (<?php echo esc_html( $user->user_email ); ?>)
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description" style="margin-top:4px;">Selecciona los monitores responsables. Mantén Ctrl/Cmd pulsado para selección múltiple.</p>
			</div>

			</div>
		</div>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		static $is_running = false;
		if ( $is_running ) {
			return;
		}
		$is_running = true;

		if (
			! isset( $_POST['convoca_enroll_actividad_nonce'] ) ||
			! wp_verify_nonce( $_POST['convoca_enroll_actividad_nonce'], 'convoca_enroll_actividad_meta' )
		) {
			$is_running = false;
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			$is_running = false;
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			$is_running = false;
			return;
		}

		$fields = array(
			'fecha_inicio'         => function ( $v ) {
				return str_replace( 'T', ' ', sanitize_text_field( $v ) ); },
			'fecha_fin'            => function ( $v ) {
				return str_replace( 'T', ' ', sanitize_text_field( $v ) ); },
			'horas_actividad'      => fn( $v ) => floatval( str_replace( ',', '.', $v ) ),
			'plazas_totales'       => 'absint',
			'plazas_disponibles'   => 'absint',
			'precio_socio'         => fn( $v ) => floatval( str_replace( ',', '.', $v ) ),
			'precio_socio_dia'     => fn( $v ) => floatval( str_replace( ',', '.', $v ) ),
			'ubicacion'            => 'sanitize_text_field',
			'dni_modo'             => function ( $v ) {
				return in_array( $v, array( 'heredar', 'obligatorio', 'opcional', 'no' ), true ) ? $v : 'heredar';
			},
			'requiere_pago'        => 'absint',
			'actividad_externa'    => 'absint',
			'entrada_relacionada'  => function ( $v ) {
				return absint( $v );
			},
			'responsables'         => function ( $v ) {
				return is_array( $v ) ? implode( ',', array_map( 'absint', $v ) ) : sanitize_text_field( $v );
			},
			'reminder_7dias'       => 'absint',
			'reminder_1dia'        => 'absint',
			'reminder_1hora'       => 'absint',
			'reminder_hours'       => 'absint',
			'reminder_post_evento' => 'absint',
			'google_create_album'  => 'absint',
			'google_calendar_sync' => 'absint',
			'funciones'            => 'sanitize_textarea_field',
			'obligaciones'         => 'sanitize_textarea_field',
		);

		// **Se lee lo que EMITE el formulario.** `render_metabox()` publica los campos como
		// `conv_enroll_<clave>` y aquí se buscaba `convoca_enroll_<clave>`: `$_POST` no traía ninguna de las 20 y
		// cada guardado escribía **vacío** en todas las metas de la actividad, borrando lo que hubiera (enroll#38).
		foreach ( $fields as $key => $sanitizer ) {
			// Un campo que el formulario no emite no se toca: escribir '' borraba la meta y,
			// con plazas_disponibles, reabría todas las plazas de una actividad llena (#111).
			if ( ! array_key_exists( 'conv_enroll_' . $key, $_POST ) ) {
				continue;
			}
			$raw = $_POST[ 'conv_enroll_' . $key ];
			$val = $sanitizer( $raw );
			update_post_meta( $post_id, '_convoca_' . $key, $val );
		}

		// Validate dates: end cannot be before start.
		$inicio = get_post_meta( $post_id, '_convoca_fecha_inicio', true );
		$fin    = get_post_meta( $post_id, '_convoca_fecha_fin', true );
		if ( $inicio && $fin && strtotime( $fin ) < strtotime( $inicio ) ) {
			update_post_meta( $post_id, '_convoca_fecha_fin', $inicio );
			add_filter(
				'redirect_post_location',
				function ( $location ) {
					return add_query_arg( 'message', 'convoca_enroll_date_error', $location );
				}
			);
		}

		// Validate Google Photos configuration if enabled.
		if ( get_post_meta( $post_id, '_convoca_google_create_album', true ) === '1' ) {
			$settings      = get_option( 'convoca_enroll_settings', array() );
			$google_photos = new Google_Photos();
			if ( empty( $settings['google_photos_enabled'] ) || ! $google_photos->is_configured() ) {
				update_post_meta( $post_id, '_convoca_google_create_album', '0' );
				add_filter(
					'redirect_post_location',
					function ( $location ) {
						return add_query_arg( 'message', 'convoca_enroll_google_photos_error', $location );
					}
				);
			}
		}

		// Validate Google Calendar configuration if enabled.
		if ( get_post_meta( $post_id, '_convoca_google_calendar_sync', true ) === '1' ) {
			$settings = get_option( 'convoca_enroll_settings', array() );
			$calendar = new Google_Calendar();
			if ( empty( $settings['google_calendar_enabled'] ) || ! $calendar->is_configured() ) {
				update_post_meta( $post_id, '_convoca_google_calendar_sync', '0' );
				add_filter(
					'redirect_post_location',
					function ( $location ) {
						return add_query_arg( 'message', 'convoca_enroll_google_calendar_error', $location );
					}
				);
			}
		}

		// Auto-set plazas_disponibles if empty and plazas_totales is set.
		$disponibles = get_post_meta( $post_id, '_convoca_plazas_disponibles', true );
		$totales     = get_post_meta( $post_id, '_convoca_plazas_totales', true );
		if ( '' === (string) $disponibles && ! empty( $totales ) ) {
			update_post_meta( $post_id, '_convoca_plazas_disponibles', $totales );
		}

		// Auto-set plazas_totales if empty and plazas_disponibles is set (defensive).
		if ( '' === (string) $totales && ! empty( $disponibles ) ) {
			update_post_meta( $post_id, '_convoca_plazas_totales', $disponibles );
		}

		// Validate: plazas_disponibles cannot exceed plazas_totales.
		$disponibles = get_post_meta( $post_id, '_convoca_plazas_disponibles', true );
		$totales     = get_post_meta( $post_id, '_convoca_plazas_totales', true );
		if ( ! empty( $disponibles ) && ! empty( $totales ) && (int) $disponibles > (int) $totales ) {
			update_post_meta( $post_id, '_convoca_plazas_disponibles', $totales );
			add_filter(
				'redirect_post_location',
				function ( $location ) {
					return add_query_arg( 'message', 'convoca_enroll_plazas_adjusted', $location );
				}
			);
		}

		$is_running = false;
	}

	/**
	 * ¿Se publica el archivo del CPT?
	 *
	 * Por defecto sí (como siempre). Un sitio con su propia sección de actividades lo apaga desde
	 * Ajustes y deja de haber una URL viva que solo redirige (enroll#192).
	 *
	 * @return bool
	 */
	public static function archivo_publico(): bool {
		$ajustes = (array) get_option( 'convoca_enroll_settings', array() );

		return (int) ( $ajustes['cpt_archivo'] ?? 1 ) === 1;
	}

	/**
	 * Slug base de las fichas y del archivo.
	 *
	 * @return string
	 */
	public static function slug_base(): string {
		$ajustes = (array) get_option( 'convoca_enroll_settings', array() );
		$slug    = sanitize_title( (string) ( $ajustes['cpt_slug'] ?? '' ) );

		return '' !== $slug ? $slug : 'actividades';
	}

	/** Meta de la entrada del sitio a la que apunta la ficha, si la hay. */
	public const META_ENTRADA = '_convoca_entrada_relacionada';

	/**
	 * La ficha de una actividad con «entrada del sitio» redirige a esa entrada.
	 *
	 * Es lo que resuelve la duplicación (enroll#192): una sola URL pública por actividad. Solo actúa
	 * si la entrada existe y está publicada; si no, la ficha sigue siendo la URL buena.
	 *
	 * @return void
	 */
	public static function redirigir_a_entrada(): void {
		if ( ! is_singular( self::TYPE ) ) {
			return;
		}

		$actividad_id = (int) get_queried_object_id();
		$entrada_id   = absint( get_post_meta( $actividad_id, self::META_ENTRADA, true ) );

		if ( 0 === $entrada_id || 'publish' !== get_post_status( $entrada_id ) ) {
			return;
		}

		$destino = get_permalink( $entrada_id );
		if ( ! $destino ) {
			return;
		}

		wp_safe_redirect( $destino, 301 );
		exit;
	}

	/**
	 * Check if a user is responsible for an activity.
	 */
	public static function is_user_responsible( int $user_id, int $actividad_id ): bool {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		// Check if user is in the explicit responsables list.
		$responsables = get_post_meta( $actividad_id, '_convoca_responsables', true );
		if ( $responsables ) {
			$ids = array_map( 'trim', explode( ',', $responsables ) );
			if ( in_array( (string) $user_id, $ids, true ) ) {
				return true;
			}
		}

		return false;
	}

	/* ── Helpers ───────────────────────────────── */


	/**
	 * Metadatos de la actividad.
	 *
	 * @param int $post_id Id de la actividad.
	 * @return array<string, mixed>
	 */
	/**
	 * Metadatos de la actividad.
	 *
	 * @param int $post_id Id de la actividad.
	 * @return array<string, mixed>
	 */
	public static function get_meta( int $post_id ): array {
		$data = array();
		foreach ( self::META_KEYS as $key ) {
			$data[ $key ] = get_post_meta( $post_id, self::META_PREFIX . $key, true );
		}

		// Una entrada que Core marca como evento no tiene estas claves: se rellenan desde la meta del
		// evento para que la ficha, el correo y el panel no enseñen una actividad sin fecha ni lugar.
		if ( '' === (string) ( $data['fecha_inicio'] ?? '' ) ) {
			$data['fecha_inicio'] = Actividades_Fuente::inicio( $post_id );
		}

		if ( '' === (string) ( $data['fecha_fin'] ?? '' ) ) {
			$data['fecha_fin'] = Actividades_Fuente::fin( $post_id );
		}

		if ( '' === (string) ( $data['ubicacion'] ?? '' ) ) {
			$data['ubicacion'] = Actividades_Fuente::lugar( $post_id );
		}

		$data = Inscripcion_Entrada::rellenar_meta( $data, $post_id );

		return $data;
	}

	/**
	 * Get a single meta value with the prefix.
	 *
	 * @return mixed
	 */
	public static function get_meta_value( int $post_id, string $key, bool $single = true ) {
		return get_post_meta( $post_id, self::META_PREFIX . $key, $single );
	}

	/**
	 * Update a single meta value with the prefix.
	 *
	 * @return mixed
	 */
	public static function update_meta( int $post_id, string $key, mixed $value ) {
		return update_post_meta( $post_id, self::META_PREFIX . $key, $value );
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	public static function get_upcoming( int $limit = 20 ): array {
		// La fuente decide qué es inscribible: el CPT y también las entradas que Core marca como evento.
		return Actividades_Fuente::proximas( $limit );
	}

	/**
	 * Get allowed activity IDs for the current user.
	 * If admin, returns null (all activities).
	 * If monitor, returns array of IDs.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_allowed_activities_ids(): ?array {
		if ( current_user_can( 'manage_options' ) ) {
			return null;
		}

		$user_id     = (string) get_current_user_id();
		$assignments = (array) get_option( 'convoca_enroll_delegados_actividades', array() );
		$ids         = (array) ( $assignments[ $user_id ] ?? array() );

		// Also check for activity meta just in case it was set manually.
		$args  = array(
			'post_type'      => 'actividad',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
			'meta_query'     => array(
				array(
					'key'     => '_convoca_responsables',
					'value'   => '(^|,)' . $user_id . '(,|$)',
					'compare' => 'REGEXP',
				),
			),
		);
		$query = new \WP_Query( $args );
		if ( ! empty( $query->posts ) ) {
			$ids = array_unique( array_merge( $ids, $query->posts ) );
		}

		return ! empty( $ids ) ? array_map( 'intval', $ids ) : array( 0 );
	}

	/**
	 * Traduce las capacidades por entrada de la actividad a la puerta real del producto.
	 *
	 * Va a prioridad 9 para que `map_monitor_caps` (10) siga decidiendo por objeto: un monitor
	 * asignado edita, uno que no lo está no, y nadie borra desde el panel de monitores.
	 *
	 * @param array<int,string> $caps    Capacidades primitivas ya mapeadas.
	 * @param string            $cap     Capacidad comprobada.
	 * @param int               $user_id Usuario.
	 * @param array<int,mixed>  $args    Argumentos; el primero es el ID de la actividad.
	 * @return array<int,string>
	 */
	public function bridge_meta_caps( array $caps, string $cap, int $user_id, array $args ): array {
		unset( $user_id, $args );

		if ( in_array( $cap, array( self::CAP_EDIT_ACTIVIDAD, self::CAP_READ_ACTIVIDAD, self::CAP_DELETE_ACTIVIDAD ), true ) ) {
			return array( 'manage_inscripciones' );
		}

		return $caps;
	}

	/**
	 * Map capabilities for monitors.
	 *
	 * @param array<int, mixed> $args
	 * @param array<string, mixed> $caps
	 * @return array<int|string, mixed>
	 */
	public function map_monitor_caps( array $caps, string $cap, int $user_id, array $args ): array {
		if (
			! in_array( $cap, array( 'edit_post', 'delete_post', 'read_post' ), true ) ||
			empty( $args ) ||
			get_post_type( $args[0] ) !== 'actividad'
		) {
			return $caps;
		}

		$post_id = $args[0];
		$user    = get_userdata( $user_id );

		if ( ! $user || ! in_array( 'monitor_actividad', (array) $user->roles, true ) ) {
			return $caps;
		}

		// If it's a monitor, check if they are assigned.
		$responsables = get_post_meta( $post_id, '_convoca_responsables', true );
		$is_assigned  = false;

		if ( $responsables ) {
			$ids = array_map( 'trim', explode( ',', $responsables ) );
			if ( in_array( (string) $user_id, $ids, true ) ) {
				$is_assigned = true;
			}
		}

		if ( $is_assigned ) {
			switch ( $cap ) {
				case 'edit_post':
				case 'read_post':
					return array( 'manage_inscripciones' ); // Grant permission if they are assigned.
				case 'delete_post':
					return array( 'do_not_allow' ); // Don't allow deletion even if they are assigned.
			}
		}

		return $caps;
	}

	/* ── List Table Columns ────────────────────── */

	/**
	 * Columnas del listado.
	 *
	 * @param array<string, string> $columns Columnas.
	 * @return array<string, string>
	 */
	/**
	 * Columnas del listado.
	 *
	 * @param array<string, mixed> $columns
	 * @return array<string, string>
	 */
	public function list_columns( array $columns ): array {
		$new = array();
		foreach ( $columns as $key => $val ) {
			if ( $key === 'date' ) {
				$new['fecha']        = __( 'Fecha Actividad', 'convoca-enroll' );
				$new['responsables'] = __( 'Responsables', 'convoca-enroll' );
				$new['ubicacion']    = __( 'Ubicación', 'convoca-enroll' );
				$new['plazas']       = __( 'Ocupación', 'convoca-enroll' );
			}
			$new[ $key ] = $val;
		}
		return $new;
	}

	public function list_custom_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'fecha':
				$inicio = get_post_meta( $post_id, '_convoca_fecha_inicio', true );
				$fin    = get_post_meta( $post_id, '_convoca_fecha_fin', true );
				if ( $inicio ) {
					echo '<strong>' . esc_html( \Convoca\Core\Utils::format_date( $inicio, 'd/m/Y H:i' ) ) . '</strong>';
					if ( $fin ) {
						echo '<br><small>' . esc_html( \Convoca\Core\Utils::format_date( $fin, 'd/m/Y H:i' ) ) . '</small>';
					}
				} else {
					echo '—';
				}
				break;

			case 'responsables':
				$ids = get_post_meta( $post_id, '_convoca_responsables', true );
				if ( ! $ids ) {
					echo '—';
					break;
				}
				$ids_arr = explode( ',', $ids );
				$names   = array();
				foreach ( $ids_arr as $uid ) {
					$u = get_userdata( (int) $uid );
					if ( $u ) {
						$names[] = $u->display_name;
					}
				}
				echo esc_html( implode( ', ', $names ) );
				break;

			case 'ubicacion':
				echo esc_html( get_post_meta( $post_id, '_convoca_ubicacion', true ) ?: '—' );
				break;

			case 'plazas':
				$total = (int) get_post_meta( $post_id, '_convoca_plazas_totales', true );
				$disp  = (int) get_post_meta( $post_id, '_convoca_plazas_disponibles', true );
				if ( $total > 0 ) {
					$ocupadas = $total - $disp;
					$pct      = round( ( $ocupadas / $total ) * 100 );
					$color    = $pct >= 90 ? '#b32d2e' : ( $pct >= 50 ? '#996800' : '#00a32a' );
					echo '<strong>' . (int) $ocupadas . '/' . (int) $total . '</strong>';
					echo ' <span style="color:' . esc_attr( $color ) . ';font-size:11px">(' . (int) $pct . '%)</span>';
				} else {
					echo '—';
				}
				break;
		}
	}

	/**
	 * Documentación del método.
	 *
	 * @param array<string, mixed> $columns
	 * @return array<string, mixed>
	 */
	public function list_sortable_columns( array $columns ): array {
		$columns['fecha'] = 'fecha_inicio';
		return $columns;
	}

	public function add_google_photos_metabox(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_meta_box(
			'convoca_enroll_google_photos_status',
			__( 'Google Photos', 'convoca-enroll' ),
			array( $this, 'render_google_photos_metabox' ),
			'actividad',
			'side',
			'low'
		);
	}

	public function render_google_photos_metabox( \WP_Post $post ): void {
		$settings = get_option( 'convoca_enroll_settings', array() );
		if ( empty( $settings['google_photos_enabled'] ) ) {
			echo '<p>' . esc_html__( 'La integración con Google Photos está desactivada.', 'convoca-enroll' ) . '</p>';
			return;
		}

		$google_photos = new Google_Photos();
		if ( ! $google_photos->is_configured() ) {
			echo '<p>' . esc_html__( 'Google Photos no está configurado.', 'convoca-enroll' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=conv-ajustes&tab=google_photos' ) ) . '">' . esc_html__( 'Configurar', 'convoca-enroll' ) . '</a></p>';
			return;
		}

		$album_id     = get_post_meta( $post->ID, '_convoca_google_album_id', true );
		$album_url    = get_post_meta( $post->ID, '_convoca_google_album_url', true );
		$album_shared = get_post_meta( $post->ID, '_convoca_google_album_shared', true );
		$create_album = get_post_meta( $post->ID, '_convoca_google_create_album', true );

		if ( ! $album_id && $create_album !== '0' ) {
			echo '<p><button type="button" class="button button-primary" onclick="bdeCreateAlbum(' . esc_attr( (string) $post->ID ) . ')">' . esc_html__( 'Crear álbum', 'convoca-enroll' ) . '</button></p>';
		} elseif ( $album_id ) {
			echo '<p><strong>' . esc_html__( 'Álbum:', 'convoca-enroll' ) . '</strong> ' . esc_html( $album_id ) . '</p>';
			if ( $album_url ) {
				echo '<p><a href="' . esc_url( $album_url ) . '" target="_blank">' . esc_html__( 'Ver álbum', 'convoca-enroll' ) . '</a></p>';
			}
			if ( $album_shared ) {
				echo '<p style="color:green;">' . esc_html__( '✓ Compartido con participantes', 'convoca-enroll' ) . '</p>';
			} else {
				echo '<p><button type="button" class="button" onclick="bdeShareAlbum(' . esc_attr( (string) $post->ID ) . ')">Compartir con participantes</button></p>';
			}
		}
		?>
		<script>
		function bdeCreateAlbum(activityId) {
			const fd = new FormData();
			fd.append('action', 'convoca_google_photos_create');
			fd.append('activity_id', activityId);
			fd.append('nonce', '<?php echo esc_attr( wp_create_nonce( 'convoca_enroll_google_photos_nonce' ) ); ?>');

			fetch(ajaxurl, { method: 'POST', body: fd })
			.then(res => res.json())
			.then(res => {
				if (res.success) {
					alert('Álbum creado: ' + res.data.album_url);
					location.reload();
				} else {
					alert('Error: ' + res.data);
				}
			}).catch(() => alert('Error de conexión.'));
		}

		function bdeShareAlbum(activityId) {
			if (!confirm('<?php echo esc_js( __( '¿Compartir el álbum con todos los participantes confirmados?', 'convoca-enroll' ) ); ?>')) return;

			const fd = new FormData();
			fd.append('action', 'convoca_google_photos_share');
			fd.append('activity_id', activityId);
			fd.append('nonce', '<?php echo esc_attr( wp_create_nonce( 'convoca_enroll_google_photos_nonce' ) ); ?>');

			fetch(ajaxurl, { method: 'POST', body: fd })
			.then(res => res.json())
			.then(res => {
				if (res.success) {
					alert('Álbum compartido. Se ha notificado a ' + res.data.count + ' participantes.');
					location.reload();
				} else {
					alert('Error: ' + res.data);
				}
			}).catch(() => alert('Error de conexión.'));
		}
		</script>
		<?php
	}

	public function maybe_create_google_album( int $post_id ): void {
		if ( get_post_type( $post_id ) !== 'actividad' ) {
			return;
		}

		// ── Security checks ──
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['convoca_enroll_actividad_metabox_nonce'] ) || ! wp_verify_nonce( $_POST['convoca_enroll_actividad_metabox_nonce'], 'convoca_enroll_actividad_metabox' ) ) {
			return;
		}

		$create_album = get_post_meta( $post_id, '_convoca_google_create_album', true );
		if ( $create_album !== '1' ) {
			return;
		}

		$album_id = get_post_meta( $post_id, '_convoca_google_album_id', true );
		if ( ! empty( $album_id ) ) {
			return;
		}

		$settings = get_option( 'convoca_enroll_settings', array() );
		if ( empty( $settings['google_photos_enabled'] ) ) {
			return;
		}

		$google_photos = new Google_Photos();
		$result        = $google_photos->create_album( $post_id );

		if ( $result ) {
			$google_photos->notify_coordinator( $post_id );
		}
	}

	public function ajax_share_google_album(): void {
		check_ajax_referer( 'convoca_enroll_google_photos_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_post', $_POST['activity_id'] ) ) {
			wp_send_json_error( __( 'Sin permisos', 'convoca-enroll' ) );
		}

		$actividad_id  = absint( $_POST['activity_id'] );
		$google_photos = new Google_Photos();

		$url = $google_photos->share_album( $actividad_id );
		if ( ! $url ) {
			wp_send_json_error( __( 'No se pudo compartir el álbum', 'convoca-enroll' ) );
		}

		$count = $google_photos->notify_participants( $actividad_id );

		wp_send_json_success(
			array(
				'url'   => $url,
				'count' => $count,
			)
		);
	}

	public function ajax_create_google_album(): void {
		check_ajax_referer( 'convoca_enroll_google_photos_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_post', $_POST['activity_id'] ) ) {
			wp_send_json_error( __( 'Sin permisos', 'convoca-enroll' ) );
		}

		$actividad_id  = absint( $_POST['activity_id'] );
		$google_photos = new Google_Photos();

		$result = $google_photos->create_album( $actividad_id );
		if ( ! $result ) {
			wp_send_json_error( __( 'No se pudo crear el álbum', 'convoca-enroll' ) );
		}

		$google_photos->notify_coordinator( $actividad_id );

		wp_send_json_success(
			array(
				'album_id'  => $result['id'],
				'album_url' => $result['url'],
			)
		);
	}

	/**
	 * AJAX: Sync activity with Google Calendar.
	 */
	public function ajax_sync_google_calendar(): void {
		check_ajax_referer( 'convoca_enroll_calendar_nonce', 'nonce' );

		$activity_id = absint( $_POST['activity_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $activity_id ) ) {
			wp_send_json_error( __( 'Permisos insuficientes.', 'convoca-enroll' ) );
		}
		$calendar = new Google_Calendar();

		if ( ! $calendar->is_configured() ) {
			wp_send_json_error( __( 'La integración con Google Calendar no está configurada.', 'convoca-enroll' ) );
		}

		$result = $calendar->sync_event( $activity_id );

		if ( $result ) {
			wp_send_json_success( array( 'id' => $result ) );
		} else {
			wp_send_json_error( __( 'Error al sincronizar con Google Calendar.', 'convoca-enroll' ) );
		}
	}

	/**
	 * AJAX: Delete event from Google Calendar.
	 */
	public function ajax_delete_google_calendar(): void {
		check_ajax_referer( 'convoca_enroll_calendar_nonce', 'nonce' );

		$activity_id = absint( $_POST['activity_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $activity_id ) ) {
			wp_send_json_error( __( 'Permisos insuficientes.', 'convoca-enroll' ) );
		}
		$calendar = new Google_Calendar();

		if ( ! $calendar->is_configured() ) {
			wp_send_json_error( __( 'La integración con Google Calendar no está configurada.', 'convoca-enroll' ) );
		}

		$event_id = get_post_meta( $activity_id, '_convoca_google_event_id', true );
		if ( ! $event_id ) {
			wp_send_json_error( __( 'No hay un evento asociado a esta actividad.', 'convoca-enroll' ) );
		}

		$settings    = get_option( 'convoca_enroll_settings', array() );
		$calendar_id = $settings['google_calendar_id'] ?? 'primary';

		try {
			$post_actividad = get_post( $activity_id );
			if ( $post_actividad instanceof \WP_Post ) {
				$calendar->sync_on_delete( $activity_id, $post_actividad );
			}
			delete_post_meta( $activity_id, '_convoca_google_event_id' );
			delete_post_meta( $activity_id, '_convoca_google_event_link' );
			wp_send_json_success();
		} catch ( \Exception $e ) {
			wp_send_json_error( __( 'Error al eliminar el evento: ', 'convoca-enroll' ) . $e->getMessage() );
		}
	}

	/* ── Public API: activity shortcodes & data (moved from theme) ── */

	/**
	 * [convoca_actividad_meta field="ubicacion"]
	 * Render a single activity meta value, formatted for display.
	 */
	public function shortcode_actividad_meta( mixed $atts ): string {
		$atts = shortcode_atts(
			array( 'field' => 'ubicacion' ),
			$atts,
			'convoca_actividad_meta'
		);

		$id = get_the_ID() ?: get_queried_object_id();
		if ( ! $id || get_post_type( $id ) !== 'actividad' ) {
			return '';
		}

		$meta_key = '_convoca_' . sanitize_key( $atts['field'] );
		$value    = get_post_meta( $id, $meta_key, true );

		if ( '' === $value || null === $value || false === $value ) {
			return '';
		}

		// **`precio` no es ninguna meta.** Las de la actividad son `precio_socio`, `precio_socio_dia` y
		// `precio_general`, así que el formateo y el campo real no se cruzaban nunca: `field="precio_socio"`
		// devolvía `60.5` crudo y `field="precio"` devolvía vacío porque la meta no existe (enroll#37).
		$campos_de_precio = array( 'precio', 'precio_socio', 'precio_socio_dia', 'precio_general' );
		if ( in_array( $atts['field'], $campos_de_precio, true ) ) {
			return (float) $value > 0 ? number_format( (float) $value, 2, ',', '.' ) . ' €' : 'Gratis';
		}
		if ( 'plazas_disponibles' === $atts['field'] ) {
			$total = get_post_meta( $id, '_convoca_plazas_totales', true );
			return (int) $value . ' / ' . (int) $total;
		}
		if ( 'fecha_inicio' === $atts['field'] || 'fecha_fin' === $atts['field'] ) {
			$ts = Fechas::instante( (string) $value );
			return null !== $ts ? date_i18n( 'j M Y', $ts ) : '';
		}

		return esc_html( $value );
	}

	/**
	 * [convoca_inscripcion_actual]
	 * Render the enroll form for the current actividad (singular context).
	 */
	public function shortcode_inscripcion_actual(): string {
		$id     = (int) get_queried_object_id();
		$tipo   = Inscripcion_Entrada::tipo_ficha( $id );
		$es_cpt = 'actividad' === $tipo;

		if ( '' === $tipo ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="convoca-alert convoca-alert--info" style="display:block;padding:15px;margin:10px 0;">' . esc_html__( '💡 Este shortcode debe usarse en la página de una actividad.', 'convoca-enroll' ) . '</div>';
			}
			return '';
		}

		if ( ! $id || $id <= 0 ) {
			return '';
		}

		// Un formulario que ya no puede tramitarse no se pinta: se dice por qué. Va antes
		// de comprobar el formulario para que el aviso salga aunque no esté registrado.
		if ( ! Motor_Inscripcion::esta_abierta( (int) $id ) ) {
			return '<div class="convoca-alert convoca-alert--info" style="display:block;padding:15px;margin:10px 0;">' . esc_html__( 'Esta actividad ya ha finalizado.', 'convoca-enroll' ) . '</div>';
		}

		if ( ! shortcode_exists( 'convoca_form_inscripcion' ) ) {
			return '';
		}

		// Una sola vez por petición: el plugin añade la sección al contenido y un tema
		// puede pintarla además en su plantilla. Con dos, el socio vería dos formularios
		// idénticos apuntándose a la misma actividad. El filtro permite forzar la
		// repetición si algún día hace falta.
		if ( self::$formulario_pintado && ! apply_filters( 'convoca_enroll_form_repetido', false, (int) $id ) ) {
			return '';
		}

		$html = do_shortcode( '[convoca_form_inscripcion id="' . (int) $id . '"]' );

		if ( '' !== trim( $html ) ) {
			self::$formulario_pintado = true;
		}

		return $html;
	}

	/**
	 * Replace %%PLACEHOLDER%% tokens in rendered blocks for activity content.
	 *
	 * @return mixed
	 */
	public function render_activity_placeholders( mixed $html, mixed $block ) {
		if ( strpos( $html, '%%' ) === false ) {
			return $html;
		}
		global $post;
		if ( ! $post || get_post_type( $post ) !== 'actividad' ) {
			return $html;
		}
		$id  = $post->ID;
		$map = array(
			'%%FECHA_INICIO%%' => function () use ( $id ) {
				$v = get_post_meta( $id, '_convoca_fecha_inicio', true );
				return $v ? date_i18n( 'j \\d\\e F \\d\\e\\l Y', strtotime( $v ) ) : '';
			},
			'%%LUGAR%%'        => function () use ( $id ) {
				return esc_html( get_post_meta( $id, '_convoca_lugar', true ) ?: get_post_meta( $id, '_convoca_ubicacion', true ) );
			},
			'%%PRECIO%%'       => function () use ( $id ) {
				$p = (float) get_post_meta( $id, '_convoca_precio', true );
				return $p > 0 ? number_format( $p, 2, ',', '.' ) . ' €' : 'Gratis';
			},
			'%%PLAZAS%%'       => function () use ( $id ) {
				return ( (int) get_post_meta( $id, '_convoca_plazas_disponibles', true ) ) . ' / ' . ( (int) get_post_meta( $id, '_convoca_plazas_totales', true ) );
			},
		);
		foreach ( $map as $k => $fn ) {
			$html = str_replace( $k, $fn(), $html );
		}
		return $html;
	}

	/**
	 * Archive: show only future activities, ordered by start date.
	 *
	 * @return mixed
	 */
	public function archive_future_only( mixed $query ) {
		if ( ! is_admin() && $query->is_post_type_archive( 'actividad' ) && $query->is_main_query() ) {
			$query->set( 'meta_key', '_convoca_fecha_inicio' );
			$query->set( 'meta_compare', '>=' );
			$query->set( 'meta_value', wp_date( 'Y-m-d' ) );
			$query->set( 'orderby', 'meta_value' );
			$query->set( 'order', 'ASC' );
		}
		return $query;
	}

	/**
	 * JSON-LD Event schema for actividad singular views.
	 */
	public function output_event_schema(): void {
		if ( ! is_singular( 'actividad' ) ) {
			return;
		}
		$post_id = get_queried_object_id();
		$post    = get_post( $post_id );

		$start_date = get_post_meta( $post_id, '_convoca_fecha_inicio', true );
		$end_date   = get_post_meta( $post_id, '_convoca_fecha_fin', true );
		$location   = get_post_meta( $post_id, '_convoca_ubicacion', true );
		$plazas_dis = (int) get_post_meta( $post_id, '_convoca_plazas_disponibles', true );

		if ( empty( $start_date ) || null === Fechas::instante( (string) $start_date ) ) {
			return;
		}
		$start_ts = Fechas::instante( (string) $start_date );
		$end_ts   = null !== Fechas::instante( (string) $end_date ) ? Fechas::instante( (string) $end_date ) : $start_ts + 7200;

		$start_iso = wp_date( 'c', $start_ts );
		$end_iso   = wp_date( 'c', $end_ts );

		$availability = ( $plazas_dis > 0 ) ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut';

		$precio_socio     = get_post_meta( $post_id, '_convoca_precio_socio', true );
		$precio_socio_dia = get_post_meta( $post_id, '_convoca_precio_socio_dia', true );
		$precio_general   = get_post_meta( $post_id, '_convoca_precio_general', true );

		$prices       = array_filter(
			array( $precio_socio, $precio_socio_dia, $precio_general ),
			function ( $v ) {
				return '' !== $v && strtolower( $v ) !== 'gratis';
			}
		);
		$lowest_price = ! empty( $prices ) ? min(
			array_map(
				function ( $v ) {
					return (float) preg_replace( '/[^0-9.]/', '', str_replace( ',', '.', $v ) );
				},
				$prices
			)
		) : 0;

		$schema = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'EducationEvent',
			'name'                => get_the_title( $post_id ),
			'description'         => wp_strip_all_tags( get_the_excerpt( $post_id ) ),
			'startDate'           => $start_iso,
			'endDate'             => $end_iso,
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'location'            => array(
				'@type' => 'Place',
				'name'  => $location ? $location : get_bloginfo( 'name' ),
			),
			'offers'              => array(
				'@type'         => 'Offer',
				'price'         => (string) $lowest_price,
				'priceCurrency' => 'EUR',
				'availability'  => $availability,
			),
		);

		echo "\n" . '<script type="application/ld+json" id="convoca-event-schema">' . "\n";
		echo wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		echo "\n" . '</script>' . "\n";
	}
}
