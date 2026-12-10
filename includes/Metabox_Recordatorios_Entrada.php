<?php
/**
 * Recordatorios de una entrada con evento.
 *
 * Las casillas de aviso vivían solo en el editor del CPT `actividad`, así que una entrada-evento no
 * podía configurarlas: los avisos van encendidos por defecto (`Recordatorios::activo()`), y desde
 * aquí se pueden apagar (enroll#194).
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Caja de recordatorios en la entrada.
 */
class Metabox_Recordatorios_Entrada {

	/**
	 * Engancha la caja y su guardado.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes_post', array( __CLASS__, 'registrar' ) );
		add_action( 'save_post_post', array( __CLASS__, 'guardar' ), 10, 2 );
	}

	/**
	 * Registra la caja solo si la entrada es un evento con inscripción.
	 *
	 * @param \WP_Post $post Entrada.
	 * @return void
	 */
	public static function registrar( $post ): void {
		if ( ! Actividades_Fuente::es_entrada_con_evento( (int) $post->ID ) ) {
			return;
		}

		add_meta_box(
			'convoca_recordatorios_entrada',
			__( 'Convoca · Recordatorios de la inscripción', 'convoca-enroll' ),
			array( __CLASS__, 'render' ),
			'post',
			'side',
			'default'
		);
	}

	/**
	 * Las cuatro casillas.
	 *
	 * @param \WP_Post $post Entrada.
	 * @return void
	 */
	public static function render( $post ): void {
		wp_nonce_field( 'convoca_recordatorios_entrada_' . (int) $post->ID, '_convoca_recordatorios_nonce' );

		echo '<p class="description">' . esc_html__( 'Si no tocas nada, se envían todos. Desmarca los que no quieras para esta entrada.', 'convoca-enroll' ) . '</p>';

		foreach ( CPT_Actividad::reminder_types() as $slug => $etiqueta ) {
			printf(
				'<p><label><input type="checkbox" name="convoca_reminder[%1$s]" value="1" %2$s> %3$s</label></p>',
				esc_attr( $slug ),
				checked( Recordatorios::activo( (int) $post->ID, (string) $slug ), true, false ),
				esc_html( (string) $etiqueta )
			);
		}
	}

	/**
	 * Guarda las casillas.
	 *
	 * @param int      $post_id Entrada.
	 * @param \WP_Post $post    Entrada.
	 * @return void
	 */
	public static function guardar( $post_id, $post = null ): void {
		$post_id = (int) $post_id;

		if ( ! isset( $_POST['_convoca_recordatorios_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['_convoca_recordatorios_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'convoca_recordatorios_entrada_' . $post_id ) ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Solo entradas que siguen siendo evento con inscripción.
		if ( ! Actividades_Fuente::es_entrada_con_evento( $post_id ) ) {
			return;
		}

		$enviadas = is_array( $_POST['convoca_reminder'] ?? null ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['convoca_reminder'] ) ) : array();

		foreach ( array_keys( CPT_Actividad::reminder_types() ) as $slug ) {
			// Se guarda explícito también el «no»: si solo se guardara el «sí», apagar un aviso no
			// tendría efecto (la ausencia significa «encendido» por defecto).
			update_post_meta( $post_id, '_convoca_' . $slug, isset( $enviadas[ $slug ] ) ? '1' : '0' );
		}
	}
}
