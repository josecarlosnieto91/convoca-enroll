<?php
/**
 * Pantalla de medios de una actividad: cartel, entrada de anuncio y QR.
 *
 * El motor y la API existían desde hace meses y no había forma de usarlos desde el panel: todo se
 * probaba por REST a mano (enroll#197). Esta pantalla es la puerta, sin editor de plantillas: elegir
 * una de las que el motor soporta y generar.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

use Convoca\Enroll\Media\Poster_Editorial_Renderer;
use Convoca\Enroll\Media\Poster_Engine;
use Convoca\Enroll\Media\QR_Generator;
use Convoca\Enroll\Media\Template_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medios de la actividad.
 */
class Admin_Medios {

	/** Slug de la pantalla. */
	public const PAGE = 'convoca-enroll-medios';

	/** Capacidad que exige todo el módulo. */
	public const CAP = 'convoca_manage_media';

	/**
	 * Formatos que ofrece la pantalla: los del motor, sin lista copiada.
	 *
	 * @return array<int, string>
	 */
	public static function formatos(): array {
		return array( 'portrait' );
	}

	/**
	 * Engancha la pantalla y sus assets.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'registrar' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Registra la página. Sin entrada de menú a propósito: se llega desde la actividad, y un menú
	 * «Medios» que empieza pidiendo un ID es un callejón (enroll#197).
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_submenu_page(
			'',
			__( 'Medios de la actividad', 'convoca-enroll' ),
			__( 'Medios de la actividad', 'convoca-enroll' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Carga el JS solo en esta pantalla.
	 *
	 * @param string $hook Página actual.
	 * @return void
	 */
	public static function assets( string $hook ): void {
		$es_medios = str_contains( $hook, self::PAGE );
		if ( ! $es_medios && ! self::es_editor_de_actividad( $hook ) ) {
			return;
		}

		wp_enqueue_script(
			'convoca-enroll-medios',
			CONVOCA_ENROLL_URL . 'admin/assets/js/medios.js',
			array( 'wp-api-fetch' ),
			CONVOCA_ENROLL_VERSION,
			true
		);

		wp_localize_script(
			'convoca-enroll-medios',
			'convocaMedios',
			array(
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'strings' => array(
					'generando'  => __( 'Generando cartel…', 'convoca-enroll' ),
					'generado'   => __( 'Cartel generado.', 'convoca-enroll' ),
					'error'      => __( 'No se pudo generar el cartel.', 'convoca-enroll' ),
					'omitidas'   => __( 'Filas que no cupieron en el cartel:', 'convoca-enroll' ),
					'creando'    => __( 'Creando la entrada…', 'convoca-enroll' ),
					'creada'     => __( 'Entrada creada.', 'convoca-enroll' ),
					'yavale'     => __( 'Ya existe una entrada de anuncio para esta actividad.', 'convoca-enroll' ),
					'singenerar' => __( 'Genera primero un cartel.', 'convoca-enroll' ),
				),
			)
		);
	}

	/**
	 * ¿Estamos en el editor propio de actividades?
	 *
	 * @param string $hook Página actual.
	 * @return bool
	 */
	private static function es_editor_de_actividad( string $hook ): bool {
		return str_contains( $hook, 'convoca-enroll-actividad-editor' );
	}

	/**
	 * Pinta la pantalla.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para gestionar los medios de esta actividad.', 'convoca-enroll' ) );
		}

		$actividad_id = absint( $_GET['actividad'] ?? 0 );
		$actividad    = $actividad_id > 0 ? get_post( $actividad_id ) : null;

		if ( ! $actividad instanceof \WP_Post ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Medios de la actividad', 'convoca-enroll' ) . '</h1>';
			echo '<p>' . esc_html__( 'Elige una actividad para ver sus medios.', 'convoca-enroll' ) . '</p></div>';
			return;
		}

		$plantillas = Template_Manager::get_all();

		// Sin Imagick ni las fuentes del cartel no se puede dibujar: se avisa antes de que alguien pulse
		// y se marca la opción, en vez de dejar que falle al generar (enroll#199).
		$sin_chromium     = ! Poster_Editorial_Renderer::disponible();
		$color_cartel     = Poster_Editorial_Renderer::color();
		$color_secundario = Poster_Editorial_Renderer::secundario();
		$ultimo           = (string) get_post_meta( $actividad_id, '_convoca_poster_url', true );
		?>
		<div class="wrap conv-admin">
			<h1><?php echo esc_html( sprintf( /* translators: %s: activity title */ __( 'Medios · %s', 'convoca-enroll' ), get_the_title( $actividad ) ) ); ?></h1>

			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=convoca-enroll-actividad-editor&id=' . $actividad_id ) ); ?>">
					<?php esc_html_e( 'Volver a la actividad', 'convoca-enroll' ); ?>
				</a>
			</p>

			<?php if ( $sin_chromium ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'Este servidor no tiene Imagick con las fuentes del cartel: no se pueden generar carteles aquí.', 'convoca-enroll' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="conv-medios" data-actividad="<?php echo esc_attr( (string) $actividad_id ); ?>">

				<section class="conv-medios__bloque">
					<h2><?php esc_html_e( 'Cartel', 'convoca-enroll' ); ?></h2>

					<p>
						<label for="conv-medios-plantilla"><?php esc_html_e( 'Plantilla', 'convoca-enroll' ); ?></label><br>
						<select id="conv-medios-plantilla">
							<?php
							foreach ( (array) $plantillas as $plantilla ) :
								$slug_p    = (string) ( $plantilla['slug'] ?? $plantilla['id'] ?? '' );
								$bloqueada = $sin_chromium && 'actividad' === $slug_p;
								?>
								<option value="<?php echo esc_attr( $slug_p ); ?>" <?php disabled( $bloqueada ); ?>>
									<?php echo esc_html( (string) ( $plantilla['name'] ?? '' ) . ( $bloqueada ? ' — ' . __( 'sin Imagick en este servidor', 'convoca-enroll' ) : '' ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>

					<p>
						<label for="conv-medios-formato"><?php esc_html_e( 'Formato', 'convoca-enroll' ); ?></label><br>
						<select id="conv-medios-formato">
							<?php
							$dimensiones = Poster_Engine::all_format_dimensions();
							foreach ( self::formatos() as $formato ) :
								?>
								<option value="<?php echo esc_attr( $formato ); ?>">
									<?php echo esc_html( (string) ( $dimensiones[ $formato ]['label'] ?? $formato ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>

					<p>
						<label for="conv-medios-color"><?php esc_html_e( 'Color principal (segunda línea)', 'convoca-enroll' ); ?></label><br>
						<input type="color" id="conv-medios-color" value="<?php echo esc_attr( $color_cartel ); ?>">
					</p>
					<p>
						<label for="conv-medios-color-sec"><?php esc_html_e( 'Color secundario (filete, hora y píldora)', 'convoca-enroll' ); ?></label><br>
						<input type="color" id="conv-medios-color-sec" value="<?php echo esc_attr( $color_secundario ); ?>">
					</p>

					<p>
						<button type="button" class="button button-primary" id="conv-medios-generar">
							<?php esc_html_e( 'Generar cartel', 'convoca-enroll' ); ?>
						</button>
						<span class="spinner" id="conv-medios-spinner" style="float:none"></span>
					</p>

					<div id="conv-medios-aviso" class="notice inline" style="display:none"></div>

					<div id="conv-medios-preview">
						<?php if ( '' !== $ultimo ) : ?>
							<p><img src="<?php echo esc_url( $ultimo ); ?>" alt="<?php esc_attr_e( 'Cartel de la actividad', 'convoca-enroll' ); ?>" style="max-width:360px;height:auto;border:1px solid #ccd0d4"></p>
							<p><a class="button" href="<?php echo esc_url( $ultimo ); ?>" download><?php esc_html_e( 'Descargar', 'convoca-enroll' ); ?></a></p>
						<?php endif; ?>
					</div>
				</section>

				<section class="conv-medios__bloque">
					<h2><?php esc_html_e( 'Entrada de anuncio', 'convoca-enroll' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Crea una entrada del sitio a partir de esta actividad. Si marcas la casilla, la ficha de la actividad redirige a la entrada y queda una sola URL pública.', 'convoca-enroll' ); ?>
					</p>
					<p>
						<label>
							<input type="checkbox" id="conv-medios-enlazar" value="1" checked>
							<?php esc_html_e( 'Enlazar la ficha con la entrada creada', 'convoca-enroll' ); ?>
						</label>
					</p>
					<p>
						<button type="button" class="button" id="conv-medios-anuncio">
							<?php esc_html_e( 'Crear entrada a partir de la actividad', 'convoca-enroll' ); ?>
						</button>
					</p>
				</section>

				<section class="conv-medios__bloque">
					<h2><?php esc_html_e( 'QR de check-in', 'convoca-enroll' ); ?></h2>
					<?php
					$qr = QR_Generator::generate( $actividad_id, array( 'size' => 540 ) );
					if ( $qr && file_exists( $qr ) ) :
						$subida = wp_upload_dir();
						$qr_url = str_replace( trailingslashit( $subida['basedir'] ), trailingslashit( $subida['baseurl'] ), $qr );
						?>
						<p><img src="<?php echo esc_url( $qr_url ); ?>" alt="<?php esc_attr_e( 'QR de check-in', 'convoca-enroll' ); ?>" style="max-width:220px;height:auto"></p>
						<p><a class="button" href="<?php echo esc_url( $qr_url ); ?>" download><?php esc_html_e( 'Descargar QR', 'convoca-enroll' ); ?></a></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No se pudo generar el QR.', 'convoca-enroll' ); ?></p>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * URL de la pantalla para una actividad.
	 *
	 * @param int $actividad_id Actividad.
	 * @return string
	 */
	public static function url( int $actividad_id ): string {
		return admin_url( 'admin.php?page=' . self::PAGE . '&actividad=' . $actividad_id );
	}
}
