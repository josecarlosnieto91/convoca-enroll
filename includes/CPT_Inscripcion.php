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
 * CPT: inscripcion — private, admin-only.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CPT_Inscripcion {

	/**
	 * Meta key prefix for all inscription fields.
	 */
	public const META_PREFIX = '_convoca_';

	public const META_KEYS = array(
		'actividad_id',
		'nombre',
		'email',
		'telefono',
		'dni',
		'whatsapp',
		'es_socio',
		'tipo_inscripcion',    // socio | socio_dia | invitado (gratuitas).
		'estado',
		'pago_id',             // Gateway pago post ID.
		'metodo_pago',         // tarjeta | bizum.
		'importe_pagado',      // Amount in cents.
		'pagado',              // 1 o 0, manual admin control
		'notas',
		'consentimiento_timestamp',
		'consentimiento_version',
		'nombre_participante', // Nombre del menor/persona a cargo.
		'edad_participante',   // Edad del participante.
		'es_menor',            // 1 si es menor de edad
		'nombre_responsable',  // Adulto responsable (cuando es menor).
		'codigo_reserva',      // Código único de 8 chars para acceso panel.
		'asistencia',          // si | no | no_registrada.
	);

	public const STATES = array(
		'pendiente',
		'pendiente_pago',
		'confirmada',
		'lista_espera',
		'cancelada',
		// Caducada sin confirmar: libera la plaza y deja rastro (#74).
		'expirada',
	);

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function labels(): array {
		return array(
			'pendiente'      => __( 'Pendiente', 'convoca-enroll' ),
			'pendiente_pago' => __( 'Pendiente de aportación', 'convoca-enroll' ),
			'confirmada'     => __( 'Confirmada', 'convoca-enroll' ),
			'lista_espera'   => __( 'Lista de espera', 'convoca-enroll' ),
			'cancelada'      => __( 'Cancelada', 'convoca-enroll' ),
			'expirada'       => __( 'Caducada sin confirmar', 'convoca-enroll' ),
		);
	}

	public const BADGE_CLASSES = array(
		'pendiente'      => 'convoca-badge convoca-badge--pending',
		'pendiente_pago' => 'convoca-badge convoca-badge--warning',
		'confirmada'     => 'convoca-badge convoca-badge--confirmed',
		'lista_espera'   => 'convoca-badge convoca-badge--waitlist',
		'cancelada'      => 'convoca-badge convoca-badge--cancelled',
		'expirada'       => 'convoca-badge convoca-badge--cancelled',
	);

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'load-post-new.php', array( __CLASS__, 'redirect_default_editor' ) );
		add_action( 'load-post.php', array( __CLASS__, 'redirect_default_editor' ) );
		add_action( 'save_post_inscripcion', array( __CLASS__, 'on_save_link_member' ), 10, 3 );
		// Panel de Control: lo que hoy pide decisión (core#150).
		add_filter( 'convoca_dashboard_pendientes', array( __CLASS__, 'anunciar_pendientes' ) );
	}

	/**
	 * Cuenta las inscripciones en un estado, con el mismo criterio que el listado.
	 *
	 * Mismo tipo, mismo estado de entrada y misma meta que `Admin_Inscripciones` al filtrar: si se
	 * contara de otra forma, el panel diría un número y el listado otro.
	 *
	 * @param string $estado Estado (`pendiente`, `pendiente_pago`…).
	 * @return int
	 */
	public static function contar_por_estado( string $estado ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contador del panel, se refresca al abrirlo.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s AND pm.meta_value = %s
				   AND p.post_type = 'inscripcion' AND p.post_status = 'publish'",
				self::META_PREFIX . 'estado',
				$estado
			)
		);

		return (int) $total;
	}

	/**
	 * Actividades de hoy que nadie ha pasado lista todavía.
	 *
	 * Cuenta **actividades**, no asistencias: una actividad suma si tiene al menos una inscripción
	 * confirmada y ninguna con la asistencia marcada (`si` o `no`). Así el aviso dice «te faltan tres
	 * listas por pasar», que es accionable, y no un número de asistencias que no dice por dónde
	 * empezar.
	 *
	 * @return int
	 */
	public static function contar_actividades_sin_pasar_lista(): int {
		global $wpdb;

		$hoy = (string) wp_date( 'Y-m-d' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contador del panel; meta_key son constantes de la clase.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT a.ID
					 FROM {$wpdb->posts} a
					 JOIN {$wpdb->postmeta} f ON f.post_id = a.ID AND f.meta_key = %s AND DATE(f.meta_value) = %s
					 JOIN {$wpdb->postmeta} ia ON ia.meta_key = %s AND ia.meta_value = a.ID
					 JOIN {$wpdb->posts} i ON i.ID = ia.post_id AND i.post_type = 'inscripcion' AND i.post_status = 'publish'
					 JOIN {$wpdb->postmeta} ie ON ie.post_id = i.ID AND ie.meta_key = %s AND ie.meta_value = 'confirmada'
					 LEFT JOIN {$wpdb->postmeta} ass ON ass.post_id = i.ID AND ass.meta_key = %s AND ass.meta_value IN ('si','no')
					 WHERE a.post_type = 'actividad' AND a.post_status = 'publish'
					 GROUP BY a.ID
					 HAVING COUNT(ass.post_id) = 0
				) pendientes",
				self::META_PREFIX . 'fecha_inicio',
				$hoy,
				self::META_PREFIX . 'actividad_id',
				self::META_PREFIX . 'estado',
				self::META_PREFIX . 'asistencia'
			)
		);
		// phpcs:enable
	}

	/**
	 * Aporta al panel las inscripciones pendientes de confirmar.
	 *
	 * @param array<string, array{texto: string, cuenta: int, url: string}> $items Avisos ya aportados.
	 * @return array<string, array{texto: string, cuenta: int, url: string}>
	 */
	public static function anunciar_pendientes( array $items ): array {
		$items['inscripciones_pendientes'] = array(
			'texto'  => __( 'inscripciones pendientes de confirmar', 'convoca-enroll' ),
			'cuenta' => self::contar_por_estado( 'pendiente' ),
			'url'    => admin_url( 'admin.php?page=convoca-enroll&estado_filter=pendiente' ),
		);

		$items['actividades_sin_pasar_lista'] = array(
			'texto'  => __( 'actividades de hoy sin pasar lista', 'convoca-enroll' ),
			'cuenta' => self::contar_actividades_sin_pasar_lista(),
			// Listado propio, no `edit.php`: el monitor no tiene la primitiva del blog (enroll#209).
			'url'    => admin_url( 'admin.php?page=convoca-enroll-actividades' ),
		);

		return $items;
	}

	/**
	 * When an inscription is saved, link it to the member with matching email.
	 */
	public static function on_save_link_member( int $post_id, \WP_Post $post, bool $update ): void {
		self::vincular_miembro( $post_id );
	}

	/**
	 * Vincula la inscripción con la ficha del socio por correo.
	 *
	 * `save_post` llega antes de que el motor escriba `_convoca_email`, así que el motor llama aquí
	 * después de guardar las metas (#101).
	 *
	 * @param int         $post_id Inscripción.
	 * @param string|null $email   Correo explícito; si falta, se lee de la inscripción.
	 * @return int Ficha vinculada, o 0 si no hay socio con ese correo.
	 */
	public static function vincular_miembro( int $post_id, ?string $email = null ): int {
		$email = $email ?? (string) get_post_meta( $post_id, '_convoca_email', true );
		if ( '' === $email ) {
			return 0;
		}

		$members = get_posts(
			array(
				'post_type'      => 'miembro',
				'meta_key'       => '_convoca_email',
				'meta_value'     => $email,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'post_status'    => 'any',
			)
		);

		if ( empty( $members ) ) {
			return 0;
		}

		// convoca-acoplamiento-ignore: meta compartido por diseño; unificarlo exige migrar los datos.
		// (Lo escribe Enroll al crear la inscripción y lo lee Members para resolver la cuota.)
		update_post_meta( $post_id, '_convoca_member_id', (int) $members[0] );

		return (int) $members[0];
	}

	public static function redirect_default_editor(): void {
		global $typenow;
		if ( $typenow === 'inscripcion' ) {
			$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
			if ( $post_id > 0 ) {
				// El slug apuntaba a una página inexistente; el real es `convoca-enroll`.
				wp_safe_redirect( admin_url( 'admin.php?page=convoca-enroll&inscripcion_id=' . $post_id ) );
			} else {
				wp_safe_redirect( admin_url( 'admin.php?page=conv-nueva-inscripcion' ) );
			}
			exit;
		}
	}

	public static function register(): void {
		register_post_type(
			'inscripcion',
			array(
				'labels'          => array(
					'name'          => __( 'Inscripciones', 'convoca-enroll' ),
					'singular_name' => __( 'Inscripción', 'convoca-enroll' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'inscripcion',
				'capabilities'    => array(
					'edit_post'          => 'manage_inscripciones',
					'read_post'          => 'manage_inscripciones',
					'delete_post'        => 'manage_inscripciones',
					'edit_posts'         => 'manage_inscripciones',
					'edit_others_posts'  => 'manage_inscripciones',
					'publish_posts'      => 'manage_inscripciones',
					'read_private_posts' => 'manage_inscripciones',
					'create_posts'       => 'manage_inscripciones',
				),
				'map_meta_cap'    => false, // WP7 arma $post_type_meta_caps['manage_inscripciones']='delete_post' con true → la cap global se re-mapea a do_not_allow siempre. El CPT es interno (show_ui=false); todas sus operaciones usan manage_inscripciones directamente.
				'has_archive'     => false,
				'rewrite'         => false,
			)
		);
	}

	/**
	 * Badge HTML for a state.
	 */
	public static function badge( string $state ): string {
		$class = self::BADGE_CLASSES[ $state ] ?? 'convoca-badge';
		$label = self::labels()[ $state ] ?? $state;
		return '<span class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Count inscriptions for an activity grouped by state.
	 *
	 * @return array<string, mixed>
	 */
	public static function count_by_activity( int $actividad_id ): array {
		global $wpdb;

		$counts = array_fill_keys( self::STATES, 0 );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- META_PREFIX is a class constant
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm2.meta_value AS estado, COUNT(*) AS total
			 FROM {$wpdb->postmeta} pm1
			 JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
			 JOIN {$wpdb->posts} p ON p.ID = pm1.post_id
			 WHERE pm1.meta_key = '" . self::META_PREFIX . "actividad_id' AND pm1.meta_value = %d
			   AND pm2.meta_key = '" . self::META_PREFIX . "estado'
			   AND p.post_type = 'inscripcion' AND p.post_status = 'publish'
			 GROUP BY pm2.meta_value",
				$actividad_id
			)
		);
		// phpcs:enable

		foreach ( $results as $row ) {
			if ( isset( $counts[ $row->estado ] ) ) {
				$counts[ $row->estado ] = (int) $row->total;
			}
		}

		return $counts;
	}

	/**
	 * Get an inscription's meta value with the _conv_ prefix.
	 *
	 * @param int    $post_id Inscription ID.
	 * @param string $key Meta key without prefix.
	 * @param bool   $single Whether to return a single value.
	 * @return mixed
	 */
	/**
	 * ¿Esta inscripción es de un socio?
	 *
	 * **En un solo sitio.** La condición estaba escrita como `=== '1'` en tres ficheros, y esa comparación estricta
	 * es falsa para el entero `1`: una ficha guardada como entero —importacion, migracion, cualquier codigo que no
	 * pasara por el formulario— no se reconocia como socio y perdia su trato preferente (enroll#36).
	 *
	 * Comparar como texto acepta `'1'`, `1` y `true`, y sigue rechazando `'0'`, `0`, `''` y `null`.
	 *
	 * @param int $post_id Inscripción.
	 * @return bool
	 */
	public static function es_socio( int $post_id ): bool {
		return '1' === (string) self::get_meta( $post_id, 'es_socio' );
	}

	/**
	 * Documentación del método.
	 *
	 * @return mixed
	 */
	public static function get_meta( int $post_id, string $key, bool $single = true ) {
		$val = get_post_meta( $post_id, self::META_PREFIX . $key, $single );

		// Fallback for legacy data or migration issues.
		//
		// Con `empty()` esto estaba mal: en PHP `'0'` es vacío, así que una meta guardada como `'0'` —un «no»
		// de una versión anterior, por ejemplo— se saltaba la cadena de respaldo y se quedaba en lo que
		// devolviera la última lectura, que era nada. No era cosa solo de la asistencia: le pasaba a
		// cualquier clave con `'0'` (enroll#27).
		$vacio = ( '' === $val || null === $val || false === $val );
		if ( $vacio ) {
			$val   = get_post_meta( $post_id, '_convoca_' . $key, $single );
			$vacio = ( '' === $val || null === $val || false === $val );
		}
		if ( $vacio ) {
			$val = get_post_meta( $post_id, $key, $single );
		}

		// Normalize legacy attendance values.
		//
		// Ojo con `empty()`: en PHP `'0'` **es vacío**, así que un `'0'` guardado por una versión anterior —que
		// es «no vino»— se leía como «no registrada», y el CRM del monitor contaba a esa persona como pendiente
		// en vez de como ausente (enroll#27). Se compara con cadena vacía, que es lo que de verdad significa
		// «no hay nada».
		if ( $key === 'asistencia' ) {
			if ( '1' === (string) $val ) {
				return 'si';
			}
			if ( '0' === (string) $val ) {
				return 'no';
			}
			if ( '' === (string) $val ) {
				return 'no_registrada';
			}
		}
		return $val;
	}

	/**
	 * Update an inscription's meta value with the _conv_ prefix.
	 *
	 * @param int    $post_id Inscription ID.
	 * @param string $key Meta key without prefix.
	 * @param mixed  $value New value.
	 * @return int|bool
	 */
	/**
	 * La asistencia de una inscripción, en la forma del canon.
	 *
	 * El canon está declarado en `META_FIELDS`: `si` | `no` | `no_registrada` (o nada). Las fichas
	 * antiguas —y algún camino que escribía pulseadas— dejaron `1` y `0` para lo mismo, así que se
	 * aceptan las dos formas y aquí se devuelve **una sola**: `si`, `no`, o cadena vacía si no hay nada
	 * registrado. Sin esto, el CRM del monitor decía «0 Asistieron» con la asistencia guardada como `si`
	 * mientras su propio CSV la traía (enroll#27).
	 *
	 * @param int $post_id Inscripción.
	 * @return string 'si' | 'no' | ''.
	 */
	public static function asistencia( int $post_id ): string {
		$valor = (string) self::get_meta( $post_id, 'asistencia' );

		$formas = array(
			'si' => 'si',
			'1'  => 'si',
			'no' => 'no',
			'0'  => 'no',
		);

		return $formas[ $valor ] ?? '';
	}

	/**
	 * Documentación del método.
	 *
	 * @return mixed
	 */
	public static function update_meta( int $post_id, string $key, mixed $value ) {
		return update_post_meta( $post_id, self::META_PREFIX . $key, $value );
	}

	/**
	 * Cambia el estado de una inscripción a mano desde el panel.
	 *
	 * Cancelar y confirmar pasan por el motor, que mueve plazas; el resto por `Estados::cambiar()`.
	 *
	 * @param int    $inscripcion_id Inscripción.
	 * @param string $estado         Estado nuevo.
	 * @param bool   $pagado         Casilla «pagado» marcada (prueba del cobro en mano).
	 * @return bool|\WP_Error
	 */
	public static function cambiar_estado_manual( int $inscripcion_id, string $estado, bool $pagado ) {
		if ( 'cancelada' === $estado ) {
			return Motor_Inscripcion::cancelar( $inscripcion_id );
		}
		if ( 'confirmada' === $estado ) {
			return Motor_Inscripcion::confirmar( $inscripcion_id, $pagado );
		}
		return Estados::cambiar( $inscripcion_id, $estado, 'cambio manual' );
	}

	/**
	 * ¿La inscripción pertenece a una actividad que este usuario puede gestionar?
	 *
	 * La capacidad global no basta: el ámbito sale de la actividad concreta y no del nonce (H-020).
	 *
	 * @param int $inscripcion_id Inscripción.
	 * @return bool
	 */
	public static function en_ambito_del_usuario( int $inscripcion_id ): bool {
		$allowed_ids = CPT_Actividad::get_allowed_activities_ids();

		if ( null === $allowed_ids ) {
			return true;
		}

		$actividad_id = (int) self::get_meta( $inscripcion_id, 'actividad_id' );

		return in_array( $actividad_id, $allowed_ids, true );
	}
}
