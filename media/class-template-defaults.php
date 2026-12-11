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
 * Default poster templates v2 — Professional visual editorial system.
 *
 * Each template is a full composition system with:
 * - Design tokens (palette, fonts, spacing, radii)
 * - Layer groups for each format
 * - Responsive layout per format
 * - Safe areas, margins, smart fallbacks
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seed data for system templates — v2 schema.
 */
class Template_Defaults {

	public static function seed(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'convoca_media_templates';

		$templates = self::get_defaults();
		foreach ( $templates as $tpl ) {
			$slug = (string) ( $tpl['slug'] ?? '' );
			if ( '' === $slug ) {
				continue;
			}

			// Se comprueba **por slug**, no «¿hay alguna plantilla de sistema?»: en un sitio que
			// aún tiene las del motor GD la respuesta era «sí» y el cartel editorial no se sembraba
			// nunca (medido en producción: tres filas antiguas, ninguna `actividad`). Y cuando la
			// limpieza de la actualización borraba las viejas, el sitio se quedaba sin ninguna.
			$ya = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE slug = %s AND is_system = 1 AND config IS NOT NULL AND config <> ''",
					$slug
				)
			);
			if ( $ya > 0 ) {
				continue;
			}

			// Fila explícita: `is_system` tiene que ir a 1 (si no, la plantilla no se reconoce como
			// de fábrica) y el `config` se guarda como JSON, no como array: con `%s` un array se
			// escribía vacío y `get_config()` devolvía null, que es lo que reventaba al validar.
			$fila = array(
				'name'        => (string) ( $tpl['name'] ?? '' ),
				'slug'        => $slug,
				'description' => (string) ( $tpl['description'] ?? '' ),
				'config'      => is_array( $tpl['config'] ?? null )
					? (string) wp_json_encode( $tpl['config'], JSON_UNESCAPED_UNICODE )
					: (string) ( $tpl['config'] ?? '{}' ),
				'is_system'   => 1,
			);

			$wpdb->replace( $table, $fila, array( '%s', '%s', '%s', '%s', '%d' ) );
		}
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed>
	 */
	public static function get_defaults(): array {
		// Una sola plantilla, por decisión de producto: el cartel editorial. Las ocho del motor GD se
		// retiraron (enroll#199) — sin uso y sin puerta en la pantalla.
		return array(
			self::familia_lgt(),
		);
	}

	/**
	 * Plantilla del cartel editorial: foto a sangre, velo navy, titular Anton y píldora amarilla.
	 *
	 * No la dibuja GD: su render es HTML rasterizado con Chromium (`Poster_Html_Renderer`), porque las
	 * tipografías, el degradado y la píldora no salen con calidad del motor de imágenes (enroll#199).
	 *
	 * @return array<string, mixed>
	 */
	private static function familia_lgt(): array {
		return array(
			'name'        => __( 'Actividad (cartel editorial)', 'convoca-enroll' ),
			'slug'        => 'actividad',
			'description' => __( 'Foto a sangre con velo navy, titular Anton a dos líneas, píldora amarilla y banda crema. Formatos: 4:5, story y A4.', 'convoca-enroll' ),
			'config'      => wp_json_encode(
				array(
					'version'    => '3.0',
					'renderer'   => 'html',
					'formatos'   => array( 'portrait', 'story', 'a4' ),
					// Dimensiones y capa que exige el validador común: aquí la capa es el propio HTML.
					'formats'    => array(
						'portrait' => array( 'width' => 1080, 'height' => 1350 ),
						'story'    => array( 'width' => 1080, 'height' => 1920 ),
						'a4'       => array( 'width' => 2480, 'height' => 3508 ),
					),
					'layers'     => array(
						array(
							'type'   => 'html',
							'source' => 'media/templates/actividad.html',
						),
					),
					'design_tokens' => array(
						'palette' => array(
							'navy'     => '#0a1a29',
							'crema'    => '#f7f4ed',
							'amarillo' => '#ffab00',
							'celeste'  => '#8fc4ee',
							'blanco'   => '#ffffff',
						),
						'typography' => array(
							'title'   => array( 'family' => 'Anton', 'weight' => 400, 'size' => 120, 'line_height' => 0.86, 'tracking' => -0.005 ),
							'meta'    => array( 'family' => 'Barlow Condensed', 'weight' => 700, 'size' => 40 ),
							'subline' => array( 'family' => 'Barlow Condensed', 'weight' => 600, 'size' => 27, 'tracking' => 0.19 ),
							'body'    => array( 'family' => 'Inter', 'weight' => 400, 'size' => 23 ),
						),
					),
				)
			),
		);
	}

}
