/**
 * Pantalla de medios de una actividad (enroll#197).
 *
 * Genera el cartel y crea la entrada de anuncio llamando a la API REST que ya existía. Sin editor de
 * plantillas: se elige una de las que el motor soporta.
 */
( function () {
	'use strict';

	const contenedor = document.querySelector( '.conv-medios' );
	if ( ! contenedor || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const strings = ( window.convocaMedios && window.convocaMedios.strings ) || {};
	const nonce = ( window.convocaMedios && window.convocaMedios.nonce ) || '';
	const actividad = parseInt( contenedor.dataset.actividad, 10 ) || 0;

	wp.apiFetch.use( wp.apiFetch.createNonceMiddleware( nonce ) );

	const aviso = document.getElementById( 'conv-medios-aviso' );
	const spinner = document.getElementById( 'conv-medios-spinner' );

	/**
	 * Muestra un aviso en la pantalla.
	 *
	 * @param {string} texto  Texto.
	 * @param {string} tipo   `success` o `error`.
	 */
	function avisar( texto, tipo ) {
		if ( ! aviso ) {
			return;
		}
		aviso.className = 'notice inline notice-' + ( tipo === 'error' ? 'error' : 'success' );
		aviso.textContent = texto;
		aviso.style.display = 'block';
	}

	/**
	 * Genera el cartel con la plantilla y el formato elegidos.
	 */
	async function generar() {
		const plantilla = ( document.getElementById( 'conv-medios-plantilla' ) || {} ).value || '';
		const formato = ( document.getElementById( 'conv-medios-formato' ) || {} ).value || 'portrait';
		const color = ( document.getElementById( 'conv-medios-color' ) || {} ).value || '';
		const colorSec = ( document.getElementById( 'conv-medios-color-sec' ) || {} ).value || '';

		if ( spinner ) {
			spinner.classList.add( 'is-active' );
		}
		avisar( strings.generando || '', 'success' );

		try {
			const res = await wp.apiFetch( {
				path: '/convoca/v1/media/poster/render',
				method: 'POST',
				data: {
					actividad_id: actividad,
					template: plantilla,
					format: formato,
					color: color,
					color_secundario: colorSec,
					force: true,
				},
			} );

			const url = ( res && res.url ) || '';
			const preview = document.getElementById( 'conv-medios-preview' );

			if ( url && preview ) {
				// Construido con nodos, no con innerHTML: la URL viene de la API y no se interpola en HTML.
				preview.textContent = '';

				const parrafo = document.createElement( 'p' );
				const imagen = document.createElement( 'img' );
				imagen.src = url;
				imagen.alt = '';
				imagen.style.cssText = 'max-width:360px;height:auto;border:1px solid #ccd0d4';
				parrafo.appendChild( imagen );

				const parrafoBoton = document.createElement( 'p' );
				const enlace = document.createElement( 'a' );
				enlace.className = 'button';
				enlace.href = url;
				enlace.download = '';
				enlace.textContent = strings.generado || 'Descargar';
				parrafoBoton.appendChild( enlace );

				preview.appendChild( parrafo );
				preview.appendChild( parrafoBoton );
			}

			let texto = strings.generado || '';
			if ( res && res.omitidas > 0 ) {
				texto += ' ' + ( strings.omitidas || '' ) + ' ' + res.omitidas;
			}
			avisar( texto, 'success' );
		} catch ( e ) {
			avisar( ( strings.error || '' ) + ' ' + ( e && e.message ? e.message : '' ), 'error' );
		} finally {
			if ( spinner ) {
				spinner.classList.remove( 'is-active' );
			}
		}
	}

	/**
	 * Crea la entrada de anuncio desde la actividad.
	 */
	async function crearAnuncio() {
		const enlazar = document.getElementById( 'conv-medios-enlazar' );
		const boton = document.getElementById( 'conv-medios-anuncio' );

		if ( boton ) {
			boton.disabled = true;
		}
		avisar( strings.creando || '', 'success' );

		try {
			const res = await wp.apiFetch( {
				path: '/convoca/v1/media/blog/create',
				method: 'POST',
				data: {
					actividad_id: actividad,
					status: 'draft',
					link_activity: !!( enlazar && enlazar.checked ),
				},
			} );

			const enlace = ( res && res.edit_url ) || ( res && res.url ) || '';
			avisar( ( strings.creada || '' ) + ( enlace ? ' ' + enlace : '' ), 'success' );
		} catch ( e ) {
			avisar( ( strings.error || '' ) + ' ' + ( e && e.message ? e.message : '' ), 'error' );
		} finally {
			if ( boton ) {
				boton.disabled = false;
			}
		}
	}

	const botonGenerar = document.getElementById( 'conv-medios-generar' );
	if ( botonGenerar ) {
		botonGenerar.addEventListener( 'click', generar );
	}

	const botonAnuncio = document.getElementById( 'conv-medios-anuncio' );
	if ( botonAnuncio ) {
		botonAnuncio.addEventListener( 'click', crearAnuncio );
	}
} )();
