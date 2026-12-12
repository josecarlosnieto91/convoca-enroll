<?php
/**
 * La vista del escáner QR de asistencia.
 *
 * Vive en su propia clase y no en `Checkin_Handler` porque esa clase pasaba de las mil líneas que
 * mide el ecosistema: `render_scanner_page()` sola son 482 renglones de HTML. El método no usa
 * `$this` —solo funciones de WordPress y las utilidades del plugin— así que sale tal cual, como
 * clase propia, y `Checkin_Handler` vuelve a quedar por debajo del umbral.
 *
 * @package Convoca\Enroll
 */

namespace Convoca\Enroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marcado de la pantalla del escáner.
 */
final class Checkin_Vista_Scanner {

	/**
	 * Render a modern, mobile-optimized QR scanner page.
	 */
	public function render(): void {
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
			<title><?php esc_html_e( 'Check-in Convoca', 'convoca-enroll' ); ?></title>
			<?php wp_head(); ?>
			<style>
				:root {
					--primary: #10b981;
					--primary-dark: #059669;
					--bg: #0f172a;
					--card-bg: rgba(30, 41, 59, 0.8);
					--text: #f8fafc;
					--text-muted: #94a3b8;
					--success: #22c55e;
					--error: #ef4444;
					--warning: #f59e0b;
				}

				body {
					font-family: 'Outfit', sans-serif;
					background: var(--bg);
					background-image: radial-gradient(circle at top right, #1e293b, #0f172a);
					color: var(--text);
					margin: 0;
					padding: 0;
					height: 100vh;
					height: 100dvh; /* Con la barra del navegador, 100vh desborda (enroll#203). */
					overflow: hidden;
				}

				.app-container {
					display: flex;
					flex-direction: column;
					height: 100%;
					min-height: 0; /* Sin esto el flex no encoge y el pie sale del viewport. */
					max-width: 500px;
					margin: 0 auto;
					position: relative;
				}

				.header {
					padding: 20px;
					text-align: center;
					background: rgba(15, 23, 42, 0.8);
					backdrop-filter: blur(10px);
					border-bottom: 1px solid rgba(255,255,255,0.1);
					z-index: 100;
				}

				h1 { margin: 0; font-size: 1.4rem; font-weight: 600; }
				.subtitle { font-size: 0.85rem; color: var(--text-muted); margin-top: 4px; }

				.scanner-wrapper {
					flex: 1;
					min-height: 0; /* El flex necesita permiso explícito para encoger. */
					position: relative;
					background: #000;
					display: flex;
					align-items: center;
					justify-content: center;
					overflow: hidden;
				}

				#reader { width: 100% !important; height: 100% !important; min-height: 0 !important; border: none !important; }
				#reader__scan_region video { object-fit: cover !important; width: 100% !important; height: 100% !important; }

				/* Hide default UI elements from library */
				#reader__dashboard_section_csr button,
				#reader__dashboard_section_fsr button { display: none !important; }

				.overlay-controls {
					position: absolute;
					bottom: calc(40px + env(safe-area-inset-bottom, 0px));
					left: 0;
					right: 0;
					display: flex;
					flex-direction: column;
					align-items: center;
					gap: 15px;
					z-index: 50;
					padding: 0 8px;
				}

				.status-badge {
					background: rgba(0,0,0,0.6);
					padding: 8px 16px;
					border-radius: 100px;
					font-size: 0.9rem;
					backdrop-filter: blur(5px);
					border: 1px solid rgba(255,255,255,0.2);
				}

				.badge-scanning { color: var(--primary); }
				.badge-processing { color: var(--warning); }

				.action-buttons { display: flex; gap: 20px; }
				.btn-circle {
					width: 60px; height: 60px;
					border-radius: 50%;
					background: rgba(255,255,255,0.15);
					border: 1px solid rgba(255,255,255,0.3);
					display: flex; align-items: center; justify-content: center;
					color: white; font-size: 1.5rem;
					cursor: pointer; backdrop-filter: blur(10px);
					transition: transform 0.2s, background 0.2s;
				}
				.btn-circle:active { transform: scale(0.9); background: rgba(255,255,255,0.3); }

				#result-screen {
					position: fixed; top: 0; left: 0; right: 0; bottom: 0;
					background: var(--bg);
					z-index: 1000;
					display: none;
					flex-direction: column;
					align-items: center;
					justify-content: center;
					padding: 30px;
					text-align: center;
					animation: slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1);
				}

				@keyframes slideUp { from { transform: translateY(100%); } to { transform: translateY(0); } }

				.result-icon { font-size: 5rem; margin-bottom: 20px; }
				.result-title { font-size: 1.8rem; font-weight: 600; margin-bottom: 10px; }
				.result-name { font-size: 1.4rem; color: var(--primary); margin-bottom: 5px; }
				.result-act { font-size: 1rem; color: var(--text-muted); margin-bottom: 30px; }

				.btn-primary {
					background: var(--primary); color: white;
					border: none; padding: 15px 40px;
					border-radius: 12px; font-weight: 600; font-size: 1.1rem;
					cursor: pointer; width: 100%; max-width: 300px;
				}

				.camera-selector {
					position: absolute; top: 80px; left: 20px; right: 20px;
					z-index: 100; display: none;
				}
				select {
					width: 100%; padding: 12px; border-radius: 10px;
					background: rgba(0,0,0,0.8); color: white;
					border: 1px solid rgba(255,255,255,0.2); font-family: inherit;
				}

				.manual-checkin {
					width: calc(100% - 40px); padding: 12px; border-radius: 12px;
					background: rgba(15,23,42,0.85); border: 1px solid rgba(255,255,255,0.15);
				}
				.manual-checkin label { display: block; font-size: 0.75rem; color: var(--text-muted); margin-bottom: 6px; }
				.manual-row { display: flex; gap: 8px; }
				.manual-row input {
					flex: 1; min-width: 0; padding: 10px; border-radius: 8px;
					background: rgba(0,0,0,0.6); color: white; border: 1px solid rgba(255,255,255,0.2);
					font-family: inherit;
				}
				.manual-row button {
					padding: 10px 16px; border-radius: 8px; border: none;
					background: var(--primary); color: white; font-weight: 600; cursor: pointer;
				}
			</style>
		</head>
		<body>
			<div class="app-container">
				<div class="header">
					<h1><?php esc_html_e( 'Check-in Convoca', 'convoca-enroll' ); ?></h1>
					<p class="subtitle"><?php esc_html_e( 'Escáner de Asistencia', 'convoca-enroll' ); ?></p>
				</div>

				<div class="scanner-wrapper">
					<div id="reader"></div>

					<div class="overlay-controls">
						<div id="status-badge" class="status-badge badge-scanning"><?php esc_html_e( 'Escaneando...', 'convoca-enroll' ); ?></div>

						<div class="manual-checkin">
							<label for="manual-code"><?php esc_html_e( 'Sin cámara: teclea el código de reserva o pega el enlace', 'convoca-enroll' ); ?></label>
							<div class="manual-row">
								<input type="text" id="manual-code" inputmode="text" autocomplete="off" placeholder="<?php esc_attr_e( 'Código o enlace', 'convoca-enroll' ); ?>">
								<button type="button" id="btn-manual"><?php esc_html_e( 'Marcar', 'convoca-enroll' ); ?></button>
							</div>
						</div>

						<div class="action-buttons">
							<button class="btn-circle" id="btn-camera" title="Cambiar Cámara">📷</button>
							<button class="btn-circle" id="btn-torch" title="Linterna">🔦</button>
						</div>
					</div>

					<div class="camera-selector" id="cam-select-wrap">
						<select id="cam-select"></select>
					</div>
				</div>

				<div id="result-screen">
					<div class="result-icon" id="res-icon">✅</div>
					<div class="result-title" id="res-title"></div>
					<div class="result-name" id="res-name"></div>
					<div class="result-act" id="res-act"></div>
					<button class="btn-primary" id="btn-continue"><?php esc_html_e( 'Siguiente Escaneo', 'convoca-enroll' ); ?></button>
				</div>
			</div>

			<script>
				const statusBadge = document.getElementById('status-badge');
				const resultScreen = document.getElementById('result-screen');
				const resIcon = document.getElementById('res-icon');
				const resTitle = document.getElementById('res-title');
				const resName = document.getElementById('res-name');
				const resAct = document.getElementById('res-act');
				const btnContinue = document.getElementById('btn-continue');
				const btnTorch = document.getElementById('btn-torch');
				const btnCamera = document.getElementById('btn-camera');
				const camSelect = document.getElementById('cam-select');
				const camWrap = document.getElementById('cam-select-wrap');

				let html5QrCode;
				let isProcessing = false;
				let torchOn = false;
				let currentCameraId;

				async function onScanSuccess(decodedText) {
					if (isProcessing) return;
					isProcessing = true;

					statusBadge.innerText = "<?php echo esc_js( __( 'Procesando...', 'convoca-enroll' ) ); ?>";
					statusBadge.className = 'status-badge badge-processing';

					const token = tokenFromScan(decodedText);

					const formData = new URLSearchParams();
					formData.append('action', 'convoca_qr_checkin');
					formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'convoca_enroll_qr_checkin' ) ); ?>');
					formData.append('id', token);

					try {
						const response = await fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
							method: 'POST',
							headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
							body: formData
						});
						const data = await response.json();

						showResult(data);
					} catch (err) {
						console.error(err);
						alert("Error de conexión");
						isProcessing = false;
						statusBadge.className = 'status-badge badge-scanning';
						statusBadge.innerText = "<?php echo esc_js( __( 'Escaneando...', 'convoca-enroll' ) ); ?>";
					}
				}

				/**
				 * El QR del correo es una URL (/checkin/<token>/), no un token suelto. Antes se
				 * mandaba la URL entera como `id` y el servidor la rechazaba: el escáner nunca
				 * encontraba la inscripción. Acepta también token suelto y ?token=.
				 */
				function tokenFromScan(texto) {
					const limpio = String(texto || '').trim();
					try {
						const url = new URL(limpio);
						const enRuta = url.pathname.match(/\/checkin\/([^/]+)\/?$/);
						if (enRuta) return decodeURIComponent(enRuta[1]);
						const enQuery = url.searchParams.get('token') || url.searchParams.get('convoca_enroll_token');
						if (enQuery) return enQuery;
					} catch (e) {
						// No es una URL: es el token.
					}
					return limpio;
				}

				function showResult(data) {
					resultScreen.style.display = 'flex';

					if (data.success) {
						resIcon.innerText = '✅';
						resTitle.innerText = data.data.message;
						resName.innerText = data.data.details.nombre;
						resAct.innerText = data.data.details.actividad;
						resultScreen.style.borderTop = '10px solid var(--success)';
						if (window.navigator.vibrate) window.navigator.vibrate([100, 50, 100]);
					} else {
						resIcon.innerText = '❌';
						resTitle.innerText = 'Error';
						resName.innerText = data.data;
						resAct.innerText = '';
						resultScreen.style.borderTop = '10px solid var(--error)';
						if (window.navigator.vibrate) window.navigator.vibrate(300);
					}
				}

				btnContinue.onclick = () => {
					resultScreen.style.display = 'none';
					statusBadge.className = 'status-badge badge-scanning';
					statusBadge.innerText = "<?php echo esc_js( __( 'Escaneando...', 'convoca-enroll' ) ); ?>";
					isProcessing = false;
				};

				btnCamera.onclick = () => {
					camWrap.style.display = camWrap.style.display === 'block' ? 'none' : 'block';
				};

				camSelect.onchange = (e) => {
					currentCameraId = e.target.value;
					camWrap.style.display = 'none';
					stopAndRestart();
				};

				btnTorch.onclick = async () => {
					torchOn = !torchOn;
					try {
						await html5QrCode.applyVideoConstraints({
							advanced: [{ torch: torchOn }]
						});
						btnTorch.style.background = torchOn ? 'var(--warning)' : 'rgba(255,255,255,0.15)';
					} catch (err) {
						console.warn("Torch no soportado", err);
						alert("La linterna no es compatible con este dispositivo o cámara.");
					}
				};

				async function initScanner() {
					html5QrCode = new Html5Qrcode("reader");

					try {
						const devices = await Html5Qrcode.getCameras();
						if (devices && devices.length > 0) {
							// Fill selector.
							devices.forEach(device => {
								const option = document.createElement('option');
								option.value = device.id;
								option.text = device.label;
								camSelect.appendChild(option);
							});

							// Auto-select back camera (usually last one).
							currentCameraId = devices[devices.length - 1].id;
							camSelect.value = currentCameraId;

							startScanner(currentCameraId);
						} else {
							statusBadge.innerText = "No se detectaron cámaras.";
						}
					} catch (e) {
						console.error(e);
						statusBadge.innerText = "Error al acceder a la cámara.";
					}
				}

				function startScanner(cameraId) {
					html5QrCode.start(
						cameraId,
						{ fps: 15, qrbox: (width, height) => {
							const minSide = Math.min(width, height);
							const qrSize = Math.floor(minSide * 0.7);
							return { width: qrSize, height: qrSize };
						}},
						onScanSuccess
					).catch(err => console.error("Error starting scanner", err));
				}

				async function stopAndRestart() {
					if (html5QrCode.isScanning) {
						await html5QrCode.stop();
					}
					startScanner(currentCameraId);
				}

				initScanner();

				// Respaldo sin cámara: se teclea el código de reserva o se pega el enlace. Es el
				// camino que queda cuando el permiso de cámara está denegado o la librería falla.
				const manualInput = document.getElementById('manual-code');
				const manualBtn   = document.getElementById('btn-manual');
				manualBtn.onclick = () => {
					const texto = manualInput.value.trim();
					if (!texto) { manualInput.focus(); return; }
					manualInput.value = '';
					onScanSuccess(texto);
				};
				manualInput.addEventListener('keydown', (e) => {
					if (e.key === 'Enter') { e.preventDefault(); manualBtn.click(); }
				});

				// ── PWA: installation prompt ────────────────────────
				let deferredPrompt;
				window.addEventListener('beforeinstallprompt', (e) => {
					e.preventDefault();
					deferredPrompt = e;
					// Show install button.
					const installBtn = document.createElement('button');
					installBtn.id = 'btn-install';
					installBtn.className = 'btn-circle';
					installBtn.title = 'Instalar app';
					installBtn.innerHTML = '📲';
					installBtn.style.background = 'rgba(16,185,129,0.3)';
					document.querySelector('.action-buttons')?.appendChild(installBtn);
					installBtn.onclick = async () => {
						deferredPrompt.prompt();
						const result = await deferredPrompt.userChoice;
						if (result.outcome === 'accepted') installBtn.remove();
						deferredPrompt = null;
					};
				});

				// ── Offline queue sync ───────────────────────────────
				// Base de datos: mismo nombre y MISMA versión que el service worker. La página abre
				// con versión explícita y crea el almacén si falta: antes abría `open(nombre)` (v1)
				// sin `onupgradeneeded`, creaba la base vacía y el service worker ya no podía
				// añadir `pending` nunca (enroll#82).
				const DB_NAME = 'conv-checkin-queue';
				const DB_VERSION = 2;
				const STORE = 'pending';

				function abrirCola() {
					return new Promise((resolve, reject) => {
						const req = indexedDB.open(DB_NAME, DB_VERSION);
						req.onupgradeneeded = () => {
							if (!req.result.objectStoreNames.contains(STORE)) {
								req.result.createObjectStore(STORE, { autoIncrement: true });
							}
						};
						req.onsuccess = () => resolve(req.result);
						req.onerror = () => reject(req.error);
					});
				}

				async function syncOfflineQueue() {
					if (!navigator.serviceWorker) return;
					try {
						const reg = await navigator.serviceWorker.ready;
						if ('sync' in reg) {
							await reg.sync.register('conv-flush-checkins');
						} else if (reg.active) {
							// Sin Background Sync (Firefox/Safari): se pide el volcado al worker.
							reg.active.postMessage({ type: 'conv-flush-checkins' });
						}
					} catch (e) {
						// Permiso denegado o Background Sync deshabilitado: no es un error de la página.
						console.warn('Background Sync no disponible', e);
					}
				}
				window.addEventListener('online', syncOfflineQueue);
				syncOfflineQueue();

				// Show queue status indicator.
				const queueBadge = document.createElement('div');
				queueBadge.id = 'queue-status';
				queueBadge.style.cssText = 'position:fixed;top:80px;right:10px;background:rgba(245,158,11,0.9);color:#fff;padding:4px 10px;border-radius:20px;font-size:11px;z-index:1000;display:none';
				queueBadge.innerText = '⏳ Pendientes';
				document.body.appendChild(queueBadge);

				// Monitor IndexedDB queue length. Cualquier fallo de la base se traga: el badge es
				// informativo y no puede tumbar el escáner cada cinco segundos.
				setInterval(async () => {
					if (!('indexedDB' in window)) return;
					try {
						const db = await abrirCola();
						const tx = db.transaction(STORE, 'readonly');
						const count = await new Promise((resolve, reject) => {
							const req = tx.objectStore(STORE).count();
							req.onsuccess = () => resolve(req.result);
							req.onerror = () => reject(req.error);
						});
						queueBadge.style.display = count > 0 ? 'block' : 'none';
						queueBadge.innerText = '⏳ ' + count + ' pendientes' + (navigator.onLine ? '' : ' (sin conexión)');
						db.close();
					} catch (e) {
						queueBadge.style.display = 'none';
					}
				}, 5000);
			</script>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
	}
}
