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
 * Poster Engine v7 — dibuja los carteles de actividad directamente sobre un lienzo Imagick.
 *
 * Sin HTML, sin PDF y sin pipeline de CSS: PNG/JPG/WebP en seis formatos (cuadrado, vertical,
 * stories, Facebook, banner y A4 a 300 dpi, imprimible como imagen).
 *
 * Qué cambió en la pasada 9 del gauntlet (refactor, sin cambio de aspecto):
 *  - La paleta y el contraste viven en `Poster_Palette` y la geometría en `Poster_Layout`, que son
 *    cálculo puro y se prueban sin arrancar Imagick. Este fichero se queda con lo que sí necesita
 *    WordPress y la extensión: leer la actividad, dibujar y cachear.
 *  - La clave de la caché incluye `ENGINE_VERSION`: antes, un cartel ya publicado **no se
 *    regeneraba** al actualizar el plugin y seguía sirviendo el dibujo viejo.
 *  - Ninguna fila de datos se descarta en silencio: si no caben todas a tamaño legible, se dice en
 *    el resultado (`omitidas`) y se anota en el registro del plugin.
 *  - Se borró `Poster_Layout_Validator` (232 líneas de código muerto que validaba HTML inexistente);
 *    la comprobación de solapes se hace ahora sobre las cajas reales, en las pruebas.
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

use Convoca\Enroll\Actividades_Fuente;
use Convoca\Enroll\CPT_Actividad;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poster_Engine {

	const CACHE_DIR       = 'convoca-posters';
	const FONT_MONTSERRAT = 'Montserrat';
	const FONT_PLAYFAIR   = 'PlayfairDisplay';

	/**
	 * Versión del dibujo. **Entra en la clave de la caché**: si cambia el motor, los carteles ya
	 * generados se vuelven a dibujar en vez de servirse viejos (defecto medido el 13/10/2026: un
	 * cartel publicado no se regeneraba al actualizar el plugin).
	 */
	const ENGINE_VERSION = '7.1.2';

	/**
	 * Render posters for one or more formats.
	 *
	 * @param int    $actividad_id Activity post ID.
	 * @param string $template_slug Template slug.
	 * @param array  $overrides Supports format, formats, image_id, force, export.
	 * @return array|\WP_Error
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	public static function render( int $actividad_id, string $template_slug = 'nature-classic', array $overrides = array() ): array|\WP_Error {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( '\Imagick' ) ) {
			return new \WP_Error( 'imagick_missing', __( 'Imagick no está disponible. Instala/activa la extensión PHP Imagick para generar carteles.', 'convoca-enroll' ) );
		}

		foreach ( self::formatos_pedidos( $overrides ) as $pedido ) {
			if ( ! in_array( $pedido, self::FORMATOS_OFRECIDOS, true ) ) {
				return new \WP_Error(
					'poster_format_unsupported',
					sprintf(
						/* translators: %s: formato pedido. */
						__( 'El formato «%s» no está disponible: el cartel solo se genera en 4:5 (portrait).', 'convoca-enroll' ),
						$pedido
					)
				);
			}
		}

		$formats = self::normalize_formats( $overrides );
		$export  = self::normalize_export( (string) ( $overrides['export'] ?? $overrides['export_type'] ?? 'png' ) );
		$force   = ! empty( $overrides['force'] );
		$upload  = wp_upload_dir();
		$dir     = trailingslashit( $upload['basedir'] ) . self::CACHE_DIR;
		$urlbase = trailingslashit( $upload['baseurl'] ) . self::CACHE_DIR;
		wp_mkdir_p( $dir );

		$files    = array();
		$cached   = true;
		$omitidas = 0;

		foreach ( $formats as $format ) {
			$data = self::activity_data( $actividad_id, $template_slug, $format, $overrides );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$hash = substr(
				md5(
					(string) wp_json_encode(
						array(
							// La versión del motor entra en la clave: si cambia el dibujo, el cartel
							// se regenera en vez de servirse el viejo.
							self::ENGINE_VERSION,
							get_post_modified_time( 'U', true, $actividad_id ),
							$data['image_id'],
							$data['title'],
							$data['date'],
							$data['time'],
							$data['location'],
							$data['price'],
						)
					)
				),
				0,
				10
			);
			$file = sprintf( 'poster-%d-%s-%s-%s.%s', $actividad_id, sanitize_title( $template_slug ), $format, $hash, $export );
			$path = trailingslashit( $dir ) . $file;

			if ( ! $force && file_exists( $path ) ) {
				$files[ $format ] = $path;
				continue;
			}

			// La familia editorial se rasteriza del HTML: tipografías, velo y píldora no salen bien en GD
			// (enroll#199). Sin Imagick devuelve error explícito y el resto de plantillas siguen.
			$result = 'actividad' === $template_slug
				? ( static function ( array $d, string $destino, string $formato ) {
					$mapa   = array( 'portrait' => 'feed', 'story' => 'story', 'a4' => 'a4' );
					$render = new Poster_Editorial_Renderer();
					$png    = $render->render( $d, $mapa[ $formato ] ?? 'feed', $destino );

					return is_wp_error( $png ) ? $png : array( 'omitidas' => 0 );
				} )( $data, $path, $format )
				: self::draw( $data, $path, $export );
			if ( is_wp_error( $result ) ) {
				Media_Logger::log( 'poster', $actividad_id, 'render', 'error', array( 'format' => $format, 'error' => $result->get_error_message() ) );
				return $result;
			}

			$omitidas         += $result['omitidas'];
			$cached            = false;
			$files[ $format ]  = $path;

			if ( $result['omitidas'] > 0 ) {
				Media_Logger::log(
					'poster',
					$actividad_id,
					'render',
					'warning',
					array(
						'format'   => $format,
						'omitidas' => $result['omitidas'],
						'motivo'   => 'Los datos no caben a tamaño legible en este formato.',
					)
				);
			}
		}

		$first = reset( $files );
		Media_Logger::log(
			'poster',
			$actividad_id,
			'render',
			'success',
			array(
				'template' => $template_slug,
				'formats'  => array_keys( $files ),
				'cached'   => $cached,
				'omitidas' => $omitidas,
			)
		);

		return array(
			'files'    => $files,
			'url'      => $first ? str_replace( $dir, $urlbase, $first ) : '',
			'cached'   => $cached,
			'omitidas' => $omitidas,
		);
	}

	/**
	 * `10:00:00` → `10:00`. Deja el resto igual (incluidos los rangos ya normalizados).
	 *
	 * @param string $hora Hora o rango.
	 * @return string
	 */
	private static function sin_segundos( string $hora ): string {
		return (string) preg_replace( '/(\d{1,2}:\d{2}):\d{2}/', '$1', $hora );
	}

	/* ─────────────────────────────────────────────
	 *  FORMAT HELPERS
	 * ───────────────────────────────────────────── */

	/**
	 * Formatos tal y como los pide quien llama, sin filtrar.
	 *
	 * @param array<string, mixed> $overrides Opciones.
	 * @return array<int, string>
	 */
	private static function formatos_pedidos( array $overrides ): array {
		$brutos = ! empty( $overrides['formats'] ) && is_array( $overrides['formats'] )
			? $overrides['formats']
			: array( $overrides['format'] ?? 'portrait' );

		return array_values( array_unique( array_map( 'sanitize_key', array_map( 'strval', $brutos ) ) ) );
	}

	/**
	 * Normaliza los formatos pedidos contra los que se ofrecen.
	 *
	 * @param array<string, mixed> $overrides Opciones.
	 * @return array<int, string>
	 */
	private static function normalize_formats( array $overrides ): array {
		$formats = ! empty( $overrides['formats'] ) && is_array( $overrides['formats'] )
			? $overrides['formats']
			: array( $overrides['format'] ?? 'portrait' );
		$allowed = self::FORMATOS_OFRECIDOS;
		$formats = array_values(
			array_unique(
				array_filter(
					array_map( 'sanitize_key', $formats ),
					static fn( $f ) => in_array( $f, $allowed, true )
				)
			)
		);
		return $formats;
	}

	private static function normalize_export( string $export ): string {
		$export = strtolower( sanitize_key( $export ) );
		if ( 'jpeg' === $export ) {
			return 'jpg';
		}
		return in_array( $export, array( 'png', 'jpg', 'webp' ), true ) ? $export : 'png';
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	public static function format_dimensions( string $format ): array {
		$map = self::all_format_dimensions();
		return $map[ $format ] ?? $map['square'];
	}

	/**
	 * Formatos que el motor OFRECE hoy.
	 *
	 * La plantilla única dibuja 4:5. `all_format_dimensions()` conserva el mapa de tamaños como
	 * referencia, pero ofrecer uno que no se dibuja devuelve un PNG con el tamaño de otro (enroll#201).
	 */
	public const FORMATOS_OFRECIDOS = array( 'portrait' );

	/**
	 * Medidas de referencia de todos los formatos del ecosistema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all_format_dimensions(): array {
		return array(
			'square'   => array( 'width' => 1080, 'height' => 1080, 'label' => 'Instagram cuadrado 1:1' ),
			'portrait' => array( 'width' => 1080, 'height' => 1350, 'label' => 'Instagram vertical 4:5' ),
			'story'    => array( 'width' => 1080, 'height' => 1920, 'label' => 'Stories/Reels 9:16' ),
			'facebook' => array( 'width' => 1200, 'height' => 630, 'label' => 'Facebook/link 1.91:1' ),
			'banner'   => array( 'width' => 1920, 'height' => 1080, 'label' => 'Banner 16:9' ),
			'a4'       => array( 'width' => 2480, 'height' => 3508, 'label' => 'A4 impresión 300dpi' ),
		);
	}

	/* ─────────────────────────────────────────────
	 *  ACTIVITY DATA EXTRACTION
	 * ───────────────────────────────────────────── */

	/**
	 * Datos de la actividad para el cartel.
	 *
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private static function activity_data( int $id, string $template_slug, string $format, array $overrides ): array|\WP_Error {
		$post = get_post( $id );

		// Una entrada con evento e inscripción también tiene cartel: hasta ahora solo se aceptaba el
		// CPT y el motor devolvía «tipo incorrecto» (enroll#198).
		if ( ! $post || ( CPT_Actividad::TYPE !== $post->post_type && ! Actividades_Fuente::es_entrada_con_evento( $id ) ) ) {
			return new \WP_Error( 'invalid_activity', __( 'Actividad no encontrada o tipo incorrecto.', 'convoca-enroll' ) );
		}

		$start_raw = self::meta_first( $id, array( '_convoca_fecha_inicio', 'fecha_inicio', 'fecha' ) );
		$end_raw   = self::meta_first( $id, array( '_convoca_fecha_fin', 'fecha_fin' ) );

		// En una entrada las fechas viven en las metas del evento: `inicio_ts()` / `fin_ts()` saben
		// de los dos tipos.
		if ( '' === $start_raw ) {
			$ts        = Actividades_Fuente::inicio_ts( $id );
			$start_raw = $ts > 0 ? (string) wp_date( 'Y-m-d H:i:s', $ts ) : '';
		}
		if ( '' === $end_raw ) {
			$ts      = Actividades_Fuente::fin_ts( $id );
			$end_raw = $ts > 0 ? (string) wp_date( 'Y-m-d H:i:s', $ts ) : '';
		}
		$time_raw  = self::meta_first( $id, array( 'hora', '_convoca_hora' ) );

		list( $start_date, $start_time ) = self::split_datetime( $start_raw );
		list( $end_date )                = self::split_datetime( $end_raw );
		$explicit_time                   = $time_raw ?: $start_time;

		$type_slug = self::meta_first( $id, array( 'tipo_actividad', '_convoca_tipo_actividad', 'tipo', '_convoca_tipo' ) );
		$style     = self::event_style( $type_slug );
		$image_id  = absint( $overrides['image_id'] ?? 0 );

		if ( $image_id ) {
			update_post_meta( $id, '_convoca_poster_image_id', $image_id );
		}
		$image_id = $image_id ?: absint( get_post_meta( $id, '_convoca_poster_image_id', true ) );
		$image_id = $image_id ?: (int) get_post_thumbnail_id( $id );
		$image_id = $image_id ?: self::first_image_id( $id );

		$dimensions = self::format_dimensions( $format );
		// Logo del sitio: el del tema y, si no hay, el icono del sitio (hay sitios sin «custom_logo»
		// pero con icono). Sin ninguno, la banda pinta solo el nombre.
		$logo_id = absint( get_theme_mod( 'custom_logo' ) );
		if ( 0 === $logo_id ) {
			$logo_id = absint( get_option( 'site_icon' ) );
		}
		$logo_path = $logo_id ? get_attached_file( $logo_id ) : '';

		return array(
			'id'         => $id,
			'template'   => sanitize_key( $template_slug ),
			'format'     => $format,
			'w'          => $dimensions['width'],
			'h'          => $dimensions['height'],
			'title'      => wp_strip_all_tags( get_the_title( $post ) ),
			'subtitle'   => wp_strip_all_tags( $post->post_excerpt ?: self::plain_trim( $post->post_content, 150 ) ),
			'date'       => self::date_label( $start_date, $end_date ),
			'time'       => self::time_label( $start_date, $end_date, $explicit_time ),
			'location'   => wp_strip_all_tags( self::meta_first( $id, array( '_convoca_lugar', 'lugar', 'ubicacion', '_convoca_ubicacion', '_convoca_event_address' ) ) ),
			'places'     => absint( self::meta_first( $id, array( '_convoca_plazas_totales', 'plazas_totales', '_convoca_event_places' ) ) ),
			'price'      => self::price_label( $id ),
			'organizer'  => wp_strip_all_tags( self::meta_first( $id, array( '_convoca_organizador', 'organizador', 'organiza', '_convoca_organiza' ) ) ),
			'age'        => wp_strip_all_tags( self::meta_first( $id, array( '_convoca_edad', 'edad', 'edad_recomendada', '_convoca_edad_recomendada' ) ) ),
			'type_label' => $style['label'],
			'type_color' => $style['color'],
			'org_name'   => get_bloginfo( 'name' ),
			'image_id'   => $image_id,
			'image_path' => $image_id ? get_attached_file( $image_id ) : '',
			// El QR del cartel lleva a la entrada del evento (o a la ficha): se genera con el cartel.
			'qr_path'    => self::qr_del_cartel( $id ),
			'logo_path'  => $logo_path && file_exists( $logo_path ) ? $logo_path : '',
			'palette'    => Poster_Palette::para( $template_slug, $style['color'] ),
			'color'      => (string) ( $overrides['color'] ?? '' ),
			'color_sec'  => (string) ( $overrides['color_secundario'] ?? '' ),
			'formato'    => $format,
			'pildora'    => self::pildora( $id, $format ),
			'entidad_1'  => get_bloginfo( 'name' ),
			'localidad'  => self::dato_editorial( 'poster_localidad' ),
			'contacto_1' => self::dato_editorial( 'poster_contacto_1' ),
			'contacto_2' => self::dato_editorial( 'poster_contacto_2' ),
			'contacto_3' => self::dato_editorial( 'poster_contacto_3' ),
			// Con un logo que ya es logotipo, el pie no repite el nombre de la entidad (enroll#200).
			'logo_lleva_nombre' => self::dato_editorial( 'poster_logo_lleva_nombre' ),
		);
	}

	/**
	 * QR del cartel: apunta a la entrada del evento y, si no la hay, a la ficha.
	 *
	 * Se genera junto con el cartel, no aparte: el cartel y la entrada se publican a la vez
	 * (enroll#199).
	 *
	 * @param int $id Actividad o entrada.
	 * @return string Ruta del PNG, o '' si no se pudo.
	 */
	private static function qr_del_cartel( int $id ): string {
		$entrada = absint( get_post_meta( $id, CPT_Actividad::META_ENTRADA, true ) );
		$url     = $entrada > 0 && 'publish' === get_post_status( $entrada )
			? (string) get_permalink( $entrada )
			: (string) get_permalink( $id );

		if ( '' === $url ) {
			return '';
		}

		$ruta = QR_Generator::generate_for_url( 'cartel-' . $id, $url, array( 'size' => 400 ) );

		return is_string( $ruta ) ? $ruta : '';
	}

	/**
	 * Texto de la píldora: aportación y plazas.
	 *
	 * @param int    $id     Actividad o entrada.
	 * @param string $formato Formato.
	 * @return string
	 */
	private static function pildora( int $id, string $formato ): string {
		unset( $formato );

		$precio = Actividades_Fuente::precio( $id );
		$plazas = absint( self::meta_first( $id, array( '_convoca_plazas_totales', 'plazas_totales', '_convoca_event_places' ) ) );

		$texto = $precio > 0.0
			? sprintf( /* translators: %s: price */ __( 'Aportación %s €', 'convoca-enroll' ), number_format( $precio, 2, ',', '.' ) )
			: __( 'Actividad gratuita', 'convoca-enroll' );

		if ( $plazas > 0 ) {
			/* translators: %d: places */
			$texto .= ' · ' . sprintf( _n( '%d plaza', '%d plazas', $plazas, 'convoca-enroll' ), $plazas );
		}

		return $texto;
	}

	/**
	 * Un dato editorial de Ajustes.
	 *
	 * @param string $clave Clave del ajuste.
	 * @return string
	 */
	private static function dato_editorial( string $clave ): string {
		$ajustes = (array) get_option( 'convoca_enroll_settings', array() );

		return (string) ( $ajustes[ $clave ] ?? '' );
	}

	/**
	 * Las filas de datos que lleva el cartel, en orden.
	 *
	 * Está aparte de `draw()` porque el número de filas decide la maquetación: el bloque de datos
	 * tiene que reservar sitio para ellas antes de dibujar (si no, las últimas se perdían).
	 *
	 * @param array $d Datos de la actividad.
	 * @return array<int, array{0:string,1:string}>
	 * @param array<string, mixed> $d
	 */
	public static function filas_de_datos( array $d ): array {
		$filas = array(
			array( __( 'Fecha', 'convoca-enroll' ), (string) ( $d['date'] ?: __( 'Por confirmar', 'convoca-enroll' ) ) ),
			array( __( 'Hora', 'convoca-enroll' ), (string) ( $d['time'] ?: __( 'Por confirmar', 'convoca-enroll' ) ) ),
			array( __( 'Lugar', 'convoca-enroll' ), (string) ( $d['location'] ?: __( 'Por confirmar', 'convoca-enroll' ) ) ),
			array(
				__( 'Plazas', 'convoca-enroll' ),
				$d['places']
					/* translators: %d: number of available spots */
					? sprintf( _n( '%d plaza', '%d plazas', $d['places'], 'convoca-enroll' ), $d['places'] )
					: __( 'Por confirmar', 'convoca-enroll' ),
			),
			array( __( 'Precio', 'convoca-enroll' ), (string) ( $d['price'] ?: __( 'Por confirmar', 'convoca-enroll' ) ) ),
		);
		if ( ! empty( $d['organizer'] ) ) {
			$filas[] = array( __( 'Organiza', 'convoca-enroll' ), $d['organizer'] );
		}
		if ( ! empty( $d['age'] ) ) {
			$filas[] = array( __( 'Edad', 'convoca-enroll' ), $d['age'] );
		}
		return $filas;
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<int, mixed> mixed> mixed>
	 */
	private static function split_datetime( string $raw ): array {
		$raw = trim( $raw );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2}(?::\d{2})?)/', $raw, $m ) ) {
			return array( $m[1], $m[2] );
		}
		return array( $raw, '' );
	}

	/* ─────────────────────────────────────────────
	 *  LABEL HELPERS
	 * ───────────────────────────────────────────── */

	private static function date_label( string $start, string $end ): string {
		$st = $start ? strtotime( $start ) : false;
		$et = $end ? strtotime( $end ) : false;
		if ( ! $st ) {
			return '';
		}
		$out = date_i18n( 'j F Y', $st );
		return $et && date_i18n( 'Y-m-d', $st ) !== date_i18n( 'Y-m-d', $et )
			? $out . ' – ' . date_i18n( 'j F Y', $et )
			: $out;
	}

	private static function time_label( string $start, string $end, string $time ): string {
		if ( $time ) {
			// El meta guarda `10:00:00` y el cartel lo pintaba tal cual: los segundos no aportan
			// nada a quien lee el cartel (enroll#198).
			return str_replace( '-', '–', self::sin_segundos( (string) $time ) );
		}
		$st = $start ? strtotime( $start ) : false;
		$et = $end ? strtotime( $end ) : false;
		if ( ! $st ) {
			return '';
		}
		$out = date_i18n( 'H:i', $st );
		// Si la actividad no trae hora, la fecha de inicio es de solo día y `strtotime` la deja a
		// las 00:00: eso NO es una hora del evento. Se devuelve vacío para que el cartel diga
		// «Por confirmar» en vez de anunciar un evento a medianoche (visto en los carteles del
		// banco de pruebas el 13/10/2026).
		if ( '' === $time && '00:00' === $out ) {
			return '';
		}
		return $et && $et !== $st ? $out . ' – ' . date_i18n( 'H:i', $et ) : $out;
	}

	private static function price_label( int $id ): string {
		$raw = self::meta_first( $id, array( '_convoca_precio_socio', '_convoca_precio_general', 'precio_socio', 'precio' ) );
		$val = (float) str_replace( ',', '.', $raw );
		return $val > 0 ? number_format_i18n( $val, 2 ) . ' €' : __( 'Gratuito', 'convoca-enroll' );
	}

	/* ─────────────────────────────────────────────
	 *  META & STYLE
	 * ───────────────────────────────────────────── */

	/**
	 * Primer metadato no vacío de la lista.
	 *
	 * @param array<int, string> $keys
	 * @return string
	 */
	private static function meta_first( int $id, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( '' !== $value && null !== $value && array() !== $value ) {
				return is_array( $value )
					? implode( ', ', array_map( 'wp_strip_all_tags', $value ) )
					: (string) $value;
			}
		}
		return '';
	}

	private static function first_image_id( int $id ): int {
		$gallery = get_post_meta( $id, 'galeria_fotos', true );
		if ( is_array( $gallery ) && $gallery ) {
			$first = reset( $gallery );
			return is_numeric( $first ) ? (int) $first : (int) attachment_url_to_postid( $first );
		}
		$post = get_post( $id );
		if ( $post && preg_match( '/wp-image-(\d+)/', $post->post_content, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	private static function plain_trim( string $html, int $limit ): string {
		$text = (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) );
		return mb_strlen( $text ) > $limit
			? mb_substr( $text, 0, $limit - 1 ) . '…'
			: $text;
	}

	/**
	 * Documentación del método.
	 *
	 * @return array<string, mixed>
	 */
	private static function event_style( string $type ): array {
		if ( $type && class_exists( '\Convoca\Core\Event_Style_Registry' ) ) {
			$style = \Convoca\Core\Event_Style_Registry::get( $type );
			if ( is_array( $style ) ) {
				return array(
					'label' => $style['label'] ?? ucfirst( $type ),
					'color' => $style['color'] ?? '#5fa65a',
				);
			}
		}
		return array(
			'label' => $type
				? ucfirst( str_replace( array( '-', '_' ), ' ', $type ) )
				: __( 'Actividad', 'convoca-enroll' ),
			'color' => '#5fa65a',
		);
	}

	/* ─────────────────────────────────────────────
	 *  MAIN DRAWING PIPELINE
	 * ───────────────────────────────────────────── */

	/**
	 * Dibuja el cartel.
	 *
	 * @param array  $d      Datos de la actividad.
	 * @param string $path   Ruta de salida.
	 * @param string $export png|jpg|webp.
	 * @return array{omitidas:int}|\WP_Error
	 * @param array<string, mixed> $d
	 */
	private static function draw( array $d, string $path, string $export ): array|\WP_Error {
		$omitidas = 0;
		try {
			$p        = $d['palette'];
			$filas    = self::filas_de_datos( $d );
			$l        = Poster_Layout::calcular( $d['format'], $d['w'], $d['h'], count( $filas ) );
			$gap      = Poster_Layout::fila_gap( (int) $l['meta']['h'] );

			$img = new \Imagick();
			$img->newImage( $d['w'], $d['h'], new \ImagickPixel( $p['bg'] ) );
			$img->setImageFormat( 'png' );
			$img->setImageAlphaChannel( \Imagick::ALPHACHANNEL_SET );

			$text_draw = static function( string $font, int $size, string $color, bool $engrosar = false ): \ImagickDraw {
				$draw = new \ImagickDraw();
				$draw->setFont( $font ?: 'DejaVu-Sans' );
				$draw->setFontSize( $size );
				$draw->setFillColor( new \ImagickPixel( $color ) );
				$draw->setTextAntialias( true );
				if ( $engrosar ) {
					// La tipografía trae un solo peso (regular) y a tamaños pequeños el trazo fino no
					// llega a cubrir ningún píxel: medido en los carteles el 13/10/2026, las etiquetas
					// salían a 1,5:1 aunque su color calculado cumplía. Se engorda el trazo con un
					// contorno del mismo color para que el texto tenga píxeles plenos.
					$draw->setStrokeColor( new \ImagickPixel( $color ) );
					$draw->setStrokeWidth( max( 0.6, $size * 0.040 ) );
					$draw->setStrokeAntialias( true );
				}
				return $draw;
			};

			$wrap = static function( \Imagick $canvas, string $text, string $font, int $size, int $max_width ) use ( $text_draw ): array {
				$draw = $text_draw( $font, $size, '#000000' );
				$out  = array();
				foreach ( (array) preg_split( '/\R/u', trim( (string) $text ) ) as $paragraph ) {
					$paragraph = trim( (string) $paragraph );
					if ( '' === $paragraph ) { continue; }
					$line = '';
					foreach ( (array) preg_split( '/\s+/u', $paragraph ) as $word ) {
						$test    = '' === $line ? $word : $line . ' ' . $word;
						$metrics = $canvas->queryFontMetrics( $draw, (string) $test );
						if ( (float) ( $metrics['textWidth'] ?? 0 ) > $max_width && '' !== $line ) { $out[] = $line; $line = $word; }
						else { $line = $test; }
					}
					if ( '' !== $line ) { $out[] = $line; }
				}
				return $out ?: array( $text );
			};

			$ellipsize = static function( \Imagick $canvas, string $text, string $font, int $size, int $max_width ) use ( $text_draw ): string {
				$draw = $text_draw( $font, $size, '#000000' );
				while ( mb_strlen( $text ) > 1 ) { $test = rtrim( $text, " .,-–" ) . '…'; $metrics = $canvas->queryFontMetrics( $draw, $test ); if ( (float) ( $metrics['textWidth'] ?? 0 ) <= $max_width ) { return $test; } $text = mb_substr( $text, 0, -1 ); }
				return '…';
			};

			$text_box = static function( \Imagick $canvas, string $text, array $box, string $font, string $color, int $size, float $line_height = 1.15, string $align = 'left', bool $shadow = false, int $max_lines = 0, bool $engrosar = false ) use ( $text_draw, $wrap, $ellipsize ): void {
				$text = trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text ) );
				if ( '' === $text || $box['w'] <= 0 || $box['h'] <= 0 ) { return; }
				$draw  = $text_draw( $font, $size, $color, $engrosar );
				$lines = $wrap( $canvas, (string) $text, $font, $size, $box['w'] );
				if ( $max_lines > 0 && count( $lines ) > $max_lines ) { $lines = array_slice( $lines, 0, $max_lines ); $lines[ $max_lines - 1 ] = $ellipsize( $canvas, (string) $lines[ $max_lines - 1 ], $font, $size, $box['w'] ); }
				$step    = (int) round( $size * $line_height );
				$total_h = count( $lines ) * $step;
				$y       = $box['y'] + max( $size, (int) round( ( $box['h'] - $total_h ) / 2 ) + $size );
				foreach ( $lines as $line ) {
					if ( $y > $box['y'] + $box['h'] ) { break; }
					$metrics = $canvas->queryFontMetrics( $draw, (string) $line );
					$tw      = (float) ( $metrics['textWidth'] ?? 0 );
					$x       = $box['x'];
					if ( 'center' === $align ) { $x = $box['x'] + (int) round( ( $box['w'] - $tw ) / 2 ); }
					if ( 'right' === $align ) { $x = $box['x'] + $box['w'] - (int) round( $tw ); }
					if ( $shadow ) { $canvas->annotateImage( $text_draw( $font, $size, 'rgba(0,0,0,0.32)' ), $x + 3, $y + 3, 0, (string) $line ); }
					$canvas->annotateImage( $draw, $x, $y, 0, (string) $line );
					$y += $step;
				}
			};

			$round_rect = static function( \Imagick $canvas, array $r, string $fill, int $radius, string $stroke = 'transparent', int $stroke_width = 0 ): void {
				$draw = new \ImagickDraw();
				$draw->setFillColor( new \ImagickPixel( $fill ) );
				$draw->setStrokeColor( new \ImagickPixel( $stroke ) );
				$draw->setStrokeWidth( $stroke_width );
				$draw->roundRectangle( $r['x'], $r['y'], $r['x'] + $r['w'], $r['y'] + $r['h'], $radius, $radius );
				$canvas->drawImage( $draw );
			};

			$gradient = new \Imagick();
			$gradient->newPseudoImage( $d['w'], $d['h'], 'gradient:' . $p['bg'] . '-' . $p['deep'] );
			$gradient->setImageFormat( 'png' );
			$img->compositeImage( $gradient, \Imagick::COMPOSITE_OVER, 0, 0 );
			$gradient->clear(); $gradient->destroy();

			$decor = new \ImagickDraw();
			$decor->setFillColor( new \ImagickPixel( Poster_Palette::rgba( $p['accent'], 0.16 ) ) );
			$decor->circle( (int) ( $d['w'] * 0.92 ), (int) ( $d['h'] * 0.12 ), (int) ( $d['w'] * 1.10 ), (int) ( $d['h'] * 0.12 ) );
			$decor->setFillColor( new \ImagickPixel( Poster_Palette::rgba( '#ffffff', 0.08 ) ) );
			$decor->circle( (int) ( $d['w'] * 0.10 ), (int) ( $d['h'] * 0.92 ), (int) ( $d['w'] * 0.26 ), (int) ( $d['h'] * 0.92 ) );
			$img->drawImage( $decor );

			if ( self::has_image( $d['image_path'] ) ) {
				$photo = new \Imagick( $d['image_path'] );
				if ( method_exists( $photo, 'autoOrient' ) ) { $photo->autoOrient(); }
				$photo->cropThumbnailImage( $l['photo']['w'], $l['photo']['h'] );
				$img->compositeImage( $photo, \Imagick::COMPOSITE_OVER, $l['photo']['x'], $l['photo']['y'] );
				$photo->clear(); $photo->destroy();
				$overlay = new \Imagick();
				$overlay->newPseudoImage( $l['photo']['w'], $l['photo']['h'], 'gradient:rgba(0,0,0,0.18)-rgba(0,0,0,0.72)' );
				$overlay->setImageFormat( 'png' );
				$img->compositeImage( $overlay, \Imagick::COMPOSITE_OVER, $l['photo']['x'], $l['photo']['y'] );
				$overlay->clear(); $overlay->destroy();
			} else {
				$placeholder = new \ImagickDraw();
				$placeholder->setFillColor( new \ImagickPixel( $p['deep'] ) );
				$placeholder->rectangle( $l['photo']['x'], $l['photo']['y'], $l['photo']['x'] + $l['photo']['w'], $l['photo']['y'] + $l['photo']['h'] );
				$cx = $l['photo']['x'] + (int) round( $l['photo']['w'] / 2 ); $cy = $l['photo']['y'] + (int) round( $l['photo']['h'] / 2 ); $rr = (int) round( min( $l['photo']['w'], $l['photo']['h'] ) * 0.18 );
				$placeholder->setFillColor( new \ImagickPixel( Poster_Palette::rgba( $p['accent'], 0.92 ) ) ); $placeholder->circle( $cx, $cy, $cx + $rr, $cy );
				$placeholder->setFillColor( new \ImagickPixel( Poster_Palette::rgba( '#ffffff', 0.16 ) ) ); $placeholder->circle( $cx, $cy, $cx + (int) round( $rr * 0.58 ), $cy );
				$img->drawImage( $placeholder );
				$text_box( $img, __( 'Imagen de la actividad', 'convoca-enroll' ), array( 'x' => $l['photo']['x'] + (int) ( $l['photo']['w'] * 0.18 ), 'y' => $cy + $rr + 22, 'w' => (int) ( $l['photo']['w'] * 0.64 ), 'h' => 80 ), self::font( self::FONT_MONTSERRAT ), '#ffffff', max( 24, (int) round( min( $l['photo']['w'], $l['photo']['h'] ) * 0.045 ) ), 1.1, 'center' );
			}

			$panel_text  = '#0f172a';
			$panel_muted = '#334155';
			$round_rect( $img, $l['panel'], Poster_Palette::rgba( '#ffffff', 0.95 ), $l['radius'], Poster_Palette::rgba( '#000000', 0.10 ), 2 );

			$round_rect( $img, $l['badge'], $p['accent'], (int) round( $l['badge']['h'] / 2 ) );
			// El texto de la banda se mide contra el acento real: con el color «de diseño» salían
			// 2,96:1 en algunos tipos de actividad (enroll#198).
			$badge_text = Poster_Palette::texto_garantizado( $p['accent_text'], $p['accent'] );
			$text_box( $img, mb_strtoupper( $d['type_label'] ?: __( 'Actividad', 'convoca-enroll' ) ), array( 'x' => $l['badge']['x'] + 18, 'y' => $l['badge']['y'], 'w' => $l['badge']['w'] - 36, 'h' => $l['badge']['h'] ), self::font( self::FONT_MONTSERRAT ), $badge_text, max( 18, (int) round( $l['badge']['h'] * 0.36 ) ), 1.0, 'center', false, 1 );

			$title_size = $l['title_size'];
			while ( $title_size > max( 28, (int) round( $l['title_size'] * 0.46 ) ) ) { $lines = $wrap( $img, (string) $d['title'], self::font( self::FONT_PLAYFAIR ), $title_size, $l['title']['w'] ); if ( count( $lines ) * (int) round( $title_size * 1.04 ) <= $l['title']['h'] ) { break; } $title_size = (int) round( $title_size * 0.90 ); }
			$text_box( $img, (string) $d['title'], $l['title'], self::font( self::FONT_PLAYFAIR ), $panel_text, $title_size, 1.04, 'left', true );
			if ( $d['subtitle'] ) { $text_box( $img, (string) $d['subtitle'], $l['subtitle'], self::font( self::FONT_MONTSERRAT ), $panel_muted, $l['subtitle_size'], 1.18, 'left', false, 2 ); }

			if ( $filas ) {
				$filas_caben  = Poster_Layout::filas_que_caben( (int) $l['meta']['h'], $gap );
				$medidas      = Poster_Layout::medidas_de_fila( (int) $l['meta']['h'], (int) $l['meta_size'], max( 1, min( count( $filas ), $filas_caben ) ), $gap );
				$row_h        = $medidas['alto'];
				$size_etiqueta = $medidas['etiqueta'];
				$size_valor    = $medidas['valor'];
				$y            = $l['meta']['y'];
				foreach ( $filas as $line ) {
					// Ninguna fila se descarta en silencio: si no cabe, se cuenta y se informa.
					if ( $y + $row_h > $l['meta']['y'] + $l['meta']['h'] ) {
						++$omitidas;
						continue;
					}
					$row = array( 'x' => $l['meta']['x'], 'y' => $y, 'w' => $l['meta']['w'], 'h' => $row_h );
					$round_rect( $img, $row, Poster_Palette::rgba( '#111827', 0.055 ), (int) round( $row_h * 0.24 ) );
					$label_w = min( 170, (int) round( $row['w'] * 0.26 ) );
					$text_box( $img, mb_strtoupper( $line[0] ), array( 'x' => $row['x'] + 18, 'y' => $row['y'], 'w' => $label_w, 'h' => $row['h'] ), self::font( self::FONT_MONTSERRAT ), $p['label'], $size_etiqueta, 1.0, 'left', false, 1, true );
					$text_box( $img, $line[1], array( 'x' => $row['x'] + $label_w + 18, 'y' => $row['y'], 'w' => $row['w'] - $label_w - 36, 'h' => $row['h'] ), self::font( self::FONT_MONTSERRAT ), $panel_text, $size_valor, 1.05, 'left', false, 2, true );
					$y += $row_h + $gap;
				}
			}

			$round_rect( $img, $l['cta'], $p['accent'], (int) round( $l['cta']['h'] / 2 ) );
			$cta_text = __( 'Apúntate', 'convoca-enroll' );
			if ( $d['price'] && __( 'Gratuito', 'convoca-enroll' ) !== $d['price'] ) { $cta_text .= ' · ' . $d['price']; }
			$text_box( $img, $cta_text, array( 'x' => $l['cta']['x'] + 22, 'y' => $l['cta']['y'], 'w' => $l['cta']['w'] - 44, 'h' => $l['cta']['h'] ), self::font( self::FONT_MONTSERRAT ), Poster_Palette::texto_garantizado( $p['accent_text'], $p['accent'] ), max( 20, (int) round( $l['cta']['h'] * 0.36 ) ), 1.0, 'center', false, 1 );

			if ( self::has_image( $d['qr_path'] ) ) { $pad = max( 10, (int) round( $l['qr']['size'] * 0.08 ) ); $round_rect( $img, array( 'x' => $l['qr']['x'] - $pad, 'y' => $l['qr']['y'] - $pad, 'w' => $l['qr']['size'] + 2 * $pad, 'h' => $l['qr']['size'] + 2 * $pad ), '#ffffff', max( 14, (int) round( $pad * 1.5 ) ), Poster_Palette::rgba( '#000000', 0.10 ), 1 ); $qr = new \Imagick( $d['qr_path'] ); $qr->resizeImage( $l['qr']['size'], $l['qr']['size'], \Imagick::FILTER_LANCZOS, 1, true ); $img->compositeImage( $qr, \Imagick::COMPOSITE_OVER, $l['qr']['x'], $l['qr']['y'] ); $qr->clear(); $qr->destroy(); }
			$text_box( $img, $d['org_name'], array( 'x' => $l['logo']['x'], 'y' => $l['logo']['y'], 'w' => $l['logo']['size'], 'h' => max( 60, (int) round( $l['logo']['size'] * 0.34 ) ) ), self::font( self::FONT_MONTSERRAT ), $panel_muted, max( 18, (int) round( $l['logo']['size'] * 0.32 ) ), 1.1, 'right', false, 2 );

			if ( 'jpg' === $export ) { $img->setImageBackgroundColor( new \ImagickPixel( '#ffffff' ) ); $img = $img->mergeImageLayers( \Imagick::LAYERMETHOD_FLATTEN ); $img->setImageFormat( 'jpeg' ); $img->setImageCompressionQuality( 92 ); }
			elseif ( 'webp' === $export ) { $img->setImageFormat( 'webp' ); $img->setImageCompressionQuality( 92 ); }
			else { $img->setImageFormat( 'png' ); $img->setImageCompressionQuality( 92 ); }
			$img->stripImage();
			// El A4 va a 300 dpi reales y se lo dice al fichero, para que la imprenta no lo reescale
			// (y no hace falta una salida PDF, que metería Dompdf sin necesidad). Se pone DESPUÉS
			// de `stripImage()`, que borra los perfiles: antes se perdía.
			$dpi = 'a4' === $d['format'] ? 300 : 72;
			$img->setImageResolution( $dpi, $dpi );
			$ok = $img->writeImage( $path );
			$img->clear(); $img->destroy();
		} catch ( \Throwable $e ) {
			/* translators: %s: error message */
			return new \WP_Error( 'imagick_render_error', sprintf( __( 'Error generando el cartel: %s', 'convoca-enroll' ), $e->getMessage() ) );
		}

		if ( ! $ok || ! file_exists( $path ) || filesize( $path ) < 1000 ) { return new \WP_Error( 'save_error', __( 'No se pudo guardar el cartel generado.', 'convoca-enroll' ) ); }
		return array( 'omitidas' => $omitidas );
	}

	/* ─────────────────────────────────────────────
	 *  FILE HELPERS
	 * ───────────────────────────────────────────── */

	private static function has_image( string $path ): bool {
		return $path && file_exists( $path ) && filesize( $path ) > 100;
	}

	/* ─────────────────────────────────────────────
	 *  FONT HELPERS
	 * ───────────────────────────────────────────── */

	private static function font( string $name ): string {
		$files = array(
			self::FONT_MONTSERRAT => 'assets/fonts/Montserrat.ttf',
			self::FONT_PLAYFAIR   => 'assets/fonts/PlayfairDisplay.ttf',
		);
		$path  = CONVOCA_ENROLL_DIR . ( $files[ $name ] ?? '' );
		return file_exists( $path ) ? $path : '';
	}
}
