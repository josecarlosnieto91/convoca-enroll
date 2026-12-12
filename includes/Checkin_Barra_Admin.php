<?php
/**
 * El escáner de asistencia no lleva barra de administración.
 *
 * Vive en su propio fichero porque `Checkin_Handler` es ya una clase de mil líneas (y el medidor
 * de tamaño del ecosistema lo avisa): esto son dos enganches y una comprobación, no una pantalla.
 *
 * Por qué hacen falta **dos** cosas y no solo el filtro:
 *
 * - `show_admin_bar` a `false` impide pintar la barra, pero WordPress 7.2 encola igualmente su hoja
 *   `admin-bar` desde `wp_enqueue_admin_bar_bump_styles()` en `wp_enqueue_scripts`, sin consultar
 *   `is_admin_bar_showing()`. Esa hoja trae `html { margin-top: 46px }` y deja el documento 46 px
 *   más alto que el viewport: el pie del escáner (panel manual y controles) se sale de la pantalla
 *   (enroll#208, medido: `scrollHeight` 890 en un viewport de 844).
 * - El filtro va en `template_redirect` prioridad 1 porque es el propio núcleo quien arranca la
 *   barra en esa acción con la prioridad 10.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sin barra de administración cuando se sirve el escáner.
 */
final class Checkin_Barra_Admin {

	/**
	 * Engancha el filtro y la retirada de la hoja.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'desactivar' ), 1 );
		add_action( 'wp_print_styles', array( $this, 'quitar_hoja' ), 100 );
	}

	/**
	 * Apaga la barra en el escáner.
	 */
	public function desactivar(): void {
		if ( ! $this->es_escaner() ) {
			return;
		}

		add_filter( 'show_admin_bar', '__return_false' );
	}

	/**
	 * Retira la hoja `admin-bar` y, con ella, su estilo inline `admin-bar-inline-css`.
	 */
	public function quitar_hoja(): void {
		if ( ! $this->es_escaner() ) {
			return;
		}

		wp_dequeue_style( 'admin-bar' );
		wp_deregister_style( 'admin-bar' );
	}

	/**
	 * ¿Estamos sirviendo el escáner?
	 *
	 * @return bool
	 */
	private function es_escaner(): bool {
		return (bool) get_query_var( 'convoca_enroll_checkin_page' );
	}
}
