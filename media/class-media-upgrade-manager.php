<?php

/**
 * Convoca Enroll
 *
 * @package    Convoca\Enroll
 * @subpackage Media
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
 * Upgrade Manager for Media & Social tables.
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check and run DB upgrades on admin_init.
 */
class Media_Upgrade_Manager {

	/**
	 * Opción que recuerda con qué versión se sincronizaron las plantillas de fábrica.
	 */
	private const OPCION_SINCRONIA = 'convoca_enroll_plantillas_sincronizadas';

	public function __construct() {
		add_action( 'admin_init', array( $this, 'check_upgrade' ) );
	}

	public function check_upgrade(): void {
		$current = get_option( Media_Installer::DB_VERSION_OPTION, '0.0.0' );

		if ( version_compare( $current, Media_Installer::DB_VERSION, '<' ) ) {
			Media_Installer::install();
		}

		$this->sincronizar_plantillas_de_fabrica();
	}

	/**
	 * Deja la tabla de plantillas como manda el producto: el cartel editorial y nada más.
	 *
	 * Va aparte del `DB_VERSION` a propósito. Antes, la limpieza y la siembra colgaban del cambio de
	 * esquema, así que un sitio que ya tenía el esquema al día se quedaba con las plantillas del motor
	 * GD para siempre —y sin el cartel— aunque actualizara el plugin. Medido en producción: cinco
	 * plantillas retiradas y ninguna `actividad`. Ahora se sincroniza una vez por versión de plugin:
	 * `seed()` es idempotente por slug y la limpieza solo toca las de sistema.
	 *
	 * @return void
	 */
	public function sincronizar_plantillas_de_fabrica(): void {
		$hecho = (string) get_option( self::OPCION_SINCRONIA, '' );
		$toca  = Media_Installer::DB_VERSION . '-' . ( defined( 'CONVOCA_ENROLL_VERSION' ) ? CONVOCA_ENROLL_VERSION : '0' );

		if ( $hecho === $toca ) {
			return;
		}

		Template_Defaults::seed();
		$this->retirar_plantillas_antiguas();

		update_option( self::OPCION_SINCRONIA, $toca, false );
	}

	/**
	 * Retira las plantillas de fábrica que ya no se ofrecen.
	 *
	 * Se quedó solo el cartel editorial (enroll#199): las demás eran del motor GD y no tenían puerta en
	 * la pantalla. Solo se tocan las del sistema (`is_system = 1`): una plantilla hecha a mano en un
	 * sitio no se borra.
	 *
	 * @return void
	 */
	private function retirar_plantillas_antiguas(): void {
		global $wpdb;

		$tabla = $wpdb->prefix . 'convoca_media_templates';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- limpieza puntual de una actualización.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$tabla} WHERE is_system = 1 AND slug <> %s",
				'actividad'
			)
		);
	}
}
