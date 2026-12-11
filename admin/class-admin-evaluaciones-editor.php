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
 * Custom editor for activity evaluations.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Evaluaciones_Editor extends \Convoca\Core\Admin\Pantalla_Admin {

	/**
	 * Ganchos de la pantalla, en una lista en vez del constructor copiado.
	 *
	 * Séptima pantalla con el mismo andamiaje: apareció al medir la lista de seis y entra en el
	 * refactor, en vez de quedarse con su copia del constructor y de su redirect del editor.
	 *
	 * @return array<string, string> Gancho => método de esta clase.
	 */
	protected function ganchos(): array {
		return array(
			'admin_menu'                               => 'add_menu',
			'admin_post_convoca_save_evaluacion_admin' => 'handle_save_admin',
			'load-post-new.php'                        => 'redirigir_editor_propio',
			'load-post.php'                            => 'redirigir_editor_propio',
		);
	}

	/**
	 * Editor propio de las evaluaciones.
	 *
	 * @return array{tipo: string, slug: string}
	 */
	protected function editor_propio(): ?array {
		return array(
			'tipo' => 'convoca_evaluacion',
			'slug' => 'conv-evaluacion-editor',
		);
	}

	public function add_menu(): void {
		$this->registrar_subpagina(
			'convoca-enroll',
			__( 'Añadir evaluación', 'convoca-enroll' ),
			__( 'Añadir evaluación', 'convoca-enroll' ),
			'manage_inscripciones',
			'conv-evaluacion-editor',
			array( $this, 'render_editor' )
		);
	}

	/**
	 * Render the custom editor page.
	 */
	public function render_editor(): void {
		$post_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$eval    = $post_id ? get_post( $post_id ) : null;

		$meta = array(
			'actividad_id'  => $post_id ? get_post_meta( $post_id, '_convoca_eval_actividad_id', true ) : ( $_GET['actividad_id'] ?? '' ),
			'gestion'       => $post_id ? get_post_meta( $post_id, '_convoca_eval_gestion', true ) : '',
			'instalaciones' => $post_id ? get_post_meta( $post_id, '_convoca_eval_instalaciones', true ) : '',
			'participantes' => $post_id ? get_post_meta( $post_id, '_convoca_eval_participantes', true ) : '',
			'comunicacion'  => $post_id ? get_post_meta( $post_id, '_convoca_eval_comunicacion', true ) : '',
			'usuario_id'    => $post_id ? get_post_meta( $post_id, '_convoca_eval_usuario_id', true ) : get_current_user_id(),
		);

		$actividades = get_posts(
			array(
				'post_type'      => 'actividad',
				'posts_per_page' => 50,
				'post_status'    => 'any',
				'meta_key'       => '_convoca_fecha_inicio',
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
			)
		);

		$title = $eval ? __( 'Editar Evaluación', 'convoca-enroll' ) : __( 'Nueva Evaluación', 'convoca-enroll' );

		?>
		<div class="wrap convoca-admin">
			<h1><?php echo esc_html( $title ); ?></h1>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="conv-form-custom">
				<input type="hidden" name="action" value="convoca_save_evaluacion_admin">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $post_id ); ?>">
				<?php wp_nonce_field( 'convoca_enroll_save_evaluacion_nonce' ); ?>

				<div class="conv-grid conv-grid--2">
					<div class="conv-card">
						<div class="conv-card-header">
							<h2><?php esc_html_e( 'Actividad y Comentarios', 'convoca-enroll' ); ?></h2>
						</div>
						<div class="conv-card-body">
							<div class="conv-field">
								<label for="actividad_id"><?php esc_html_e( 'Actividad evaluada', 'convoca-enroll' ); ?> *</label>
								<select name="actividad_id" id="actividad_id" required class="widefat">
									<option value=""><?php esc_html_e( '— Seleccionar actividad —', 'convoca-enroll' ); ?></option>
									<?php foreach ( $actividades as $act ) : ?>
										<option value="<?php echo esc_attr( (string) $act->ID ); ?>" <?php selected( $meta['actividad_id'], $act->ID ); ?>>
											<?php echo esc_html( $act->post_title ); ?> (<?php echo esc_html( substr( get_post_meta( $act->ID, '_convoca_fecha_inicio', true ), 0, 10 ) ); ?>)
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="conv-field">
								<label for="post_content"><?php esc_html_e( 'Comentarios / Observaciones', 'convoca-enroll' ); ?></label>
								<textarea name="post_content" id="post_content" rows="10" class="widefat"><?php echo $eval ? esc_textarea( $eval->post_content ) : ''; ?></textarea>
							</div>
						</div>
					</div>

					<div class="conv-card">
						<div class="conv-card-header">
							<h2><?php esc_html_e( 'Puntuaciones (1-5)', 'convoca-enroll' ); ?></h2>
						</div>
						<div class="conv-card-body">
							<?php
							$ratings = array(
								'gestion'       => __( 'Gestión y coordinación', 'convoca-enroll' ),
								'instalaciones' => __( 'Instalaciones / Espacio', 'convoca-enroll' ),
								'participantes' => __( 'Participantes', 'convoca-enroll' ),
								'comunicacion'  => __( 'Comunicación', 'convoca-enroll' ),
							);

							foreach ( $ratings as $key => $label ) :
								?>
								<div class="conv-field">
									<label><?php echo esc_html( $label ); ?></label>
									<div class="convoca-rating-stars" style="display: flex; gap: 10px; font-size: 24px; cursor: pointer;">
										<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
											<label style="cursor: pointer;">
												<input type="radio" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $i ); ?>" <?php checked( $meta[ $key ], $i ); ?> required style="display: none;">
												<span class="conv-star" style="color: <?php echo ( $meta[ $key ] >= $i ) ? '#f59e0b' : '#d1d5db'; ?>;">★</span>
											</label>
										<?php endfor; ?>
									</div>
								</div>
							<?php endforeach; ?>

							<script>
								document.querySelectorAll('.convoca-rating-stars').forEach(group => {
									const stars = group.querySelectorAll('.conv-star');
									const inputs = group.querySelectorAll('input');

									inputs.forEach((input, idx) => {
										input.addEventListener('change', () => {
											stars.forEach((s, sIdx) => {
												s.style.color = sIdx <= idx ? '#f59e0b' : '#d1d5db';
											});
										});
									});
								});
							</script>
						</div>
					</div>
				</div>

				<div class="conv-form-actions">
					<?php submit_button( __( 'Guardar Evaluación', 'convoca-enroll' ), 'primary', 'submit', false ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=convoca_evaluacion' ) ); ?>" class="button"><?php esc_html_e( 'Cancelar', 'convoca-enroll' ); ?></a>
				</div>
			</form>
		</div>
		<style>
			.convoca-rating-stars label:hover .conv-star,
			.convoca-rating-stars label:hover ~ label .conv-star {
				color: #fbbf24 !important;
			}
		</style>
		<?php
	}

	/**
	 * Handle save from admin form.
	 */
	public function handle_save_admin(): void {
		check_admin_referer( 'convoca_enroll_save_evaluacion_nonce' );

		if ( ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos para realizar esta acción.', 'convoca-enroll' ) );
		}

		$post_id         = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$actividad_id    = (int) $_POST['actividad_id'];
		$content         = sanitize_textarea_field( wp_unslash( $_POST['post_content'] ?? '' ) );
		$actividad_title = get_the_title( $actividad_id );

		$post_data = array(
			'post_type'    => 'convoca_evaluacion',
			'post_title'   => 'Evaluación: ' . $actividad_title,
			'post_content' => $content,
			'post_status'  => 'publish',
		);

		if ( $post_id ) {
			$post_data['ID'] = $post_id;
			$result          = wp_update_post( $post_data );
		} else {
			$result  = wp_insert_post( $post_data );
			$post_id = $result;
		}

		if ( ! $result ) {
			wp_die( esc_html__( 'Error al guardar la evaluación.', 'convoca-enroll' ) );
		}

		// Save Meta.
		update_post_meta( $post_id, '_convoca_eval_actividad_id', $actividad_id );
		update_post_meta( $post_id, '_convoca_eval_gestion', (int) $_POST['gestion'] );
		update_post_meta( $post_id, '_convoca_eval_instalaciones', (int) $_POST['instalaciones'] );
		update_post_meta( $post_id, '_convoca_eval_participantes', (int) $_POST['participantes'] );
		update_post_meta( $post_id, '_convoca_eval_comunicacion', (int) $_POST['comunicacion'] );

		if ( ! get_post_meta( $post_id, '_convoca_eval_usuario_id', true ) ) {
			update_post_meta( $post_id, '_convoca_eval_usuario_id', get_current_user_id() );
		}

		if ( ! get_post_meta( $post_id, '_convoca_eval_fecha', true ) ) {
			update_post_meta( $post_id, '_convoca_eval_fecha', current_time( 'mysql' ) );
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=convoca_evaluacion&message=saved' ) );
		exit;
	}
}
