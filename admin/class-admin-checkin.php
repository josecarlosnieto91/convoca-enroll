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
 * Admin: Check-in page for activities.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Checkin {


	/**
	 * Render the check-in page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'convoca_manage_checkin' ) && ! current_user_can( 'manage_inscripciones' ) ) {
			wp_die( esc_html__( 'No tienes permisos para hacer check-in.', 'convoca-enroll' ) );
		}

		$actividad_id = (int) ( $_GET['actividad_id'] ?? 0 );
		$search       = sanitize_text_field( $_GET['s'] ?? '' );

		// Get upcoming and recent activities for the dropdown, filtered by monitor assignment.
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();
		// El selector lista las dos fuentes: una entrada con evento e inscripción tiene QR y hay que
		// poder validarlo desde el móvil (enroll#195).
		$inscribibles     = Actividades_Fuente::ids_inscribibles( array( 'publish', 'future', 'draft', 'private' ) );
		$actividades_args = array(
			'post_type'      => array( Actividades_Fuente::CPT, 'post' ),
			'post__in'       => null === $allowed_ids
				? $inscribibles
				: array_values( array_intersect( array_map( 'intval', $inscribibles ), array_map( 'intval', $allowed_ids ) ) ),
			'posts_per_page' => 50,
			'post_status'    => array( 'publish', 'future', 'draft', 'private' ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( array() === $actividades_args['post__in'] ) {
			$actividades_args['post__in'] = array( 0 );
		}
		$actividades = get_posts( $actividades_args );

		// Orden pensado para el día de la actividad (enroll#25): primero lo que está por venir —de la más
		// cercana a la más lejana— y las pasadas al final, que casi siempre se miran «por si acaso». Con el
		// orden de antes (fecha DESC) el desplegable empezaba por las actividades de las semanas pasadas y el
		// monitor tenía que buscar la de hoy a mano, de pie y con prisa.
		$hoy = current_time( 'Y-m-d' );
		usort(
			$actividades,
			function ( $a, $b ) use ( $hoy ) {
				$a_ts     = Actividades_Fuente::inicio_ts( (int) $a->ID );
				$b_ts     = Actividades_Fuente::inicio_ts( (int) $b->ID );
				$a_fecha  = $a_ts > 0 ? (string) wp_date( 'Y-m-d', $a_ts ) : '';
				$b_fecha  = $b_ts > 0 ? (string) wp_date( 'Y-m-d', $b_ts ) : '';
				$a_pasada = ( $a_fecha < $hoy );
				$b_pasada = ( $b_fecha < $hoy );

				if ( $a_pasada !== $b_pasada ) {
					return $a_pasada ? 1 : -1; // Las de hoy y las futuras, primero.
				}

				// Entre las futuras, la más cercana primero; entre las pasadas, la más reciente primero.
				return $a_pasada ? strcmp( $b_fecha, $a_fecha ) : strcmp( $a_fecha, $b_fecha );
			}
		);

		// Y si no han elegido ninguna, la de HOY (la del día, que es a lo que viene el monitor). Si hoy no hay
		// ninguna, la siguiente; y si no, la última que hubo.
		if ( ! $actividad_id && ! empty( $actividades ) ) {
			$elegida = 0;
			foreach ( $actividades as $act ) {
				if ( $hoy === (string) get_post_meta( $act->ID, '_convoca_fecha_inicio', true ) ) {
					$elegida = (int) $act->ID;
					break;
				}
			}
			$actividad_id = $elegida ? $elegida : (int) $actividades[0]->ID;
		}

		// Verify permission: non-admins can only view their assigned activities.
		if ( $actividad_id && ! current_user_can( 'manage_options' ) ) {
			$allowed_ids = CPT_Actividad::get_allowed_activities_ids();
			if ( ! in_array( $actividad_id, $allowed_ids ?: array(), true ) ) {
				wp_die(
					'<p>' . esc_html__( 'No tienes permiso para ver inscripciones de esta actividad.', 'convoca-enroll' ) . '</p>' .
					'<p><a href="' . esc_url( admin_url( 'admin.php?page=conv-checkin' ) ) . '">' .
					esc_html__( 'Volver al listado', 'convoca-enroll' ) . '</a></p>',
					esc_html__( 'Acceso denegado', 'convoca-enroll' ),
					array( 'response' => 403 )
				);
			}
		}

		$inscripciones = array();
		if ( $actividad_id ) {
			$query_args = array(
				'post_type'      => 'inscripcion',
				'posts_per_page' => -1,
				'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => '_convoca_actividad_id',
						'value' => $actividad_id,
					),
					array(
						'key'     => '_convoca_estado',
						'value'   => 'cancelada',
						'compare' => '!=',
					),
				),
				'orderby'        => 'title',
				'order'          => 'ASC',
			);

			if ( $search ) {
				// Search by name or email stored in meta, not post title.
				$query_args['meta_query'][] = array(
					'relation' => 'OR',
					array(
						'key'     => '_convoca_nombre',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_convoca_email',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);
			}

			$inscripciones = get_posts( $query_args );
		}

		?>
		<div class="wrap conv-admin">
			<h1><?php esc_html_e( 'Asistencia', 'convoca-enroll' ); ?></h1>

			<?php
			// El escáner se alcanzaba solo desde un botón pequeño de otra pantalla (enroll#188): aquí es
			// la acción primaria, con la actividad ya elegida. Desde el propio escáner el navegador
			// ofrece instalar la app (la PWA se sirve siempre: el aviso de licencia que había aquí
			// prometía cerrar algo que nunca se cerró).
			$url_escaner = add_query_arg( 'actividad_id', (int) $actividad_id, home_url( '/checkin/' ) );
			?>
			<p class="conv-asistencia-acciones">
				<?php if ( $actividad_id > 0 ) : ?>
					<a href="<?php echo esc_url( $url_escaner ); ?>" target="_blank" rel="noopener" class="button button-primary button-hero">
						<span class="dashicons dashicons-camera" style="vertical-align:middle;"></span>
						<?php esc_html_e( 'Abrir escáner', 'convoca-enroll' ); ?>
					</a>
					<span class="description"><?php esc_html_e( 'El escáner abre en una pestaña nueva; desde ahí puedes instalar la app en el móvil.', 'convoca-enroll' ); ?></span>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'Elige una actividad y podrás abrir el escáner con ella.', 'convoca-enroll' ); ?></span>
				<?php endif; ?>
			</p>
			<?php
			// Una entrada sin responsables deja el QR sin quien lo valide, y antes fallaba en
			// silencio (enroll#195): se dice aquí, antes de abrir el escáner.
			if ( $actividad_id > 0 ) :
				$sin_responsables = '' === trim( (string) get_post_meta( (int) $actividad_id, '_convoca_responsables', true ) );
				$es_entrada       = Actividades_Fuente::es_entrada_con_evento( (int) $actividad_id );
				if ( $sin_responsables && $es_entrada && ! current_user_can( 'manage_options' ) ) :
					?>
					<div class="notice notice-warning inline">
						<p><?php esc_html_e( 'Esta entrada no tiene responsables asignados: solo un administrador podrá validar su QR. Asígnalos en «Monitores / Responsables», dentro de la entrada.', 'convoca-enroll' ); ?></p>
					</div>
					<?php
				endif;
			endif;
			?>

			<div class="conv-checkin-filters">
				<form method="get" action="">
					<input type="hidden" name="page" value="conv-checkin">

					<label for="actividad_id"><?php esc_html_e( 'Seleccionar actividad:', 'convoca-enroll' ); ?></label>
					<select name="actividad_id" id="actividad_id" onchange="this.form.submit()">
						<option value="0"><?php esc_html_e( '— Seleccionar —', 'convoca-enroll' ); ?></option>
						<?php
						foreach ( $actividades as $act ) :
							$fecha     = get_post_meta( $act->ID, '_convoca_fecha_inicio', true );
							$fecha_fmt = $fecha ? (string) wp_date( 'd/m', (int) strtotime( (string) $fecha ) ) : '';
							?>
							<option value="<?php echo esc_attr( (string) $act->ID ); ?>" <?php selected( $actividad_id, $act->ID ); ?>>
								<?php echo esc_html( $act->post_title ); ?> (<?php echo esc_html( $fecha_fmt ); ?>)
							</option>
						<?php endforeach; ?>
					</select>

					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_html_e( 'Buscar participante...', 'convoca-enroll' ); ?>">
					<?php submit_button( __( 'Filtrar', 'convoca-enroll' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<?php if ( $actividad_id ) : ?>
				<div class="conv-checkin-stats">
					<?php
					$total     = count( $inscripciones );
					$presentes = 0;
					foreach ( $inscripciones as $ins ) {
						$asistencia = CPT_Inscripcion::asistencia( $ins->ID );
						if ( 'si' === $asistencia ) {
							++$presentes;
						}
					}
					?>
					<?php
					$en_espera = 0;
					foreach ( $inscripciones as $ins ) {
						if ( 'lista_espera' === (string) get_post_meta( $ins->ID, '_convoca_estado', true ) ) {
							++$en_espera;
						}
					}
					?>
					<p class="conv-asistencia-contadores">
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $actividad_id . '&action=edit' ) ); ?>"><?php esc_html_e( 'Ver la actividad', 'convoca-enroll' ); ?></a>
						<strong><?php esc_html_e( 'Asistidos:', 'convoca-enroll' ); ?></strong>
						<span id="conv-present-count"><?php echo (int) $presentes; ?></span>
						<?php esc_html_e( 'de', 'convoca-enroll' ); ?> <strong><?php echo (int) $total; ?></strong>
						<?php esc_html_e( 'inscritos', 'convoca-enroll' ); ?>
						<?php if ( $en_espera > 0 ) : ?>
							· <strong><?php echo (int) $en_espera; ?></strong> <?php esc_html_e( 'en espera', 'convoca-enroll' ); ?>
						<?php endif; ?>
					</p>
				</div>

				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Participante', 'convoca-enroll' ); ?></th>
							<th><?php esc_html_e( 'Estado', 'convoca-enroll' ); ?></th>
							<th><?php esc_html_e( 'Pago', 'convoca-enroll' ); ?></th>
							<th style="width: 120px;"><?php esc_html_e( 'Check-in', 'convoca-enroll' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $inscripciones ) ) : ?>
							<tr><td colspan="4"><?php esc_html_e( 'No hay inscripciones para esta actividad.', 'convoca-enroll' ); ?></td></tr>
						<?php else : ?>
							<?php
							foreach ( $inscripciones as $ins ) :
								$id         = $ins->ID;
								$asistencia = get_post_meta( $id, '_convoca_asistencia', true );
								$estado     = get_post_meta( $id, '_convoca_estado', true );
								$pagado     = get_post_meta( $id, '_convoca_pagado', true );
								$es_socio   = get_post_meta( $id, '_convoca_es_socio', true );
								$telefono   = get_post_meta( $id, '_convoca_telefono', true );
								?>
								<tr data-id="<?php echo esc_attr( (string) $id ); ?>" data-nombre="<?php echo esc_attr( get_the_title( $id ) ); ?>">
									<td data-etiqueta="<?php echo esc_attr__( 'Participante', 'convoca-enroll' ); ?>">
										<strong><?php echo esc_html( $ins->post_title ); ?></strong>
										<?php if ( $es_socio === '1' ) : ?>
											<span class="dashicons dashicons-star-filled" title="Socio/a" style="color:#f1c40f;font-size:16px;"></span>
										<?php endif; ?>
										<div class="row-actions">
											<span class="view"><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ); ?>"><?php esc_html_e( 'Ver inscripción', 'convoca-enroll' ); ?></a>
											<?php
											// Y la ficha de la persona, que es la que se busca cuando alguien no aparece (enroll#25).
											$miembro_id = (int) get_post_meta( $id, '_convoca_member_id', true );
											if ( $miembro_id > 0 && 'miembro' === get_post_type( $miembro_id ) ) :
												?>
												| <span class="socio"><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $miembro_id . '&action=edit' ) ); ?>"><?php esc_html_e( 'Ficha de socio', 'convoca-enroll' ); ?></a></span>
											<?php endif; ?>
											| </span>
											<span class="tel"><a href="tel:<?php echo esc_attr( $telefono ); ?>"><?php echo esc_html( $telefono ); ?></a></span>
										</div>
									</td>
									<td data-etiqueta="<?php echo esc_attr__( 'Estado', 'convoca-enroll' ); ?>">
										<span class="conv-badge conv-badge-<?php echo esc_attr( $estado ); ?>">
											<?php echo esc_html( ucfirst( str_replace( '_', ' ', $estado ) ) ); ?>
										</span>
									</td>
									<td data-etiqueta="<?php echo esc_attr__( 'Pago', 'convoca-enroll' ); ?>">
										<?php if ( $pagado === '1' ) : ?>
											<span class="dashicons dashicons-yes-alt" style="color:green;" title="Pagado"></span>
										<?php else : ?>
											<span class="dashicons dashicons-warning" style="color:orange;" title="Pendiente de pago"></span>
										<?php endif; ?>
									</td>
									<td>
										<?php
										$puede_checkin = \Convoca\Enroll\Estados::es_vigente( (string) $estado );
										$motivo        = array(
											'lista_espera' => __( 'Lista de espera', 'convoca-enroll' ),
											'pendiente_pago' => __( 'Pago pendiente', 'convoca-enroll' ),
											'pendiente'    => __( 'Sin confirmar', 'convoca-enroll' ),
										)[ (string) $estado ] ?? ucfirst( str_replace( '_', ' ', (string) $estado ) );
										?>
										<button type="button"
												class="button conv-toggle-checkin <?php echo ( $asistencia === 'si' ) ? 'button-primary' : ''; ?>"
												data-id="<?php echo esc_attr( (string) $id ); ?>"
												<?php echo $puede_checkin ? '' : 'disabled'; ?>
												title="<?php echo esc_attr( $puede_checkin ? '' : $motivo ); ?>">
											<?php
											if ( ! $puede_checkin ) {
												echo esc_html( $motivo );
											} else {
												echo ( $asistencia === 'si' ) ? esc_html__( 'Registrado', 'convoca-enroll' ) : esc_html__( 'Pendiente', 'convoca-enroll' );
											}
											?>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			<?php else : ?>
				<?php if ( empty( $actividades ) ) : ?>
					<div class="convoca-alert convoca-alert--info" style="display:block;margin:16px 0;padding:12px 16px;">
						<p style="margin:0;">
							<?php esc_html_e( 'No tienes actividades asignadas, así que no hay lista que mostrar. Pide a la coordinación que te asigne como responsable de una actividad.', 'convoca-enroll' ); ?>
						</p>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'Selecciona una actividad para ver la lista y marcar la asistencia.', 'convoca-enroll' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
