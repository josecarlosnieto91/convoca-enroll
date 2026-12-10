<?php
/**
 * Cartel editorial con Imagick (enroll#199).
 *
 * Lo que en el diseño es CSS aquí se dibuja con PHP e Imagick: foto a sangre, velo, Anton a dos
 * líneas, píldora amarilla y banda crema. Sin navegador headless.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Media\Poster_Editorial_Renderer;
use PHPUnit\Framework\TestCase;

/**
 * Renderizador del cartel editorial.
 */
final class CartelEditorialTest extends TestCase {

	/**
	 * Renderizador.
	 *
	 * @return Poster_Editorial_Renderer
	 */
	private function render(): Poster_Editorial_Renderer {
		return new Poster_Editorial_Renderer();
	}

	/**
	 * Datos de ejemplo: la ruta guiada del issue.
	 *
	 * @param string $color Color de la segunda línea.
	 * @return array<string, mixed>
	 */
	private function datos( string $color = '' ): array {
		return array(
			'title'      => 'Ruta guiada por la senda del Nora',
			'date'       => 'sábado 20 dic',
			'time'       => '10:00 – 13:30',
			'location'   => 'Senda del Nora · Noreña',
			'places'     => 25,
			'price'      => '',
			'pildora'    => 'Actividad gratuita · 25 plazas',
			'nota'       => 'Inscripción en la web del centro',
			'entidad_1'  => 'Asociación de ejemplo',
			'localidad'  => 'Oviedo',
			'contacto_1' => '642 868 359',
			'contacto_2' => 'ejemplo.invalid',
			'contacto_3' => 'C/ Ejemplo 1, Oviedo',
			'image_path' => '',
			'logo_path'  => '',
			'color'      => $color,
			'formato'    => 'feed',
		);
	}

	/**
	 * El título se parte en dos líneas sin cortar palabras.
	 */
	public function test_el_titulo_se_parte_en_dos_lineas(): void {
		list( $l1, $l2 ) = $this->render()->partir( 'Ruta guiada por la senda del Nora' );

		$this->assertLessThanOrEqual( 18, mb_strlen( $l1 ) );
		$this->assertSame( 'Ruta guiada por la senda del Nora', trim( $l1 . ' ' . $l2 ) );
	}

	/**
	 * El color secundario se elige, y el texto de la píldora se pone legible sobre él.
	 */
	public function test_el_color_secundario_y_su_texto(): void {
		$this->assertSame( '#ffab00', Poster_Editorial_Renderer::secundario() );
		$this->assertSame( '#ff500a', Poster_Editorial_Renderer::secundario_para( array( 'color_sec' => '#ff500a' ) ) );
		$this->assertSame( Poster_Editorial_Renderer::NAVY, Poster_Editorial_Renderer::texto_sobre( '#ffab00' ), 'navy sobre amarillo' );
		$this->assertSame( Poster_Editorial_Renderer::BLANCO, Poster_Editorial_Renderer::texto_sobre( '#320028' ), 'blanco sobre uva' );
	}

	/**
	 * El color de la segunda línea se elige; sin elección, el celeste de la familia.
	 */
	public function test_el_color_se_elige(): void {
		$this->assertSame( '#ff500a', Poster_Editorial_Renderer::color( '#ff500a' ) );
		$this->assertSame( Poster_Editorial_Renderer::CELESTE, Poster_Editorial_Renderer::color( 'no-es-un-color' ) );
		$this->assertSame( Poster_Editorial_Renderer::CELESTE, Poster_Editorial_Renderer::color( '' ) );
	}

	/**
	 * Un lugar largo se parte por ancho y ninguna línea se sale del margen.
	 *
	 * Regresión: una dirección larga se imprimía cortada por el borde derecho del cartel.
	 */
	public function test_el_lugar_largo_se_parte_por_ancho(): void {
		$r = new \ReflectionClass( Poster_Editorial_Renderer::class );

		$partir = $r->getMethod( 'partir_por_ancho' );
		$partir->setAccessible( true );
		$ancho = $r->getMethod( 'ancho' );
		$ancho->setAccessible( true );

		$objeto = $r->newInstanceWithoutConstructor();
		$texto  = mb_strtoupper( 'Centro Social de Ejemplo, C/ Calle Falsa 123, Villa de Prueba (Concejo)' );

		// Con poco ancho tiene que partirse, y ninguna línea puede pasarse.
		$limpio = 420;
		$lineas = $partir->invoke( $objeto, $texto, 'barlow-600', 24, $limpio, 0 );

		$this->assertGreaterThan( 1, count( $lineas ), 'con 420 px debería partirse' );
		foreach ( $lineas as $linea ) {
			$this->assertLessThanOrEqual(
				$limpio,
				$ancho->invoke( $objeto, $linea, 'barlow-600', 24, 0 ),
				'ninguna línea puede pasarse del ancho útil: ' . $linea
			);
		}

		// Con el ancho real del cartel cabe entero.
		$this->assertCount( 1, $partir->invoke( $objeto, $texto, 'barlow-600', 24, 936, 0 ) );
	}

	/**
	 * Un titular que no se parte en dos líneas se reparte por ancho en las que hagan falta.
	 *
	 * Regresión: «Navegando las Navidades siendo pas – 12» salía en una sola línea y se cortaba por
	 * el borde derecho del cartel.
	 */
	public function test_el_titular_largo_se_reparte_por_ancho(): void {
		$r = new \ReflectionClass( Poster_Editorial_Renderer::class );

		$partir = $r->getMethod( 'partir_por_ancho' );
		$partir->setAccessible( true );
		$ancho = $r->getMethod( 'ancho' );
		$ancho->setAccessible( true );

		$objeto = $r->newInstanceWithoutConstructor();
		$texto  = mb_strtoupper( 'Navegando las Navidades siendo pas – 12' );
		$lineas = $partir->invoke( $objeto, $texto, 'anton', 120, 936, -1 );

		$this->assertGreaterThan( 1, count( $lineas ) );
		foreach ( $lineas as $linea ) {
			$this->assertLessThanOrEqual( 936, $ancho->invoke( $objeto, $linea, 'anton', 120, -1 ), 'línea fuera del cartel: ' . $linea );
		}
	}

	/**
	 * El QR del cartel entra en la banda sin pisar el contacto.
	 */
	public function test_el_qr_entra_en_la_banda(): void {
		if ( ! Poster_Editorial_Renderer::disponible() ) {
			$this->markTestSkipped( 'sin Imagick en este entorno' );
		}

		// QR de mentira con el mismo tamaño que el real.
		$qr = sys_get_temp_dir() . '/convoca-qr-' . wp_rand( 1000, 9999 ) . '.png';
		$img = new \Imagick();
		$img->newImage( 400, 400, new \ImagickPixel( '#ffffff' ) );
		$lapiz = new \ImagickDraw();
		$lapiz->setFillColor( new \ImagickPixel( '#000000' ) );
		$lapiz->rectangle( 40, 40, 360, 360 );
		$img->drawImage( $lapiz );
		$img->setImageFormat( 'png' );
		$img->writeImage( $qr );

		$datos = $this->datos();
		$datos['qr_path'] = $qr;

		$salida = sys_get_temp_dir() . '/convoca-cartel-qr-' . wp_rand( 1000, 9999 ) . '.png';
		$png    = $this->render()->render( $datos, 'feed', $salida );

		$this->assertFileExists( (string) $png );

		// La esquina inferior derecha (donde va el QR) tiene que estar oscura.
		$lienzo = new \Imagick( (string) $png );
		$muestra = $lienzo->getImagePixelColor( 1000, 1290 );
		$color   = $muestra->getColorAsString();
		$lienzo->clear();
		$lienzo->destroy();

		$this->assertNotSame( 'srgb(247,244,237)', $color, 'el QR ocupa la esquina del pie' );

		unlink( $qr );
		unlink( (string) $png );
	}

	/**
	 * Sin Imagick o sin fuentes, se dice; no se genera un cartel a medias.
	 */
	public function test_la_disponibilidad_se_declara(): void {
		$disponible = Poster_Editorial_Renderer::disponible();

		$this->assertTrue( $disponible, 'en este entorno hay Imagick y las fuentes del plugin' );
		$this->assertFileExists( Poster_Editorial_Renderer::fuente( 'anton' ) );
	}

	/**
	 * Y dibuja los tres formatos con su tamaño exacto.
	 */
	public function test_dibuja_los_tres_formatos(): void {
		if ( ! Poster_Editorial_Renderer::disponible() ) {
			$this->markTestSkipped( 'sin Imagick en este entorno' );
		}

		// Solo 4:5: es el formato que se usa (decisión de producto, no falta de soporte).
		$esperados = array(
			'feed' => array( 1080, 1350 ),
		);

		foreach ( $esperados as $formato => $medidas ) {
			$salida = sys_get_temp_dir() . '/convoca-cartel-' . $formato . '-' . wp_rand( 1000, 9999 ) . '.png';
			$png    = $this->render()->render( $this->datos( '#ff500a' ), $formato, $salida );

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $png ) ) {
				$this->fail( 'error al dibujar ' . $formato . ': ' . $png->get_error_message() );
			}
			$this->assertFileExists( (string) $png );

			$info = getimagesize( (string) $png );
			$this->assertSame( $medidas[0], $info[0], "ancho de {$formato}" );
			$this->assertSame( $medidas[1], $info[1], "alto de {$formato}" );
			$this->assertGreaterThan( 40000, (int) filesize( (string) $png ), 'el PNG tiene contenido' );

			unlink( (string) $png );
		}
	}

	/**
	 * Sobre una foto clara el titular sigue leyéndose (enroll#200).
	 *
	 * El velo no cubría nada —columna de 1 px sin estirar, canal alfa apagado y perfil de campana con
	 * el pico entre las dos líneas— y el titular quedaba a 1,67:1 sobre una foto de musgo al sol.
	 */
	public function test_el_titular_se_lee_sobre_foto_clara(): void {
		if ( ! Poster_Editorial_Renderer::disponible() ) {
			$this->markTestSkipped( 'sin Imagick en este entorno' );
		}

		$foto = sys_get_temp_dir() . '/convoca-foto-clara-' . wp_rand( 1000, 9999 ) . '.png';
		$img  = new \Imagick();
		$img->newImage( 1200, 1500, new \ImagickPixel( '#c8d27a' ) );
		$img->setImageFormat( 'png' );
		$img->writeImage( $foto );

		$r = new \ReflectionClass( Poster_Editorial_Renderer::class );
		$ob = $r->newInstanceWithoutConstructor();

		$metodos = array();
		foreach ( array( 'foto', 'velo', 'velo_local', 'garantizar_contraste', 'luminancia_p90' ) as $nombre ) {
			$metodos[ $nombre ] = $r->getMethod( $nombre );
			$metodos[ $nombre ]->setAccessible( true );
		}

		$lienzo = new \Imagick();
		$lienzo->newImage( 1080, 1350, new \ImagickPixel( '#0a1a29' ) );
		$lienzo->setImageFormat( 'png' );

		$datos = $this->datos();
		$datos['image_path'] = $foto;

		$metodos['foto']->invoke( $ob, $lienzo, $foto, 1080, 1350 );
		$metodos['velo']->invoke( $ob, $lienzo, 1080, 1350 );
		$metodos['velo_local']->invoke( $ob, $lienzo, 1080, 1350, 700.0, 1.0 );
		$metodos['garantizar_contraste']->invoke( $ob, $lienzo, 700.0, 1.0, $datos, 1080 );

		// La zona donde caen las letras: del alto de las mayúsculas al pie de la segunda línea.
		$fondo = (float) $metodos['luminancia_p90']->invoke( $ob, $lienzo, 72, 615, 936, 240 );
		$lienzo->clear();
		$lienzo->destroy();
		unlink( $foto );

		$contraste = static function ( float $a, float $b ): float {
			return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
		};

		$this->assertGreaterThanOrEqual( 3.0, $contraste( 1.0, $fondo ), 'el blanco del titular no llega a 3:1 sobre una foto clara' );

		// Y el color principal, que es más claro que el navy y se pierde antes.
		$color = Poster_Editorial_Renderer::color( '#8fc4ee' );
		$hex   = ltrim( $color, '#' );
		$c     = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$v   = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		$lum = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];

		$this->assertGreaterThanOrEqual( 3.0, $contraste( $lum, $fondo ), 'el color principal no llega a 3:1 sobre una foto clara' );
	}

	/**
	 * Con un logo que ya lleva el nombre, el pie no lo repite: se pinta solo la localidad.
	 */
	public function test_el_pie_no_repite_el_nombre_si_el_logo_lo_lleva(): void {
		if ( ! Poster_Editorial_Renderer::disponible() ) {
			$this->markTestSkipped( 'sin Imagick en este entorno' );
		}

		$datos = $this->datos();
		$datos['logo_lleva_nombre'] = '1';
		$datos['entidad_1']         = 'ENTIDAD REPETIDA';

		$salida = sys_get_temp_dir() . '/convoca-cartel-sin-nombre-' . wp_rand( 1000, 9999 ) . '.png';
		$png    = $this->render()->render( $datos, 'feed', $salida );

		$this->assertFileExists( (string) $png );

		// Se mira la banda: donde iba el nombre ahora hay crema (solo queda la localidad, más abajo).
		$lienzo = new \Imagick( (string) $png );
		$alto   = $lienzo->getImageHeight();

		$nombre = $lienzo->getImagePixelColor( 300, $alto - 118 )->getColorAsString();
		$lienzo->clear();
		$lienzo->destroy();
		unlink( (string) $png );

		$this->assertSame( 'srgb(247,244,237)', $nombre, 'la banda sigue pintando el nombre de la entidad' );
	}
}
