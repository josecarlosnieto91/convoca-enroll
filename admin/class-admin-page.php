<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Admin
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
 * Admin panel: menu, dashboard widget, detail view, and AJAX handlers.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Page {


	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_action( 'wp_ajax_convoca_change_state', array( $this, 'ajax_change_state' ) );
		add_action( 'wp_ajax_convoca_toggle_checkin', array( $this, 'ajax_toggle_checkin' ) );
		add_action( 'wp_ajax_convoca_resend_email', array( $this, 'ajax_resend_email' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'parent_file', array( $this, 'fix_menu_highlight' ) );
		add_filter( 'submenu_file', array( $this, 'fix_submenu_highlight' ) );
		add_action( 'admin_post_convoca_enroll_export_inscripciones_pdf', array( $this, 'handle_export_inscripciones_pdf' ) );
		add_action( 'admin_post_convoca_enroll_retry_email', array( $this, 'handle_retry_email' ) );
		add_action( 'wp_ajax_convoca_save_nota', array( $this, 'ajax_save_nota' ) );
		add_filter( 'admin_body_class', array( $this, 'clase_listado_actividades' ) );
	}

	/**
	 * El listado del CPT de actividades es la pantalla de trabajo del monitor (enroll#207).
	 *
	 * La hoja de estilos del plugin convierte las tablas en tarjetas por debajo de 480 px, pero
	 * cuelga de `.conv-admin`, que en las pantallas propias es el `div.wrap`. Aquí hay que poner
	 * la clase en el `body`.
	 *
	 * @param string $clases Clases del body.
	 * @return string
	 */
	public function clase_listado_actividades( $clases ) {
		if ( ! $this->es_listado_actividades() ) {
			return (string) $clases;
		}

		return trim( (string) $clases . ' conv-admin' );
	}

	/**
	 * ¿Estamos en el listado del CPT de actividades?
	 */
	private function es_listado_actividades(): bool {
		global $pagenow;

		return 'edit.php' === $pagenow
			&& isset( $_GET['post_type'] )
			&& 'actividad' === sanitize_key( wp_unslash( $_GET['post_type'] ) );
	}

	/**
	 * Fix menu highlight for evaluation CPT.
	 *
	 * @return mixed
	 */
	public function fix_menu_highlight( mixed $parent_file ) {
		global $current_screen;
		if ( $current_screen->post_type === 'convoca_evaluacion' ) {
			return 'convoca-enroll';
		}
		return $parent_file;
	}

	/**
	 * Fix submenu highlight for evaluation CPT.
	 *
	 * @return mixed
	 */
	public function fix_submenu_highlight( mixed $submenu_file ) {
		global $current_screen;
		if ( $current_screen->post_type === 'convoca_evaluacion' ) {
			// El submenú apunta al listado del CPT, no a una página propia.
			return 'edit.php?post_type=convoca_evaluacion';
		}
		return $submenu_file;
	}

	public function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		if ( $screen->id !== 'actividad' || ! isset( $_GET['message'] ) ) {
			return;
		}

		$messages = array(
			'convoca_enroll_date_error'            => array(
				'message' => __( 'Error: La fecha de fin no puede ser anterior a la de inicio. Se ha ajustado automáticamente.', 'convoca-enroll' ),
				'type'    => 'danger',
			),
			'convoca_enroll_google_photos_error'   => array(
				'message' => __( 'Google Photos: La integración no está configurada o activada. Se ha desactivado la creación del álbum.', 'convoca-enroll' ),
				'type'    => 'warning',
			),
			'convoca_enroll_google_calendar_error' => array(
				'message' => __( 'Google Calendar: La integración no está configurada o activada. Se ha desactivado la sincronización.', 'convoca-enroll' ),
				'type'    => 'warning',
			),
			'convoca_enroll_plazas_adjusted'       => array(
				'message' => __( 'Aviso: Las plazas disponibles no pueden superar las totales. Se han ajustado automáticamente.', 'convoca-enroll' ),
				'type'    => 'warning',
			),
		);

		$msg = $messages[ wp_unslash( $_GET['message'] ) ] ?? null;
		if ( $msg ) {
			\Convoca\Core\Utils::admin_notice( $msg['message'], $msg['type'] );
		}
	}

	/* ── Menu ──────────────────────────────────── */

	public function add_menu(): void {
		// Una sola familia para las pantallas operativas de Enroll. Antes convivían seis
		// capacidades y el menú principal se abría con `gestionar_miembros`, que es de socios:
		// un rol de inscripciones no veía el plugin y `shop_manager` no veía Informes (enroll#84).
		$cap = 'manage_inscripciones';

		// 1. Menú Principal (Top-level)
		add_menu_page(
			__( 'Inscripciones Convoca', 'convoca-enroll' ),
			__( 'Actividades', 'convoca-enroll' ),
			$cap,
			'convoca-enroll',
			array( $this, 'render_inscripciones' ),
			'dashicons-clipboard',
			27
		);

		// 2. Submenús
		// Note: "Actividades" and "Añadir nueva" submenus are registered.
		// by Admin_Actividades::add_menu() with custom editor pages.

		add_submenu_page(
			'convoca-enroll',
			__( 'Inscripciones', 'convoca-enroll' ),
			__( 'Inscripciones', 'convoca-enroll' ),
			$cap,
			'convoca-enroll',
			array( $this, 'render_inscripciones' )
		);
		// La pantalla de Delegados (enroll#26): estaba escrita y no la llamaba nadie — código muerto.
		// Es la que reparte las actividades entre los monitores, y sin ella el check-in queda en manos del
		// administrador: la persona que está en la puerta con la lista es la que no puede marcar quién vino.
		add_submenu_page(
			'convoca-enroll',
			__( 'Delegados', 'convoca-enroll' ),
			__( 'Delegados', 'convoca-enroll' ),
			'manage_inscripciones',
			'convoca-enroll-delegados',
			array( $this, 'render_delegados' )
		);

		add_submenu_page(
			'convoca-enroll',
			__( 'Añadir inscripción', 'convoca-enroll' ),
			__( 'Añadir inscripción', 'convoca-enroll' ),
			$cap,
			'conv-nueva-inscripcion',
			array( Admin_Inscripcion_Form::class, 'render' )
		);

		// Quien entra con rol de monitor aterriza en su herramienta, no en el escritorio (enroll#188):
		// al hacer login y al pasar por `index.php`. El administrador no se toca. El destino es el
		// listado de actividades del CPT, que ya le enseña solo las suyas (enroll#207).
		add_filter(
			'login_redirect',
			static function ( $destino, $pedido, $usuario ) {
				unset( $pedido );

				if ( $usuario instanceof \WP_User
					&& in_array( 'monitor_actividad', (array) $usuario->roles, true )
					&& ! in_array( 'administrator', (array) $usuario->roles, true )
				) {
					// Al listado propio: `edit.php?post_type=actividad` le responde 403 desde core#148
					// (enroll#209), y con este destino el monitor aterrizaba ahí nada más entrar.
					return admin_url( 'admin.php?page=convoca-enroll-actividades' );
				}

				return (string) $destino;
			},
			10,
			3
		);

		add_action(
			'admin_init',
			static function (): void {
				global $pagenow;

				if ( 'index.php' !== $pagenow || wp_doing_ajax() ) {
					return;
				}

				$usuario = wp_get_current_user();
				if ( ! $usuario->exists() ) {
					return;
				}

				$roles = (array) $usuario->roles;
				if ( in_array( 'monitor_actividad', $roles, true ) && ! in_array( 'administrator', $roles, true ) ) {
					/*
					 * Al listado propio, no a `edit.php?post_type=actividad` (enroll#209): desde que
					 * el monitor no tiene `edit_posts` (core#148), WordPress 7.2 valida la página de
					 * `edit.php` con la primitiva del blog y le responde 403. La primera pantalla que
					 * ve el monitor no puede ser un permiso denegado.
					 */
					wp_safe_redirect( admin_url( 'admin.php?page=convoca-enroll-actividades' ) );
					exit;
				}
			}
		);

		// «Asistencia» ya no es una pantalla propia: el control vive en el detalle de la actividad
		// (`conv-monitor-crm`, enroll#206) y la URL vieja la reenvía `Admin_Monitor_CRM` en
		// `admin_init`. Aquí quedaba un submenú que llevaba a un cuarto camino al mismo sitio.

		// La lista de evaluaciones es la del propio CPT: se enlaza directamente en vez
		// de registrar una página que reenvía. Un `wp_safe_redirect()` dentro del
		// callback de una página se ejecuta con las cabeceras YA enviadas: el 302 no
		// sale, el `exit` corta el render y el admin se queda con una pantalla en
		// blanco (verificado en la demo: HTTP 200 y sin cabecera `Location`).
		add_submenu_page(
			'convoca-enroll',
			__( 'Evaluaciones', 'convoca-enroll' ),
			__( 'Evaluaciones', 'convoca-enroll' ),
			$cap,
			'edit.php?post_type=convoca_evaluacion'
		);

		// Note: "Añadir evaluación" submenu is registered.
		// by Admin_Evaluaciones_Editor::add_menu() with a custom editor page.

		// «Informes de Inscripciones» medía ocupación por actividad, no inscripciones: el título
		// prometía una cosa y la tabla enseñaba otra (enroll#189).
		add_submenu_page(
			'convoca-enroll',
			__( 'Informes de actividad', 'convoca-enroll' ),
			__( 'Informes', 'convoca-enroll' ),
			'manage_inscripciones',
			'conv-informes',
			array( Admin_Reports::class, 'render' )
		);

		add_submenu_page(
			'convoca-enroll',
			__( 'Ajustes', 'convoca-enroll' ),
			__( 'Configuración', 'convoca-enroll' ),
			'manage_options',
			'conv-ajustes',
			array( Admin_Settings::class, 'render' )
		);

		// Los registros se ven en la pantalla consolidada de Core, con filtro por origen y una sola
		// purga (core#144): esta era un subconjunto con su propio borrado y otra fecha. El menú ya no
		// la ofrece; la URL vieja redirige con el origen puesto.
		// La URL vieja no se registra como página: se intercepta en `admin_init` (que corre antes de
		// que WordPress compruebe si la página existe) y se manda a la consolidada. Registrar una
		// página oculta con `null` de padre obliga a un `phpstan-ignore` por un stub más estricto que
		// WordPress; esto es más simple y hace lo mismo.
		add_action(
			'admin_init',
			static function (): void {
				$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
				if ( 'convoca_enroll-logs' === $pagina ) {
					wp_safe_redirect( admin_url( 'admin.php?page=conv-logs-central&filter_context=Enroll' ) );
					exit;
				}
			}
		);

		add_submenu_page(
			'convoca-enroll',
			__( 'Cola de Correos', 'convoca-enroll' ),
			__( 'Cola de Correos', 'convoca-enroll' ),
			'manage_options',
			'conv-email-queue',
			array( $this, 'render_email_queue' )
		);
	}

	/* ── Assets ────────────────────────────────── */

	public function assets( string $hook ): void {
		// El listado del CPT de actividades es la pantalla de actividades del monitor: lleva la
		// misma hoja para que la tabla se lea como tarjetas en móvil (enroll#207).
		if ( 'edit.php' === $hook && $this->es_listado_actividades() ) {
			wp_enqueue_style( 'conv-admin', CONVOCA_ENROLL_URL . 'assets/css/convoca-enroll-admin.css', array( 'convoca-core' ), CONVOCA_ENROLL_VERSION );
			return;
		}

		if ( strpos( $hook, 'conv-' ) === false && strpos( $hook, 'page_conv' ) === false ) {
			return;
		}
		wp_enqueue_style( 'conv-admin', CONVOCA_ENROLL_URL . 'assets/css/convoca-enroll-admin.css', array( 'convoca-core' ), CONVOCA_ENROLL_VERSION );
		wp_enqueue_script( 'conv-admin', CONVOCA_ENROLL_URL . 'assets/js/convoca-enroll-admin.js', array( 'convoca-common-admin-js' ), CONVOCA_ENROLL_VERSION, true );
		wp_localize_script(
			'conv-admin',
			'bdeAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'convoca_enroll_admin_nonce' ),
			)
		);

		if ( strpos( $hook, 'conv-ajustes' ) !== false ) {
			wp_enqueue_media();
		}

		// (Aquí había un bloque que re-encolaba con el handle `conv-admin-js` el mismo
		// convoca-enroll-admin.js que ya encola `conv-admin` arriba: dos descargas y
		// doble ejecución del fichero. Eliminado.)

		if ( isset( $_GET['page'] ) && $_GET['page'] === 'conv-informes' ) {
			wp_enqueue_script( 'chart-js', CONVOCA_ENROLL_URL . 'assets/vendor/chart.umd.min.js', array(), '4.4.1', true );
		}

		// El hook real de esta pantalla es `actividades_page_conv-monitor-crm` (plural):
		// con el singular el JS del CRM no se encolaba nunca y los botones quedaban inertes.
		if ( false !== strpos( (string) $hook, 'conv-monitor-crm' ) ) {
			wp_enqueue_script( 'conv-crm', CONVOCA_ENROLL_URL . 'assets/js/convoca-enroll-crm.js', array( 'convoca-common-admin-js' ), CONVOCA_ENROLL_VERSION, true );
			wp_localize_script(
				'conv-crm',
				'bdeCrm',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'convoca_enroll_attendance_nonce' ),
				)
			);
		}
	}

	/* ── Dashboard widget ──────────────────────── */

	public function dashboard_widget(): void {
		wp_add_dashboard_widget( 'convoca_enroll_stats', __( 'Inscripciones Convoca', 'convoca-enroll' ), array( $this, 'render_widget' ) );
	}

	public function render_widget(): void {
		if ( ! post_type_exists( 'inscripcion' ) ) {
			echo '<p>' . esc_html__( 'El sistema de inscripciones no está activo.', 'convoca-enroll' ) . '</p>';
			return;
		}

		$total     = wp_count_posts( 'inscripcion' );
		$published = $total->publish ?? 0;

		global $wpdb;
		$confirmed = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = %s AND pm.meta_value = 'confirmada'
			   AND p.post_type = 'inscripcion' AND p.post_status = 'publish'",
				CPT_Inscripcion::META_PREFIX . 'estado'
			)
		);

		$waiting = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = %s AND pm.meta_value = 'lista_espera'
			   AND p.post_type = 'inscripcion' AND p.post_status = 'publish'",
				CPT_Inscripcion::META_PREFIX . 'estado'
			)
		);

		$upcoming = count( CPT_Actividad::get_upcoming( 50 ) );
		?>
		<div class="conv-stats-bar">
			<div class="conv-stat">
				<span class="conv-stat-num">
					<?php echo (int) $published; ?>
				</span>
				Total inscripciones
			</div>
			<div class="conv-stat">
				<span class="conv-stat-num">
					<?php echo (int) $confirmed; ?>
				</span>
				Confirmadas
			</div>
			<div class="conv-stat">
				<span class="conv-stat-num">
					<?php echo (int) $waiting; ?>
				</span>
				En espera
			</div>
			<div class="conv-stat">
				<span class="conv-stat-num">
					<?php echo (int) $upcoming; ?>
				</span>
				Actividades próximas
			</div>
		</div>
		<?php
	}

	/* ── List pages ────────────────────────────── */

	public function render_inscripciones(): void {
		// Handle bulk actions.
		$this->handle_bulk_actions();

		// Detail view.
		if ( isset( $_GET['inscripcion_id'] ) ) {
			$this->render_detail( (int) $_GET['inscripcion_id'] );
			return;
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Inscripciones', 'convoca-enroll' ) . '</h1>';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=conv-nueva-inscripcion' ) ) . '" class="page-title-action">' . esc_html__( '+ Nueva inscripción', 'convoca-enroll' ) . '</a>';
		echo '<a href="' . esc_url( admin_url( 'admin-ajax.php?action=convoca_enroll_export_csv&nonce=' . wp_create_nonce( 'convoca_enroll_export_csv' ) ) ) . '" class="page-title-action">' . esc_html__( 'Exportar CSV', 'convoca-enroll' ) . '</a>';
		if ( \Convoca\Core\License_Manager::has_pro( 'pdf_memories' ) ) {
			echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_enroll_export_inscripciones_pdf' ), 'convoca_enroll_export_inscripciones_pdf' ) ) . '" class="page-title-action">' . esc_html__( 'Exportar PDF', 'convoca-enroll' ) . '</a>';
		} else {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=convoca-license' ) ) . '" class="page-title-action" style="opacity:0.6;">🔒 ' . esc_html__( 'Exportar PDF (PRO)', 'convoca-enroll' ) . '</a>';
		}

		require_once CONVOCA_ENROLL_DIR . 'admin/class-admin-inscripciones.php';
		$table = new Inscriptions_List();
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="convoca-enroll">';
		// El nonce tiene que llamarse `_wpnonce` (es lo que busca `check_admin_referer( 'bulk-inscripciones' )`) y
		// tienen que pintarse: con `$display = false` el formulario no lo llevaba y «Confirmar plazas» en lote moría
		// siempre con «¿Seguro que quieres hacer esto?».
		wp_nonce_field( 'bulk-inscripciones', '_wpnonce', true, true );
		$table->search_box( __( 'Buscar', 'convoca-enroll' ), 'convoca-enroll-search' );
		$table->display();
		echo '</form></div>';
	}

	/* ── Activities ────────────────────────────── */

	public function render_actividades(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Gestión de Actividades', 'convoca-enroll' ) . '</h1>';
		echo '<p>' . esc_html__( 'Usa el menú estándar de WordPress para gestionar las actividades o mira el resumen aquí.', 'convoca-enroll' ) . '</p>';

		$upcoming = CPT_Actividad::get_upcoming( 20 );

		echo '<table class="widefat fixed striped">';
		echo '<thead><tr><th>' . esc_html__( 'Título', 'convoca-enroll' ) . '</th><th>' . esc_html__( 'Fecha', 'convoca-enroll' ) . '</th><th>' . esc_html__( 'Aforo', 'convoca-enroll' ) . '</th><th>' . esc_html__( 'Ubicación', 'convoca-enroll' ) . '</th></tr></thead>';
		echo '<tbody>';
		foreach ( $upcoming as $post ) {
			$id          = $post->ID;
			$fecha       = get_post_meta( $id, '_convoca_fecha_inicio', true );
			$total       = (int) get_post_meta( $id, '_convoca_plazas_totales', true );
			$disponibles = (int) get_post_meta( $id, '_convoca_plazas_disponibles', true );
			$ocupadas    = $total - $disponibles;
			$ubicacion   = get_post_meta( $id, '_convoca_ubicacion', true );

			echo '<tr>';
			echo '<td><strong>' . esc_html( $post->post_title ) . '</strong></td>';
			echo '<td>' . esc_html( $fecha ) . '</td>';
			echo '<td>' . (int) $ocupadas . ' / ' . (int) $total . '</td>';
			echo '<td>' . esc_html( $ubicacion ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';
	}

	public function render_delegados(): void {
		if ( ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos para acceder a esta página.', 'convoca-enroll' ) );
		}

		// Handle save.
		if ( isset( $_POST['convoca_enroll_save_delegados'] ) && check_admin_referer( 'convoca_enroll_save_delegados' ) ) {
			$assignments = (array) ( wp_unslash( $_POST['delegados'] ?? array() ) );
			update_option( 'convoca_enroll_delegados_actividades', $assignments );
			echo '<div class="updated"><p>Asignaciones guardadas.</p></div>';
		}

		// Quién puede ser delegado (enroll#26): en una asociación quien lleva una actividad es un voluntario
		// o un monitor, no un editor de contenidos. La lista de antes (administrator, editor, author) dejaba
		// fuera justo a quien hace el check-in en la puerta.
		$delegados           = get_users(
			array(
				'role__in' => array( 'administrator', 'editor', 'author', 'voluntario_aprobado', 'monitor_actividad', 'subscriber', 'socio' ),
				'orderby'  => 'display_name',
				'order'    => 'ASC',
			)
		);
		$actividades         = CPT_Actividad::get_upcoming( 50 );
		$current_assignments = (array) get_option( 'convoca_enroll_delegados_actividades', array() );

		echo '<div class="wrap"><h1>' . esc_html__( 'Configuración de Delegados', 'convoca-enroll' ) . '</h1>';
		echo '<form method="post">';
		wp_nonce_field( 'convoca_enroll_save_delegados' );

		echo '<table class="widefat fixed striped">';
		echo '<thead><tr><th>Delegado</th><th>Actividades Asignadas</th></tr></thead>';
		echo '<tbody>';

		foreach ( $delegados as $user ) {
			$user_id  = $user->ID;
			$assigned = (array) ( $current_assignments[ $user_id ] ?? array() );

			echo '<tr>';
			echo '<td><strong>' . esc_html( $user->display_name ) . '</strong> (' . esc_html( $user->user_email ) . ')</td>';
			echo '<td>';
			echo '<select name="delegados[' . esc_attr( $user_id ) . '][]" multiple style="width:100%; height:120px;">';
			foreach ( $actividades as $act ) {
				$sel = in_array( (string) $act->ID, array_map( 'strval', $assigned ), true ) ? 'selected' : '';
				echo '<option value="' . esc_attr( $act->ID ) . '" ' . esc_attr( $sel ) . '>' . esc_html( $act->post_title ) . ' (' . esc_html( get_post_meta( $act->ID, '_convoca_fecha_inicio', true ) ) . ')</option>';
			}
			echo '</select>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		submit_button( __( 'Guardar Asignaciones', 'convoca-enroll' ), 'primary', 'convoca_enroll_save_delegados' );
		echo '</form></div>';
	}

	/**
	 * IDs de inscripción seleccionados en la acción masiva.
	 *
	 * La tabla emite los checkboxes como `ids[]` (`Inscriptions_List::column_cb`),
	 * pero el manejador leía `$_GET['inscripcion']`: el array llegaba SIEMPRE vacío y
	 * la acción «Confirmar plazas» no hacía nada al seleccionar filas, sin ningún
	 * error a la vista. Se aceptan los dos nombres.
	 *
	 * @param array $peticion Normalmente `$_GET`.
	 * @return int[] IDs saneados (sin ceros ni duplicados).
	 * @param array<string, mixed> $peticion
	 */
	public static function ids_de_la_peticion( array $peticion ): array {
		$crudos = $peticion['ids'] ?? $peticion['inscripcion'] ?? array();
		$ids    = array_map( 'intval', (array) $crudos );
		$ids    = array_filter( $ids, static fn( $id ) => $id > 0 );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * ¿Cabe otra inscripción confirmada en esta actividad?
	 *
	 * El aforo máximo es `_convoca_plazas_totales`, la clave que usa el CPT de
	 * actividades para todo lo demás: `_convoca_aforo` no existe en ninguna
	 * instalación (0 filas en toda la base de la demo).
	 *
	 * La ocupación se **cuenta**, no se lee de `_convoca_plazas_ocupadas`: ese meta
	 * no lo escribe nadie en todo el ecosistema (solo se leía aquí), así que valía
	 * siempre 0. Con los dos ceros la comprobación daba `0 >= 0` y la acción masiva
	 * saltaba TODAS las inscripciones por «falta de aforo» sin confirmar ninguna.
	 *
	 * DECISIÓN (12/10/2026): `_convoca_plazas_ocupadas` queda **retirado** como fuente
	 * de ocupación. No se mantiene y **no debe leerse**: el dato bueno es
	 * `CPT_Inscripcion::count_by_activity()`. Si algún día hace falta un contador
 * cacheado, tendrá que tener su escritor en el mismo commit que su lectura.
 *
 * @param int $actividad_id Actividad a comprobar.
	 * @return bool True si hay sitio (o si la actividad no tiene aforo configurado).
	 */
	public static function hay_aforo( int $actividad_id ): bool {
		$aforo_max = (int) get_post_meta( $actividad_id, '_convoca_plazas_totales', true );
		if ( $aforo_max <= 0 ) {
			// Compatibilidad con instalaciones que sí declaren `_convoca_aforo`.
			$aforo_max = (int) get_post_meta( $actividad_id, '_convoca_aforo', true );
		}
		if ( $aforo_max <= 0 ) {
			// Sin aforo configurado no hay tope: no se salta nada por capacidad.
			return true;
		}

		$stats    = CPT_Inscripcion::count_by_activity( $actividad_id );
		$ocupadas = 0;
		foreach ( \Convoca\Enroll\Estados::ocupan_plaza() as $estado_que_ocupa ) {
			$ocupadas += (int) ( $stats[ $estado_que_ocupa ] ?? 0 );
		}

		return $ocupadas < $aforo_max;
	}

	private function handle_bulk_actions(): void {
		$action = wp_unslash( $_GET['action'] ?? $_GET['action2'] ?? '' );
		if ( $action !== 'confirmar_plazas' ) {
			return;
		}

		check_admin_referer( 'bulk-inscripciones' );

		$ids = self::ids_de_la_peticion( $_GET );
		if ( empty( $ids ) ) {
			return;
		}

		$confirmed        = 0;
		$skipped_capacity = 0;
		$skipped_state    = 0;

		foreach ( $ids as $id ) {
			$estado = CPT_Inscripcion::get_meta( $id, 'estado' );

			// Skip if not in a confirmable state.
			if ( ! in_array( $estado, array( 'pendiente', 'pendiente_pago' ), true ) ) {
				++$skipped_state;
				continue;
			}

			$actividad_id = (int) CPT_Inscripcion::get_meta( $id, 'actividad_id' );

			if ( ! self::hay_aforo( $actividad_id ) ) {
				++$skipped_capacity;
				continue;
			}

			$res = Motor_Inscripcion::confirmar( $id );
			if ( ! is_wp_error( $res ) ) {
				++$confirmed;
			}
		}

		$message = sprintf(
			/* translators: %d: number of confirmed enrollments */
			__( '%d inscripciones confirmadas.', 'convoca-enroll' ),
			$confirmed
		);

		if ( $skipped_capacity > 0 || $skipped_state > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %1$d: skipped due to capacity, %2$d: skipped due to non-confirmable state */
				__( '(%1$d saltadas por falta de aforo, %2$d por estado no confirmable).', 'convoca-enroll' ),
				$skipped_capacity,
				$skipped_state
			);
		}

		\Convoca\Core\Utils::set_admin_notice( $message, 'success' );
	}



	private function render_detail( int $id ): void {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'inscripcion' ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Inscripción no encontrada.', 'convoca-enroll' ) . '</p></div>';
			return;
		}

		$m = fn( $k ) => CPT_Inscripcion::get_meta( $id, $k );

		$act_id = (int) $m( 'actividad_id' );
		$act    = get_post( $act_id );
		$estado = $m( 'estado' );
		?>
		<div class="wrap">
			<h1>
				<?php echo esc_html( $m( 'nombre' ) ?: $post->post_title ); ?> —
				<?php echo wp_kses_post( CPT_Inscripcion::badge( $estado ) ); ?>
			</h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=convoca-enroll' ) ); ?>">&larr; Volver al listado</a>
			</p>

			<div class="conv-detail-grid">
				<div class="conv-detail-card">
					<h3>Datos personales</h3>
					<table class="widefat">
						<tr>
							<th>Nombre</th>
							<td>
								<?php echo esc_html( $m( 'nombre' ) ?: $post->post_title ); ?>
							</td>
						</tr>
						<tr>
							<th>Email</th>
							<td><a href="mailto:<?php echo esc_attr( $m( 'email' ) ); ?>">
									<?php echo esc_html( $m( 'email' ) ); ?>
								</a></td>
						</tr>
						<tr>
							<th>Teléfono</th>
							<td>
								<?php echo esc_html( $m( 'telefono' ) ); ?>
							</td>
						</tr>
						<tr>
							<th>Socio/a</th>
							<td>
								<?php echo $m( 'es_socio' ) === '1' ? 'Sí' : 'No'; ?>
							</td>
						</tr>
						<tr>
							<th>Fecha inscripción</th>
							<td>
								<?php echo get_the_date( 'd/m/Y H:i', $post ); ?>
							</td>
						</tr>
					</table>
				</div>

				<div class="conv-detail-card">
					<h3>Actividad</h3>
					<table class="widefat">
						<tr>
							<th>Actividad</th>
							<td>
								<?php echo $act ? esc_html( $act->post_title ) : '—'; ?>
							</td>
						</tr>
						<tr>
							<th>Fecha</th>
							<td>
								<?php echo esc_html( get_post_meta( $act_id, '_convoca_fecha_inicio', true ) ); ?>
							</td>
						</tr>
						<tr>
							<th>Ubicación</th>
							<td>
								<?php echo esc_html( get_post_meta( $act_id, '_convoca_ubicacion', true ) ); ?>
							</td>
						</tr>
						<tr>
							<th>Consentimiento</th>
							<td>v
								<?php echo esc_html( $m( 'consentimiento_version' ) ); ?> ·
								<?php echo esc_html( $m( 'consentimiento_timestamp' ) ); ?>
							</td>
						</tr>
						<tr>
							<th>Notas</th>
							<td>
								<?php echo esc_html( $m( 'notas' ) ); ?>
							</td>
						</tr>
					</table>
				</div>
			</div>

			<!-- Quick state change -->
			<div class="conv-detail-card" style="margin-top:1.5rem">
				<h3>Estado y Pago</h3>
				<form id="conv-state-form">
					<input type="hidden" name="inscripcion_id" value="<?php echo esc_attr( (string) $id ); ?>">

					<p>
						<label><strong>Estado:</strong></label><br>
						<select name="estado">
							<?php foreach ( CPT_Inscripcion::labels() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $estado, $key ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>

					<p>
						<label>
							<input type="hidden" name="pagado" value="0">
							<input type="checkbox" name="pagado" value="1" <?php checked( $m( 'pagado' ), '1' ); ?>>
							<strong>Marcado como pagado</strong>
						</label>
					</p>

					<button type="submit" class="button button-primary">Guardar cambios</button>
				</form>

				<div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee;">
					<button type="button" id="conv-resend-email" class="button" data-id="<?php echo esc_attr( (string) $id ); ?>">
						✉️ Reenviar email de confirmación
					</button>
					<span class="spinner"></span>
				</div>
			</div>

			<!-- Internal notes -->
			<div class="conv-detail-card" style="margin-top:1.5rem">
				<h3>📝 <?php esc_html_e( 'Notas internas', 'convoca-enroll' ); ?></h3>
				<textarea id="conv-internal-notes" rows="4" style="width:100%;"><?php echo esc_textarea( class_exists( '\\Convoca\\Members\\Datos_Socio' ) ? \Convoca\Members\Datos_Socio::leer_meta( $id, 'notas' ) : get_post_meta( $id, '_convoca_notas', true ) ); ?></textarea>
				<div style="margin-top:8px;display:flex;gap:10px;align-items:center;">
					<button type="button" id="conv-save-notes" class="convoca-btn convoca-btn-outline" data-id="<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Guardar nota', 'convoca-enroll' ); ?></button>
					<span id="conv-notes-status" style="font-size:12px;color:#999;"></span>
				</div>
			</div>
			<script>
			(function(){
				var btn = document.getElementById('conv-save-notes');
				var ta = document.getElementById('conv-internal-notes');
				var st = document.getElementById('conv-notes-status');
				if (!btn || !ta) return;
				function save() {
					var fd = new FormData();
					fd.append('action', 'convoca_enroll_save_nota');
					fd.append('id', btn.dataset.id);
					fd.append('notas', ta.value);
					fd.append('nonce', '<?php echo esc_js( wp_create_nonce( 'convoca_enroll_admin_nonce' ) ); ?>');
					st.textContent = '<?php echo esc_js( __( 'Guardando...', 'convoca-enroll' ) ); ?>';
					fetch(ajaxurl, { method: 'POST', body: fd })
						.then(r => r.json())
						.then(r => { st.textContent = r.success ? '<?php echo esc_js( __( '✓ Guardado', 'convoca-enroll' ) ); ?>' : '<?php echo esc_js( __( 'Error', 'convoca-enroll' ) ); ?>'; })
						.catch(() => { st.textContent = '<?php echo esc_js( __( 'Error de conexión', 'convoca-enroll' ) ); ?>'; });
				}
				btn.addEventListener('click', save);
				// Also save on blur if content changed.
				var orig = ta.value;
				ta.addEventListener('blur', function() { if (ta.value !== orig) { orig = ta.value; save(); } });
			})();
			</script>
		</div>
		<?php
	}

	/* ── AJAX: state change ────────────────────── */

	public function ajax_change_state(): void {
		check_ajax_referer( 'convoca_enroll_admin_nonce', 'nonce' );

		$id = (int) ( wp_unslash( $_POST['inscripcion_id'] ?? 0 ) );

		// Cambiar estado o pago exige capacidad de gestión, no la de check-in (que solo marca
		// asistencia), y responsabilidad sobre la actividad de la inscripción (H-020).
		if ( ! current_user_can( 'manage_inscripciones' ) && ! current_user_can( 'convoca_manage_enroll' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Sin permisos.', 'convoca-enroll' ) );
		}

		if ( ! $this->inscripcion_en_ambito( $id ) ) {
			wp_send_json_error( __( 'Sin permisos para esta inscripción.', 'convoca-enroll' ) );
		}

		$estado = sanitize_text_field( wp_unslash( $_POST['estado'] ?? '' ) );

		if ( ! in_array( $estado, CPT_Inscripcion::STATES, true ) ) {
			wp_send_json_error( __( 'Estado no válido.', 'convoca-enroll' ) );
		}

		$pagado = $this->pagado_del_formulario();

		$current_estado = CPT_Inscripcion::get_meta( $id, 'estado' );
		if ( $estado !== $current_estado ) {
			if ( $estado === 'cancelada' ) {
				$result = Motor_Inscripcion::cancelar( $id );
			} elseif ( $estado === 'confirmada' ) {
				// La casilla «pagado» es la prueba del cobro en mano. Antes se guardaba y aun así
				// `confirmar()` se llamaba sin ella: en una actividad de pago el panel rechazaba
				// confirmar algo ya cobrado, mientras la REST sí lo permitía (enroll#164).
				$result = Motor_Inscripcion::confirmar( $id, '1' === $pagado );
			} else {
				$result = \Convoca\Enroll\Estados::cambiar( $id, $estado, 'cambio manual' );
			}

			if ( is_wp_error( $result ) ) {
				// No se toca «pagado»: si la confirmación falló, marcarlo cobrado dejaría la
				// inscripción como pagada y sin plaza (el mismo caso que enroll#159).
				wp_send_json_error( $result->get_error_message() );
			}
		}

		if ( null !== $pagado ) {
			CPT_Inscripcion::update_meta( $id, 'pagado', $pagado );
		}

		wp_send_json_success();
	}

	/**
	 * ¿La inscripción pertenece a una actividad que este usuario puede gestionar?
	 *
	 * La capacidad global no basta: el ámbito sale de la actividad concreta y no del nonce (H-020).
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return bool
	 */
	private function inscripcion_en_ambito( int $inscripcion_id ): bool {
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();

		if ( null === $allowed_ids ) {
			return true;
		}

		$actividad_id = (int) CPT_Inscripcion::get_meta( $inscripcion_id, 'actividad_id' );

		return in_array( $actividad_id, $allowed_ids, true );
	}

	/**
	 * Valor de «pagado» que trae el formulario, o `null` si no lo trae.
	 *
	 * Solo se toca «pagado» si el formulario lo manda: antes, cambiar de estado sin marcar la
	 * casilla ponía pagado=0 y los informes de ingresos se vaciaban (auditoría 2026-12, enroll#155).
	 * El formulario manda siempre el campo (oculto a 0 + casilla a 1).
	 *
	 * @return string|null
	 */
	private function pagado_del_formulario(): ?string {
		if ( ! array_key_exists( 'pagado', $_POST ) ) {
			return null;
		}

		return '1' === sanitize_text_field( wp_unslash( $_POST['pagado'] ) ) ? '1' : '0';
	}

	/**
	 * AJAX handler to toggle check-in status.
	 */
	public function ajax_toggle_checkin(): void {
		check_ajax_referer( 'convoca_enroll_admin_nonce', 'nonce' );

		$id = (int) ( wp_unslash( $_POST['inscripcion_id'] ?? 0 ) );
		if ( ! $id ) {
			wp_send_json_error( __( 'ID de inscripción no válido.', 'convoca-enroll' ) );
		}

		// Permissions check: asistencia sí, pero siempre dentro de sus actividades.
		if ( ! current_user_can( 'convoca_manage_checkin' ) && ! current_user_can( 'manage_inscripciones' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Sin permisos.', 'convoca-enroll' ) );
		}

		if ( ! $this->inscripcion_en_ambito( $id ) ) {
			wp_send_json_error( __( 'Sin permisos.', 'convoca-enroll' ) );
		}

		$current = CPT_Inscripcion::get_meta( $id, 'asistencia' );

		if ( 'si' === $current ) {
			// Desmarcar es una corrección: se permite siempre y retira las horas acreditadas.
			Motor_Inscripcion::cambiar_asistencia( $id, 'no' );

			wp_send_json_success(
				array(
					'asistencia' => 'no',
					'label'      => __( 'Pendiente', 'convoca-enroll' ),
				)
			);
		}

		// Marcar pasa por la misma puerta que el escáner: estado vigente, ventana de la actividad,
		// hora y usuario. Antes el botón de la lista marcaba canceladas y no dejaba hora (enroll#81).
		$resultado = Checkin::registrar( $id, get_current_user_id() );

		if ( is_wp_error( $resultado ) ) {
			wp_send_json_error( $resultado->get_error_message() );
		}

		wp_send_json_success(
			array(
				'asistencia'      => 'si',
				'label'           => __( 'Registrado', 'convoca-enroll' ),
				'already_checked' => (bool) $resultado['ya_marcada'],
				'hora'            => (string) $resultado['hora'],
			)
		);
	}

	/**
	 * AJAX handler to resend the confirmation email.
	 */
	public function ajax_resend_email(): void {
		check_ajax_referer( 'convoca_enroll_admin_nonce', 'nonce' );

		$id = (int) ( wp_unslash( $_POST['inscripcion_id'] ?? 0 ) );
		if ( ! $id ) {
			wp_send_json_error( __( 'ID de inscripción no válido.', 'convoca-enroll' ) );
		}

		// Permissions check: reenviar es gestión de la inscripción, no check-in, y con ámbito.
		if ( ! current_user_can( 'manage_inscripciones' ) && ! current_user_can( 'convoca_manage_enroll' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Sin permisos.', 'convoca-enroll' ) );
		}

		if ( ! $this->inscripcion_en_ambito( $id ) ) {
			wp_send_json_error( __( 'Sin permisos.', 'convoca-enroll' ) );
		}

		$automation = new Email_Automation();
		$res        = $automation->resend_confirmation( $id );

		if ( $res ) {
			wp_send_json_success( __( 'Email enviado correctamente.', 'convoca-enroll' ) );
		} else {
			wp_send_json_error( __( 'Error al enviar el email.', 'convoca-enroll' ) );
		}
	}

	public function handle_export_inscripciones_pdf(): void {
		if ( ! wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ?? '' ), 'convoca_enroll_export_inscripciones_pdf' ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-enroll' ) );
		}
		if ( ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-enroll' ) );
		}

		$args  = array(
			'post_type'      => 'inscripcion',
			'posts_per_page' => 5000,
			'post_status'    => 'publish',
			'no_found_rows'  => true,
		);

		// El PDF no puede ser una puerta trasera al ámbito: quien gestiona solo sus actividades
		// exporta solo las inscripciones de esas actividades (H-019).
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();
		if ( null !== $allowed_ids ) {
			$args['meta_query'] = array(
				array(
					'key'     => CPT_Inscripcion::META_PREFIX . 'actividad_id',
					'value'   => $allowed_ids,
					'compare' => 'IN',
				),
			);
		}

		$query = new \WP_Query( $args );

		$headers = array( __( 'Nombre', 'convoca-enroll' ), __( 'Email', 'convoca-enroll' ), __( 'Estado', 'convoca-enroll' ), __( 'Actividad', 'convoca-enroll' ) );
		$rows    = array();
		foreach ( $query->posts as $post ) {
			$act_id    = CPT_Inscripcion::get_meta( $post->ID, 'actividad_id' );
			$act_title = $act_id ? ( get_post( $act_id )?->post_title ?? '' ) : '';
			$rows[]    = array(
				CPT_Inscripcion::get_meta( $post->ID, 'nombre' ),
				CPT_Inscripcion::get_meta( $post->ID, 'email' ),
				CPT_Inscripcion::get_meta( $post->ID, 'estado' ),
				$act_title,
			);
		}

		\Convoca\Core\convoca_export_pdf( __( 'Listado de Inscripciones', 'convoca-enroll' ), $headers, $rows, 'inscripciones-convoca' );
	}

	public function render_email_queue(): void {
		require_once __DIR__ . '/class-email-queue-list.php';
		$table = new Email_Queue_List();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1>📧 <?php esc_html_e( 'Cola de Correos', 'convoca-enroll' ); ?></h1>
			<form method="get">
				<input type="hidden" name="page" value="conv-email-queue">
				<?php $table->search_box( __( 'Buscar', 'convoca-enroll' ), 'email_search' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	public function handle_retry_email(): void {
		$id = (int) ( wp_unslash( $_GET['id'] ?? 0 ) );
		if ( ! $id || ! wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ?? '' ), 'convoca_enroll_retry_' . $id ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-enroll' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-enroll' ) );
		}

		global $wpdb;
		$table = \Convoca\Enroll\Email_Queue::get_table_name();
		$wpdb->update(
			$table,
			array(
				'status'        => 'pending',
				'retries'       => 0,
				'next_retry_at' => null,
			),
			array( 'id' => $id )
		);

		wp_safe_redirect( admin_url( 'admin.php?page=conv-email-queue' ) );
		exit;
	}

	public function ajax_save_nota(): void {
		check_ajax_referer( 'convoca_enroll_admin_nonce', 'nonce' );
		$id = (int) ( wp_unslash( $_POST['id'] ?? 0 ) );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( __( 'No tienes permisos.', 'convoca-enroll' ) );
		}
		$notas = sanitize_textarea_field( wp_unslash( $_POST['notas'] ?? '' ) );
		update_post_meta( $id, '_convoca_notas', $notas );
		\Convoca\Core\Logger::info( "Nota actualizada en inscripción #$id", 'Enroll/Admin', $id );
		wp_send_json_success( __( 'Nota guardada.', 'convoca-enroll' ) );
	}
}
