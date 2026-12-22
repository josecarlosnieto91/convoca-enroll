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
 * Admin list table: Activities with metrics and custom editor.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Controller class for Activity management in Admin.
 * Does NOT extend WP_List_Table to avoid premature initialization errors.
 */
class Admin_Actividades extends \Convoca\Core\Admin\Pantalla_Admin {


	/**
	 * Ganchos de la pantalla, en una lista en vez del constructor copiado.
	 *
	 * Los ganchos, el orden y las prioridades son los de antes: lo que cambia es dónde está escrito el
	 * constructor, que estaba copiado en las pantallas del ecosistema. El redirect del editor y el nodo
	 * de la barra de administración también vienen del andamiaje compartido.
	 *
	 * @return array<string, string|array<int, int|string>> Gancho => método de esta clase.
	 */
	protected function ganchos(): array {
		return array(
			'admin_menu'                              => 'add_menu',
			'admin_post_convoca_save_actividad_admin' => 'handle_save_admin',
			'admin_enqueue_scripts'                   => 'enqueue_assets',
			'load-post-new.php'                       => 'redirigir_editor_propio',
			'load-post.php'                           => 'redirigir_editor_propio',
			'admin_bar_menu'                          => array( 'apuntar_nodo_barra', 80 ),
			'admin_post_convoca_enroll_duplicate_actividad' => 'handle_duplicate',
			'admin_post_convoca_enroll_crear_anuncio' => 'handle_crear_anuncio',
		);
	}

	/**
	 * Editor propio de las actividades: al que se lleva el editor estándar de WordPress.
	 *
	 * @return array{tipo: string, slug: string}
	 */
	protected function editor_propio(): ?array {
		return array(
			'tipo' => 'actividad',
			'slug' => 'convoca-enroll-actividad-editor',
		);
	}

	/**
	 * Nodo «Añadir nueva» de la barra de administración.
	 *
	 * @return array{nodo: string, slug: string}
	 */
	protected function nodo_barra(): ?array {
		return array(
			'nodo' => 'new-actividad',
			'slug' => 'convoca-enroll-actividad-editor',
		);
	}

	public function add_menu(): void {
		$this->registrar_subpagina(
			'convoca-enroll',
			__( 'Actividades', 'convoca-enroll' ),
			__( 'Actividades', 'convoca-enroll' ),
			'manage_inscripciones',
			'convoca-enroll-actividades',
			array( $this, 'render_page' )
		);

		$this->registrar_subpagina(
			'convoca-enroll',
			__( 'Añadir nueva actividad', 'convoca-enroll' ),
			__( 'Añadir nueva', 'convoca-enroll' ),
			'manage_inscripciones',
			'convoca-enroll-actividad-editor',
			array( $this, 'render_editor' )
		);
	}

	public function render_page(): void {
		$table = new Admin_Actividades_List();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Gestión de Actividades', 'convoca-enroll' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=actividad' ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Añadir nueva', 'convoca-enroll' ); ?>
			</a>
			<hr class="wp-header-end">

			<?php
			// Aviso de guardado: la pantalla se recarga tras guardar y sin esto no dice nada. Enroll#16.
			$convoca_aviso = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
			if ( 'saved' === $convoca_aviso ) :
				?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Actividad guardada.', 'convoca-enroll' ); ?></p>
				</div>
				<?php
			endif;
			?>

			<form method="get">
				<input type="hidden" name="page" value="convoca-enroll-actividades">
				<?php
				$table->search_box( __( 'Buscar actividades', 'convoca-enroll' ), 'convoca-enroll-search' );
				$table->display();
				?>
			</form>
		</div>
		<style>
			.column-fecha { width: 150px; }
			.column-plazas { width: 80px; }
			.column-ocupacion { width: 120px; }
		</style>
		<?php
	}

	/**
	 * Enqueue assets for the custom editor.
	 */
	public function enqueue_assets( mixed $hook ): void {
		if ( strpos( $hook, 'convoca-enroll-actividad-editor' ) !== false ) {
			$this->encolar_estilo_comun();
		}
	}

	/**
	 * Render the custom editor page.
	 */
	public function render_editor(): void {
		$post_id   = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$actividad = $post_id ? get_post( $post_id ) : null;

		$meta = array();
		foreach ( CPT_Actividad::META_KEYS as $key ) {
			$meta[ $key ] = $post_id ? get_post_meta( $post_id, '_convoca_' . $key, true ) : '';
		}

		// `META_KEYS` fija las claves: se garantizan todas antes de pintar el formulario.
		$meta = array_merge( array_fill_keys( CPT_Actividad::META_KEYS, '' ), $meta );

		// Defaults for new activity.
		if ( ! $post_id ) {
			$zona                 = Fechas::zona();
			$meta['fecha_inicio'] = ( new \DateTimeImmutable( 'tomorrow 10:00', $zona ) )->format( 'Y-m-d\TH:i' );
			$meta['fecha_fin']    = ( new \DateTimeImmutable( 'tomorrow 14:00', $zona ) )->format( 'Y-m-d\TH:i' );
			// «Plazas por defecto» de Ajustes → General (issue #60): estaba guardada y no se leía.
			$settings_plazas        = get_option( 'convoca_enroll_settings', array() );
			$plazas_defecto         = absint( is_array( $settings_plazas ) ? ( $settings_plazas['plazas_por_defecto'] ?? 0 ) : 0 );
			$meta['plazas_totales'] = $plazas_defecto > 0 ? $plazas_defecto : 20;
			$meta['precio_socio']   = 0;
			$meta['requiere_pago']  = 0;
		}

		$title = $actividad ? __( 'Editar Actividad', 'convoca-enroll' ) : __( 'Nueva Actividad', 'convoca-enroll' );
		$users = get_users( array( 'role__in' => array( 'administrator', 'shop_manager', 'monitor' ) ) );

		?>
		<div class="wrap convoca-admin">
			<h1><?php echo esc_html( $title ); ?></h1>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="conv-form-custom">
				<input type="hidden" name="action" value="convoca_save_actividad_admin">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $post_id ); ?>">
				<?php wp_nonce_field( 'convoca_enroll_save_actividad_nonce' ); ?>

				<div class="conv-grid conv-grid--2">
					<div class="conv-card">
						<div class="conv-card-header">
							<h2><?php esc_html_e( 'Información Principal', 'convoca-enroll' ); ?></h2>
						</div>
						<div class="conv-card-body">
							<div class="convoca-field">
								<label for="title"><?php esc_html_e( 'Título de la Actividad', 'convoca-enroll' ); ?> *</label>
								<input type="text" name="post_title" id="title" value="<?php echo $actividad ? esc_attr( $actividad->post_title ) : ''; ?>" required>
							</div>

							<div class="convoca-field">
								<label for="description"><?php esc_html_e( 'Descripción Completa', 'convoca-enroll' ); ?></label>
								<textarea name="post_content" id="description" rows="15"><?php echo $actividad ? esc_textarea( $actividad->post_content ) : ''; ?></textarea>
							</div>

							<div class="convoca-field">
								<label for="excerpt"><?php esc_html_e( 'Resumen Corto (para listados)', 'convoca-enroll' ); ?></label>
								<textarea name="post_excerpt" id="excerpt" rows="3"><?php echo $actividad ? esc_textarea( $actividad->post_excerpt ) : ''; ?></textarea>
							</div>
						</div>
					</div>

					<div class="conv-card">
						<div class="conv-card-header">
							<h2><?php esc_html_e( 'Configuración y Logística', 'convoca-enroll' ); ?></h2>
						</div>
						<div class="conv-card-body">
							<div class="conv-grid conv-grid--2">
								<div class="conv-field">
									<label for="fecha_inicio"><?php esc_html_e( 'Fecha y Hora Inicio', 'convoca-enroll' ); ?> *</label>
									<input type="datetime-local" name="fecha_inicio" id="fecha_inicio" value="<?php echo esc_attr( str_replace( ' ', 'T', substr( $meta['fecha_inicio'], 0, 16 ) ) ); ?>" required>
								</div>
								<div class="conv-field">
									<label for="fecha_fin"><?php esc_html_e( 'Fecha y Hora Fin', 'convoca-enroll' ); ?></label>
									<input type="datetime-local" name="fecha_fin" id="fecha_fin" value="<?php echo esc_attr( str_replace( ' ', 'T', substr( $meta['fecha_fin'], 0, 16 ) ) ); ?>">
								</div>
							</div>

							<div class="conv-field">
								<label for="ubicacion"><?php esc_html_e( 'Ubicación / Punto de encuentro', 'convoca-enroll' ); ?></label>
								<input type="text" name="ubicacion" id="ubicacion" value="<?php echo esc_attr( $meta['ubicacion'] ); ?>" class="widefat">
							</div>

							<div class="conv-grid conv-grid--2">
								<div class="conv-field">
									<label for="plazas_totales"><?php esc_html_e( 'Plazas Totales', 'convoca-enroll' ); ?></label>
									<input type="number" name="plazas_totales" id="plazas_totales" value="<?php echo (int) $meta['plazas_totales']; ?>" min="0">
								</div>
								<div class="conv-field">
									<label for="precio_socio"><?php esc_html_e( 'Precio Socio (€)', 'convoca-enroll' ); ?></label>
									<input type="number" name="precio_socio" id="precio_socio" value="<?php echo esc_attr( $meta['precio_socio'] ); ?>" step="0.01">
								</div>
							</div>

							<div class="conv-field">
								<label>
									<input type="checkbox" name="requiere_pago" value="1" <?php checked( $meta['requiere_pago'], '1' ); ?>>
									<?php esc_html_e( 'Requiere pago previo', 'convoca-enroll' ); ?>
								</label>
							</div>

							<div class="conv-field">
								<label>
									<input type="checkbox" name="actividad_externa" value="1" <?php checked( $meta['actividad_externa'], '1' ); ?>>
									<?php esc_html_e( 'Es una actividad externa', 'convoca-enroll' ); ?>
								</label>
							</div>

							<div class="conv-field">
								<label for="responsables"><?php esc_html_e( 'Monitores / Responsables', 'convoca-enroll' ); ?></label>
								<div class="conv-checkbox-list" style="max-height: 150px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">
									<?php
									$current_resp = is_array( $meta['responsables'] ) ? $meta['responsables'] : explode( ',', (string) $meta['responsables'] );
									foreach ( $users as $user ) :
										?>
										<label style="display: block; margin-bottom: 5px;">
											<input type="checkbox" name="responsables[]" value="<?php echo esc_attr( $user->ID ); ?>" <?php checked( in_array( (int) $user->ID, array_map( 'intval', $current_resp ), true ) ); ?>>
											<?php echo esc_html( $user->display_name ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="conv-field">
								<label for="entrada_relacionada"><?php esc_html_e( 'Entrada del sitio relacionada', 'convoca-enroll' ); ?></label>
								<input type="number" name="entrada_relacionada" id="entrada_relacionada" min="0" step="1"
									value="<?php echo esc_attr( (string) ( $meta['entrada_relacionada'] ?? '' ) ); ?>">
								<p class="description">
									<?php esc_html_e( 'Si la actividad se publica como entrada del sitio, pon aquí su ID: la ficha de la actividad redirige a esa entrada (301) y queda una sola URL pública. Vacío = la ficha es la URL.', 'convoca-enroll' ); ?>
									<?php
									$entrada_rel = (int) ( $meta['entrada_relacionada'] ?? 0 );
									if ( $entrada_rel > 0 && get_post( $entrada_rel ) ) {
										printf(
											' <a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
											esc_url( (string) get_permalink( $entrada_rel ) ),
											esc_html__( 'Ver la entrada', 'convoca-enroll' )
										);
									}
									?>
								</p>
							</div>

							<?php
							// Opciones del CPT que antes solo existían en el editor nativo —inalcanzable, porque
							// el plugin redirige edit.php y post.php a esta pantalla—: sin esto no había forma de
							// configurar recordatorios, Google ni funciones desde el navegador (issue #61).
							$stats_plazas = $post_id ? CPT_Inscripcion::count_by_activity( $post_id ) : array();
							$ocupadas     = 0;
							foreach ( Motor_Inscripcion::estados_que_ocupan_plaza() as $estado_ocupa ) {
								$ocupadas += (int) ( $stats_plazas[ $estado_ocupa ] ?? 0 );
							}
							?>
							<h3 class="conv-section-title"><?php esc_html_e( 'Aportaciones y horas', 'convoca-enroll' ); ?></h3>
							<div class="conv-grid conv-grid--2">
								<div class="conv-field">
									<label for="precio_socio_dia"><?php esc_html_e( 'Precio Socio de Día (€)', 'convoca-enroll' ); ?></label>
									<input type="number" name="precio_socio_dia" id="precio_socio_dia" value="<?php echo esc_attr( (string) ( $meta['precio_socio_dia'] ?? '' ) ); ?>" step="0.01">
								</div>
								<div class="conv-field">
									<label for="horas_actividad"><?php esc_html_e( 'Horas de la actividad', 'convoca-enroll' ); ?></label>
									<input type="number" name="horas_actividad" id="horas_actividad" value="<?php echo esc_attr( (string) ( $meta['horas_actividad'] ?? '' ) ); ?>" step="0.5" min="0">
								</div>
							</div>

							<div class="conv-field">
								<label><?php esc_html_e( 'Plazas disponibles (calculado)', 'convoca-enroll' ); ?></label>
								<p class="description">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: free slots, 2: occupied slots. */
											__( '%1$d libres · %2$d ocupadas. Se calcula solo: cambia las plazas totales.', 'convoca-enroll' ),
											(int) ( $meta['plazas_disponibles'] ?? 0 ),
											$ocupadas
										)
									);
									?>
								</p>
							</div>

							<div class="conv-field">
								<label for="dni_modo"><?php esc_html_e( 'DNI en la inscripción', 'convoca-enroll' ); ?></label>
								<select name="dni_modo" id="dni_modo">
									<?php
									$dni_actual = (string) ( $meta['dni_modo'] ?? '' );
									foreach ( array(
										'heredar'     => __( 'Usar el ajuste general', 'convoca-enroll' ),
										'obligatorio' => __( 'Obligatorio', 'convoca-enroll' ),
										'opcional'    => __( 'Opcional', 'convoca-enroll' ),
										'no'          => __( 'No pedirlo', 'convoca-enroll' ),
									) as $valor => $etiqueta ) :
										?>
										<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $dni_actual, $valor ); ?>><?php echo esc_html( $etiqueta ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>

							<h3 class="conv-section-title"><?php esc_html_e( 'Recordatorios', 'convoca-enroll' ); ?></h3>
							<div class="conv-field">
								<label><input type="checkbox" name="reminder_7dias" value="1" <?php checked( (string) ( $meta['reminder_7dias'] ?? '' ), '1' ); ?>> <?php esc_html_e( '7 días antes', 'convoca-enroll' ); ?></label>
								<label><input type="checkbox" name="reminder_1dia" value="1" <?php checked( (string) ( $meta['reminder_1dia'] ?? '' ), '1' ); ?>> <?php esc_html_e( '1 día antes', 'convoca-enroll' ); ?></label>
								<label><input type="checkbox" name="reminder_1hora" value="1" <?php checked( (string) ( $meta['reminder_1hora'] ?? '' ), '1' ); ?>> <?php esc_html_e( '1 hora antes', 'convoca-enroll' ); ?></label>
								<label><input type="checkbox" name="reminder_post_evento" value="1" <?php checked( (string) ( $meta['reminder_post_evento'] ?? '' ), '1' ); ?>> <?php esc_html_e( 'Después del evento (encuesta)', 'convoca-enroll' ); ?></label>
							</div>
							<div class="conv-field">
								<label for="reminder_hours"><?php esc_html_e( 'Recordatorio «X horas antes»', 'convoca-enroll' ); ?></label>
								<input type="number" name="reminder_hours" id="reminder_hours" value="<?php echo esc_attr( (string) ( ( $meta['reminder_hours'] ?? '' ) ?: 24 ) ); ?>" min="0" step="1">
								<p class="description"><?php esc_html_e( '0 = no enviar este recordatorio.', 'convoca-enroll' ); ?></p>
							</div>

							<h3 class="conv-section-title"><?php esc_html_e( 'Google', 'convoca-enroll' ); ?></h3>
							<div class="conv-field">
								<label><input type="checkbox" name="google_create_album" value="1" <?php checked( (string) ( $meta['google_create_album'] ?? '' ), '1' ); ?>> <?php esc_html_e( 'Crear álbum de fotos al terminar', 'convoca-enroll' ); ?></label>
								<label><input type="checkbox" name="google_calendar_sync" value="1" <?php checked( (string) ( $meta['google_calendar_sync'] ?? '' ), '1' ); ?>> <?php esc_html_e( 'Sincronizar con Google Calendar', 'convoca-enroll' ); ?></label>
							</div>

							<h3 class="conv-section-title"><?php esc_html_e( 'Funciones y obligaciones', 'convoca-enroll' ); ?></h3>
							<div class="conv-field">
								<label for="funciones"><?php esc_html_e( 'Funciones', 'convoca-enroll' ); ?></label>
								<textarea name="funciones" id="funciones" rows="4" class="widefat"><?php echo esc_textarea( (string) ( $meta['funciones'] ?? '' ) ); ?></textarea>
							</div>
							<div class="conv-field">
								<label for="obligaciones"><?php esc_html_e( 'Obligaciones', 'convoca-enroll' ); ?></label>
								<textarea name="obligaciones" id="obligaciones" rows="4" class="widefat"><?php echo esc_textarea( (string) ( $meta['obligaciones'] ?? '' ) ); ?></textarea>
							</div>
						</div>
					</div>
				</div>

				<div class="conv-form-actions">
					<?php submit_button( __( 'Guardar Actividad', 'convoca-enroll' ), 'primary', 'submit', false ); ?>
					<?php if ( $post_id ) : ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_enroll_duplicate_actividad&id=' . $post_id ), 'convoca_enroll_duplicate_' . $post_id ) ); ?>" class="convoca-btn convoca-btn-outline" style="margin-left:5px;">📋 <?php esc_html_e( 'Duplicar', 'convoca-enroll' ); ?></a>
					<?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=convoca-enroll' ) ); ?>" class="convoca-btn convoca-btn-outline"><?php esc_html_e( 'Cancelar', 'convoca-enroll' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle save from admin form.
	 */
	/**
	 * Guarda las opciones que el editor propio no ofrecía antes (issue #61).
	 *
	 * @param int $post_id Actividad.
	 * @return void
	 */
	/**
	 * Crea o actualiza la actividad y devuelve su id (0 si falla).
	 *
	 * @param int    $post_id Id existente o 0.
	 * @param string $title   Título.
	 * @param string $content Contenido.
	 * @param string $excerpt Extracto.
	 * @return int
	 */
	private function guardar_actividad( int $post_id, string $title, string $content, string $excerpt ): int {
		$post_data = array(
			'post_type'    => 'actividad',
			'post_title'   => $title,
			'post_content' => $content,
			'post_excerpt' => $excerpt,
		);

		if ( $post_id ) {
			// No se fuerza `publish`: actualizar una actividad en borrador lo dejaba publicado (H-019).
			$post_data['ID'] = $post_id;
			return (int) wp_update_post( $post_data );
		}

		$post_data['post_status'] = 'publish';

		return (int) wp_insert_post( $post_data );
	}

	/**
	 * Recalcula el cupo al cambiar las plazas totales y promueve la lista de espera.
	 *
	 * @param int $post_id    Actividad.
	 * @param int $old_plazas Plazas anteriores.
	 * @param int $new_plazas Plazas nuevas.
	 * @return void
	 */
	private function recalcular_plazas( int $post_id, int $old_plazas, int $new_plazas ): void {
		if ( $new_plazas === $old_plazas ) {
			return;
		}

		$stats    = CPT_Inscripcion::count_by_activity( $post_id );
		$ocupadas = 0;
		foreach ( Motor_Inscripcion::estados_que_ocupan_plaza() as $estado_que_ocupa ) {
			$ocupadas += (int) ( $stats[ $estado_que_ocupa ] ?? 0 );
		}

		$disponibles = max( 0, $new_plazas - $ocupadas );
		if ( $new_plazas > $old_plazas && $disponibles > 0 ) {
			$disponibles -= Motor_Inscripcion::promover_hasta_cubrir( $post_id, $disponibles );
		}

		update_post_meta( $post_id, '_convoca_plazas_disponibles', $disponibles );
	}

	private function guardar_campos_extra( int $post_id ): void {
		update_post_meta( $post_id, '_convoca_precio_socio_dia', (float) str_replace( ',', '.', (string) wp_unslash( $_POST['precio_socio_dia'] ?? '0' ) ) );
		update_post_meta( $post_id, '_convoca_horas_actividad', (float) str_replace( ',', '.', (string) wp_unslash( $_POST['horas_actividad'] ?? '0' ) ) );

		foreach ( array( 'reminder_7dias', 'reminder_1dia', 'reminder_1hora', 'reminder_post_evento', 'google_create_album', 'google_calendar_sync' ) as $clave ) {
			update_post_meta( $post_id, '_convoca_' . $clave, isset( $_POST[ $clave ] ) ? 1 : 0 );
		}

		$dni_modo = (string) wp_unslash( $_POST['dni_modo'] ?? 'heredar' );
		update_post_meta( $post_id, '_convoca_dni_modo', in_array( $dni_modo, array( 'heredar', 'obligatorio', 'opcional', 'no' ), true ) ? $dni_modo : 'heredar' );
		update_post_meta( $post_id, '_convoca_reminder_hours', absint( wp_unslash( $_POST['reminder_hours'] ?? 0 ) ) );
		update_post_meta( $post_id, '_convoca_funciones', sanitize_textarea_field( wp_unslash( $_POST['funciones'] ?? '' ) ) );
		update_post_meta( $post_id, '_convoca_obligaciones', sanitize_textarea_field( wp_unslash( $_POST['obligaciones'] ?? '' ) ) );
	}

	public function handle_save_admin(): void {
		$this->exigir_guardado(
			'convoca_enroll_save_actividad_nonce',
			'manage_inscripciones',
			esc_html__( 'No tienes permisos para realizar esta acción.', 'convoca-enroll' )
		);

		$post_id = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;

		// El nonce es de acción, no de esta actividad: sin esta comprobación un monitor podía
		// reutilizar el de su editor y guardar otra actividad enviando su id (H-019).
		if ( $post_id > 0 && ! CPT_Actividad::is_user_responsible( get_current_user_id(), $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos para editar esta actividad.', 'convoca-enroll' ) );
		}
		$title   = sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) );
		$content = wp_kses_post( wp_unslash( $_POST['post_content'] ?? '' ) );
		$excerpt = sanitize_textarea_field( wp_unslash( $_POST['post_excerpt'] ?? '' ) );

		$post_id = $this->guardar_actividad( $post_id, $title, $content, $excerpt );
		if ( ! $post_id ) {
			wp_die( esc_html__( 'Error al guardar la actividad.', 'convoca-enroll' ) );
		}

		// Save Meta.
		update_post_meta( $post_id, '_convoca_fecha_inicio', sanitize_text_field( str_replace( 'T', ' ', wp_unslash( $_POST['fecha_inicio'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_convoca_fecha_fin', sanitize_text_field( str_replace( 'T', ' ', wp_unslash( $_POST['fecha_fin'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_convoca_ubicacion', sanitize_text_field( wp_unslash( $_POST['ubicacion'] ?? '' ) ) );

		$old_plazas = (int) get_post_meta( $post_id, '_convoca_plazas_totales', true );
		$new_plazas = (int) $_POST['plazas_totales'];
		update_post_meta( $post_id, '_convoca_plazas_totales', $new_plazas );

		// Recalcula el cupo y cubre el hueco con la lista de espera si se amplió (enroll#114).
		$this->recalcular_plazas( $post_id, $old_plazas, $new_plazas );

		update_post_meta( $post_id, '_convoca_precio_socio', sanitize_text_field( wp_unslash( $_POST['precio_socio'] ?? '' ) ) );
		update_post_meta( $post_id, '_convoca_requiere_pago', isset( $_POST['requiere_pago'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_convoca_actividad_externa', isset( $_POST['actividad_externa'] ) ? 1 : 0 );

		$responsables = isset( $_POST['responsables'] ) ? array_map( 'intval', $_POST['responsables'] ) : array();
		update_post_meta( $post_id, '_convoca_responsables', implode( ',', $responsables ) );

		// Entrada del sitio a la que apunta la ficha (enroll#192). Vacío = sin redirección.
		update_post_meta( $post_id, '_convoca_entrada_relacionada', absint( $_POST['entrada_relacionada'] ?? 0 ) );

		$this->guardar_campos_extra( $post_id );

		// La lista de actividades es la de la propia pantalla, no la de inscripciones: al guardar se vuelve
		// a donde estaba la actividad, con su aviso (antes saltaba a Inscripciones y sin decir nada). Enroll#16.
		wp_safe_redirect( admin_url( 'admin.php?page=convoca-enroll-actividades&message=saved' ) );
		exit;
	}

	/**
	 * Duplicate an activity.
	 */
	/**
	 * Crea (o pone al día) la entrada de anuncio de una actividad.
	 *
	 * Antes solo se podía por REST —`POST /convoca/v1/media/blog/create`—, que para la junta es como no
	 * tenerlo: el módulo de medios (cartel + entrada + QR) quedaba fuera del alcance de cualquiera que no
	 * supiera lanzar una petición a mano. Ahora es una acción del listado de actividades (enroll#22, punto 4).
	 */
	public function handle_crear_anuncio(): void {
		$actividad_id = (int) ( wp_unslash( $_GET['id'] ?? 0 ) );

		if ( ! $actividad_id || ! wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ?? '' ), 'convoca_enroll_anuncio_' . $actividad_id ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-enroll' ) );
		}
		if ( ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-enroll' ) );
		}

		$actividad = get_post( $actividad_id );
		if ( ! $actividad || 'actividad' !== $actividad->post_type ) {
			wp_die( esc_html__( 'Actividad no encontrada.', 'convoca-enroll' ) );
		}

		$entrada = \Convoca\Enroll\Media\Blog_Post_Manager::create_or_update( $actividad_id );

		if ( is_wp_error( $entrada ) ) {
			wp_die( esc_html( $entrada->get_error_message() ) );
		}

		// Se lleva a la entrada recién creada: la revisa, la retoca y la publica.
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $entrada ) );
		exit;
	}

	/**
	 * Desplaza una fecha local del sitio N días de calendario, conservando la hora.
	 *
	 * Sumar 604800 segundos cambia la hora si en medio hay un cambio de horario; `modify('+N days')`
	 * sobre la zona del sitio mantiene la hora de pared.
	 *
	 * @param string $fecha Fecha local.
	 * @param int    $dias  Días.
	 * @return int|null Instante, o null si la fecha no vale.
	 */
	private static function desplazar_dias( string $fecha, int $dias ): ?int {
		$instante = Fechas::instante( $fecha );
		if ( null === $instante ) {
			return null;
		}

		$dt = ( new \DateTimeImmutable( '@' . $instante ) )->setTimezone( Fechas::zona() );

		return $dt->modify( sprintf( '%+d days', $dias ) )->getTimestamp();
	}

	/**
	 * Copia las metas de la actividad y desplaza sus fechas siete días.
	 *
	 * @param int $orig_id Original.
	 * @param int $new_id  Copia.
	 * @return void
	 */
	private function copiar_meta_y_fechas( int $orig_id, int $new_id ): void {
		$skip_meta = array( 'fecha_inicio', 'fecha_fin' );
		foreach ( CPT_Actividad::META_KEYS as $key ) {
			if ( in_array( $key, $skip_meta, true ) ) {
				continue;
			}
			$val = get_post_meta( $orig_id, '_convoca_' . $key, true );
			if ( '' !== $val ) {
				update_post_meta( $new_id, '_convoca_' . $key, $val );
			}
		}

		$fecha_ini = get_post_meta( $orig_id, '_convoca_fecha_inicio', true );
		$fecha_fin = get_post_meta( $orig_id, '_convoca_fecha_fin', true );
		if ( $fecha_ini ) {
			$ts_ini = self::desplazar_dias( (string) $fecha_ini, 7 );
			if ( null !== $ts_ini ) {
				update_post_meta( $new_id, '_convoca_fecha_inicio', wp_date( 'Y-m-d\TH:i', $ts_ini ) );
			}
		}
		if ( $fecha_fin ) {
			$ts_fin = self::desplazar_dias( (string) $fecha_fin, 7 );
			if ( null !== $ts_fin ) {
				update_post_meta( $new_id, '_convoca_fecha_fin', wp_date( 'Y-m-d\TH:i', $ts_fin ) );
			}
		}
	}

	public function handle_duplicate(): void {
		$orig_id = (int) ( wp_unslash( $_GET['id'] ?? 0 ) );
		if ( ! $orig_id || ! wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ?? '' ), 'convoca_enroll_duplicate_' . $orig_id ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-enroll' ) );
		}
		if ( ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-enroll' ) );
		}

			$orig = get_post( $orig_id );
		if ( ! $orig || $orig->post_type !== 'actividad' ) {
			wp_die( esc_html__( 'Actividad no encontrada.', 'convoca-enroll' ) );
		}

		// Clone the post.
		$new_id = wp_insert_post(
			array(
				'post_type'    => 'actividad',
				'post_title'   => $orig->post_title . ' (copia)',
				'post_content' => $orig->post_content,
				'post_excerpt' => $orig->post_excerpt,
				'post_status'  => 'draft',
			)
		);

		if ( ! $new_id ) {
			wp_die( esc_html__( 'Error al duplicar la actividad.', 'convoca-enroll' ) );
		}

		$this->copiar_meta_y_fechas( $orig_id, $new_id );

		\Convoca\Core\Logger::info(
			sprintf( 'Actividad #%d duplicada como #%d.', $orig_id, $new_id ),
			'Enroll/Admin'
		);

		wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=convoca-enroll-actividad-editor&id=' . $new_id ) ) );
		exit;
	}
}

/**
 * List table class for Activities.
 */
class Admin_Actividades_List extends \WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'actividad',
				'plural'   => 'actividades',
				'ajax'     => false,
			)
		);
	}

	public function get_columns(): array {
		return array(
			'titulo'        => 'Actividad',
			'origen'        => __( 'Origen', 'convoca-enroll' ),
			'fecha'         => 'Fecha',
			'ubicacion'     => 'Ubicación',
			'plazas'        => 'Plazas',
			'ocupacion'     => 'Ocupación',
			'espera'        => 'En espera',
			'cancelaciones' => 'Cancelaciones',
			'acciones'      => 'Acciones',
		);
	}

	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array() );

		$search = stripslashes( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );

		// El front unifica CPT + entradas con evento (`Actividades_Fuente`), pero el panel consultaba
		// solo el CPT: una entrada inscribible existía para el visitante y no para quien gestiona
		// (enroll#193). Se consultan las dos y se unen por id.
		$permitidas = CPT_Actividad::get_allowed_activities_ids();

		$ids = $this->ids_de_ambas_fuentes( $search, $permitidas );
		if ( array() === $ids ) {
			$this->items = array();
			$this->set_pagination_args(
				array(
					'total_items' => 0,
					'per_page'    => 20,
				)
			);
			return;
		}

		$args = array(
			'post_type'      => array( 'actividad', 'post' ),
			'post__in'       => $ids,
			'posts_per_page' => 20,
			'paged'          => $this->get_pagenum(),
			'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$query       = new \WP_Query( $args );
		$this->items = (array) $query->posts;
		$this->set_pagination_args(
			array(
				'total_items' => $query->found_posts,
				'per_page'    => 20,
			)
		);
	}

	/**
	 * Ids de las dos fuentes: el CPT y las entradas con evento e inscripción.
	 *
	 * La regla de qué entrada cuenta es la del front (`Actividades_Fuente`): tiene evento y admite
	 * inscripción. Se aplican los mismos filtros de búsqueda y de actividades permitidas.
	 *
	 * @param string              $search      Búsqueda libre.
	 * @param array<mixed>|null $permitidas Ids permitidos al usuario, o null si ve todas.
	 * @return array<int,int>
	 */
	private function ids_de_ambas_fuentes( string $search, ?array $permitidas ): array {
		$comun = array(
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
			'no_found_rows'  => true,
		);

		if ( '' !== $search ) {
			$comun['s'] = $search;
		}

		if ( null !== $permitidas ) {
			$comun['post__in'] = $permitidas;
		}

		$cpt = get_posts( $comun + array( 'post_type' => 'actividad' ) );

		$entradas = get_posts(
			$comun + array(
				'post_type'  => 'post',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- las entradas inscribibles, por sus metas de evento.
				'meta_query' => array(
					array(
						'key'   => '_convoca_has_event',
						'value' => '1',
					),
					array(
						'key'     => '_convoca_event_registration',
						'value'   => '1',
						'compare' => '=',
					),
				),
			)
		);

		return array_values( array_unique( array_merge( array_map( 'intval', $cpt ), array_map( 'intval', $entradas ) ) ) );
	}

	protected function column_origen( mixed $item ): string {
		return 'actividad' === $item->post_type
			? '<span class="convoca-badge">' . esc_html__( 'Actividad', 'convoca-enroll' ) . '</span>'
			: '<span class="convoca-badge" style="background:#2271b1;color:#fff;">' . esc_html__( 'Entrada', 'convoca-enroll' ) . '</span>';
	}

	protected function column_titulo( mixed $item ): string {
		// El editor propio es del CPT: una entrada se edita en el suyo, o «Gestionar» llevaría a un
		// formulario de actividad vacío (enroll#193).
		$edit    = 'actividad' === $item->post_type
			? admin_url( 'admin.php?page=convoca-enroll-actividad-editor&id=' . $item->ID )
			: admin_url( 'post.php?post=' . $item->ID . '&action=edit' );
		$externa = get_post_meta( $item->ID, '_convoca_actividad_externa', true );
		$badge   = $externa === '1' ? ' <span class="convoca-badge convoca-badge--externa" style="background:#00a32a;color:#fff;">🌐</span>' : '';

		$status_badge = '';
		if ( $item->post_status === 'draft' ) {
			$status_badge = ' <span style="color:#888;font-weight:bold;">— Borrador</span>';
		} elseif ( $item->post_status !== 'publish' ) {
			$status_badge = ' <span style="color:#888;font-weight:bold;">— ' . esc_html( get_post_status_object( $item->post_status )->label ?? $item->post_status ) . '</span>';
		}

		return '<a href="' . esc_url( $edit ) . '"><strong>' . esc_html( $item->post_title ) . '</strong></a>' . $badge . $status_badge;
	}

	protected function column_fecha( mixed $item ): string {
		$fecha = get_post_meta( $item->ID, '_convoca_fecha_inicio', true );
		if ( '' === (string) $fecha ) {
			// La clave canónica del evento en Core (una entrada no tiene `_convoca_fecha_inicio`).
			$fecha = get_post_meta( $item->ID, '_convoca_event_start_date', true );
		}
		return $fecha ? esc_html( \Convoca\Core\Utils::format_date( $fecha, 'd/m/Y H:i' ) ) : '—';
	}

	protected function column_ubicacion( mixed $item ): string {
		$ubicacion = get_post_meta( $item->ID, '_convoca_ubicacion', true );
		return $ubicacion ? esc_html( $ubicacion ) : '—';
	}

	protected function column_plazas( mixed $item ): string {
		$total = (int) get_post_meta( $item->ID, '_convoca_plazas_totales', true );
		$disp  = (int) get_post_meta( $item->ID, '_convoca_plazas_disponibles', true );
		$used  = $total - $disp;
		return $used . '/' . $total;
	}

	protected function column_ocupacion( mixed $item ): string {
		$stats = CPT_Inscripcion::count_by_activity( $item->ID );
		$total = (int) get_post_meta( $item->ID, '_convoca_plazas_totales', true );
		if ( $total <= 0 ) {
			return '0%';
		}
		$pct = round( ( $stats['confirmada'] / $total ) * 100 );

		$color = '#00a32a';
		if ( $pct >= 90 ) {
			$color = '#d63638';
		} elseif ( $pct >= 70 ) {
			$color = '#f59e0b';
		}

		return '<span style="color:' . $color . ';font-weight:bold;">' . $pct . '%</span> (' . $stats['confirmada'] . ')';
	}

	protected function column_espera( mixed $item ): string {
		$stats = CPT_Inscripcion::count_by_activity( $item->ID );
		return (string) ( $stats['lista_espera'] ?? 0 );
	}

	protected function column_cancelaciones( mixed $item ): string {
		$stats = CPT_Inscripcion::count_by_activity( $item->ID );
		return (string) ( $stats['cancelada'] ?? 0 );
	}

	protected function column_acciones( mixed $item ): string {
		$actions   = array();
		$actions[] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=conv-monitor-crm&actividad_id=' . $item->ID ) ), esc_html__( 'Asistencia', 'convoca-enroll' ) );
		$actions[] = sprintf( '<a href="%s">%s</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_enroll_duplicate_actividad&id=' . $item->ID ), 'convoca_enroll_duplicate_' . $item->ID ) ), 'Duplicar' );
		// La entrada de anuncio (enroll#22, punto 4): hasta ahora esto solo se podía por REST, a mano.
		$actions[] = sprintf( '<a href="%s">%s</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_enroll_crear_anuncio&id=' . $item->ID ), 'convoca_enroll_anuncio_' . $item->ID ) ), esc_html__( 'Crear anuncio', 'convoca-enroll' ) );
		$actions[] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=convoca-enroll&actividad_filter=' . $item->ID ) ), 'Inscripciones' );

		// Cartel, entrada de anuncio y QR en una pantalla (enroll#197): hasta ahora solo por REST.
		if ( current_user_can( Admin_Medios::CAP ) ) {
			$actions[] = sprintf(
				'<a href="%s" title="%s">%s</a>',
				esc_url( Admin_Medios::url( (int) $item->ID ) ),
				esc_attr__( 'Cartel, entrada de anuncio y QR', 'convoca-enroll' ),
				esc_html__( 'Medios', 'convoca-enroll' )
			);
		}

		return implode( ' | ', $actions );
	}
}
