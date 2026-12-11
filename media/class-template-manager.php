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
 * Template Manager — CRUD for poster templates.
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Template_Manager {

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all( string $orderby = 'name' ): array {
		global $wpdb;
		$orderby = in_array( $orderby, array( 'name', 'slug', 'created_at' ), true ) ? $orderby : 'name';
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}convoca_media_templates ORDER BY is_system DESC, %s ASC",
				$orderby
			),
			ARRAY_A
		);
		foreach ( $rows as &$row ) {
			$row['config'] = is_string( $row['config'] ) ? json_decode( $row['config'], true ) : $row['config'];
		}
		return $rows ?: array();
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function get( mixed $slug_or_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'convoca_media_templates';

		if ( is_numeric( $slug_or_id ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $slug_or_id ), ARRAY_A );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug_or_id ), ARRAY_A );
		}

		if ( ! $row ) {
			return null;
		}

		$row['config'] = is_string( $row['config'] ) ? json_decode( $row['config'], true ) : $row['config'];
		return $row;
	}

	/**
	 * Documentación del método.
	 *
	 * @return mixed
	 * @param array<string, mixed> $data
	 */
	public static function save( array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . 'convoca_media_templates';

		$config = isset( $data['config'] ) && is_array( $data['config'] )
			? wp_json_encode( $data['config'], JSON_UNESCAPED_UNICODE )
			: ( $data['config'] ?? '{}' );

		$result = $wpdb->replace(
			$table,
			array(
				'id'          => $data['id'] ?? 0,
				'name'        => sanitize_text_field( $data['name'] ?? '' ),
				'slug'        => sanitize_title( $data['slug'] ?? '' ),
				'description' => sanitize_textarea_field( $data['description'] ?? '' ),
				'config'      => $config,
				'is_system'   => ! empty( $data['is_system'] ) ? 1 : 0,
			)
		);

		if ( false === $result ) {
			return false;
		}

		return $wpdb->insert_id ?: (int) ( $data['id'] ?? 0 );
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		$tpl = self::get( $id );
		if ( ! $tpl || ! empty( $tpl['is_system'] ) ) {
			return false;
		}
		return (bool) $wpdb->delete(
			$wpdb->prefix . 'convoca_media_templates',
			array( 'id' => $id ),
			array( '%d' )
		);
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config( mixed $slug_or_id ): ?array {
		$tpl = self::get( $slug_or_id );
		if ( ! $tpl ) {
			return null;
		}

		$config = $tpl['config'];

		// Filas viejas con el JSON codificado dos veces: si sigue siendo texto, se abre otra vez.
		if ( is_string( $config ) ) {
			$config = json_decode( $config, true );
		}

		if ( is_array( $config ) && array() !== $config ) {
			return $config;
		}

		// La fila está pero sin configuración —así la dejaba la siembra antigua—: se sirve la de
		// fábrica, que es la que dibuja el cartel. Antes devolvía null y quien validaba reventaba.
		return self::config_de_fabrica( (string) ( $tpl['slug'] ?? '' ) );
	}

	/**
	 * Configuración de fábrica de una plantilla del sistema.
	 *
	 * @param string $slug Slug de la plantilla.
	 * @return array<string,mixed>|null
	 */
	public static function config_de_fabrica( string $slug ): ?array {
		foreach ( Template_Defaults::get_defaults() as $def ) {
			if ( (string) ( $def['slug'] ?? '' ) !== $slug ) {
				continue;
			}

			$config = $def['config'] ?? null;

			if ( is_string( $config ) ) {
				$config = json_decode( $config, true );
			}

			return is_array( $config ) ? $config : null;
		}

		return null;
	}

	/**
	 * Documentación del método.
	 *
	 * @param array<string, mixed> $config
	 * @return array<int, string> mixed>
	 */
	public static function validate_config( array $config ): array {
		$errors = array();

		/*
		 * Las plantillas de fabrica declaran las dimensiones POR FORMATO (formats.square, formats.story...)
		 * y no en la raiz, asi que exigir solo width/height de raiz hacia que la propia plantilla que
		 * trae el plugin no pasara su validador. Se acepta cualquiera de las dos formas, y se sigue
		 * rechazando lo que no tiene ninguna (que es lo que hay que proteger en una importacion).
		 */
		$tiene_raiz = ! empty( $config['width'] ) && ! empty( $config['height'] );
		$tiene_formato = false;
		if ( ! empty( $config['formats'] ) && is_array( $config['formats'] ) ) {
			foreach ( $config['formats'] as $formato ) {
				if ( ! empty( $formato['width'] ) && ! empty( $formato['height'] ) ) {
					$tiene_formato = true;
					break;
				}
			}
		}
		if ( ! $tiene_raiz && ! $tiene_formato ) {
			$errors[] = __( 'Faltan las dimensiones: ni width/height en la raiz ni un formato con width/height.', 'convoca-enroll' );
		}
		if ( empty( $config['layers'] ) || ! is_array( $config['layers'] ) ) {
			$errors[] = __( 'Debe definir al menos una capa.', 'convoca-enroll' );
		}
		if ( ! empty( $config['layers'] ) ) {
			foreach ( $config['layers'] as $i => $layer ) {
				if ( empty( $layer['type'] ) ) {
					/* translators: %d: layer number */
					$errors[] = sprintf( __( 'Capa #%d: falta el tipo.', 'convoca-enroll' ), $i + 1 );
				}
			}
		}
		return $errors;
	}

	/**
	 * Export template as downloadable JSON.
	 * @return array<string, mixed>
	 */
	public static function export_json( mixed $slug_or_id ): array {
		$tpl = self::get( $slug_or_id );
		if ( ! $tpl ) {
			return array( 'error' => __( 'Plantilla no encontrada.', 'convoca-enroll' ) );
		}
		return array(
			'name'        => $tpl['name'],
			'slug'        => $tpl['slug'],
			'description' => $tpl['description'],
			'config'      => $tpl['config'],
			'exported_at' => current_time( 'mysql' ),
			'version'     => '2.0',
		);
	}

	/**
	 * Import template from validated JSON array.
	 * @return mixed
	 * @param array<string, mixed> $data
	 */
	public static function import_json( array $data ) {
		if ( empty( $data['name'] ) || empty( $data['config'] ) ) {
			return new \WP_Error( 'invalid_template_schema', __( 'El JSON debe contener name y config.', 'convoca-enroll' ) );
		}
		if ( ! is_array( $data['config'] ) || empty( $data['config']['layers'] ) ) {
			return new \WP_Error( 'invalid_template_schema', __( 'config debe contener un array de layers.', 'convoca-enroll' ) );
		}
		$slug = ! empty( $data['slug'] ) ? sanitize_title( $data['slug'] ) : sanitize_title( $data['name'] ) . '-' . uniqid();
		return self::save(
			array(
				'name'        => sanitize_text_field( $data['name'] ),
				'slug'        => $slug,
				'description' => sanitize_textarea_field( $data['description'] ?? '' ),
				'config'      => $data['config'],
				'is_system'   => 0,
			)
		);
	}
}
