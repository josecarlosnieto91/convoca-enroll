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
 * Public page: shortcode [convoca_inscripcion_page].
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pagina_Inscripcion {

	public function __construct() {
		add_shortcode( 'convoca_inscripcion_page', array( $this, 'shortcode' ) );
	}

	/**
	 * URL del panel de reservas.
	 *
	 * Prioridad: lo que haya en Ajustes; si está vacío (o no es una URL), la página que lleva el
	 * shortcode del panel; si no existe ninguna, cadena vacía y no se pinta el botón.
	 *
	 * @param array<string, mixed> $settings Ajustes del plugin.
	 * @return string
	 */
	public static function url_panel( array $settings ): string {
		$opcion = trim( (string) ( $settings['url_panel_reservas'] ?? '' ) );

		if ( '' !== $opcion ) {
			return (string) esc_url( $opcion );
		}

		$paginas = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				's'              => 'convoca_panel_reservas',
			)
		);

		foreach ( $paginas as $pagina ) {
			if ( has_shortcode( (string) $pagina->post_content, 'convoca_panel_reservas' ) ) {
				$url = get_permalink( $pagina );
				if ( $url ) {
					return (string) $url;
				}
			}
		}

		return '';
	}

	public function shortcode( mixed $atts ): string {
		$settings = get_option( 'convoca_enroll_settings', array() );
		$intro    = wp_kses_post( $settings['texto_introduccion'] ?? '' );
		// El enlace al panel se resolvía con `??`, que solo sustituye el `null`: con la opción
		// **vacía** (lo normal) devolvía '' y el botón se pintaba con `href=""` — recargaba la misma
		// página. Y el respaldo apuntaba a `/panel-de-reservas/`, que da 404; la página es
		// `/panel-reservas/` (enroll#190).
		$url_panel = self::url_panel( $settings );

		// Query upcoming activities.
		$actividades = CPT_Actividad::get_upcoming( 100 );

		wp_enqueue_style( 'conv-public', CONVOCA_ENROLL_URL . 'assets/css/convoca-enroll-public.css', array( 'convoca-core' ), CONVOCA_ENROLL_VERSION );

		ob_start();
		?>
		<div class="conv-pagina-inscripcion">
			<?php if ( ! empty( $intro ) ) : ?>
				<div class="conv-intro" style="margin-bottom: 2rem;">
					<?php echo wp_kses_post( wpautop( $intro ) ); ?>
				</div>
			<?php endif; ?>

			<?php // Sin página de reservas no se pinta un botón muerto: mejor sin CTA que con uno que no lleva a nada. ?>
			<?php if ( '' !== $url_panel ) : ?>
				<div class="conv-panel-link-wrapper" style="margin-bottom: 2rem;">
					<a href="<?php echo esc_url( $url_panel ); ?>" class="conv-btn conv-btn--secondary">
						<?php esc_html_e( 'Ir a mi Panel de Reservas', 'convoca-enroll' ); ?>
					</a>
				</div>
			<?php endif; ?>

			<h2 class="conv-titulo-actividades"><?php esc_html_e( 'Actividades Disponibles', 'convoca-enroll' ); ?></h2>

			<?php
			if ( ! empty( $actividades ) ) {
				// Hay actividades que se pueden inscribir: se listan aquí y no se delega en el patrón del tema,
				// que solo sabe consultar el CPT `actividad`. Se reutilizan las clases de tarjeta del tema para
				// que la presentación siga siendo suya (enroll#185).
				foreach ( $actividades as $actividad ) {
					$id     = (int) $actividad->ID;
					$enlace = get_permalink( $id );
					$inicio = Actividades_Fuente::inicio( $id );
					$lugar  = Actividades_Fuente::lugar( $id );
					$cuando = '' !== $inicio ? date_i18n( 'j \d\e F \d\e Y, H:i', strtotime( $inicio ) ) : '';
					?>
					<div class="wp-block-group is-style-card conv-actividad-card">
						<h3 class="wp-block-heading"><a href="<?php echo esc_url( (string) $enlace ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></h3>
						<?php if ( '' !== $cuando ) : ?>
							<p class="convoca-card-meta"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> <?php echo esc_html( $cuando ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $lugar ) : ?>
							<p class="convoca-card-meta"><span class="dashicons dashicons-location" aria-hidden="true"></span> <?php echo esc_html( $lugar ); ?></p>
						<?php endif; ?>
						<p><a class="conv-btn conv-btn--primary" href="<?php echo esc_url( (string) $enlace ); ?>"><?php esc_html_e( 'Ver e inscribirme', 'convoca-enroll' ); ?></a></p>
					</div>
					<?php
				}
			} else {
				// Sin actividades propias ni entradas con evento, se mantiene el patrón del tema.
				echo wp_kses_post( do_blocks( '<!-- wp:pattern {"slug":"convoca/proximas-actividades"} /-->' ) );
			}
			?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
