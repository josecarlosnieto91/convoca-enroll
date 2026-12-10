<?php
/**
 * Cartel editorial con Imagick.
 *
 * Lo que en el diseño es CSS aquí se dibuja con lo que hay en cualquier servidor con PHP: Imagick y
 * fuentes TTF. Foto a sangre, velo navy degradado, titular Anton a dos líneas, filete y píldora
 * amarilla y banda crema (enroll#199).
 *
 * Nada de navegador headless: el cartel tiene que salir en un hosting normal.
 *
 * @package Convoca\Enroll\Media
 */

namespace Convoca\Enroll\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderizador del cartel editorial.
 */
class Poster_Editorial_Renderer {

	/** Navy del velo y el fondo. */
	public const NAVY = '#0a1a29';

	/** Crema de la banda inferior. */
	public const CREMA = '#f7f4ed';

	/** Amarillo del filete, la hora y la píldora. */
	public const AMARILLO = '#ffab00';

	/** Blanco del titular. */
	public const BLANCO = '#ffffff';

	/** Celeste por defecto de la segunda línea. */
	public const CELESTE = '#8fc4ee';

	/**
	 * Alfa máximo del velo local bajo el titular.
	 */
	public const ALFA_VELO = 0.62;

	/**
	 * Contraste mínimo exigido al titular sobre la foto, medido en el PNG final.
	 */
	public const CONTRASTE_MINIMO = 3.0;

	/**
	 * Lienzo y escala de cada formato.
	 *
	 * `k` es el factor de todas las medidas: el A4 se dibuja al doble, no se escala al final, para que
	 * el texto salga nítido.
	 */
	public const FORMATOS = array(
		'feed' => array( 'w' => 1080, 'h' => 1350, 'k' => 1.0, 'titulo' => 700 ),
	);

	/**
	 * ¿Se puede dibujar? Imagick con fuentes TTF y un PNG de destino.
	 *
	 * @return bool
	 */
	public static function disponible(): bool {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( '\Imagick' ) ) {
			return false;
		}

		return is_readable( self::fuente( 'anton' ) );
	}

	/**
	 * Ruta de una fuente del plugin.
	 *
	 * @param string $nombre anton|barlow-700|barlow-600|inter-400|inter-600.
	 * @return string
	 */
	public static function fuente( string $nombre ): string {
		$mapa = array(
			'anton'     => 'anton-400.ttf',
			'barlow-700' => 'barlow-condensed-700.ttf',
			'barlow-600' => 'barlow-condensed-600.ttf',
			'inter-400'  => 'inter-400.ttf',
			'inter-600'  => 'inter-600.ttf',
		);

		return CONVOCA_ENROLL_DIR . 'assets/fonts/' . ( $mapa[ $nombre ] ?? 'anton-400.ttf' );
	}

	/**
	 * Dibuja el cartel.
	 *
	 * @param array<string, mixed> $d       Datos de la actividad.
	 * @param string               $formato feed|story|a4.
	 * @param string               $destino Ruta del PNG.
	 * @return string|\WP_Error
	 */
	public function render( array $d, string $formato, string $destino ) {
		if ( ! self::disponible() ) {
			return new \WP_Error( 'poster_renderer_missing', __( 'El servidor no tiene Imagick con las fuentes del cartel.', 'convoca-enroll' ) );
		}

		$cfg = self::FORMATOS[ $formato ] ?? self::FORMATOS['feed'];
		$k   = (float) $cfg['k'];
		$w   = (int) $cfg['w'];
		$h   = (int) $cfg['h'];

		try {
			$img = new \Imagick();
			$img->newImage( $w, $h, new \ImagickPixel( self::NAVY ) );
			$img->setImageFormat( 'png' );

			$this->foto( $img, (string) ( $d['image_path'] ?? '' ), $w, $h );
			$this->velo( $img, $w, $h );
			// Velo local en la banda del texto: sobre una foto clara el titular blanco y el celeste se
			// perdían, y oscurecer todo el cartel se comía la imagen.
			$this->velo_local( $img, $w, $h, (float) $cfg['titulo'], (float) $k );

			// Y se comprueba de verdad: si bajo el titular el fondo sigue claro, se oscurece la foto
			// hasta que el peor 10 % llegue al mínimo. Medir y no estimar es lo que destapó el
			// 1,67:1 sobre una foto de musgo (enroll#200).
			$this->garantizar_contraste( $img, (float) $cfg['titulo'], (float) $k, $d, $w );

			$this->textos( $img, $d, $cfg, $k, $formato );
			$this->banda( $img, $d, $w, $h, $k );

			$img->setImageFormat( 'png' );
			if ( ! wp_mkdir_p( dirname( $destino ) ) ) {
				return new \WP_Error( 'poster_write', __( 'No se pudo preparar la carpeta del cartel.', 'convoca-enroll' ) );
			}
			$img->writeImage( $destino );
			$img->clear();
			$img->destroy();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'poster_render', $e->getMessage() );
		}

		return $destino;
	}

	/**
	 * Foto a sangre: cubre el lienzo y recorta el sobrante por el centro.
	 *
	 * @param \Imagick $img   Lienzo.
	 * @param string   $ruta  Fichero de la foto.
	 * @param int      $w     Ancho.
	 * @param int      $h     Alto.
	 * @return void
	 */
	private function foto( \Imagick $img, string $ruta, int $w, int $h ): void {
		if ( '' === $ruta || ! is_readable( $ruta ) ) {
			// Sin foto, un degradado del navy al verde del campo: nunca un hueco blanco.
			$fondo = new \Imagick();
			$fondo->newPseudoImage( 1, $h, 'gradient:#2b4a3f-#0a1a29' );
			$fondo->setImageFormat( 'png' );
			$fondo->resizeImage( $w, $h, \Imagick::FILTER_LANCZOS, 1 );
			$img->compositeImage( $fondo, \Imagick::COMPOSITE_OVER, 0, 0 );
			$fondo->clear();
			$fondo->destroy();

			// Un círculo tenue del acento ocupa el hueco que dejaría la foto.
			$radio = (int) round( min( $w, $h ) * 0.22 );
			$circulo = new \ImagickDraw();
			$circulo->setFillColor( new \ImagickPixel( Poster_Palette::rgba( self::AMARILLO, 0.10 ) ) );
			$circulo->circle( (int) round( $w * 0.62 ), (int) round( $h * 0.22 ), (int) round( $w * 0.62 ) + $radio, (int) round( $h * 0.22 ) );
			$img->drawImage( $circulo );

			return;
		}

		$foto = new \Imagick( $ruta );
		$foto->setImageOrientation( \Imagick::ORIENTATION_TOPLEFT );
		$foto->autoOrient();

		$fw = $foto->getImageWidth();
		$fh = $foto->getImageHeight();
		$ratio = max( $w / $fw, $h / $fh );
		$foto->resizeImage( (int) ceil( $fw * $ratio ), (int) ceil( $fh * $ratio ), \Imagick::FILTER_LANCZOS, 1 );
		$foto->cropImage( $w, $h, (int) max( 0, ( $foto->getImageWidth() - $w ) / 2 ), 0 );

		$img->compositeImage( $foto, \Imagick::COMPOSITE_OVER, 0, 0 );
		$foto->clear();
		$foto->destroy();
	}

	/**
	 * Velo navy de abajo arriba, con las paradas del diseño.
	 *
	 * Se construye una columna de 1 px de ancho con el alfa interpolado y se estira: ImageMagick no
	 * tiene degradados de varias paradas.
	 *
	 * @param \Imagick $img Lienzo.
	 * @param int      $w   Ancho.
	 * @param int      $h   Alto.
	 * @return void
	 */
	private function velo( \Imagick $img, int $w, int $h ): void {
		$paradas = array(
			array( 0.00, 0.98 ),
			array( 0.34, 0.94 ),
			array( 0.52, 0.80 ),
			array( 0.70, 0.42 ),
			array( 0.86, 0.00 ),
		);

		$columna = new \Imagick();
		$columna->newImage( 1, $h, new \ImagickPixel( self::NAVY ) );

		$iter = $columna->getPixelIterator();
		foreach ( $iter as $y => $fila ) {
			// 0 abajo, 1 arriba: el velo es más denso abajo.
			$pos   = (float) $y / (float) max( 1, $h - 1 );
			$desde = 1.0 - $pos;
			$alfa  = $this->alfa( $desde, $paradas );

			foreach ( $fila as $pixel ) {
				$pixel->setColor( self::NAVY );
				$pixel->setColorValue( \Imagick::COLOR_ALPHA, $alfa );
			}
			$iter->syncIterator();
		}
		$columna->setImageFormat( 'png' );

		$velo = new \Imagick();
		$velo->newImage( $w, $h, new \ImagickPixel( 'transparent' ) );
		$velo->compositeImage( $columna, \Imagick::COMPOSITE_OVER, 0, 0 );
		$velo->resizeImage( $w, $h, \Imagick::FILTER_LANCZOS, 1 );
		$velo->setImageFormat( 'png' );

		$img->compositeImage( $velo, \Imagick::COMPOSITE_OVER, 0, 0 );
		$velo->clear();
		$velo->destroy();
		$columna->clear();
		$columna->destroy();
	}

	/**
	 * Velo local detrás del bloque de texto, con los bordes difuminados.
	 *
	 * @param \Imagick $img    Lienzo.
	 * @param int      $w      Ancho.
	 * @param int      $h      Alto.
	 * @param float    $arriba Y donde empieza el bloque de texto.
	 * @param float    $k      Escala.
	 * @return void
	 */
	private function velo_local( \Imagick $img, int $w, int $h, float $arriba, float $k, float $alfa_max = self::ALFA_VELO ): void {
		// Arranca por encima de la altura de las mayúsculas (86 px en Anton 120): con 70 px de margen
		// el velo nacía dentro de la primera línea y su parte alta se quedaba sin cubrir.
		// La rampa nace por ENCIMA de las mayúsculas (alto de Anton 120 ≈ 86 px) para que la primera
		// línea caiga ya en la meseta del velo.
		$y0   = max( 0, (int) round( $arriba - 150 * $k ) );
		$alto = (int) round( 620 * $k );
		$y1   = min( $h, $y0 + $alto );
		$alto = max( 1, $y1 - $y0 );

		$columna = new \Imagick();
		$columna->newImage( 1, $alto, new \ImagickPixel( self::NAVY ) );
		// Sin el canal alfa ACTIVO, `setColorValue( COLOR_ALPHA )` no hace nada y el velo se compone
		// opaco (o no se compone): el degradado tiene que llevar transparencia de verdad.
		$columna->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );

		// Perfil en meseta con rampas cortas, no una campana: con la campana el pico caía ENTRE las dos
		// líneas del titular y la primera se quedaba casi sin velo, que es el 1,67:1 que se midió
		// sobre una foto de musgo al sol (enroll#200).
		$subida = max( 1.0, 55 * $k );
		$bajada = max( 1.0, 130 * $k );

		$iter = $columna->getPixelIterator();
		foreach ( $iter as $y => $fila ) {
			$rel = (float) $y;
			$t   = 1.0;
			if ( $rel < $subida ) {
				$t = $rel / $subida;
			} elseif ( $rel > ( $alto - $bajada ) ) {
				$t = ( $alto - $rel ) / $bajada;
			}
			$alfa = $alfa_max * max( 0.0, min( 1.0, $t ) );

			foreach ( $fila as $pixel ) {
				$pixel->setColor( self::NAVY );
				$pixel->setColorValue( \Imagick::COLOR_ALPHA, $alfa );
			}
			$iter->syncIterator();
		}
		$columna->setImageFormat( 'png' );

		// La columna de 1 px se ESTIRA al ancho del cartel: sin esto solo se pintaba una línea de un
		// píxel en el borde izquierdo y el velo no cubría nada (el degradado se leía como «no llega»).
		$columna->resizeImage( $w, $alto, \Imagick::FILTER_BOX, 1 );

		$img->compositeImage( $columna, \Imagick::COMPOSITE_OVER, 0, $y0 );
		$columna->clear();
		$columna->destroy();
	}

	/**
	 * Oscurece la foto hasta que el titular se lea sobre cualquier zona.
	 *
	 * Se mide el percentil 90 de luminancia del fondo en la banda del titular (el 10 % más claro, que
	 * es el peor caso) contra el blanco de la primera línea y contra el color principal de la segunda.
	 * Mientras no llegue a `CONTRASTE_MINIMO` se aplica una pasada de navy al 6 %, hasta ocho.
	 *
	 * @param \Imagick             $img    Lienzo.
	 * @param float                $arriba Base del titular.
	 * @param float                $k      Escala.
	 * @param array<string, mixed> $d      Datos.
	 * @param int                  $w      Ancho.
	 * @return void
	 */
	private function garantizar_contraste( \Imagick $img, float $arriba, float $k, array $d, int $w ): void {
		// Se mide la zona donde caen las LETRAS (dos líneas de titular), no una banda más alta que
		// incluiría foto sin velo y daría un contraste falso.
		$x0 = (int) round( 72 * $k );
		$y0 = (int) round( ( $arriba - 85 * $k ) );
		// Hasta la línea del lugar: en una foto clara también se perdía, y es el mismo defecto.
		$y1 = (int) round( ( $arriba + 300 * $k ) );
		$ancho = max( 1, $w - 2 * $x0 );
		$alto  = max( 1, $y1 - $y0 );

		$colores = array( self::BLANCO, self::color( (string) ( $d['color'] ?? '' ) ) );

		for ( $pasada = 0; $pasada < 12; $pasada++ ) {
			$fondo = $this->luminancia_p90( $img, $x0, $y0, $ancho, $alto );

			$peor = 99.0;
			foreach ( $colores as $color ) {
				$peor = min( $peor, self::contraste( self::luminancia( $color ), $fondo ) );
			}

			if ( $peor >= self::CONTRASTE_MINIMO ) {
				return;
			}

			// Se refuerza SOLO la banda del texto, con la misma forma que el velo: oscurecer el
			// cartel entero se come la foto y aun así no llega para un texto claro sobre musgo al sol.
			$this->velo_local( $img, $img->getImageWidth(), $img->getImageHeight(), $arriba, $k, 0.09 );
		}
	}

	/**
	 * Luminancia relativa (WCAG) del percentil 90 de una zona.
	 *
	 * @param \Imagick $img   Lienzo.
	 * @param int      $x     X.
	 * @param int      $y     Y.
	 * @param int      $ancho Ancho.
	 * @param int      $alto  Alto.
	 * @return float
	 */
	private function luminancia_p90( \Imagick $img, int $x, int $y, int $ancho, int $alto ): float {
		$muestra = clone $img;
		$muestra->cropImage( $ancho, $alto, $x, $y );
		$muestra->resizeImage( 48, 24, \Imagick::FILTER_BOX, 1 );
		$muestra->setImageColorspace( \Imagick::COLORSPACE_SRGB );

		// Los canales se sacan con `exportImagePixels()` en 0..255: `getColor()` los da en porcentaje
		// cuando la imagen lleva alfa y `getColorValue()` no es fiable, así que la luminancia salía
		// siempre la misma y el bucle creía que el contraste ya estaba resuelto.
		$crudos = $muestra->exportImagePixels( 0, 0, 48, 24, 'RGB', \Imagick::PIXEL_CHAR );

		$valores = array();
		for ( $i = 0; $i + 2 < count( $crudos ); $i += 3 ) {
			$l = 0.2126 * ( (int) $crudos[ $i ] / 255 )
				+ 0.7152 * ( (int) $crudos[ $i + 1 ] / 255 )
				+ 0.0722 * ( (int) $crudos[ $i + 2 ] / 255 );

			$valores[] = $l <= 0.03928 ? $l / 12.92 : pow( ( $l + 0.055 ) / 1.055, 2.4 );
		}

		$muestra->clear();
		$muestra->destroy();

		sort( $valores );
		$indice = (int) floor( 0.9 * ( count( $valores ) - 1 ) );

		return (float) $valores[ $indice ];
	}

	/**
	 * Luminancia relativa de un color hex.
	 *
	 * @param string $hex Color.
	 * @return float
	 */
	private static function luminancia( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 6 !== strlen( $hex ) ) {
			return 0.0;
		}

		$canales = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$c = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$canales[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $canales[0] + 0.7152 * $canales[1] + 0.0722 * $canales[2];
	}

	/**
	 * Contraste WCAG entre dos luminancias.
	 *
	 * @param float $a Una.
	 * @param float $b Otra.
	 * @return float
	 */
	private static function contraste( float $a, float $b ): float {
		$claro = max( $a, $b );
		$oscuro = min( $a, $b );

		return ( $claro + 0.05 ) / ( $oscuro + 0.05 );
	}

	/**
	 * Alfa interpolado entre las paradas.
	 *
	 * @param float                       $pos    Posición 0..1.
	 * @param array<int, array{0:float,1:float}> $paradas Paradas.
	 * @return float
	 */
	private function alfa( float $pos, array $paradas ): float {
		$anterior = $paradas[0];
		foreach ( $paradas as $parada ) {
			if ( $pos <= $parada[0] ) {
				$rango = max( 0.0001, $parada[0] - $anterior[0] );
				$t     = ( $pos - $anterior[0] ) / $rango;

				return $anterior[1] + ( $parada[1] - $anterior[1] ) * max( 0.0, min( 1.0, $t ) );
			}
			$anterior = $parada;
		}

		return $paradas[ count( $paradas ) - 1 ][1];
	}

	/**
	 * Titular, filete, fecha, sublínea, píldora y nota.
	 *
	 * @param \Imagick             $img     Lienzo.
	 * @param array<string, mixed> $d       Datos.
	 * @param array<string, mixed> $cfg     Formato.
	 * @param float                $k       Escala.
	 * @param string               $formato Formato.
	 * @return void
	 */
	private function textos( \Imagick $img, array $d, array $cfg, float $k, string $formato ): void {
		$x  = (int) round( ( 'a4' === $formato ? 84 : 72 ) * $k );
		$w  = (int) ( $img->getImageWidth() - 2 * $x );
		$y  = (int) round( $cfg['titulo'] * ( 'a4' === $formato ? 1 : 1 ) );
		$y  = (int) round( ( 'a4' === $formato ? 760 : $cfg['titulo'] ) * ( 'a4' === $formato ? $k : 1 ) );

		$titulo = (string) ( $d['title'] ?? '' );

		list( $l1, $l2 ) = $this->partir( $titulo );
		$lineas_titulo  = array();
		foreach ( array( $l1, $l2 ) as $linea_titulo ) {
			if ( '' !== trim( $linea_titulo ) ) {
				$lineas_titulo[] = mb_strtoupper( $linea_titulo );
			}
		}

		$tam_titulo = (int) round( ( 'story' === $formato ? 104 : ( 'a4' === $formato ? 132 : 120 ) ) * ( 'a4' === $formato ? $k : 1 ) );

		// Si el reparto en dos líneas no basta (títulos largos: «Navegando las Navidades siendo
		// pas – 12»), se parte por ancho a este tamaño y aun así se encoge hasta que quepa todo.
		if ( array() === $lineas_titulo || $this->ancho( $lineas_titulo[0], 'anton', $tam_titulo, -1 ) > $w ) {
			$lineas_titulo = $this->partir_por_ancho( mb_strtoupper( $titulo ), 'anton', $tam_titulo, $w, -1 );
		}

		while ( $tam_titulo > 48 && $this->ancho_mas_largo( $lineas_titulo, 'anton', $tam_titulo, -1 ) > $w ) {
			--$tam_titulo;
		}

		// Presupuesto vertical: el bloque (titular + filete + fecha + lugar + píldora) no puede meterse
		// en la banda crema. Con tres líneas de titular se comía el pie, así que se encoge hasta caber.
		$alto_banda = (int) round( ( 'feed' === $formato ? 170 : 190 ) * $k );
		$limite     = $img->getImageHeight() - $alto_banda - (int) round( 28 * $k );

		do {
			$paso  = (int) round( $tam_titulo * 0.98 );
			$fondo = $y + $paso * count( $lineas_titulo ) + (int) round( 6 * $k ) + (int) round( 9 * $k )
				+ (int) round( 46 * $k ) + (int) round( 46 * $k ) + (int) round( 42 * $k ) + (int) round( 58 * $k );
			if ( $fondo <= $limite || $tam_titulo <= 44 ) {
				break;
			}
			--$tam_titulo;
		} while ( true );

		foreach ( $lineas_titulo as $i => $linea_titulo ) {
			$color_linea = ( count( $lineas_titulo ) - 1 === $i ) ? self::color( (string) ( $d['color'] ?? '' ) ) : self::BLANCO;
			$this->linea( $img, $linea_titulo, $x, $y + $i * $paso, 'anton', $tam_titulo, $color_linea, $k, -1, true );
		}

		// Filete: justo debajo del titular. Antes iba a 12 px del texto pero la fecha se le echaba
		// encima; ahora la fecha se separa 46 px del filete, no 33.
		$fy = $y + $paso * count( $lineas_titulo ) + (int) round( 6 * $k );
		$lapiz = new \ImagickDraw();
		$lapiz->setFillColor( new \ImagickPixel( self::secundario_para( $d ) ) );
		$lapiz->rectangle( $x, $fy, $x + (int) round( 86 * $k ), $fy + (int) round( 9 * $k ) );
		$img->drawImage( $lapiz );

		// Fecha y hora, dos tiradas para pintar la hora en amarillo.
		$fy += (int) round( 9 * $k ) + (int) round( 46 * $k );
		$tam_fecha = (int) round( 40 * $k );
		$fecha     = mb_strtoupper( (string) ( $d['date'] ?? '' ) ) . ' · ';
		$hora      = mb_strtoupper( str_replace( array( ' – ', ' - ' ), ' a ', (string) ( $d['time'] ?? '' ) ) ) . ' H';

		// Y la fecha encoge si «día · hora» se sale del ancho.
		while ( $tam_fecha > 22 && ( $this->ancho( $fecha, 'barlow-700', $tam_fecha, 1 ) + $this->ancho( $hora, 'barlow-700', $tam_fecha, 1 ) ) > $w ) {
			--$tam_fecha;
		}

		$ancho_fecha = $this->ancho( $fecha, 'barlow-700', $tam_fecha, 1 );
		$this->linea( $img, $fecha, $x, $fy, 'barlow-700', $tam_fecha, self::BLANCO, $k, 1 );
		$this->linea( $img, $hora, $x + (int) round( $ancho_fecha ), $fy, 'barlow-700', $tam_fecha, self::secundario_para( $d ), $k, 1 );

		// Sublínea en versalitas espaciadas.
		$fy += (int) round( 46 * $k );
		$lugar     = mb_strtoupper( (string) ( $d['location'] ?? '' ) );
		$tam_lugar = (int) round( 27 * $k );
		$tracking  = (int) round( 5 * $k );

		// El lugar encoge con mesura: primero se quita el aire entre letras y solo si aun así no cabe
		// se parte en dos líneas. Encogerlo hasta 15 px lo volvía ilegible en un cartel impreso.
		while ( $tam_lugar > 24 && $this->ancho( $lugar, 'barlow-600', $tam_lugar, $tracking ) > $w ) {
			--$tam_lugar;
		}
		$lineas_lugar = array( $lugar );
		if ( $this->ancho( $lugar, 'barlow-600', $tam_lugar, $tracking ) > $w ) {
			$tracking = 0;
		}
		if ( $this->ancho( $lugar, 'barlow-600', $tam_lugar, $tracking ) > $w ) {
			$lineas_lugar = $this->partir_por_ancho( $lugar, 'barlow-600', $tam_lugar, $w, 0 );
		}
		foreach ( $lineas_lugar as $i => $linea_lugar ) {
			$this->linea( $img, $linea_lugar, $x, $fy + $i * (int) round( 34 * $k ), 'barlow-600', $tam_lugar, '#ffffff', $k * 0.86, $tracking );
		}
		$extra_lugar = ( count( $lineas_lugar ) - 1 ) * (int) round( 34 * $k );

		// Píldora amarilla con aportación y plazas.
		$fy += (int) round( 42 * $k ) + $extra_lugar;
		$texto_pildora = (string) ( $d['pildora'] ?? '' );
		$tam_pildora   = (int) round( 31 * $k );
		$ancho_texto   = $this->ancho( $texto_pildora, 'barlow-700', $tam_pildora, 0 );
		$pad_x         = (int) round( 26 * $k );
		$alto_pildora  = (int) round( 58 * $k );

		$pildora = new \ImagickDraw();
		$pildora->setFillColor( new \ImagickPixel( self::secundario_para( $d ) ) );
		$pildora->roundRectangle(
			$x,
			$fy,
			$x + $ancho_texto + 2 * $pad_x,
			$fy + $alto_pildora,
			(int) round( 8 * $k ),
			(int) round( 8 * $k )
		);
		$img->drawImage( $pildora );

		$metricas_pildora = $this->metricas( $texto_pildora, 'barlow-700', $tam_pildora, 0 );
		$base_pildora     = $fy + (int) round( $alto_pildora / 2 + ( $metricas_pildora['ascender'] + $metricas_pildora['descender'] ) / 2 );
		$this->linea( $img, $texto_pildora, $x + $pad_x, $base_pildora, 'barlow-700', $tam_pildora, self::texto_sobre( self::secundario_para( $d ) ), $k, 0 );

		// Sin nota al pie: el cartel se queda en fecha y hora (decisión de producto).
	}

	/**
	 * Banda crema con entidad, localidad y contacto.
	 *
	 * @param \Imagick             $img Lienzo.
	 * @param array<string, mixed> $d   Datos.
	 * @param int                  $w   Ancho.
	 * @param int                  $h   Alto.
	 * @param float                $k   Escala.
	 * @return void
	 */
	private function banda( \Imagick $img, array $d, int $w, int $h, float $k ): void {
		$alto = (int) round( ( 'feed' === ( $d['formato'] ?? 'feed' ) ? 170 : 190 ) * $k );
		$y    = $h - $alto;

		$fondo = new \ImagickDraw();
		$fondo->setFillColor( new \ImagickPixel( self::CREMA ) );
		$fondo->rectangle( 0, $y, $w, $h );
		$img->drawImage( $fondo );

		$x = (int) round( ( 'a4' === ( $d['formato'] ?? '' ) ? 84 : 72 ) * $k );

		// Logo, si lo hay.
		$texto_x = $x;
		$logo    = (string) ( $d['logo_path'] ?? '' );
		if ( '' !== $logo && is_readable( $logo ) ) {
			$logo_img = new \Imagick( $logo );
			$alto_logo = (int) round( 92 * $k );
			$logo_img->resizeImage( 0, $alto_logo, \Imagick::FILTER_LANCZOS, 1 );
			$img->compositeImage( $logo_img, \Imagick::COMPOSITE_OVER, $x, $y + (int) ( ( $alto - $logo_img->getImageHeight() ) / 2 ) );
			$texto_x = $x + $logo_img->getImageWidth() + (int) round( 22 * $k );
			$logo_img->clear();
			$logo_img->destroy();
		}

		// Con un logo que ya es logotipo (lleva el nombre dentro) el pie no lo repite: salía
		// «ENTIDAD … ENTIDAD» (enroll#200). Es un ajuste del sitio, apagado por defecto para no
		// cambiar los carteles donde el logo es un escudo sin texto.
		$lleva_nombre = ! empty( $d['logo_lleva_nombre'] );
		$base         = $y + (int) round( $alto / 2 ) - (int) round( $lleva_nombre ? 34 * $k : 20 * $k );
		if ( ! $lleva_nombre ) {
			$this->linea( $img, mb_strtoupper( (string) ( $d['entidad_1'] ?? '' ) ), $texto_x, $base, 'barlow-700', (int) round( 34 * $k ), self::NAVY, $k, 0 );
			$base += (int) round( 38 * $k );
			$this->linea( $img, (string) ( $d['localidad'] ?? '' ), $texto_x, $base, 'inter-400', (int) round( 20 * $k ), '#0a1a29', $k, 0 );
		} else {
			$this->linea( $img, (string) ( $d['localidad'] ?? '' ), $texto_x, $base, 'inter-400', (int) round( 22 * $k ), '#0a1a29', $k, 0 );
		}

		// QR a la derecha del pie: lleva a la entrada del evento.
		$qr        = (string) ( $d['qr_path'] ?? '' );
		$lado_qr   = (int) round( 112 * $k );
		$derecha   = $w - $x;
		if ( '' !== $qr && is_readable( $qr ) ) {
			$qr_img = new \Imagick( $qr );
			$qr_img->resizeImage( $lado_qr, $lado_qr, \Imagick::FILTER_LANCZOS, 1 );
			$qr_img->setImageBackgroundColor( new \ImagickPixel( '#ffffff' ) );
			$qr_img->setImageAlphaChannel( \Imagick::ALPHACHANNEL_REMOVE );

			$qr_x = $w - $x - $lado_qr;
			$qr_y = $y + (int) round( ( $alto - $lado_qr ) / 2 );
			$img->compositeImage( $qr_img, \Imagick::COMPOSITE_OVER, $qr_x, $qr_y );
			$qr_img->clear();
			$qr_img->destroy();

			// El texto de contacto se aparta del QR.
			$derecha = $qr_x - (int) round( 62 * $k );
		}
		$lineas  = array(
			(string) ( $d['contacto_1'] ?? '' ),
			(string) ( $d['contacto_2'] ?? '' ),
			(string) ( $d['contacto_3'] ?? '' ),
		);
		$base_txt = $y + (int) round( $alto / 2 ) - (int) round( 30 * $k );
		foreach ( $lineas as $i => $linea ) {
			if ( '' === $linea ) {
				continue;
			}
			$ancho = $this->ancho( $linea, 0 === $i ? 'inter-600' : 'inter-400', (int) round( 20 * $k ), 0 );
			$this->linea( $img, $linea, $derecha - (int) round( $ancho ), $base_txt + $i * (int) round( 30 * $k ), 0 === $i ? 'inter-600' : 'inter-400', (int) round( 20 * $k ), self::NAVY, $k, 0 );
		}
	}

	/**
	 * Dibuja una línea de texto con su tipografía y su tracking.
	 *
	 * @param \Imagick $img     Lienzo.
	 * @param string   $texto   Texto.
	 * @param int      $x       X.
	 * @param int      $y       Y (base de la primera línea).
	 * @param string   $fuente  Clave de fuente.
	 * @param int      $tam     Tamaño.
	 * @param string   $color   Hex.
	 * @param float    $k       Escala del formato.
	 * @param int      $kerning Tracking en píxeles.
	 * @param bool     $sombra  Sombra suave detrás del texto (para el titular sobre foto).
	 * @return void
	 */
	private function linea( \Imagick $img, string $texto, int $x, int $y, string $fuente, int $tam, string $color, float $k, int $kerning, bool $sombra = false ): void {
		if ( '' === trim( $texto ) ) {
			return;
		}

		if ( $sombra ) {
			// Una copia oscura desplazada 3 px: sobre una foto clara el titular blanco se perdía.
			$fantasma = new \ImagickDraw();
			$fantasma->setFont( self::fuente( $fuente ) );
			$fantasma->setFontSize( max( 8, $tam ) );
			$fantasma->setFillColor( new \ImagickPixel( 'rgba(0,0,0,0.55)' ) );
			if ( 0 !== $kerning ) {
				$fantasma->setTextKerning( (float) $kerning );
			}
			$img->annotateImage( $fantasma, $x, $y + (int) round( 3 * $k ), 0, $texto );
		}

		$lapiz = new \ImagickDraw();
		$lapiz->setFont( self::fuente( $fuente ) );
		$lapiz->setFontSize( max( 8, $tam ) );
		$lapiz->setFillColor( new \ImagickPixel( $color ) );
		if ( 0 !== $kerning ) {
			$lapiz->setTextKerning( (float) $kerning );
		}
		$lapiz->setTextAntialias( true );

		$img->annotateImage( $lapiz, $x, $y, 0, $texto );
	}

	/**
	 * Ancho de un texto, para alinear sin adivinar.
	 *
	 * @param string $texto   Texto.
	 * @param string $fuente  Clave de fuente.
	 * @param int    $tam     Tamaño.
	 * @param int    $kerning Tracking.
	 * @return float
	 */
	private function ancho( string $texto, string $fuente, int $tam, int $kerning ): float {
		return (float) $this->metricas( $texto, $fuente, $tam, $kerning )['textWidth'];
	}

	/**
	 * Métricas de un texto con su tipografía.
	 *
	 * Sirve para centrar y alinear sin números a ojo: el `descender` viene negativo, así que el centro
	 * óptico de una línea es la base menos la mitad de `ascender + descender`.
	 *
	 * @param string $texto   Texto.
	 * @param string $fuente  Clave de fuente.
	 * @param int    $tam     Tamaño.
	 * @param int    $kerning Tracking.
	 * @return array<string, float>
	 */
	private function metricas( string $texto, string $fuente, int $tam, int $kerning ): array {
		$img = new \Imagick();
		$img->newImage( 4, 4, new \ImagickPixel( 'transparent' ) );

		$lapiz = new \ImagickDraw();
		$lapiz->setFont( self::fuente( $fuente ) );
		$lapiz->setFontSize( max( 8, $tam ) );
		if ( 0 !== $kerning ) {
			$lapiz->setTextKerning( (float) $kerning );
		}

		$m = $img->queryFontMetrics( $lapiz, $texto );
		$img->clear();
		$img->destroy();

		return array(
			'textWidth'  => (float) $m['textWidth'],
			'ascender'   => (float) $m['ascender'],
			'descender'  => (float) $m['descender'],
			'textHeight' => (float) $m['textHeight'],
		);
	}

	/**
	 * Color de la segunda línea del titular.
	 *
	 * @param string $color Hex pedido o vacío.
	 * @return string
	 */
	/**
	 * Color secundario de este cartel: el pedido o el de Ajustes.
	 *
	 * @param array<string, mixed> $d Datos del cartel.
	 * @return string
	 */
	public static function secundario_para( array $d ): string {
		$elegido = sanitize_hex_color( (string) ( $d['color_sec'] ?? '' ) );

		return $elegido ? $elegido : self::secundario();
	}

	public static function secundario(): string {
		$ajustes = (array) get_option( 'convoca_enroll_settings', array() );
		$color   = (string) ( $ajustes['poster_color_secundario'] ?? '' );
		$color   = (string) apply_filters( 'convoca_poster_color_secundario', $color );
		$color   = sanitize_hex_color( $color );

		return $color ? $color : self::AMARILLO;
	}

	/**
	 * Color de texto legible sobre un fondo dado (navy o blanco).
	 *
	 * @param string $fondo Hex del fondo.
	 * @return string
	 */
	public static function texto_sobre( string $fondo ): string {
		$hex = ltrim( $fondo, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return self::NAVY;
		}

		$canales = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$c = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$canales[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		$luminancia = 0.2126 * $canales[0] + 0.7152 * $canales[1] + 0.0722 * $canales[2];

		$sobre_negro  = ( $luminancia + 0.05 ) / 0.05;
		$sobre_blanco = 1.05 / ( $luminancia + 0.05 );

		return $sobre_negro >= $sobre_blanco ? self::NAVY : self::BLANCO;
	}

	public static function color( string $color = '' ): string {
		if ( '' === $color ) {
			$ajustes = (array) get_option( 'convoca_enroll_settings', array() );
			$color   = (string) ( $ajustes['poster_color'] ?? '' );
		}

		$color = (string) apply_filters( 'convoca_poster_color', $color );
		$color = sanitize_hex_color( $color );

		return $color ? $color : self::CELESTE;
	}

	/**
	 * Ancho de la línea más larga de una lista.
	 *
	 * @param array<int, string> $lineas  Líneas.
	 * @param string             $fuente  Clave de fuente.
	 * @param int                $tam     Tamaño.
	 * @param int                $kerning Tracking.
	 * @return float
	 */
	private function ancho_mas_largo( array $lineas, string $fuente, int $tam, int $kerning ): float {
		$mayor = 0.0;
		foreach ( $lineas as $linea ) {
			$mayor = max( $mayor, $this->ancho( $linea, $fuente, $tam, $kerning ) );
		}
		return $mayor;
	}

	/**
	 * Parte un texto en las líneas que quepan en un ancho, sin cortar palabras.
	 *
	 * @param string $texto   Texto.
	 * @param string $fuente  Clave de fuente.
	 * @param int    $tam     Tamaño.
	 * @param int    $ancho   Ancho útil.
	 * @param int    $kerning Tracking.
	 * @return array<int, string>
	 */
	private function partir_por_ancho( string $texto, string $fuente, int $tam, int $ancho, int $kerning ): array {
		$lineas = array();
		$actual = '';
		foreach ( explode( ' ', $texto ) as $palabra ) {
			$prueba = '' === $actual ? $palabra : $actual . ' ' . $palabra;
			if ( '' !== $actual && $this->ancho( $prueba, $fuente, $tam, $kerning ) > $ancho ) {
				$lineas[] = $actual;
				$actual   = $palabra;
				continue;
			}
			$actual = $prueba;
		}
		if ( '' !== $actual ) {
			$lineas[] = $actual;
		}
		return $lineas;
	}

	/**
	 * Parte el título en dos líneas sin cortar palabras.
	 *
	 * @param string $titulo Título.
	 * @return array{0:string,1:string}
	 */
	public function partir( string $titulo ): array {
		$titulo = trim( (string) preg_replace( '/\s+/', ' ', $titulo ) );
		if ( '' === $titulo ) {
			return array( '', '' );
		}

		// Reparto equilibrado: cortar por la primera línea que quepa deja «LA» colgando al final
		// («RUTA GUIADA POR LA» / «SENDA DEL NORA»). Se elige el corte que más iguala las dos líneas.
		$palabras = explode( ' ', $titulo );
		$mejor    = null;

		for ( $i = 1; $i < count( $palabras ); $i++ ) {
			$l1 = implode( ' ', array_slice( $palabras, 0, $i ) );
			$l2 = implode( ' ', array_slice( $palabras, $i ) );

			if ( mb_strlen( $l1 ) > 22 || mb_strlen( $l2 ) > 22 || '' === $l2 ) {
				continue;
			}

			$diferencia = abs( mb_strlen( $l1 ) - mb_strlen( $l2 ) );
			if ( null === $mejor || $diferencia < $mejor[0] ) {
				$mejor = array( $diferencia, $l1, $l2 );
			}
		}

		return null === $mejor ? array( $titulo, '' ) : array( $mejor[1], $mejor[2] );
	}
}
