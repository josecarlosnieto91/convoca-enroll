<?php
/**
 * Cartel en HTML rasterizado con Chromium.
 *
 * La familia editorial (foto a sangre, velo navy, titular Anton, píldora amarilla) no sale con calidad
 * del motor GD: tipografías, degradados y radios se ven duros. Aquí la plantilla es HTML+CSS y se
 * fotografía con Chromium headless (enroll#199).
 *
 * Si no hay Chromium en el servidor, **no** se rompe nada: se devuelve un `WP_Error` con código
 * `poster_renderer_missing` y el motor GD sigue sirviendo el resto de plantillas.
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderizador HTML → PNG.
 */
class Poster_Html_Renderer {

	/** Tamaños por formato. */
	/**
	 * Ventana y escala por formato. El A4 se maqueta a 1240×1754 y se rasteriza al doble
	 * (`device-scale-factor=2`), que da 2480×3508 — los 300 ppp del resto del ecosistema sin duplicar
	 * el CSS.
	 */
	public const FORMATOS = array(
		'feed'  => array( 1080, 1350, '', 1 ),
		'story' => array( 1080, 1920, 'story', 1 ),
		'a4'    => array( 1240, 1754, 'a4', 2 ),
	);

	/**
	 * Rasteriza la plantilla con los datos dados.
	 *
	 * @param array<string, string> $datos  Marcadores ya resueltos.
	 * @param string                $formato feed|story|a4.
	 * @param string                $destino Ruta del PNG de salida.
	 * @return string|\WP_Error Ruta del PNG.
	 */
	public function render( array $datos, string $formato, string $destino ) {
		$formato = array_key_exists( $formato, self::FORMATOS ) ? $formato : 'feed';
		list( $ancho, $alto, $clase, $escala ) = self::FORMATOS[ $formato ];

		$servicio = $this->servicio();
		$bin      = '' !== $servicio ? '' : $this->binario();

		if ( '' === $servicio && is_wp_error( $bin ) ) {
			return $bin;
		}

		$plantilla = (string) file_get_contents( CONVOCA_ENROLL_DIR . 'media/templates/actividad.html' );
		if ( '' === $plantilla ) {
			return new \WP_Error( 'poster_template_missing', __( 'No se encontró la plantilla del cartel.', 'convoca-enroll' ) );
		}

		$marcadores = array_merge(
			$datos,
			array(
				'{{BASE}}'         => 'file://' . CONVOCA_ENROLL_DIR . 'assets/fonts/',
				'{{ANCHO}}'        => (string) $ancho,
				'{{ALTO}}'         => (string) $alto,
				'{{CLASE_FORMATO}}' => $clase,
			)
		);

		$html = strtr( $plantilla, $marcadores );

		if ( '' !== $servicio ) {
			return $this->por_servicio( $servicio, $html, $ancho, $alto, $escala, $destino );
		}

		$tmp = wp_tempnam( 'cartel' );
		if ( ! $tmp ) {
			return new \WP_Error( 'poster_tmp', __( 'No se pudo preparar el temporal del cartel.', 'convoca-enroll' ) );
		}
		@unlink( $tmp );
		$dir = $tmp;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'poster_tmp', __( 'No se pudo preparar el temporal del cartel.', 'convoca-enroll' ) );
		}

		$html_path = $dir . '/cartel.html';
		$png_path  = $dir . '/cartel.png';
		file_put_contents( $html_path, $html );

		$cmd = sprintf(
			'timeout 25 %s --headless --no-sandbox --disable-gpu --hide-scrollbars --force-device-scale-factor=%d --window-size=%d,%d --screenshot=%s %s 2>&1',
			escapeshellcmd( $bin ),
			$escala,
			$ancho,
			$alto,
			escapeshellarg( $png_path ),
			escapeshellarg( 'file://' . $html_path )
		);

		$salida = array();
		$rc     = 0;
		exec( $cmd, $salida, $rc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- el rasterizador es un binario externo por diseño.

		$ok = 0 === $rc && is_file( $png_path ) && filesize( $png_path ) > 1000;

		if ( $ok ) {
			if ( ! wp_mkdir_p( dirname( $destino ) ) ) {
				$ok = false;
			} else {
				$ok = (bool) copy( $png_path, $destino );
			}
		}

		foreach ( (array) glob( $dir . '/*' ) as $fichero ) {
			@unlink( (string) $fichero );
		}
		@rmdir( $dir );

		if ( ! $ok ) {
			Media_Logger::log(
				'poster',
				0,
				'render_html',
				'error',
				array(
					'rc'     => $rc,
					'salida' => implode( ' ', array_slice( (array) $salida, 0, 5 ) ),
				)
			);

			return new \WP_Error(
				'poster_render',
				__( 'El cartel no se pudo rasterizar. Revisa que Chromium funcione en el servidor.', 'convoca-enroll' )
			);
		}

		return $destino;
	}

	/**
	 * Sustituye `file://` por `data:` en fuentes e imágenes del HTML.
	 *
	 * @param string $html HTML de la plantilla.
	 * @return string
	 */
	private function embeber_recursos( string $html ): string {
		$permitidos = array(
			trailingslashit( CONVOCA_ENROLL_DIR ),
			trailingslashit( (string) wp_get_upload_dir()['basedir'] ),
		);

		$tipos = array(
			'woff2' => 'font/woff2',
			'png'   => 'image/png',
			'jpg'   => 'image/jpeg',
			'jpeg'  => 'image/jpeg',
			'webp'  => 'image/webp',
		);

		return (string) preg_replace_callback(
			'#file://([^\s\)"\']+)#',
			static function ( array $m ) use ( $permitidos, $tipos ): string {
				$ruta = rawurldecode( $m[1] );

				$dentro = false;
				foreach ( $permitidos as $base ) {
					if ( str_starts_with( $ruta, $base ) ) {
						$dentro = true;
						break;
					}
				}

				$ext = strtolower( (string) pathinfo( $ruta, PATHINFO_EXTENSION ) );
				if ( ! $dentro || ! isset( $tipos[ $ext ] ) || ! is_readable( $ruta ) ) {
					return $m[0];
				}

				$datos = (string) file_get_contents( $ruta ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- recurso local propio.
				if ( '' === $datos ) {
					return $m[0];
				}

				return 'data:' . $tipos[ $ext ] . ';base64,' . base64_encode( $datos ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI para el rasterizador.
			},
			$html
		);
	}

	/**
	 * ¿Hay con qué rasterizar? Servicio configurado o Chromium local.
	 *
	 * @return bool
	 */
	public function disponible(): bool {
		if ( '' !== $this->servicio() ) {
			return true;
		}

		return ! is_wp_error( $this->binario() );
	}

	/**
	 * URL del servicio de rasterizado (`poster-render`), si está configurado.
	 *
	 * Se prefiere al binario local: el contenedor se limita aparte y la imagen de WordPress no
	 * engorda. Vacío = se usa el Chromium de este servidor.
	 *
	 * @return string
	 */
	private function servicio(): string {
		$ajustes = (array) get_option( 'convoca_enroll_settings', array() );
		$url     = (string) ( $ajustes['poster_renderer_url'] ?? get_option( 'convoca_poster_renderer_url', '' ) );
		$url     = (string) apply_filters( 'convoca_poster_renderer_url', $url );

		return '' !== $url ? untrailingslashit( $url ) : '';
	}

	/**
	 * Pide el PNG al servicio.
	 *
	 * @param string $servicio URL base.
	 * @param string $html     HTML de la plantilla.
	 * @param int    $ancho    Ancho.
	 * @param int    $alto     Alto.
	 * @param int    $escala   Factor de escala.
	 * @param string $destino  Ruta de salida.
	 * @return string|\WP_Error
	 */
	private function por_servicio( string $servicio, string $html, int $ancho, int $alto, int $escala, string $destino ) {
		// En el contenedor no existen las rutas `file://` del sitio: fuentes y foto viajan dentro del
		// propio HTML como `data:`.
		$html = $this->embeber_recursos( $html );
		$respuesta = wp_remote_post(
			$servicio . '/render',
			array(
				'timeout' => 40,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'html'   => $html,
						'width'  => $ancho,
						'height' => $alto,
						'scale'  => $escala,
					)
				),
			)
		);

		if ( is_wp_error( $respuesta ) ) {
			Media_Logger::log( 'poster', 0, 'render_servicio', 'error', array( 'error' => $respuesta->get_error_message() ) );

			return new \WP_Error( 'poster_renderer_missing', __( 'El servicio de carteles no responde.', 'convoca-enroll' ) );
		}

		$codigo = (int) wp_remote_retrieve_response_code( $respuesta );
		$cuerpo = (string) wp_remote_retrieve_body( $respuesta );

		if ( 200 !== $codigo || strlen( $cuerpo ) < 1000 || "\x89PNG" !== substr( $cuerpo, 0, 4 ) ) {
			Media_Logger::log( 'poster', 0, 'render_servicio', 'error', array( 'codigo' => $codigo ) );

			return new \WP_Error(
				'poster_render',
				sprintf(
					/* translators: %d: HTTP code */
					__( 'El servicio de carteles devolvió %d.', 'convoca-enroll' ),
					$codigo
				)
			);
		}

		if ( ! wp_mkdir_p( dirname( $destino ) ) || false === file_put_contents( $destino, $cuerpo ) ) {
			return new \WP_Error( 'poster_write', __( 'No se pudo guardar el cartel.', 'convoca-enroll' ) );
		}

		return $destino;
	}

	/**
	 * Localiza Chromium.
	 *
	 * El binario se puede fijar con `convoca_poster_chromium`; si no, se prueban los nombres
	 * habituales. Sin binario: error explícito, no un cartel a medias.
	 *
	 * @return string|\WP_Error
	 */
	public function binario() {
		$candidato = (string) apply_filters( 'convoca_poster_chromium', '' );

		if ( '' !== $candidato && is_executable( $candidato ) ) {
			return $candidato;
		}

		foreach ( array( '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable' ) as $ruta ) {
			if ( is_executable( $ruta ) ) {
				return $ruta;
			}
		}

		return new \WP_Error(
			'poster_renderer_missing',
			__( 'No hay Chromium en este servidor: el cartel editorial necesita el renderizador. Las demás plantillas siguen funcionando.', 'convoca-enroll' )
		);
	}

	/**
	 * Marcadores de la plantilla a partir de los datos de la actividad.
	 *
	 * @param array<string, mixed> $d      Datos del motor.
	 * @param array<string, string> $extras Ajustes de entidad y contacto.
	 * @return array<string, string>
	 */
	public static function marcadores( array $d, array $extras = array() ): array {
		list( $t1, $t2 ) = self::partir_titulo( (string) ( $d['title'] ?? '' ) );

		$fecha = (string) ( $d['date'] ?? '' );
		$hora  = (string) ( $d['time'] ?? '' );
		$hora  = str_replace( array( ' – ', ' - ' ), ' a ', $hora );

		$plazas   = (int) ( $d['places'] ?? 0 );
		$precio   = (string) ( $d['price'] ?? '' );
		$gratis   = '' === $precio || str_contains( mb_strtolower( $precio ), 'grat' );
		$pildora  = $gratis
			? sprintf( /* translators: %d: places */ __( 'Actividad gratuita · %d plazas', 'convoca-enroll' ), $plazas )
			: sprintf( /* translators: 1: price, 2: places */ __( 'Aportación %1$s · %2$d plazas', 'convoca-enroll' ), $precio, $plazas );

		$foto = (string) ( $d['image_path'] ?? '' );
		$logo = (string) ( $d['logo_path'] ?? '' );

		return array(
			'{{TITULO_COMPLETO}}' => esc_html( (string) ( $d['title'] ?? '' ) ),
			'{{TITULO_1}}'        => esc_html( mb_strtoupper( $t1 ) ),
			'{{TITULO_2}}'        => esc_html( mb_strtoupper( $t2 ) ),
			'{{FECHA}}'           => esc_html( mb_strtolower( $fecha ) ),
			'{{HORA}}'            => esc_html( $hora ),
			'{{SUBLINEA}}'        => esc_html( (string) ( $d['location'] ?? '' ) ),
			'{{PILDORA}}'         => esc_html( $pildora ),
			'{{NOTA}}'            => esc_html( (string) ( $extras['nota'] ?? '' ) ),
			'{{FOTO}}'            => esc_url( '' !== $foto ? 'file://' . $foto : '' ),
			'{{LOGO_IMG}}'        => '' !== $logo ? '<img src="' . esc_url( 'file://' . $logo ) . '" alt="">' : '',
			'{{ENTIDAD_1}}'       => esc_html( (string) ( $extras['entidad_1'] ?? get_bloginfo( 'name' ) ) ),
			'{{ENTIDAD_2}}'       => esc_html( (string) ( $extras['entidad_2'] ?? '' ) ),
			'{{LOCALIDAD}}'       => esc_html( (string) ( $extras['localidad'] ?? '' ) ),
			'{{CONTACTO_1}}'      => esc_html( (string) ( $extras['contacto_1'] ?? '' ) ),
			'{{CONTACTO_2}}'      => esc_html( (string) ( $extras['contacto_2'] ?? '' ) ),
			'{{CONTACTO_3}}'      => esc_html( (string) ( $extras['contacto_3'] ?? '' ) ),
		);
	}

	/**
	 * Parte el título en dos líneas sin cortar palabras.
	 *
	 * @param string $titulo Título.
	 * @return array{0:string,1:string}
	 */
	public static function partir_titulo( string $titulo ): array {
		$titulo = trim( (string) preg_replace( '/\s+/', ' ', $titulo ) );
		if ( '' === $titulo ) {
			return array( '', '' );
		}

		$palabras = explode( ' ', $titulo );
		$linea1   = '';
		$linea2   = '';

		foreach ( $palabras as $palabra ) {
			if ( '' === $linea1 || ( mb_strlen( $linea1 . ' ' . $palabra ) <= 18 && '' === $linea2 ) ) {
				$linea1 = '' === $linea1 ? $palabra : $linea1 . ' ' . $palabra;
				continue;
			}

			$linea2 = '' === $linea2 ? $palabra : $linea2 . ' ' . $palabra;
		}

		return array( $linea1, $linea2 );
	}
}
