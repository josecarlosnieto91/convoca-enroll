## [2.18.47] — 2026-12-22

### Corregido

- **H-017** — Un promovido desde la lista de espera de pago sigue caducando en la siguiente pasada horaria
- **H-018** — La promoción avisa dentro de la transacción, antes de crear el pago, y dispara el hook dos veces
- **H-019** — Guardar una actividad no comprueba el permiso sobre esa actividad; exportar el PDF tampoco aplica ámbito
- **H-020** — El cambio de estado AJAX se salta el ámbito por actividad para quien tiene `convoca_manage_checkin`
- **H-072** — En entradas con evento, la tarifa de invitado se sobrescribe con la tarifa de socio
- **H-074** — Varios ajustes que se pintan en Ajustes no se guardan nunca
- **H-076** — Los workflows están en .github/workflows pero referencian reusable workflows de .forgejo/workflows

## [2.18.46] — 2026-12-16

### Cambiado

- **Poda diaria del registro de medios**
- El mantenimiento diario llama a Media_Logger::purge() con retención de 90 días (filtro convoca_enroll_media_log_retention_days): la tabla convoca_media_logs ya no crece sin límite (#212).

## [2.18.45] — 2026-12-12

### Cambiado

- **Admin: la URL vieja de Asistencia reenvia en vez de dar 404**
- conv-checkin se registra como pagina oculta y reenvia desde load-, que es donde WordPress 7.2 ya no responde 404.

## [2.18.44] — 2026-12-12

### Cambiado

- **Escáner: la vista sale a su propia clase y la puerta de calidad vuelve a verde**
- Checkin_Handler pasaba de las mil líneas y phpmd marcaba la clase; render_scanner_page (482 líneas de HTML) pasa a Checkin_Vista_Scanner.

## [2.18.43] — 2026-12-12

### Cambiado

- **Admin: escaner sin margen, monitor con entrada y asistencia accesible**
- Tres defectos medidos en WordPress 7.2: 46 px de mas en el escaner, 403 al monitor al entrar al admin y 404 en la accion Asistencia.

## [2.18.42] — 2026-12-12

### Cambiado

- **Desinstalacion completa: marcas de migracion y cron**
- Se quedaban dos opciones de estado y el cron de expiracion de pendientes.

## [2.18.41] — 2026-12-12

### Cambiado

- **Catalogo de traduccion regenerado tras retirar la pantalla de asistencia**
- El .pot conservaba una referencia a admin/class-admin-checkin.php, fichero que ya no existe; lo detecto el guardian de higiene.

## [2.18.40] — 2026-12-12

### Cambiado

- **Las actividades de hoy sin pasar lista llegan al panel**
- core#150: cuenta actividades con inscritos confirmados y ninguna asistencia marcada.

## [2.18.39] — 2026-12-12

### Cambiado

- **Las inscripciones pendientes llegan al panel de control**
- core#150: cuenta por la meta del estado con el mismo criterio que el listado y enlaza a la pantalla ya filtrada.

## [2.18.38] — 2026-12-12

### Cambiado

- **Capacidades por entrada con nombre propio y puente a manage_inscripciones**
- Mapear edit_post/read_post/delete_post a una capacidad global mete esos nombres en post_type_meta_caps y tira el panel de todo el sitio: medido en la demo el 12/12/2026.

## [2.18.37] — 2026-12-12

### Cambiado

- **Capacidades propias por modulo: el monitor deja de necesitar las del blog**
- core#148: actividad, centro_turno y los CPT de cursos ya no usan capability_type post; el rol monitor_actividad pierde las ocho primitivas *_posts y las pantallas del modulo pasan a su capacidad real.

## [2.18.36] — 2026-12-11

### Cambiado

- **Las plantillas de fabrica se sincronizan una vez por version de plugin**
- La siembra y la limpieza colgaban del DB_VERSION: un sitio con el esquema al dia se quedaba con las plantillas GD y sin el cartel.

## [2.18.35] — 2026-12-11

### Cambiado

- **La plantilla del cartel se siembra por slug, tambien en sitios con las antiguas**
- Medido en lugg: 3 plantillas del motor GD y ninguna 'actividad'; el guardia contaba cualquier plantilla de sistema y decia que ya estaba.

## [2.18.34] — 2026-12-11

### Cambiado

- **La integracion valida el cartel editorial, no la plantilla retirada**
- test_validate_valid_config pedia nature-classic, retirada en enroll#199, y recibia null.

## [2.18.33] — 2026-12-11

### Cambiado

- **get_config sirve la configuracion de fabrica si la fila esta vacia**
- Las instalaciones sembradas con la version antigua dejan la columna config vacia: el cartel se validaba con null y reventaba. Ahora se cae a la configuracion de fabrica.

## [2.18.32] — 2026-12-11

### Cambiado

- **La plantilla del cartel se siembra con su configuracion**
- La fila de la plantilla editorial se escribia sin is_system y con el config vacio: get_config() devolvia null y la validacion del cartel fallaba.

## [2.18.31] — 2026-12-11

### Cambiado

- **El escáner cabe en el móvil, la asistencia vive en un solo sitio y los informes se leen**
- enroll#203: sin barra de administración y con 100dvh en el escáner.
- enroll#204: data-etiqueta en las tablas de informes.
- enroll#205: tbody a bloque, enlaces legibles y teléfono con rótulo.
- enroll#206: control de asistencia en el detalle del panel; se retira la pantalla Asistencia.
- enroll#207: un solo listado de actividades y una acción Asistencia por fila.

## [2.18.30] — 2026-12-11

### Corregido

- **La página de check-in deja de ofrecer un botón fuera de la ventana** (enroll#202): pintaba
  «Registrar asistencia» y el POST respondía 409. Ahora, si la ventana no está abierta, la tarjeta muestra
  el motivo y la hora de apertura, sin formulario. El 409 se mantiene como defensa en el POST.

## [2.18.29] — 2026-12-11

### Corregido

- **El cartel ya no devuelve un PNG de 1080×1350 cuando se le pide otro formato** (enroll#201). `story`,
  `a4`, `square`, `facebook` y `banner` desaparecen de la oferta —la plantilla única dibuja 4:5— y pedirlos
  responde `400 poster_format_unsupported` con el motivo, en vez de un cartel con el tamaño de otro. La API
  toma `portrait` por defecto.

## [2.18.28] — 2026-12-11

### Corregido

- **El velo cubre también la línea del lugar**. Con la banda a 510 px, «CENTRO SOCIAL …» quedaba sobre
  la foto sin velo y en una foto clara se perdía igual que el titular. Ahora la banda baja hasta el pie
  (620 px) y la medición de contraste llega hasta esa línea.

## [2.18.27] — 2026-12-11

### Corregido

- **El titular del cartel se lee sobre fotos claras** (enroll#200). El velo local no cubría nada: la
  columna de 1 px se componía sin estirarse al ancho, el canal alfa estaba apagado y el perfil era una
  campana con el pico entre las dos líneas del titular, así que la primera se quedaba sin velo. Ahora es
  una meseta con rampas que arranca por encima de las mayúsculas, y encima **se mide**: si el percentil 90
  de luminancia bajo las letras no da 3:1 al blanco y al color principal, se refuerza la banda (hasta
  doce pasadas). Medido con el pipeline sin texto: foto al sol → blanco 7,86:1 y celeste 4,23:1.
- **El pie no repite el nombre** cuando el logo ya lo lleva (enroll#200): ajuste nuevo
  «El logo del sitio ya lleva el nombre», apagado por defecto.
- **Los campos del cartel se guardan de verdad**: `poster_color`, `poster_color_secundario`,
  `poster_localidad`, `poster_contacto_1..3` y el nuevo `poster_logo_lleva_nombre` estaban fuera de la
  lista blanca de `maybe_save()`, así que el panel enseñaba unos valores y guardaba otros.

## [2.18.26] — 2026-12-11

### Corregido

- **Titulares de más de dos líneas**: cuando el reparto en dos líneas no basta, el titular se reparte
  por ancho en las que hagan falta y se encoge hasta que el bloque entero quepa por encima de la banda
  crema. Antes, un título largo se imprimía cortado por la derecha.

## [2.18.25] — 2026-12-11

### Cambiado

- **`ENGINE_VERSION` a 7.1.1**: los carteles publicados en 2.18.23 se sirven de caché con la maqueta
  anterior, así que no recogían el ajuste de textos largos hasta regenerarlos a mano.

## [2.18.24] — 2026-12-11

### Corregido

- **Textos que se salían del cartel**: el titular encoge hasta que la línea más larga cabe en el ancho
  útil (antes, «Navegando las Navidades» se cortaba por la derecha) y la fecha hace lo mismo con
  «día · hora».
- **Lugar largo legible**: con direcciones largas se quita primero el aire entre letras y, si aun así no
  cabe, se parte en dos líneas. Antes se encogía hasta 15 px para que entrara en una sola.

## [2.18.23] — 2026-12-11

### Cambiado

- **Aire entre el contacto y el QR** en el pie del cartel: 62 px de separación y QR de 112 (antes 42 y
  118, que los dejaba justos).
- **`ENGINE_VERSION` a 7.1.0**: los carteles ya publicados se regeneran con el diseño nuevo en vez de
  servirse cacheados con la maqueta anterior.

## [2.18.22] — 2026-12-11

### Corregido

- **La barra pisaba la fecha**: el filete queda a 6 px del titular y la fecha se separa **46 px** del
  filete (antes 33, que dejaba la barra sobre «SÁBADO»).
- **Logo del sitio, siempre**: si el tema no define `custom_logo` se usa el icono del sitio (Lugg tiene
  icono y no logo de tema). Sin ninguno, la banda pinta solo el nombre.

### Quitado

- **La nota al pie del cartel**: se queda en fecha y hora, como en la referencia. Fuera también el ajuste
  y su helper —un control que no hace nada es peor que ninguno.

## [2.18.21] — 2026-12-11

### Corregido

- **La nota del cartel pisaba la píldora**: iba a un salto fijo y ahora se coloca debajo con el alto real
  de la píldora más 26 px.
- **El titular baja a media altura** (700 en vez de 546), como en los carteles de referencia: se apoya
  sobre la foto en lugar de flotar en el tercio superior.

### Añadido

- **QR en el pie del cartel**: apunta a la **entrada del evento** (`_convoca_entrada_relacionada`) y, si
  no hay entrada publicada, a la ficha de la actividad. Se genera con el cartel
  (`QR_Generator::generate_for_url()`), va a la derecha de la banda crema y el texto de contacto se
  aparta para no tocarlo.

## [2.18.20] — 2026-12-11

### Cambiado

- **Solo 4:5**: story fuera de la pantalla y del motor; el cartel que se usa es el de feed.
- **Ritmo vertical más prieto**: el filete queda pegado al titular (12 px) y fecha, sublínea, píldora y
  nota van más juntas. El hueco grande entre el título y la línea era lo que rompía la composición.
- **Dos colores elegibles** en Ajustes → General y en la pantalla de medios:
  - **Principal**: la segunda línea del titular (antes solo celeste).
  - **Secundario**: filete, hora y píldora (antes fijo en amarillo). El texto de la píldora se pone navy
    o blanco según el contraste real del color elegido.

### Pruebas

- `CartelEditorialTest`: un formato (4:5), color secundario elegible y texto de la píldora por contraste.

## [2.18.19] — 2026-12-11

### Corregido

- **Legibilidad del titular sobre foto** (enroll#199): con una foto clara el blanco y el celeste se
  perdían. Ahora hay un **velo local** con bordes difuminados en la banda del texto (máximo 42 % en el
  centro, cero en los extremos) y una **sombra suave** en el titular. La foto se respeta por arriba: no
  se oscurece el cartel entero.

## [2.18.18] — 2026-12-11

### Cambiado

- **El cartel editorial se dibuja con Imagick**, sin navegador headless (enroll#199). Lo que en el
  diseño era CSS aquí es PHP: foto a sangre con recorte por el centro, velo navy con las paradas del
  diseño, titular Anton a dos líneas con tracking y reparto equilibrado, filete, fecha con la hora en
  amarillo, sublínea espaciada, píldora redondeada (texto centrado con métricas reales), nota y banda
  crema con entidad y contacto.
  - Tres formatos: **4:5 1080×1350**, **story 1080×1920** y **A4 2480×3508** (se dibuja al doble, no se
    escala: el texto sale nítido).
  - Fuentes **TTF en el plugin** (Anton, Barlow Condensed, Inter, OFL).
  - **Color de la segunda línea elegible** desde Ajustes y desde la propia pantalla de medios.
  - Datos de la banda configurables: localidad, teléfono, web, dirección y nota.
  - Sin foto se dibuja un degradado y un círculo tenue del acento: nunca un hueco blanco.
- **Fuera el renderizador HTML y su servicio**: no hay Chromium en ningún sitio ni hace falta.
- Fuera las ocho plantillas del motor GD: queda **una**, la editorial, y la actualización borra las
  del sistema que ya no existen (las hechas a mano en un sitio no se tocan).

### Pruebas

- `CartelEditorialTest`: reparto del titular, color elegible, disponibilidad declarada y **dibujo real
  de los tres formatos** con su tamaño exacto.

## [2.18.17] — 2026-12-11

### Añadido

- **Servicio de rasterizado** para la plantilla editorial (enroll#199): si `poster_renderer_url` está
  configurado (Ajustes → General, o el filtro `convoca_poster_renderer_url`), el HTML se manda al
  contenedor `poster-render` y se recibe el PNG. Se prefiere al Chromium local porque el contenedor se
  limita aparte y la imagen de WordPress no engorda.
- Las fuentes y la foto viajan **dentro del HTML** como `data:` cuando se usa el servicio: en el
  contenedor no existen las rutas `file://` del sitio. Solo se embeben ficheros del propio plugin o de
  `uploads`.
- `Poster_Html_Renderer::disponible()`: servicio configurado **o** binario local. La pantalla de medios
  avisa y marca la plantilla solo cuando no hay ninguna de las dos cosas.

### Pruebas

- Suite en verde (1.235). La llamada al servicio se verifica con el `wp_remote_post` del arnés.

## [2.18.16] — 2026-12-11

### Añadido

- **Plantilla «Actividad (cartel editorial)»** (enroll#199): foto a sangre, velo navy, titular Anton a dos
  líneas (blanca y celeste), filete y píldora amarilla, banda crema con entidad y contacto. Se maqueta
  en HTML+CSS y se rasteriza con **Chromium headless** —`Poster_Html_Renderer`— porque tipografías,
  degradado y radios no salen con calidad del motor GD.
  - Formatos: **4:5 1080×1350**, **story 1080×1920** y **A4 2480×3508** (maquetado a 1240×1754 y
    rasterizado al doble).
  - Fuentes OFL en woff2 dentro del plugin (Anton, Barlow Condensed, Inter): la plantilla **no carga
    nada de fuera**.
  - Marcadores: título partido en dos líneas sin cortar palabras, fecha, hora `H:i` con «a», sublínea,
    píldora con aportación y plazas (lee `_convoca_event_price` en entradas), nota, foto, logo, entidad
    y contacto.
  - **Sin Chromium no se rompe nada**: el renderizador devuelve `poster_renderer_missing`, el resto de
    plantillas sigue con GD, y la pantalla de medios avisa y marca esa opción antes de que nadie pulse.

### Pruebas

- `CartelFamiliaLuggTest`: partición del título, marcadores completos, degradación sin Chromium,
  plantilla registrada con sus formatos y que la plantilla no referencia ninguna URL externa.

## [2.18.15] — 2026-12-11

### Añadido

- **Pantalla de medios de la actividad** (enroll#197). El motor y la API existían desde meses y solo se
  podían usar por REST a mano: ni en demo, ni en Lugg, ni en Biodevas se había generado nunca un cartel
  desde el panel. Ahora hay una pantalla —sin entrada de menú: se llega desde la actividad— con:
  - **Cartel**: plantilla (las de `Template_Manager`, no una lista copiada), formato cuadrado o story,
    generar, previsualizar, descargar, y aviso de las filas que no cupieron (`omitidas`).
  - **Entrada de anuncio**: botón que la crea y casilla —marcada por defecto— para enlazar la ficha
    (`_convoca_entrada_relacionada`), de modo que quede una sola URL pública.
  - **QR de check-in**: previsualización y descarga.
  - Acción **«Medios»** en el listado de actividades, solo con `convoca_manage_media`.
- `POST /media/blog/create` acepta `link_activity` y devuelve `linked`.

### Pruebas

- `PantallaMediosTest`: registro con la capacidad del módulo y sin menú, plantillas del gestor real, cada
  ruta del JS con su botón en la pantalla, acción en el listado con permiso y el enlace de la ficha.

## [2.18.14] — 2026-12-11

### Corregido

- **La hora del cartel va sin segundos** (enroll#198): el meta guarda `10:00:00` y se pintaba tal cual.
  Ahora `10:00`, y `10:00 – 13:30` cuando hay fin.
- **El texto de la banda «ACTIVIDAD» se lee siempre** (enroll#198): medido 2,96:1 en el cartel de una
  actividad. Nuevo `Poster_Palette::texto_garantizado()`, que mide el color contra **el fondo real** y lo
  oscurece o aclara hasta cumplir 4,5:1. Se usa en la banda y en el botón «Apúntate»; un color que ya
  cumple no se toca.
- **Una entrada con evento e inscripción ya puede generar cartel** (enroll#198): el motor exigía el CPT y
  devolvía «tipo incorrecto». Ahora acepta las dos fuentes y toma fechas, lugar y plazas del tipo que
  corresponda (`inicio_ts`/`fin_ts`, `_convoca_event_address`, `_convoca_event_places`).

### Pruebas

- `CartelHoraYContrasteTest`: contraste garantizado con el par medido, un color que ya cumple no cambia,
  recorte de segundos y que el motor acepta entradas-evento.

## [2.18.13] — 2026-12-11

### Añadido

- **Aportación de socio en las entradas-evento** (enroll#196). `rellenar_meta()` copiaba el precio del
  evento a las dos tarifas, así que el socio pagaba exactamente lo mismo que un invitado y no había
  forma de ponerle tarifa reducida. Ahora:
  - `Actividades_Fuente::precio_socio()` devuelve la tarifa propia (`_convoca_precio_socio`) si está
    puesta; si no, el precio general — el comportamiento de siempre.
  - Un **`0` explícito es «gratis para socios»**: no se confunde con «sin configurar».
  - La caja de la entrada trae el campo «Aportación de socio (EUR)», con el precio general como
    marcador; vacío = igual que invitado.

### Pruebas

- `PrecioSocioEntradasTest`: sin tarifa propia paga igual, con tarifa propia paga la suya, `0` es gratis
  y la caja ofrece el campo.

## [2.18.12] — 2026-12-11

### Corregido

- **El ajuste del archivo surte efecto al guardar** (enroll#192). Se llamaba a `flush_rewrite_rules()`
  en la misma petición del guardado, cuando el CPT ya se había registrado en `init` con los valores
  viejos: las reglas que se escribían eran las antiguas y `/actividades/` seguía respondiendo 200 con el
  archivo apagado (medido en demo). Ahora se borra la opción `rewrite_rules` y WordPress las regenera en
  la petición siguiente, ya con los ajustes nuevos.

## [2.18.11] — 2026-12-11

### Añadido

- **El archivo del CPT y su slug se configuran** (enroll#192). Ajustes → General: casilla «Publicar el
  archivo de actividades» y campo de slug. Con el archivo apagado, `/actividades/` deja de resolverse
  —no queda una URL viva que solo redirige— y las fichas siguen públicas. Cambiar cualquiera de los dos
  refresca las reglas de reescritura una vez, no en cada guardado. Por defecto todo sigue como estaba.
- **«Entrada del sitio relacionada»** en el editor de actividades: si la actividad se publica como
  entrada, la ficha **redirige 301 a esa entrada** y queda una sola URL pública por actividad. Solo
  redirige si la entrada existe y está publicada; con el campo vacío, la ficha es la URL.
- **Diagnóstico del archivo**: Estado comprueba de verdad la URL del archivo (HEAD, cacheado 6 h) y avisa
  si responde 3xx —con el destino— en vez de dejarlo invisible. Con el archivo apagado, lo dice.

### Pruebas

- `ArchivoYEntradaRelacionadaTest`: valores por defecto, ajustes saneados, registro del CPT, redirección
  solo a entradas publicadas y el campo en el editor.
- El arnés gana `wp_remote_head` configurable para poder simular un archivo redirigido.

## [2.18.10] — 2026-12-11

### Corregido

- **El check-in cubre las entradas con evento** (enroll#195). El selector del panel consultaba solo el
  CPT `actividad` mientras la entrada-evento generaba su `_convoca_checkin_token` y su QR por correo:
  el QR existía y no había quien lo validase salvo un administrador. Ahora el selector pide las dos
  fuentes (`Actividades_Fuente::ids_inscribibles()` con los estados del panel) y ordena por la fecha
  real de cada tipo.
- **Responsables en la entrada**: la misma caja de la entrada incluye «Monitores / Responsables»,
  guardando `_convoca_responsables` — el meta que ya lee `CPT_Actividad::is_user_responsible()`, así
  que el permiso funciona sin tocar el modelo.
- **Aviso en vez de silencio**: si una entrada con evento no tiene responsables, el panel lo dice antes
  de abrir el escáner (solo un administrador podrá validar).

### Pruebas

- `CheckinEntradasTest`: selector con las dos fuentes, responsables en la caja y el aviso.
- Las pruebas del panel de asistencia siembran la consulta nueva (CPT, entradas-evento y panel).

## [2.18.9] — 2026-12-11

### Corregido

- **Las entradas con evento reciben sus recordatorios** (enroll#194). Los tres crons que avisan por
  correo (`reminder_7dias`, `reminder_1dia`, `reminder_1hora`, seguimiento post-evento y encuestas)
  recorrían solo el CPT `actividad` y filtraban por una meta de casilla que una entrada nunca tenía:
  una entrada con evento e inscripción no recibía **ni un correo**. Ahora todos toman las dos fuentes
  de `Actividades_Fuente::ids_inscribibles()` — la misma regla que el front — y miden la ventana con
  `inicio_ts()` / `fin_ts()`, que leen la fecha del tipo que toca (`_convoca_fecha_inicio` /
  `_convoca_event_start_date`, y sus equivalentes de fin).
- **Avisos encendidos por defecto en las entradas** (`Recordatorios::activo()`): en el CPT manda la
  casilla; en una entrada-evento sin casilla, el aviso va encendido, para que la paridad sea real desde
  el primer día.
- **Caja «Recordatorios de la inscripción»** en el editor de la entrada (`Metabox_Recordatorios_Entrada`):
  las cuatro casillas, con guardado explícito del «no» (si solo se guardara el «sí», apagar un aviso no
  tendría efecto).

### Pruebas

- `RecordatoriosEnEntradasTest`: entrada sin casilla envía y CPT sin casilla no, la casilla explícita
  manda, fechas por tipo y que los tres crons piden las dos fuentes.
- El doble de `get_posts()` del arnés acepta `post_type` como lista y respeta `post__in`, que es lo que
  consultan el listado unificado (enroll#193) y los crons.

## [2.18.8] — 2026-12-11

### Corregido

- **Las entradas con evento e inscripción aparecen en Enroll › Actividades** (enroll#193). El front ya
  unificaba las dos fuentes (`Actividades_Fuente`: CPT + entradas con evento), pero el panel consultaba
  **solo el CPT**: una entrada inscribible existía para el visitante y no para quien gestiona. Ahora el
  listado recoge los ids de las dos fuentes —con la misma regla del front: `_convoca_has_event` y
  `_convoca_event_registration`— y une por id.
- **Columna «Origen»** (Actividad / Entrada) para saber qué se está mirando.
- **«Gestionar» no pierde el contexto**: el editor propio es del CPT; una entrada abre su editor de
  entrada (`post.php?post=N&action=edit`), no un formulario de actividad vacío.
- La columna de fecha lee `_convoca_event_start_date` cuando el elemento es una entrada.

### Pruebas

- Contrato del listado actualizado: las dos fuentes, la regla del front en la consulta y la unión por
  id.

## [2.18.7] — 2026-12-11

### Cambiado

- **«Check-in» pasa a ser «Asistencia», el hub de la puerta** (enroll#188). La pantalla era un informe
  sin acciones y el escáner vivía tras un botón pequeño de otra pantalla:
  - **«Abrir escáner»** es ahora la acción primaria, con la actividad ya elegida (abre `/checkin/` en
    otra pestaña, que es donde el navegador ofrece instalar la app).
  - **Contadores** de la puerta: asistidos, inscritos y en espera, de un vistazo.
  - **Estado vacío** que explica qué hacer cuando no hay actividades asignadas, en vez de una lista en
    blanco.
  - El marcado a mano sigue en cada fila, con las mismas comprobaciones que el escáner.

### Corregido

- **El rol `monitor_actividad` aterriza en Asistencia** (enroll#188): al hacer login y al pasar por el
  escritorio. El administrador no se toca.
- **La PWA deja de mentir** (enroll#188): el manifiesto y el service worker se servían **sin** licencia
  mientras la pantalla anunciaba que era PRO. Se quita la puerta y se documenta como gratis; el aviso
  🔒 desaparece con ella.

### Pruebas

- `AsistenciaHubTest` (escáner como acción primaria, contadores con la espera, estado vacío, nombre y
  aterrizaje del monitor) y las tres de la pantalla actualizadas al nombre y al aviso nuevo.

## [2.18.6] — 2026-12-11

### Corregido

- **El formulario de inscripción se lee en modo oscuro** (enroll#191): el aviso previo, el bloque
  «Compromiso de Acción Voluntaria» y la pantalla de confirmación fijaban fondo claro mientras el tema
  ponía el texto casi blanco (`#f4f6f8` sobre `rgb(250,248,246)`). Ahora tienen variante oscura con la
  paleta del tema y respaldo, y los avisos (info/aviso/error) sus tres tonos oscuros. Todo dentro de
  `.dark-mode`: en claro no cambia nada.

### Pruebas

- `ModoOscuroFormularioTest`: variantes de los cuatro bloques, de los tres avisos, y que el modo claro
  queda intacto.

## [2.18.5] — 2026-12-11

### Cambiado

- **Los registros se ven en la pantalla única de Core** (core#144). La de este plugin era un subconjunto
  de la consolidada, con su propio borrado y la fecha en otro formato (`10/12/2026 19:16` frente a
  `2026-12-10 17:54:41`). Sale del menú; `convoca_enroll-logs` **redirige** a la consolidada con el
  origen `Enroll` puesto.

### Pruebas

- `LogsUnicosTest` y el contrato del menú actualizado (`AdminPagePiezasTest`, `AdminMenuTest`: el
  destino `conv-logs-central` es de Core, como los demás enlaces entre plugins).

## [2.18.4] — 2026-12-11

### Corregido

- **«Ir a mi Panel de Reservas» lleva a algún sitio** (enroll#190). Dos fallos sumados: `??` solo
  sustituye el `null`, así que con la opción **vacía** —lo normal— la URL salía `''` y el botón se
  pintaba con `href=""`; y el respaldo apuntaba a `/panel-de-reservas/`, que da 404 (la página es
  `/panel-reservas/`). Ahora la URL se resuelve con `Pagina_Inscripcion::url_panel()`: ajuste
  informado → página que lleva `[convoca_panel_reservas]` → y si no hay ninguna, **no se pinta el
  botón**.

### Pruebas

- `UrlPanelReservasTest`: ajuste informado, ajuste vacío con página del panel y sin página (cadena
  vacía, sin CTA muerto).

## [2.18.3] — 2026-12-11

### Corregido

- **La pantalla de informes se llama por lo que mide** (enroll#189): era «Informes de Inscripciones» y
  enseñaba ocupación por actividad. Pasa a **«Informes de actividad»**, con una línea que dice qué
  mide y dónde está el listado de inscripciones —con su exportación—, que no se duplica aquí.
- **Cada exportación se identifica** (enroll#189): había cuatro botones «Exportar CSV» para datos
  distintos. Ahora son «Exportar ocupación», «Exportar lista de espera», «Exportar financiero» y
  «Exportar evaluaciones». Los filtros de fecha siguen donde estaban.

### Pruebas

- `InformesDeActividadTest`: el título y el menú con el nombre nuevo, el enlace a Inscripciones y
  ninguna etiqueta genérica de exportación.

## [2.18.2] — 2026-12-11

### Corregido

- **La cola de correos habla en UTC de punta a punta** (enroll#187). `created_at`, `next_retry_at` y
  `sent_at` se guardaban con `current_time( 'mysql' )` —hora local— y la consulta de pendientes
  comparaba con `gmdate()`: con el sitio en `Europe/Madrid` la fila nacía una hora en el futuro y el
  aviso no salía hasta que el reloj UTC la alcanzaba (dos horas en verano). La caducidad de 7 días y
  el rescate de los `sending` atascados también pasan a UTC. Las filas ya encoladas se normalizan
  solas al pasar su hora.
- **El sello anti-bot se gasta al aceptar la inscripción, no antes** (core#143): un correo rechazado
  por el formulario ya no deja el botón de «Enviando…» sin respuesta. Y el rechazo deja de ser mudo:
  cada motivo tiene su frase («el formulario ha caducado, recarga», «este formulario ya se envió»).

### Pruebas

- `test_lo_encolado_va_en_utc`, con el sitio en `Europe/Madrid`: lo encolado lleva la fecha GMT. El
  doble de `current_time()` del arnés ignoraba el segundo argumento; corregido para que modele la API
  (por eso el fallo no se veía en las pruebas).

## [2.18.1] — 2026-12-11

### Corregido

- **El formulario ya no sale dos veces cuando el shortcode está en el contenido de la actividad**
  (enroll#186). El guardia miraba el texto ya filtrado, y en un tema de bloques `do_blocks` lo había
  convertido en HTML: `has_shortcode()` decía que no y se añadía un segundo formulario con el mismo
  `id`. Ahora se comprueba también el contenido crudo.
- **El listado de inscripciones vuelve a mostrar las entradas con evento**, con la casilla de
  inscripción abierta o no: hay sitios que publican sus actividades como entradas con su propio
  formulario en el contenido y el listado es su puerta de entrada (decisión de JC, 11/12/2026).

### Pruebas

- Una prueba nueva: bloque de shortcode ya convertido en HTML y contenido crudo con el shortcode →
  un solo formulario en la ficha.

## [2.18.0] — 2026-12-11

### Añadido

- **La inscripción de una entrada vive en su caja de evento de Core** (opción C, decidida por JC el
  10/12/2026). `convoca-enroll` lee de Core la casilla «Abrir inscripción», las plazas, el precio y la
  fecha límite; el formulario aparece al final de la entrada sin pegar shortcodes ni ids, y
  `[convoca_form_inscripcion]` sin `id` resuelve la entrada que se está viendo.
- **El listado solo enseña lo que admite inscripción**: una entrada sin la casilla (un anuncio) o con el
  plazo vencido ya no aparece.
- **Plazas de Core = aforo de la tabla**: al guardar una entrada con inscripción abierta se fija el aforo
  (`Plazas::fijar_aforo`), que es idempotente y no deja bajarlo por debajo de lo ocupado.
- **Sin plazas es «sin límite»**: la ficha lo dice y el motor no manda a nadie a la lista de espera.
- **El plazo vencido cierra** el formulario y el motor, y un POST directo a una entrada sin inscripción se
  rechaza con `registration_closed`.

### Corregido

- **El shortcode de la ficha funciona en entradas con evento** (`[convoca_inscripcion_actual]` y el añadido
  automático al contenido), sin duplicar el formulario si ya está en el texto.

### Pruebas

- Ocho pruebas nuevas: admisión por la casilla, plazas/precio/plazo desde Core, la ficha rellenada desde
  Core, «sin límite» con y sin plazas, el plazo vencido y la resolución del shortcode sin `id`.

## [2.17.51] — 2026-12-10

### Corregido

- **La página de inscripción lista las actividades aunque no sean del CPT** (enroll#185). El listado se
  pintaba con el patrón del tema, que solo consulta el CPT `actividad`: en un sitio con las actividades
  publicadas como entradas, la página decía «Ahora mismo no hay actividades programadas» con diecisiete
  actividades abiertas. Ahora, si la fuente devuelve actividades, se listan con las clases de tarjeta del
  tema; si no hay ninguna, se mantiene el patrón como estaba.

## [2.17.50] — 2026-12-10

### Corregido

- **Las entradas que Core marca como evento cuentan como actividades** (enroll#185). Hay sitios que publican
  sus actividades como entradas normales, con la meta de evento de Core; el plugin solo miraba el CPT
  `actividad`, así que el listado salía vacío y el motor rechazaba la inscripción con «Actividad no
  encontrada» aunque la actividad estuviera anunciada. Nueva fuente única (`Actividades_Fuente`) que usan
  el listado, la validación del motor y la ficha: fecha, fin y lugar se leen de la meta del evento cuando la
  actividad no trae las suyas.
- **Sin Core o en el CPT de siempre no cambia nada**: la ruta clásica sigue igual.

### Pruebas

- Siete pruebas nuevas de la fuente: CPT, entrada con evento, entrada sin evento, página, id inexistente y la
  prioridad de la meta propia sobre la del evento.

## [2.17.49] — 2026-12-09

### Corregido

- **La plaza promovida queda confirmada cuando la inscripción lo está.** Core promueve la plaza a
  `reservada` con caducidad de un día; si la promoción no espera pago, la inscripción queda `confirmada` y
  el barrido de caducadas habría liberado dentro de 24 h una plaza ya confirmada. Ahora se confirma también
  la plaza cuando el estado de destino es `confirmada`.

## [2.17.48] — 2026-12-09

### Corregido

- **Quien sale de la lista de espera deja de quedarse «en lista de espera».** Con la plaza en la tabla, la
  promoción la dispara `Core\Plazas::liberar()`, que no sabe que detrás hay una inscripción: la plaza pasaba
  a reservada y la inscripción seguía en `lista_espera`, sin contar para aforo, sin correo y sin cobro.
  Ahora Core avisa (`convoca_plaza_promovida`) y `enroll` promueve su inscripción con la misma transición
  atómica de siempre. Medido de punta a punta en la demo.

## [2.17.47] — 2026-12-08

### Corregido

- **El traspaso fija el aforo con las plazas de la tabla, no con las inscripciones.** Dos inscripciones de la
  misma persona se colapsan en una sola plaza (la deduplicación por persona), así que contar inscripciones
  dejaba el aforo por encima de lo real. Medido en la demo: una actividad quedó con aforo 5 cuando tenía 1
  plaza ocupada y 2 disponibles — sobreventa servida en cuanto entrara la siguiente inscripción. Ahora el
  aforo es `disponibles + plazas ocupadas en la tabla`, que deja `libres()` igual al contador del panel.

## [2.17.46] — 2026-12-08

### Añadido

- **Puente con la primitiva de plazas de Core (core#140).** `Plazas_Enroll` traduce el ciclo de la
  inscripción a la tabla de Core: reserva al dar de alta (con la prioridad de socio activo y «espera» si el
  aforo está lleno), confirma y libera al cambiar de estado, y deja `_convoca_plazas_disponibles` como
  espejo para que el panel, los informes y el CRM no cambien. Sin Core activo no hace nada: el plugin sigue
  funcionando solo.
- **Comando de traspaso** `wp bde plazas migrar [--dry-run] [--actividad=<id>]`, que reconstruye el aforo
  desde las inscripciones. Lo que no cuadra no se toca: se avisa y se deja como estaba.

### Importante

- **Nada cambia hasta ejecutar el traspaso.** La rama nueva solo se activa en actividades con aforo fijado en
  la tabla (`inicializada()`); las demás siguen con el contador de siempre. Las actividades sin aforo
  (ilimitadas) no se traspasan.

## [2.17.45] — 2026-12-07

### Traducciones

- **Catálogo gettext al día.** El `.pot` se regenera con `wp i18n make-pot` contra la versión
  actual: las cadenas nuevas existen para quien traduce y las referencias apuntan a ficheros que
  están en el repositorio.

## [2.17.44] — 2026-12-06

### Rendimiento

- **Promover la lista de espera deja de costar O(n log n) consultas (#179).** La condición de socio se
  resolvía **dentro del comparador** de `usort`, que se llama O(n log n) veces: con 200 en espera eran más
  de mil consultas para ordenar, y dentro de una transacción abierta. Ahora se calcula una vez por
  inscripción, antes de ordenar. Y la consulta carga un lote de 100 en vez de la lista entera de la
  actividad: el resto sigue en espera y entra en la pasada siguiente.
- **Los informes de lista de espera, en una sola consulta (#178).** Se hacía un `SELECT DISTINCT
  meta_value` sobre **todo** `postmeta` —con las actividades de otros plugins del ecosistema dentro, que
  también usan `_convoca_actividad_id`— y luego un recuento por actividad. La pestaña crecía con el
  histórico y la tarta se llevaba estados de CPTs que no son inscripciones. Ahora un `GROUP BY` con JOIN a
  `posts` filtrado por `post_type = 'inscripcion'`.

### Pruebas

1143 pruebas, 3937 aserciones. Los dos casos comprobados al revés: con el comparador consultando o la
consulta sin tope, fallan.

## [2.17.43] — 2026-12-06

### Corregido

- **Pintar el listado de inscripciones ya no escribe en la base (#177).** Por cada fila que no tenía el
  documento vinculado se hacía un `get_user_by`, un `get_posts` **y un `update_post_meta`**. Es decir: un
  GET con efectos secundarios —dos consultas y una escritura por fila— y el vínculo dependía de que
  alguien abriera la pantalla. Ahora el listado solo lee y el vínculo lo pone `PDF_Compromiso` al crear el
  documento, que es el único momento en que se sabe.
  La búsqueda, además, se guarda por «usuario:actividad» dentro de la petición: varias filas de la misma
  persona en la misma actividad ya no la repiten.

### Pruebas

1140 pruebas, 3926 aserciones. Aquí borré una prueba mía: era funcional y salió **vacua** —inyectando de
nuevo el `update_post_meta` seguía en verde, porque el arnés no recorre el camino—. Queda la comprobación
del fuente, que sí falla con el defecto puesto.

## [2.17.42] — 2026-12-06

### Corregido

- **La migración de `created_at` no deja la columna a cero (#180).** Al añadirla sobre una tabla que ya
  tenía códigos, todas las filas quedaban en `0000-00-00` — y la limpieza las excluye a propósito, así que
  los huérfanos viejos no se habrían borrado nunca. Ahora se rellenan con `NOW()`: no se borra nada de
  golpe al desplegar y entran en la limpieza dentro de una hora, como cualquier otro código.

## [2.17.41] — 2026-12-06

### Corregido

- **El listado de inscripciones deja de mentir a los monitores (#174).** La restricción por actividad se
  aplicaba **después** de paginar: una página podía salir vacía aunque hubiera inscripciones, y `total`
  contaba solo lo que sobrevivía al filtro, así que la paginación no cuadraba. Ahora va en el `meta_query`,
  antes de paginar, y `total` sale de `found_posts`. Si un monitor no tiene ninguna actividad permitida se
  devuelve vacío explícito, no la lista entera.
- **La limpieza de códigos no se lleva una reserva en curso (#180).** El código se reserva antes de crear el
  post; con un `DELETE` que solo miraba si el post existía, el cron podía borrar el código de un alta que
  estaba en curso y la inscripción fallaba. La tabla gana `created_at` y solo se borra lo que lleva más de
  una hora huérfano.
- **Los monitores ya no listan los correos del equipo (#173).** La ruta pide `manage_inscripciones`, que un
  monitor tiene; con la búsqueda por `user_email` y el correo en la respuesta podía enumerar los de
  administradores y editores. El nombre se sigue devolviendo (hace falta para asignar); el correo solo a
  quien administra.
- **Un estado no previsto ya no se imprime sin escapar (#183).** El badge de la cola de correo escribía el
  valor tal cual; ahora siempre por `esc_html` y con una clase por defecto.

### Pruebas

1139 pruebas, 3924 aserciones. El caso de la limpieza se comprobó **al revés** quitando la condición de
edad: falla. (La primera versión buscaba `created_at <` y pasaba igual, porque la condición de «fila sin
fecha» es `created_at <>` y contiene esa subcadena.)

## [2.17.40] — 2026-12-06

### Seguridad

- **El token de check-in ya no va en el registro (#172).** Un escaneo fallido por permisos o por ventana
  escribía el token **en claro**, y ese token seguía sirviendo para marcar asistencia. Ahora se apunta una
  huella de 8 caracteres: permite cruzar dos intentos del mismo token sin poder usarlo.
- **El CSV del monitor ya no lleva los tokens (#181).** Un fichero que se manda por correo o se copia a un
  USB permitía marcar asistencias. Fuera la columna.
- **El OAuth de Meta ya no manda el secreto en la URL (#182).** Dos peticiones llevaban `client_secret` en
  la query —queda en los logs de cualquier proxy— y el token de acceso también. Ahora van por POST en el
  cuerpo, y el token en la cabecera `Authorization`.
- **Y el `state` está ligado a quien empieza el flujo (#182).** Era un transient global: el `state` de una
  persona servía para completar el OAuth de otra. Ahora es por usuario y se compara con `hash_equals`.
- **El token ICS se compara en tiempo constante (#171).** Un `!==` sobre un HMAC deja medir por tiempos.

### Corregido

- **El cerrojo de pago se libera por cualquier camino (#176).** Se soltaba dentro del `if` de la pasarela
  activa, así que sin pasarela —y en las dos salidas de error— quedaba 30 s colgando y el siguiente intento
  recibía un 429. Ahora se libera al cerrar el proceso.
- **La caducidad ya no llega tarde (#175).** `post_date` está en hora local y se comparaba con `gmdate`:
  en España la inscripción caducaba una o dos horas después de lo configurado. Ahora con `wp_date`.

### Pruebas

1134 pruebas, 3912 aserciones. El test del CSV comprobaba que el token viajara: ahora comprueba lo
contrario.

## [2.17.39] — 2026-12-06

### Corregido

- **El alta manual ya no está limitada por IP (#167).** El motor aplicaba 5 altas por hora y por
  dirección, y ese contador no distingue a la persona del mostrador de un visitante anónimo: tras
  cinco altas en una hora, la recepción se quedaba bloqueada. El controlador público ya tiene su
  propio límite (`Form_Inscripcion`, 5 por hora e IP), así que el del motor solo frenaba al
  mostrador. Se retira.

La protección del formulario público no cambia: sigue limitando ahí, que es donde llega el tráfico
anónimo.

### Pruebas

1 caso nuevo: con el cubo del motor agotado, el alta sigue adelante y no vuelve `rate_limit`.
1134 pruebas, 3912 aserciones.

## [2.17.38] — 2026-12-06

### Corregido

- **El CRM del monitor deja de escribir la asistencia a pelo (#161).** Era un `update_meta` con el
  valor que llegara: se podía marcar una inscripción **cancelada**, fuera de horario y sin disparar
  `asistencia_cambiada`, que es lo que acredita las horas de voluntariado. Ahora marcar pasa por
  `Checkin::registrar()` —ventana, estado vigente, hora y autor— y desmarcar por
  `Motor_Inscripcion::cambiar_asistencia()`.
- **El botón rápido del modo compacto manda «1».** Se guardaba el literal, y el informe de ocupación
  cuenta `'si'`: la asistencia estaba puesta y no salía en ningún sitio. Ahora se normaliza a `'si'`,
  y cualquier valor que no sea `si/no/1/0` se rechaza en vez de guardarse.

### Pruebas

3 casos nuevos: el botón rápido guarda el valor canónico, un estado inventado se rechaza y una
inscripción cancelada no se marca. 1133 pruebas, 3911 aserciones.

## [2.17.37] — 2026-12-06

### Corregido

- **El pago de una promoción se crea después del COMMIT (#163).** Se llamaba a la pasarela **dentro**
  de la transacción de cancelar: si luego se revertía, quedaba un cobro sin promoción. Ahora los
  pagos se apuntan en una cola y se crean al cerrar la transacción; un ROLLBACK la vacía sin cobrar
  nada.
- **Y con importe cero se promueve a `confirmada`.** Antes siempre se ponía `pendiente_pago` cuando
  la actividad requería pago, y `Promocion_Pago::crear()` no crea nada con importe 0: la persona
  subía con plaza y caducaba sin poder pagar lo que no había que pagar.
- **La causa de fondo: `precio_general` ya no existe.** Una migración lo eliminó de la base
  (`WP_CLI_Migration`), pero `Promocion_Pago` seguía leyéndolo para el tipo por defecto, así que el
  importe salía **siempre 0** y ninguna promoción de tipo general generaba pago. Ahora usa
  `precio_socio`, que es el que queda.

### Pruebas

6 casos nuevos: actividad gratuita, pago con importe cero, pago con importe, importe cero que no
crea pago, un ROLLBACK que no deja nada encolado y la promoción con precio 0 desde `cancelar()`.
1130 pruebas, 3904 aserciones.

## [2.17.36] — 2026-12-06

### Corregido

- **El panel puede confirmar un cobro en mano (#164).** La casilla «pagado» se guardaba y después se
  llamaba a `confirmar()` **sin** ella, así que en una actividad de pago el mostrador se veía
  rechazado por algo que acababa de cobrar, mientras la REST sí lo permitía. Ahora se pasa
  `$pago_verificado = ( '1' === $pagado )`: con la casilla marcada se confirma, sin ella se rechaza.
- **Y un rechazo ya no deja la inscripción marcada como cobrada.** `pagado` se escribía antes de
  confirmar; si la confirmación fallaba, quedaba pagada y sin plaza —el mismo caso de #159, pero
  desde el panel—. Ahora se escribe al final, solo si la operación salió bien.

### Pruebas

2 casos nuevos: confirmar con cobro marcado en actividad de pago, y confirmar sin cobro (se rechaza y
no toca `pagado`). 1124 pruebas, 3894 aserciones.

## [2.17.35] — 2026-12-06

### Corregido

- **La API pública deja de enseñar la trastienda de la actividad (#165).** `fmt_activity()` devolvía
  `array( … ) + $meta`, y la meta de una actividad incluye los **IDs de sus responsables**, el modo
  de DNI y los ajustes de recordatorios y de Google. Ahora hay una lista blanca
  (`CAMPOS_PUBLICOS`): fechas, horas, plazas, precios, ubicación y si requiere pago. Una clave nueva
  ya no se publica por olvido.
- **Un borrador no se sirve por ID.** `get_activity()` no miraba el estado: cualquier ID devolvía
  título y extracto. Ahora exige `publish` o permiso de lectura, y responde `404` —no `403`— para no
  confirmar que ese ID está ocupado.

El listado (`/actividades`) ya filtraba por `publish`; el agujero estaba en el acceso por ID.

### Pruebas

3 casos nuevos: la respuesta no lleva responsables ni ajustes internos, no aparece ningún ID de
usuario en el JSON, y un borrador responde `not_found`. 1122 pruebas, 3888 aserciones.

## [2.17.34] — 2026-12-06

### Corregido

- **El AJAX de evaluación exige lo mismo que el formulario (#166).** Las condiciones vivían solo en
  el shortcode; el manejador AJAX solo miraba que hubiera sesión y que la actividad hubiera
  terminado. Un suscriptor que no había asistido podía meter evaluaciones en cualquier actividad
  pasada y contaminar los informes. Ahora ambos caminos comparten `puede_evaluar()`: administración
  o `convoca_manage_evaluations`, monitor o responsable de la actividad, o voluntariado aprobado
  **con la asistencia marcada**.
- **El cerrojo del formulario es atómico.** Era `get_transient` + `set_transient`, que no lo es: dos
  envíos simultáneos pasaban los dos y se guardaban dos evaluaciones. Ahora `Utils::acquire_lock`,
  liberado en todas las salidas (validación, error al guardar y éxito).

### Pruebas

7 casos nuevos sobre `puede_evaluar`: sin sesión, suscriptor sin asistencia, voluntario sin
asistencia marcada, voluntario con asistencia, responsable, quien gestiona evaluaciones y actividad
inexistente. 1119 pruebas, 3875 aserciones.

## [2.17.33] — 2026-12-06

### Corregido

- **El check-in directo ya no escribe con un GET (#162).** El enlace del QR es una URL
  (`/checkin/<token>/`) y marcaba la asistencia con solo visitarla: quien conocía su propio token
  podía poner un `<img src="…/checkin/<token>/">` en un correo, y si un monitor abría ese correo con
  la sesión del sitio abierta, la asistencia quedaba registrada sin que nadie hubiera ido.
  Ahora el GET enseña una confirmación con el nombre del participante y el POST con nonce —ligado a
  esa inscripción— es el que marca. El escáner (AJAX) no cambia.

### Pruebas

5 casos nuevos: GET sin marcar, POST sin nonce, POST con nonce caducado, POST válido, y que la
confirmación lleva el formulario con el nonce de esa inscripción. 1112 pruebas, 3868 aserciones.

## [2.17.32] — 2026-12-06

### Corregido

- **El QR deja de fallar en silencio (#170).** `chillerlan/php-qrcode` estaba en `require-dev`, así
  que un paquete construido con `--no-dev` se quedaba sin librería: los correos salían sin código y
  el `catch` devolvía `false` sin una línea en el registro. Ahora la librería es de producción y el
  fallo se registra con `Logger::error` (`Enroll/QR`).
- **Los botones de Google Photos vuelven a funcionar (#169).** El JS pedía
  `convoca_enroll_google_photos_create` / `_share` y el PHP registraba `convoca_google_photos_*`.
  Respondían `0` y no hacían nada. Unificados en el nombre registrado.
- **El formulario de inscripción del panel tampoco funcionaba.** Mismo desajuste, encontrado al
  ampliar la prueba: publicaba `convoca_enroll_admin_inscribir` y el handler estaba en
  `convoca_admin_inscribir`. Es la vía por la que el mostrador da de alta a alguien.

### Pruebas

- `AjaxAccionesTest` ahora mira **también el JS escrito en línea dentro de un PHP** (bloques
  `<script>`), no solo los ficheros `.js`. Es lo que dejaba pasar los dos desajustes: el metabox y el
  formulario del panel publican desde un `<script>` dentro de un PHP.
- `QrRegistroTest`: un fallo al pintar el QR queda en el registro, y la librería no puede volver a
  `require-dev`.

1107 pruebas, 3859 aserciones.

## [2.17.31] — 2026-12-06

### Corregido

- **Un doble clic ya no descuenta dos plazas (#158).** `confirmar()` toma un cerrojo por inscripción
  (`enroll_confirmar_<id>`, 15 s). Dos lecturas simultáneas de `pendiente` ya no pasan las dos.
- **Un pago que no se puede confirmar no queda como aplicado (#159).** `_convoca_pago_aplicado_id` se
  escribía **antes** de confirmar. Si la confirmación fallaba, el reintento veía `aplicado === pago`
  y no lo volvía a intentar: inscripción pagada, sin plaza y sin revisar. Ahora la marca se escribe
  solo cuando `confirmar()` devuelve `true`; en el fallo queda `needs_manual_review` y el reintento
  puede volver a intentarlo. `_convoca_pagado` sí se escribe antes: el dinero está cobrado aunque no
  haya plaza.
- **Las transacciones ya no se pisan (#160).** MySQL no anida: un `START TRANSACTION` dentro de otra
  confirma la de fuera y se pierde el `ROLLBACK`. El libro de horas abría la suya, así que confirmar
  desde un check-in dejaba la transacción exterior cerrada sin que nadie lo supiera. Ahora hay un
  contador de niveles (`abrir_transaccion`/`cerrar_transaccion`) y solo el último cierra de verdad.
- **La ficha de la actividad ya no enseña plazas viejas (#168).** El aforo se mueve con `UPDATE`
  directo sobre `postmeta` (atómico, condición en el `WHERE`), así que WordPress no invalidaba su
  caché. Se limpia con `CPT_Actividad::invalidar_aforo()`.

### Pruebas

11 casos nuevos: 5 de transacciones anidadas (incluido que un cierre de más no manda SQL), 3 de la
caché del aforo y 3 del pago que no se puede aplicar. Total 1105 pruebas, 3851 aserciones.

## [2.17.30] — 2026-11-27

### Corregido

- **Los recordatorios de 7 días y 24 h ya no se pierden (#99).** El de 7 días cubre dos días
  completos con cron diario; el de 24 h pasa a cron horario. El marcado por inscripción evita
  duplicados si el cron se retrasa.

## [2.17.29] — 2026-11-27

### Corregido

- **Los recordatorios de evaluación vuelven a salir (#100).** El alta guarda `_convoca_user_id`
  resolviéndolo por correo; el cron encola y el formulario autoriza a quien participó.

## [2.17.28] — 2026-11-27

### Corregido

- **La inscripción nueva se vincula con la ficha del socio (#101).** El vínculo se resuelve después de
  escribir las metas, con el correo explícito; las cancelaciones tardías se acumulan en la ficha.

## [2.17.27] — 2026-11-27

### Corregido

- **La caducidad libera la plaza real (#102).** Cierra `pendiente` y `pendiente_pago` pasando por
  `Estados::cambiar`, así que el aforo se ajusta una sola vez y se promueve la lista de espera.

## [2.17.26] — 2026-11-27

### Corregido

- **Reconectar una red social ya no duplica la cuenta (#103).** `UNIQUE(network, account_id)`, upsert
  que conserva el id, `label` siempre presente y fallo de persistencia mostrado como error.

## [2.17.25] — 2026-11-27

### Corregido

- **El check-in directo y la cola offline exigen responsabilidad sobre la actividad (#104).** No basta
  con ser personal; la persona debe poder gestionar esa actividad.

## [2.17.24] — 2026-11-27

### Corregido

- **Los cambios manuales de estado ajustan el aforo (#105).** Una única transición calcula el delta:
  liberar al salir de un estado que ocupa, descontar al entrar, error si no hay plazas.
- **`hay_aforo()` cuenta `confirmada` y `pendiente_pago`**, igual que el motor.

## [2.17.23] — 2026-11-27

### Corregido

- **Una promoción en actividad de pago tiene forma de pagar (#106).** Si hay gateway se crea un solo
  pago y el correo/panel llevan el enlace; sin gateway, el correo indica el canal manual y el plazo.
- **La caducidad también cierra `pendiente_pago`** y devuelve la plaza a la lista sin intervención.

## [2.17.22] — 2026-11-27

### Corregido

- **Google Business Profile ya no elige la primera cuenta y ficha (#107).** Se recorren cuentas y
  páginas; si hay varias, se pide elegir y se fija con los filtros `convoca_enroll_gbp_account` y
  `convoca_enroll_gbp_location`.

## [2.17.21] — 2026-11-27

### Corregido

- **El healthcheck social reconoce `google` y comprueba de verdad (#108).** Las cuentas inactivas se
  consultan aparte para el aviso y `get_token()` ya no las oculta, así que se pueden reconectar.

## [2.17.20] — 2026-11-27

### Corregido

- **El alta manual como «Socio/a» se guarda como socio (#109).** El formulario envía `alta_admin` y el
  tipo elegido; el motor conserva `es_socio=1` y `tipo_inscripcion=socio`. Invitado sigue en 0.

## [2.17.19] — 2026-11-27

### Corregido

- **Los códigos de reserva usan la tabla como garantía real (#110).** `generar_codigo()` inserta en
  `convoca_reservation_codes` y reintenta si la clave primaria choca; al crear la inscripción se
  vincula la fila al `post_id`.

## [2.17.18] — 2026-11-27

### Corregido

- **Ampliar plazas promueve la lista de espera (#114).** Las plazas nuevas se cubren con el mismo
  criterio de prioridad y el cupo queda descontado; solo las sobrantes quedan libres.

## [2.17.17] — 2026-11-27

### Corregido

- **El mantenimiento reconcilia `plazas_disponibles`, no el contador retirado (#115).** Calcula
  `totales − inscripciones que ocupan` y repara la diferencia bajo cerrojo.

## [2.17.16] — 2026-11-27

### Corregido

- **El bloqueo de publicación en GBP se libera siempre (#119).** También en simulación, sin token y
  con error de red; la clave incluye la ficha, así que dos cuentas con el mismo texto no se bloquean.

## [2.17.15] — 2026-11-27

### Corregido

- **La cola de correo respeta el límite con object cache persistente (#120).** El contador horario se
  lee y se escribe con `get_transient()`/`set_transient()`, sin SQL que se salte la caché.
- **Los reintentos ya no se adelantan (#120).** `next_retry_at` se guarda y se compara en UTC.

## [2.17.14] — 2026-11-27

### Corregido

- **El panel de reservas no ofrece cancelar fuera de plazo (#121).** Calcula la misma ventana que el
  motor; si no se puede, el botón queda deshabilitado con el motivo.

## [2.17.13] — 2026-11-27

### Corregido

- **La PWA de check-in es PRO de verdad (#123).** `Checkin_PWA::init()` no engancha nada sin licencia,
  igual que dice el aviso de la pantalla; con licencia se activa.

## [2.17.12] — 2026-11-27

### Corregido

- **La lista de check-in no ofrece acciones imposibles (#122).** Solo las inscripciones confirmadas
  son accionables; lista de espera y pago pendiente se muestran deshabilitadas con su motivo.

## [2.17.11] — 2026-11-27

### Corregido

- **La copia de correos al administrador es opcional (#124).** Desactivada por defecto; activarla en
  Ajustes → General evita que cada inscripción llene la cola con un duplicado.

## [2.17.10] — 2026-11-27

### Corregido

- **El enlace de check-in ya no lleva una firma muerta (#118).** Se retira `h`/`verify()`: el token
  identifica la inscripción y el check-in directo exige personal. Los QR antiguos siguen funcionando.

## [2.17.9] — 2026-11-27

### Corregido

- **El publicador antiguo de Google usa Local Posts (#112).** Apunta a `mybusiness.googleapis.com/v4` con el
  `location_id` completo; sin ubicación no llama a la red. Antes usaba la API de métricas y el id de cuenta.
- **El check-in enlaza la ficha con la clave canónica (#117).** Lee `_convoca_member_id`, no
  `_convoca_miembro_id`, así el enlace «Ficha de socio» aparece.

## [2.17.8] — 2026-11-27

### Corregido

- **Guardar una actividad no reabre sus plazas (#111).** Un campo que el formulario no emite ya no se
  escribe como vacío, y el aforo disponible `0` no se confunde con «sin estrenar» al autoasignar el total.

## [2.17.7] — 2026-11-27

### Corregido

- **Un borrador no admite inscripciones (#116).** `Motor_Inscripcion::inscribir()` exige `publish`; antes un
  POST directo con el id de un borrador creaba inscripción, enviaba correos y consumía cupo.
- **Actividad de pago con importe 0 se trata como gratuita (#113).** El formulario fuerza `confirmada` en vez
  de dejar la inscripción atascada en `pendiente_pago` sin pasarela.

## [2.17.6] — 2026-11-27

### Corregido

- **La lista de espera ya no se cobra (#96).** El formulario crea el pago solo si el motor devolvió
  `pendiente_pago`; una actividad llena deja la inscripción en espera, sin pasarela y con su aviso.
- **Una plaza de pago no se regala al promoverla (#97).** `confirmar()` exige cobro verificado también para
  `lista_espera` cuando la actividad requiere pago.
- **Dos cancelaciones simultáneas no promueven a dos personas (#98).** La cancelación toma un cerrojo por
  inscripción y lo libera en todos los caminos.
- **GBP acepta el nombre real de Business Information (#95).** Si Google devuelve `locations/{id}`, se compone
  con la cuenta antes de validar y publicar.

## [2.17.5] — 2026-11-26

### Corregido

- **La columna `location_id` no se creaba en instalaciones existentes.** `dbDelta` no la añadió en los
  tres sitios aunque el esquema 1.1.0 estaba desplegado. Ahora, después de `dbDelta`, se comprueba y se
  añade con `ALTER TABLE` si falta.

## [2.17.4] — 2026-11-26

### Corregido

- **Google Business Profile publicaba contra la API equivocada (#92).** `GBP_Provider::publish()` mandaba el
  Local Post a `businessprofileperformance.googleapis.com`, que solo sirve métricas y no tiene
  `localPosts`: cualquier publicación habría fallado. Ahora usa `mybusiness.googleapis.com/v4`.
- **La ubicación era el `account_id`.** Se guardaba el id de la cuenta en el campo de la ficha y la ruta
  quedaba mal. Al conectar Google se resuelven las cuentas y ubicaciones y se guarda el `name` completo
  (`accounts/{cuenta}/locations/{ficha}`) en la nueva columna `location_id` (esquema 1.1.0). Publicar sin
  una ubicación válida devuelve error de configuración y no llama a la red.
- **La prueba de conexión ya usa el endpoint de publicar.** Antes comprobaba otro host y podía decir
  «Conexión OK» con la publicación rota; ahora consulta los `localPosts` de la ubicación guardada y, si
  falta, lo dice como error de configuración.

## [2.17.3] — 2026-11-11

### Corregido

- **La inscripción no se bloquea si el DNS global no responde**
- Se valida contra un dominio de control y se degrada a comprobación sintáctica; el botón se restaura con try/finally.

## [2.17.2] — 2026-11-09

### Seguridad

- El PDF de compromiso y el formulario de inscripción leen el DNI por `Datos_Socio`, que descifra y
  audita. Si Members no está actualizado, mantienen la lectura antigua como reserva.
- Las notas internas de la ficha se leen descifradas cuando Members está disponible.

## [2.17.1] — 2026-11-09

### Corregido

- **#87 — un solo sistema de recordatorios por actividad.** Una actividad con
  `_convoca_reminder_hours` propio usa solo el recordatorio configurable; sin él, solo los tres crons
  fijos y sus flags. Así una actividad con los avisos apagados no recibe nada por el otro camino, y
  ya no salen dos «es mañana» con media hora de diferencia.
- Marcador común `_convoca_ultimo_recordatorio_enviado` por inscripción y plantilla: si un camino ya
  encoló ese aviso, el otro no lo repite.
- El configurable ya no inventa 24 h cuando la actividad no configura horas: sin horas, no dispara.
- Las fechas del recordatorio configurable se formatean con `Fechas::instante()` (zona del sitio).

## [2.17.0] — 2026-11-09

### Corregido

- **#76 — el enlace del correo ya no hace check-in.** La ruta `/checkin/<token>/` es solo del
  personal: la firma `h` identificaba la inscripción, pero autorizaba a cualquiera a marcarse la
  asistencia sin sesión. El correo deja de ofrecerlo y dice cómo resolverlo sin enlace.
- **#78 — ventana de check-in configurable.** Por defecto desde 2 h antes del inicio hasta 2 h
  después del fin; fuera de ahí responde 409 con el motivo. La ventana se aplica en las tres rutas.
- **#79 — el segundo escaneo se distingue.** Responde «ya se había escaneado a las HH:MM» y deja
  rastro en el log, en vez de «Asistencia confirmada» otra vez.
- **#81 — el check-in manual de la lista pasa por la misma puerta.** Rechaza inscripciones no
  vigentes, sella `checkin_hora` y `checkin_by`, y solo desmarcar es libre (es una corrección).
- **#77 — cancelar retira la asistencia.** `asistencia` vuelve a `no_registrada`, se borran hora y
  usuario, y el informe, las horas de voluntariado y las evaluaciones filtran por estado vigente.
- **#80 — el escáner por cámara funciona.** La plantilla llama a `wp_footer()` y la librería va en
  cabecera; se añade entrada manual de código o enlace, se vacían los datos de ejemplo y el token
  se extrae de la URL del QR (antes se enviaba la URL entera y no encontraba la inscripción).
- **#82 — cola offline del check-in.** Esquema IndexedDB v2 con creación del almacén en las dos
  puntas, bases ya creadas se arreglan al abrir, `try/catch` en el sondeo y volcado alternativo
  cuando no hay Background Sync.
- **#75 — el QR del correo viaja incrustado.** Adjunto inline con `Content-ID` (`cid:`) en vez de
  una URL a `uploads`: se ve sin pulsar «Mostrar imágenes» y no se rompe si se limpia uploads.
- **#83 — el informe de ocupación abre en próximas actividades** (hoy a +6 meses), con atajos
  Próximas / Este mes / Mes anterior / Todas y un vacío que dice el rango aplicado.
- **#84 — capacidades coherentes.** Menú operativo con `manage_inscripciones`, check-in con
  `convoca_manage_checkin`, logs con `manage_convoca_logs`; la migración 1.7.0 concede la capacidad
  de check-in a `shop_manager` y `voluntario_aprobado`.
- **#85 — antiduplicado de correo atómico.** `INSERT IGNORE` sobre la clave única de `wp_options`
  en vez de un UPSERT sobre `wp_postmeta` que nunca se disparaba; el marcador de horas usa
  `add_post_meta( …, true )`.
- **#86 — fechas con la zona del sitio.** `Fechas::instante()` traduce la fecha local guardada con
  `wp_timezone()`; apertura, recordatorios, cancelación, evaluaciones y check-in dejan de ir una
  hora desplazados en invierno y dos en verano.

### Añadido

- Ajustes → General: horas de check-in antes del inicio y después del fin.
- `Checkin` como puerta única del registro de asistencia (estado, ventana, hora, usuario y repetido).

## [2.16.1] — 2026-11-08

### Corregido

- **catálogo inglés completo**: 45 entradas estaban marcadas `fuzzy` con traducciones de **otra cadena**
  («Actividad guardada» → «Activity evaluated», «Ficha de socio» → «Start Date & Time», «Edad del
  participante» → «Participant group»…) y 28 sin traducir. Las 73 revisadas y traducidas: **697/697**,
  sin `fuzzy`. `msgfmt -c` sin avisos y `.mo` recompilado.

## [2.16.0] — 2026-11-08

### Añadido

- **#74 — las inscripciones pendientes caducan y devuelven la plaza.** `Caducidad` cierra cada hora las
  que llevan más de su plazo sin confirmar: pasan a `expirada`, se anota en `convoca_logs` y en el registro
  de intentos, y el contador de la actividad baja uno. Plazo por defecto **48 h**, configurable por
  actividad (`_convoca_caducidad_horas`) o global (`convoca_enroll_settings['caducidad_pendiente_horas']`);
  `0` lo desactiva. Nuevo estado `expirada`.

### Cambiado

- **`Estados::ocupan_plaza()` ya no incluye `pendiente`**: solo `confirmada` y `pendiente_pago`. Una
  inscripción sin confirmar no reserva plaza, y si nadie la confirma la caducidad la cierra.

Requiere `convoca-core` 2.5.0 (registro de intentos) — si falta, la caducidad funciona igual.

4 pruebas nuevas en `CaducidadTest`; actualizada la de ampliación de plazas al criterio nuevo.

## [2.15.1] — 2026-11-08

### Corregido

- **los campos anti-bot se habían insertado dentro de la etiqueta `<form>`**, rompiendo el atributo
  `class` y sin llegar a pintarse. Ahora van dentro del formulario, como primer contenido. Detectado al
  verificar #73 en la demo: el formulario salía sin `convoca_web` ni `convoca_t`.

## [2.15.0] — 2026-11-08

### Añadido

- **#72 — cada intento de inscripción queda registrado**, también los rechazados: aceptado (con el id de
  la inscripción), validación (con el motivo), duplicado, bloqueado y bot. Tabla `convoca_intentos` del
  core, con correo e IP **hasheados**.
- **#73 — barrera anti-bot en el formulario**: honeypot y sello de tiempo del core (`Anti_Bot`), antes de
  validar; un bot recibe un error genérico. Si llega sin sello no se bloquea, pero se anota `sin_sello`.

Requiere `convoca-core` 2.5.0 o superior.

## [2.14.2] — 2026-11-08

### Cambiado

- **el adjunto de la invitación se añade con un método propio** (`Email_Queue::adjuntar_invitacion()`), para
  poder probarlo sin mandar correo: se comprueba el subtipo `text/calendar; method=REQUEST`, la
  codificación y que el que no existe se ignora. Sin cambios de comportamiento.

## [2.14.1] — 2026-11-08

### Corregido

- **la invitación salía con `DTSTART;TZID=+00:00`**, que no es un identificador de zona válido: los
  clientes no podían interpretar la hora. Cuando `wp_timezone_string()` devuelve un desplazamiento en vez
  de un nombre de zona, la fecha va en UTC con la `Z`. Detectado en la demo al verificar el issue #57, no
  en las pruebas: el banco devolvía `Europe/Madrid` y la demo devuelve `+00:00`.

6 pruebas en `InvitacionCalendarioTest`.

## [2.14.0] — 2026-11-08

### Añadido

- **la confirmación de plaza lleva una invitación de calendario de verdad** (#57). El `.ics` que se
  adjuntaba era un evento para descargar: sin `METHOD:REQUEST`, sin `ORGANIZER` y sin `ATTENDEE`, así que
  Gmail no ofrecía «añadir al calendario». Ahora se genera una invitación iTIP con `UID` estable,
  `SEQUENCE`, `STATUS:CONFIRMED`, organizador (el correo de administración del sitio) y asistente (quien
  se inscribe, con `PARTSTAT=NEEDS-ACTION` y `RSVP=TRUE`).

### Corregido

- **el correo manda el `.ics` como `text/calendar; method=REQUEST`**, no como adjunto cualquiera: se
  añade en `phpmailer_init` con su subtipo y se retira el gancho al terminar, para que no se pegue al
  correo siguiente.
- **el texto de la invitación se escapa y se pliega según el RFC 5545**: comas, puntos y coma y saltos de
  línea; líneas de 75 octetos sin partir un acento por la mitad.

5 pruebas nuevas en `InvitacionCalendarioTest`.

## [2.13.5] — 2026-11-08

### Corregido

- **la etiqueta del nombre no habla de «adulto responsable» si la actividad no tiene menores** (#70):
  `Utils::etiqueta_nombre()` decide entre «Nombre completo del adulto responsable *» y «Nombre completo *»
  según `permitir_menores`. Dos pruebas, una por caso.
- **los textos del formulario pasan por el catálogo** (#71): los treinta literales que estaban escritos a mano
  (etiquetas, marcadores, avisos, bloque de éxito, `aria-label`) usan `esc_html__()`/`esc_attr__()` con el
  dominio `convoca-enroll`. El `.pot` sube de 633 a 698 cadenas.

### Añadido

- **catálogo en inglés al día**: 37 cadenas nuevas traducidas y `.mo` recompilado (615/615).

### Pruebas

- Guardián `PlantillaI18nTest`: lee todas las plantillas, quita PHP y etiquetas, y falla si queda texto visible
  que no venga de una llamada de traducción. 992 pruebas en verde.

## [2.13.4] — 2026-11-08

### Corregido

- **el enlace de privacidad usa la página de WordPress** (#69): `get_privacy_policy_url()` en vez de
  `/politica-de-privacidad/` escrito a mano.
- **el panel de reservas por defecto es la página real**: `Email_Automation::panel_url()` en vez de
  `home_url( '/panel-de-reservas/' )` en el ajuste.
- **fuera la paleta de un cliente del PHP**: el semáforo de ocupación y los distintivos de actividad
  externa pasan a los colores del sistema (`#b32d2e`, `#996800`, `#00a32a`).

`/checkin/` no es una página: es una ruta del plugin (`add_rewrite_rule`), así que no se toca.

Prueba nueva: el PHP de las pantallas no puede llevar un color de la paleta de un cliente.

## [2.13.3] — 2026-11-08

### Cambiado

- **el CSS deja de depender de la paleta del tema**: Panel, evaluación, administración y hoja pública usan tokens neutros en vez de **22 presets**; los colores de un cliente ya no están. La tarjeta conserva sus valores y su prueba de contraste. Los plugins usan tokens `--conv-*` con valor
  neutro y el tema de Convoca los rellena con su paleta, así que su aspecto no cambia. Prueba nueva
  (`CssTokensTest`) que falla si vuelven los presets o un color de cliente.

## [2.13.2] — 2026-11-08

### Corregido

- **sin página de panel, el correo no inventa una ruta** (#66): el último recurso era
  `home_url( '/panel-reservas/' )`, que en un sitio que llama a esa página de otra forma da 404 justo
  cuando el usuario va a gestionar su inscripción. Ahora enlaza la ficha de la actividad. La lógica sale
  a `Email_Automation::panel_url()`, que se puede probar.
- **todas las llamadas de red llevan timeout** (#67): las 8 que no lo tenían (flujo OAuth de Meta y Google,
  refresco de token de Google, descubrimiento de Instagram y el envío de webhooks) pasan a 15 s. Un extremo
  lento ya no se queda con la petición que lo dispara.
- **la simulación no escribe el payload en el log** (#68): los proveedores social y de Google volcaban el
  texto, los enlaces y las imágenes en `debug.log`. Pasa al logger del core, con el identificador de la
  operación y sin datos.

Cuatro pruebas nuevas: el enlace sin panel, el enlace con panel, la guarda de `timeout` en las llamadas y
la de que la simulación no registra el payload.

## [2.13.1] — 2026-11-08

### Cambiado

- El diagnóstico de páginas se divide en tres comprobaciones (plugins, páginas, check-in) para no
  engordar `get_system_checks()`. Sin cambios de comportamiento; deja el ratchet de PHPMD por debajo de
  la línea base (201 ≤ 204).

## [2.13.0] — 2026-11-08

Tanda de siete issues (#58–#64).

### Corregido

- **#58 · La tarjeta del formulario es legible.** El título salía en la tinta del tema sobre el granate:
  el tema ganaba por especificidad y el color dependía de presets que ese tema no define. Ahora el
  componente usa variables propias (`--conv-card-bg-start`, `--conv-card-bg-end`, `--conv-card-fg`,
  `--conv-accent`) con fallback neutro y selectores con especificidad de componente; el sitio puede
  sobrescribirlas. Con prueba de contraste AA de los textos contra el fondo.
- **#59 · El aviso de socio lo escribe el servidor.** Fuera la ruta fija `/acceder/` (404 en un sitio real), el
  «Trasgu» a pelo y la «aportación reducida» en actividades gratuitas: textos al catálogo, URLs de
  `wp_login_url()`/`wp_logout_url()`, etiqueta desde `get_aportacion_label()`, y el aviso cambia (o
  desaparece la parte de tarifas) si la actividad es gratuita. El JS ya no fuerza `socio_dia` en
  gratuitas.
- **#60 · Las dos opciones muertas se leen.** «Plazas por defecto» rellena las plazas al crear una
  actividad y «URL Uso de Imágenes» se enlaza en el bloque de normas.
- **#61 · El editor propio expone el CPT entero.** Añadidos precio de socio de día, horas,
  recordatorios (7 d, 1 d, 1 h, X horas, post-evento), Google (álbum y calendario), funciones y
  obligaciones; las plazas disponibles se muestran calculadas. Todo se guarda.
- **#62 · Los cron se aseguran en cada carga.** El recordatorio «X horas antes» no se enviaba en sitios
  ya activos porque su evento solo se programaba en la activación. Ahora `Cronograma::asegurar()` los
  programa en `init` si faltan (idempotente), y la encuesta solo si está activa.
- **#63 · «Estado» distingue «roto» de «sin configurar».** Una página opcional ausente es un aviso, no
  un error crítico; se detecta si el sitio ya resuelve el listado con el bloque de inscripción. El
  resumen del panel dice cuántos errores y cuántos avisos hay (convoca-core 2.4.5).
- **#64 · El DNI es configurable.** Ajuste global (obligatorio / opcional / no pedirlo) y por actividad
  (con «heredar»); si no se pide, el motor no lo guarda; si se pide y se rellena, se sigue validando y
  evitando duplicados.

### Pruebas

- 18 nuevas: cronograma (5), editor y ajustes (5), formulario/tarjeta/DNI (8). Suite: 982 pruebas,
  3425 aserciones.

## [2.12.0] — 2026-11-08

### Corregido

- **La sesión del socio ya no pisa los datos de un acompañante.** Antes, con la sesión abierta, toda
  inscripción se atribuía al socio —nombre, correo, teléfono y DNI de su ficha— y el tipo se forzaba a
  «socio»: quien apuntaba a un acompañante adulto lo registraba a su nombre y le cobraba/atribuía la
  plaza a quien no iba. Ahora, si el correo o el nombre del formulario no son los de la ficha, mandan
  los del formulario y la tarifa es la de socio de día (o invitado, si la actividad es gratuita). La
  misma regla en el motor y en el formulario, para que el importe y el tipo guardado no se separen.
- **Se cierra la prueba pendiente de #17**: la suite queda sin `incomplete`. El caso se cubre con dos
  pruebas de comportamiento (acompañante adulto y socio inscribiéndose a sí mismo), no con una guarda
  de fuente.

### Pruebas

- 2 nuevas de comportamiento; la suite pasa de 963 a 964 pruebas y de 1 incomplete a 0.

## [2.11.0] — 2026-11-08

### Corregido

- **Una plantilla guardada ya no puede tapar un marcador imprescindible.** Si el cuerpo guardado no
  tiene `{qr_code}` o `{url_checkin}` y el de serie sí, se le añade ese párrafo; el texto del usuario
  se respeta entero y va primero. Antes, 11 plantillas guardadas desde septiembre prometían el QR y
  ninguna lo pintaba: `maybe_migrate()` solo traducía marcadores viejos escritos como URL.
- **La plantilla de serie de plaza confirmada pinta el QR de verdad**: imagen con `{qr_code}` y, por
  si el cliente no la muestra, enlace con `{url_checkin}`. Antes solo decía «Adjuntamos tu código QR».
- **Un solo `.ics` por correo**: si ya hay un `.ics` entre los adjuntos, no se añade el segundo. Se
  puede apagar con el filtro `convoca_enroll_adjuntar_ics` y dejar solo el enlace del cuerpo.
- **Migración de plantillas 2026-11-08**: al actualizar, completa los marcadores que falten en lo
  guardado. Idempotente.

### Pruebas

- 8 nuevas: fusión del marcador que falta, no duplicar el que ya está, conservar lo que solo está en
  la guardada, la plantilla de serie pinta el QR, la promesa obliga al marcador, y el `.ics` único
  (con el caso de que ya venga uno y con el filtro que lo apaga).

## [2.10.0] — 2026-11-08

Decisiones de producto acordadas tras el cierre de #56.

### Cambiado

- **Solo `confirmada` acredita plaza.** `pendiente` deja de contar para recordatorios, QR, check-in,
  álbum y encuesta: una inscripción pendiente no ha sido validada y no debe acreditar asistencia.
- **Se retira el estado fantasma `pagada`** de las listas, etiquetas y comprobaciones. La migración
  1.6.0 pasa a `confirmada` cualquier fila histórica con ese valor (idempotente).
- **En actividades gratuitas, una visita anónima se guarda como `invitado`**, no como `socio_dia`, para
  que las estadísticas de socios no la mezclen. En actividades de pago sigue siendo `socio_dia`, que es
  la tarifa que paga.
- **Actividad sin fecha**: la ficha muestra «Sin fecha confirmada» y el cron no manda recordatorios
  (ya no podía: sin fecha no hay cuenta atrás; ahora hay prueba que lo fija).

### Sin cambios

- La lista de espera sigue **sin tope**, por decisión de producto.

### Pruebas

- 4 nuevas: tabla de estados (solo `confirmada`), migración de `pagada`, `reminder_due('')` falso e
  `invitado` en gratuitas (con su pareja `socio_dia` en actividades de pago).

## [2.9.1] — 2026-11-08

### Corregido

- **La confirmación manual desde el panel sigue funcionando.** Al exigir prueba de cobro en
  `confirmar()`, el panel se quedaba sin poder confirmar una inscripción en `pendiente_pago`: quien
  gestiona la actividad confirma a mano precisamente porque ha visto la transferencia. Ese permiso es
  la prueba, así que la ruta del panel pasa `$pago_verificado = true`; la ruta pública no.

## [2.9.0] — 2026-11-08

### Corregido

- **Una actividad gratuita con plaza ya no nace «pendiente de validación».** La inscripción queda
  `confirmada` desde el primer momento: el correo es el de plaza confirmada, con QR y enlace de
  check-in, y salen los recordatorios. Antes nacía `pendiente`, nadie la confirmaba nunca y todo lo que
  filtraba por `confirmada` la ignoraba.
- **Una sola regla de estados** (`Estados::vigentes()`): recordatorios, QR, check-in, álbum y encuesta
  usaban el literal `confirmada` cada uno por su cuenta. Ahora `pendiente` cuenta (son las
  inscripciones antiguas, que sí tenían plaza) y `pendiente_pago` no (sin cobro no hay plaza).
- **La promoción de la lista de espera va al estado que toca**: `confirmada` en actividad gratuita,
  `pendiente_pago` si hay que pagar. Antes siempre caía a `pendiente`, otra vez al limbo.
- **El aviso de promoción sale después del COMMIT**, no dentro de la transacción: si el COMMIT fallaba,
  el socio ya había recibido el aviso de una plaza que no existía.
- **`confirmar()` ya no confirma una inscripción impagada** sin prueba de cobro: el cobro pasa
  `$pago_verificado`; el panel y la API reciben un error claro.
- **El contador de plazas usa el prefijo del CPT de actividad**, no el de inscripción (hoy coinciden por
  casualidad; mañana no).
- **`$meta_actividad` siempre está definida** (con estado forzado, PHP 8 avisaba de variable sin
  definir).
- **El contador que ve el visitante se relee tras descontar la plaza**: la meta cacheada seguía con el
  valor viejo y la página decía «12/12» justo después de inscribirse.
- **El límite de reservas es por actividad**, no por toda la instalación.
- **Hook de asistencia duplicado** eliminado: se disparaba dos veces en la misma llamada.

### Pruebas

- 7 nuevas: los cuatro caminos (gratuita con plaza, con pago, sin plaza, espera), la tabla de estados
  vigentes, la plantilla de correo que toca a cada uno, la promoción en actividad de pago y una guarda
  que impide volver a filtrar por el literal `confirmada`.

## [2.8.0] — 2026-11-04

### Añadido

- **Los ganchos heredados se declaran en una opción, no en un mu-plugin del sitio.** El migrador lee
  `convoca_enroll_ganchos_heredados` (opción) **y** el filtro de siempre, y deduplica; los nombres que no
  pueden existir en WordPress se descartan. El filtro se mantiene para no romper a quien ya lo usaba.
- **`wp bde ganchos list|add|remove|clear`**: el sitio carga sus nombres sin tocar código.

### Corregido (pruebas)

- Dos pruebas dependían de la hora y fallaban al pasar la medianoche: una comparaba con `gmdate` lo que
  el producto resuelve con `wp_date`, y la otra mezclaba `current_time` y `gmdate` para «hoy» y «mañana».

## [2.7.72] — 2026-11-02

### Cambiado

- **`chillerlan/php-qrcode` deja de viajar en este plugin**: la sirve Core (2.3.55)
  desde su propio autoloader. El QR se sigue generando igual (la llamada no cambia);
  se evita llevar la misma librería de 548 KB tres veces en el mismo sitio.
  Queda en `require-dev` para que PHPStan y las pruebas la resuelvan, y el empaquetado
  (`composer install --no-dev`) no la incluye.

## [2.7.71] — 2026-11-01

### Corregido

- **requisito real de PHP**: la ficha declaraba 8.1 pero `eluceo/ical 2.17.0` exige `~8.4.0 || ~8.5.0` y `chillerlan/php-qrcode 6.0.1` exige `^8.2`.
  Se declara el suelo real (8.4) en cabecera, readme y composer. Comprobado
  con `composer why-not php 8.1`.

## [2.7.70] — 2026-11-01

### Cambiado

- **los arreglos de la PWA y el textdomain, publicados**

## [2.7.69] — 2026-10-26

### Cambiado

- **el guardado de la actividad, el checkin y los precios**
- El guardado de la actividad lee los nombres que emite el formulario.
- El checkin distingue un escaneo repetido de uno nuevo.
- Los precios de la actividad salen formateados en el shortcode.
- El informe de monitores reconoce las acciones que se registran.
- El doble de get_posts resuelve meta_query.

## [2.7.68] — 2026-10-21

### Cambiado

- **La suite de integración ya no hereda de `WP_UnitTestCase`, y con eso el plugin entra en PHPUnit 10.5.**
  `wp-phpunit` llama a `PHPUnit\Util\Test::parseTestMethodAnnotations()` y a `getName()`, eliminados en
  PHPUnit 10 (WordPress sigue igual en trunk), así que subir de versión reventaba 29 de los 39 casos de
  integración con errores que parecían del código.
  Los casos extienden ahora `IntegrationTestCase`, propio: carga WordPress de verdad, pone un
  administrador de pruebas, aísla cada caso en una transacción (`START TRANSACTION`/`ROLLBACK`, como hacía
  la clase de WordPress) y ofrece `crear_actividad()`, que sustituye a `$this->factory->post->create()`.
  El bootstrap nuevo usa la biblioteca de pruebas de WordPress por `WP_TESTS_DIR` (no la copia del vendor)
  y ejecuta la activación del plugin, que es donde se crean sus tablas.
  Medido en el mismo entorno que el CI (WordPress real + MariaDB): **39 casos, 39 ejecutados, 0 saltados**,
  antes y después; unitarios **227**; cobertura 10,5 % sobre el suelo de 8,5 %.
  Se retiran `wp-phpunit/wp-phpunit` y `phpunit-unit.xml` (dos configuraciones para lo mismo), y el CI
  gana el guardián que ya tenía el núcleo: si el informe dice «WordPress no cargado» o se saltan todos los
  casos, el trabajo cae.

## [2.7.67] — 2026-10-21

### Cambiado

- **La identidad del socio se pregunta al núcleo, no a las clases de Members.** Cuatro sitios —el motor de
  inscripción, el formulario público y la API— llamaban a `\Convoca\Members\Member_Auth` con un
  `class_exists` delante y su camino de reserva detrás. Ahora usan `Core\Member_Identity`.
- **La prioridad de una inscripción sale de Enroll.** Eran treinta líneas dentro de un
  `class_exists( '\Convoca\Members\Process_Member' )` que resolvían la ficha y miraban la cuota; ahora se
  pregunta a `Member_Identity::prioridad_de_socio()`, que por defecto concede la prioridad (sin gestión de
  socios no hay cuota que verificar, que es lo que hacía el código de antes).

### Pruebas

- `IdentidadDelSocioTest` (3 casos) fija que Enroll no vuelve a nombrar las clases de nadie, que la
  identidad y la prioridad se preguntan al contrato y que ya no lee la cuota ni busca la ficha.

## [2.7.66] — 2026-10-21

### Cambiado

- **Enroll deja de administrar roles.** Creaba `monitor_actividad` (en la activación y en `init`) y
  mantenía **un segundo mapa de capacidades** para `administrator` y `monitor_actividad` que había que ir
  sincronizando a mano con el del núcleo. Ahora los roles y las capacidades los crea y los mantiene
  Convoca Core: el mapa se ha ido entero (92 líneas) y con él el riesgo de que las dos listas se
  separaran. Las tres capacidades que sólo estaban ahí (`manage_convoca_logs`, `manage_convoca_templates`,
  `manage_convoca_gateway`) se han movido al mapa del núcleo.
- **Quién acredita horas lo dice la puerta del libro.** El tracker tenía un `if/elseif`: si estaba
  Convoca Members preguntaba a su clase; si no, decidía por el rol `voluntario_aprobado`, un meta y la
  capacidad `gestionar_mis_turnos`. Las dos ramas se van: ahora los dos caminos (inscripción y
  responsables) preguntan a `Hour_Ledger::puede_acreditar_horas()`, que por defecto dice **no**. Así no se
  acreditan horas en sitios sin gestión de personas, y Enroll deja de nombrar una clase de Members.

### Pruebas

- `EnrollNoAdministraRolesTest` (3 casos) blinda las dos reglas sobre el fuente y cuenta las dos puertas
  (inscripción y responsables) para que ninguna se quede por la puerta de atrás. Probado en negativo: con
  un `add_role()` de vuelta, el test cae.

## [2.7.65] — 2026-10-21

### Cambiado

- **Aporta su diagnóstico al núcleo por el filtro `convoca_system_checks`**, en vez de que el núcleo
  llame a su clase por reflexión.

## [2.7.64] — 2026-10-20

### Arreglado
- **La hoja pública nunca declaraba dependencia de `convoca-common.css`.** Los scripts sí
  (`convoca-common-js`): por eso el JS del ecosistema funcionaba y las clases `convoca-*` salían sin
  estilo. Ahora las cuatro hojas del plugin (pública, panel, admin) dependen del handle
  `convoca-core`, así que la hoja común viaja con ellas aunque la página no tenga shortcodes.
- **La lista de espera perdía su color de aviso.** La regla pedía `.conv-submit-btn`, una clase que
  solo existía en el panel de reservas (que carga otra hoja): la cadena de selectores era imposible.
  Ahora apunta al botón real, `.convoca-btn-primary`.
- **El botón de confirmar del modal no salía en rojo.** El template usaba `convoca-btn-danger`; la
  variante del núcleo es `convoca-btn--danger`.
- **El JS del admin se descargaba y ejecutaba dos veces** en la pantalla del plugin: dos handles
  (`conv-admin` y `conv-admin-js`) para el mismo fichero. Eliminado el segundo.

### Cambiado
- **Los ganchos de cron heredados ya no van en el código.** La lista llevaba dentro el nombre de una
  instalación real y este fichero viaja en el paquete. Ahora la aporta el sitio por el filtro
  `convoca_enroll_ganchos_heredados`; sin filtro no se limpia nada. El migrador sigue igual.
- «Convoca Common» → «Convoca Core» en los textos que ve el usuario y en los catálogos `.pot`/`.po`.

## [2.7.63] — 2026-10-16

### Arreglado
- **El escáner de check-in no marcaba asistencia nunca (issue #29).** El JS posteaba
  `convoca_enroll_qr_checkin` y el plugin registra `convoca_qr_checkin`: la acción no existía y
  `admin-ajax` contestaba 400 sin escribir nada. Ahora postea la acción que sí está registrada.
- **El check-in no dejaba hora.** La asistencia se guardaba como `si` y no había ninguna meta con
  fecha y hora. Se anota en `_convoca_checkin_hora` en el único sitio que marca asistencia por token.
- **El CRM del monitor no dejaba marcar asistencia (issue #30).** El hook de la pantalla es
  `actividades_page_conv-monitor-crm` (plural) y el `if` comparaba con el singular: el JS no se
  encolaba nunca. Además el JS posteaba dos acciones que no existen y el nonce tenía otro nombre que
  el que comprueba el manejador. La condición es ahora por sufijo (robusta a un cambio de padre),
  la acción es `convoca_mark_attendance` y el nonce, `convoca_enroll_attendance_nonce`.
- **Los contadores del CRM dejaban fuera a las inscripciones pendientes (issue #30).** La caja
  «Pendientes» sólo contaba confirmadas sin marcar, así que una inscripción en estado `pendiente` no
  aparecía en ninguna caja. Ahora suma las pendientes de estado.
- **El cron del sitio arrastraba ganchos del renombrado (issue #31).** Seis ganchos
  `biodevas_enroll_*` sin callback, uno de ellos cada hora, porque WordPress reprograma los
  recurrentes y la desactivación no corre (desplegamos copiando ficheros). Nuevo
  `Convoca\Enroll\Migrator` en `init`, por versión guardada, con prueba de contrato que falla si
  algún fichero vuelve a programar uno de ellos.
- **La inscripción decía «confirmada» con estado pendiente (issue #32).** El mensaje de la pantalla
  no miraba el estado devuelto: ahora distingue pendiente / lista de espera / pendiente de pago /
  confirmada.
- **El correo de confirmación esperaba al cron del minuto (issue #32).** Al encolar se programa el
  procesado inmediato, así que sale al momento y no depende de que el cron esté corriendo.

## [2.7.62] — 2026-10-16

### Arreglado
- **El CRM del monitor decía «0 Asistieron» con la asistencia marcada** (enroll#27). La asistencia se guarda
  como `si`/`no` (el canon lo declara el propio CPT), pero los contadores, la columna CHECK-IN y los botones de
  la pantalla comparaban con `'1'`/`'0'`, así que ninguna asistencia contaba —mientras el CSV del mismo listado
  sí la traía—. Ahora todos leen por la misma puerta, `CPT_Inscripcion::asistencia()`, que devuelve `si`, `no` o
  vacío y acepta las dos formas.
- Y dos defectos de fondo, encontrados al medirlo:
  - `CPT_Inscripcion::get_meta()` usaba `empty()` en el normalizador y en la cadena de respaldo de datos
    antiguos. En PHP **`'0'` es vacío**, así que una meta guardada como `'0'` —un «no» de una versión
    anterior— se leía como vacía. No era cosa solo de la asistencia: le pasaba a cualquier clave con `'0'`.
  - Los botones de asistencia enviaban `data-status="1"`/`"0"` y ahora envían `si`/`no`, que es lo que se
    guarda.

### Notas
- Pruebas nuevas de la vara de la asistencia (las dos formas se contestan igual; sin marca no se inventa nada).
  Total: 221.
