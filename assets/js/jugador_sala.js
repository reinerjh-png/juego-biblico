/**
 * jugador_sala.js — Lógica del jugador durante el juego
 * Mobile-First con cámara nativa para preguntas de imagen
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const JUGADOR_ID = parseInt(document.body.dataset.jugadorId || '0', 10);
    const PARTIDA_ID = parseInt(document.body.dataset.partidaId || '0', 10);
    const BASE_URL   = document.body.dataset.baseUrl || (window.location.pathname.includes('/juego-biblico') ? '/juego-biblico/' : '/');
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const URL_ESTADO    = BASE_URL + 'api/estado_juego.php?partida_id=' + PARTIDA_ID;
    const URL_RESPUESTA = BASE_URL + 'api/enviar_respuesta.php';

    // Estado local del cliente (en memoria para que recargas móviles siempre rendericen)
    let preguntaIdActual           = null;
    let yaRespondio                = false;
    let bannerGanadorVisible       = false;
    let bannerMostradoParaPregunta = null;  // ID de la pregunta cuyo banner ya fue mostrado

    // ──────────────────────────────────────────────────
    // INICIALIZACIÓN
    // ──────────────────────────────────────────────────
    function init() {
        Polling.iniciar(URL_ESTADO, manejarEstado, 1500);
    }

    // ──────────────────────────────────────────────────
    // MANEJAR ESTADO
    // ──────────────────────────────────────────────────
    function manejarEstado(datos, cambio) {
        if (!datos) return;

        // Juego finalizado → redirigir
        if (datos.estado === 'finalizada') {
            Polling.detener();
            mostrarToast('¡Juego finalizado! Cargando resultados...', 'info');
            setTimeout(() => {
                window.location.href = BASE_URL + 'jugador/resultados.php';
            }, 1500);
            return;
        }

        if (datos.estado === 'cancelada' || datos.estado === 'no_encontrada') {
            Polling.detener();
            window.location.href = BASE_URL + 'index.php';
            return;
        }

        if (datos.estado === 'esperando') {
            Polling.detener();
            window.location.href = BASE_URL + 'jugador/sala_espera.php';
            return;
        }

        if (datos.estado !== 'en_juego') return;
        if (!datos.pregunta_id) return;

        const cambioPreg = String(datos.pregunta_id) !== String(preguntaIdActual);

        // Nueva pregunta → resetear estado y renderizar
        if (cambioPreg) {
            preguntaIdActual = datos.pregunta_id;
            yaRespondio = datos.ya_respondio || false;
            bannerMostradoParaPregunta = null;  // Permitir mostrar banner para la nueva pregunta

            if (bannerGanadorVisible) {
                ocultarBannerGanador();
            }

            renderizarPregunta(datos);
            return;
        }

        // Misma pregunta: ¿hay ganador nuevo?
        // Solo mostrar el banner una vez por pregunta (evita el parpadeo cíclico del polling)
        if (datos.ganador_declarado && datos.mensaje_ganador &&
            !bannerGanadorVisible &&
            String(datos.pregunta_id) !== String(bannerMostradoParaPregunta)) {
            bannerMostradoParaPregunta = datos.pregunta_id;
            mostrarBannerGanador(datos.mensaje_ganador, datos.color_ganador);
        }

        // Actualizar estado de "ya respondida"
        if (datos.ya_respondio && !yaRespondio) {
            yaRespondio = true;
            mostrarEstadoEnviado();
        }
    }

    // ──────────────────────────────────────────────────
    // RENDERIZAR PREGUNTA
    // ──────────────────────────────────────────────────
    function renderizarPregunta(datos) {
        const cuerpo = document.getElementById('cuerpo-pregunta');
        if (!cuerpo) return;

        yaRespondio = datos.ya_respondio || false;

        // Animación de entrada
        cuerpo.style.opacity = '0';
        cuerpo.style.transform = 'translateY(20px)';

        setTimeout(() => {
            cuerpo.innerHTML = construirHTMLPregunta(datos);
            cuerpo.style.transition = 'all 0.4s ease';
            cuerpo.style.opacity    = '1';
            cuerpo.style.transform  = 'translateY(0)';

            // Vincular eventos
            vincularEventosPregunta(datos);

            // Actualizar cabecera
            const progreso = document.getElementById('texto-progreso');
            if (progreso) {
                progreso.textContent = `Pregunta ${datos.pregunta_actual} / ${datos.total_preguntas}`;
            }

            // Smooth scroll to top on new question (mobile)
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }, 200);
    }

    function construirHTMLPregunta(datos) {
        const letras = ['A', 'B', 'C', 'D'];
        let html = '';

        // Imagen si aplica
        if (datos.imagen_url) {
            html += `<img src="${datos.imagen_url}" alt="Imagen de pregunta" class="imagen-pregunta">`;
        }

        // Enunciado
        html += `<h2 class="enunciado-jugador">${escapeHtml(datos.enunciado)}</h2>`;

        if (yaRespondio) {
            html += htmlEstadoEnviado();
        } else if (datos.tipo === 'opcion_multiple') {
            html += '<div class="grid-opciones-jugador">';
            (datos.opciones || []).forEach((op, idx) => {
                html += `
                    <button class="btn-opcion" data-opcion-id="${op.id}" data-opcion-texto="${escapeHtml(op.texto)}">
                        <span class="letra-opcion">${letras[idx] || idx + 1}</span>
                        <span style="flex:1">${escapeHtml(op.texto)}</span>
                    </button>
                `;
            });
            html += '</div>';
        } else if (datos.tipo === 'imagen') {
            // Image question — Camera upload with preview
            html += construirHTMLCamara(datos);
        } else {
            // Texto libre
            html += `
                <div class="contenedor-texto-libre">
                    <input type="text" 
                           class="campo-respuesta-libre" 
                           id="campo-texto-libre"
                           placeholder="Escribe tu respuesta aquí..."
                           maxlength="200"
                           autocomplete="off"
                           enterkeyhint="send">
                    <button class="btn btn-dorado btn-bloque btn-grande" id="btn-enviar-texto">
                        ✉️ Enviar Respuesta
                    </button>
                </div>
            `;
        }

        // Reseña bíblica
        if (datos.resena) {
            html += `
                <details class="ayuda-biblica">
                    <summary>📖 Ver Ayuda Bíblica</summary>
                    <div class="ayuda-biblica-contenido">${escapeHtml(datos.resena)}</div>
                </details>
            `;
        }

        return html;
    }

    // ──────────────────────────────────────────────────
    // CAMERA / IMAGE UPLOAD HTML
    // ──────────────────────────────────────────────────
    function construirHTMLCamara(datos) {
        return `
            <div class="camera-upload-zone" id="camera-zone">
                <!-- Hidden file input with camera access -->
                <input type="file" 
                       id="camera-input" 
                       class="hidden-file-input"
                       accept="image/*" 
                       capture="environment">
                
                <!-- Initial: Camera button -->
                <div id="camera-btn-container" style="width:100%">
                    <button type="button" class="camera-btn" id="btn-abrir-camara">
                        📷 Tomar Foto / Elegir Imagen
                    </button>
                </div>
                
                <!-- Preview: shown after selecting image -->
                <div id="camera-preview-container" style="display:none;width:100%">
                    <div class="camera-preview">
                        <img id="camera-preview-img" alt="Vista previa" src="">
                    </div>
                    <div class="camera-preview-actions">
                        <button type="button" class="btn btn-contorno" id="btn-retomar">
                            📷 Retomar
                        </button>
                        <button type="button" class="btn btn-dorado" id="btn-enviar-imagen">
                            ✅ Enviar
                        </button>
                    </div>
                </div>
            </div>

            <!-- Also allow text response for image questions -->
            <div class="contenedor-texto-libre">
                <input type="text" 
                       class="campo-respuesta-libre" 
                       id="campo-texto-libre"
                       placeholder="O escribe tu respuesta..."
                       maxlength="200"
                       autocomplete="off"
                       enterkeyhint="send">
                <button class="btn btn-dorado btn-bloque btn-grande" id="btn-enviar-texto">
                    ✉️ Enviar Respuesta de Texto
                </button>
            </div>
        `;
    }

    function htmlEstadoEnviado() {
        return `
            <div class="estado-enviado">
                <span class="icono-enviado">✅</span>
                <h3>¡Respuesta enviada!</h3>
                <p>Esperando que el administrador declare al ganador...</p>
                <div class="spinner" style="margin-top:0.75rem"></div>
            </div>
        `;
    }

    // ──────────────────────────────────────────────────
    // VINCULAR EVENTOS A LA PREGUNTA RENDERIZADA
    // ──────────────────────────────────────────────────
    function vincularEventosPregunta(datos) {
        // Opciones múltiples — touch-optimized
        document.querySelectorAll('.btn-opcion').forEach(btn => {
            btn.addEventListener('click', function () {
                if (yaRespondio) return;

                const opcionId    = this.dataset.opcionId;
                const opcionTexto = this.dataset.opcionTexto;

                // Feedback visual inmediato
                document.querySelectorAll('.btn-opcion').forEach(b => {
                    b.classList.remove('seleccionado');
                    b.disabled = true;
                });
                this.classList.add('seleccionado');

                enviarRespuesta(opcionId, opcionTexto, datos.pregunta_id);
            });
        });

        // Texto libre
        const btnEnviar = document.getElementById('btn-enviar-texto');
        if (btnEnviar) {
            btnEnviar.addEventListener('click', function () {
                const campo = document.getElementById('campo-texto-libre');
                const texto = campo ? campo.value.trim() : '';

                if (!texto) {
                    mostrarToast('Por favor escribe tu respuesta', 'error');
                    return;
                }

                btnEnviar.disabled = true;
                if (campo) campo.disabled = true;

                enviarRespuesta(null, texto, datos.pregunta_id);
            });

            // Enter también envía
            const campo = document.getElementById('campo-texto-libre');
            if (campo) {
                campo.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' && !yaRespondio) {
                        btnEnviar.click();
                    }
                });
            }
        }

        // ── Camera / Image events ──
        const cameraInput = document.getElementById('camera-input');
        const btnAbrir    = document.getElementById('btn-abrir-camara');
        const btnRetomar  = document.getElementById('btn-retomar');
        const btnEnviarImg= document.getElementById('btn-enviar-imagen');

        if (cameraInput && btnAbrir) {
            // Open camera/file picker
            btnAbrir.addEventListener('click', function () {
                cameraInput.click();
            });

            // Handle file selection — show preview
            cameraInput.addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    const file = this.files[0];
                    const reader = new FileReader();
                    
                    reader.onload = function (e) {
                        const previewImg = document.getElementById('camera-preview-img');
                        const previewContainer = document.getElementById('camera-preview-container');
                        const btnContainer = document.getElementById('camera-btn-container');
                        
                        if (previewImg && previewContainer && btnContainer) {
                            previewImg.src = e.target.result;
                            previewContainer.style.display = 'block';
                            btnContainer.style.display = 'none';
                        }
                    };
                    
                    reader.readAsDataURL(file);
                }
            });

            // Retake photo
            if (btnRetomar) {
                btnRetomar.addEventListener('click', function () {
                    const previewContainer = document.getElementById('camera-preview-container');
                    const btnContainer = document.getElementById('camera-btn-container');
                    
                    if (previewContainer) previewContainer.style.display = 'none';
                    if (btnContainer) btnContainer.style.display = 'block';
                    
                    cameraInput.value = '';
                });
            }

            // Send image as response
            if (btnEnviarImg) {
                btnEnviarImg.addEventListener('click', function () {
                    if (yaRespondio) return;
                    
                    const previewImg = document.getElementById('camera-preview-img');
                    if (!previewImg || !previewImg.src || !previewImg.src.startsWith('data:')) {
                        mostrarToast('Por favor selecciona una imagen', 'error');
                        return;
                    }
                    
                    btnEnviarImg.disabled = true;
                    if (btnRetomar) btnRetomar.disabled = true;
                    btnEnviarImg.textContent = '⏳ Enviando...';
                    
                    // Compress image before sending to keep payload small (must fit in MEDIUMTEXT column)
                    comprimirImagenBase64(previewImg.src, 500, 0.60, function(base64Comprimido) {
                        // Safety check: warn if still too large (>200KB base64 = ~150KB image)
                        if (base64Comprimido.length > 200000) {
                            mostrarToast('La imagen es demasiado grande. Intenta con una foto m\u00e1s peque\u00f1a.', 'error');
                            btnEnviarImg.disabled = false;
                            btnEnviarImg.textContent = '\u2705 Enviar';
                            if (btnRetomar) btnRetomar.disabled = false;
                            return;
                        }
                        enviarRespuesta(null, base64Comprimido, datos.pregunta_id);
                    });
                });
            }
        }
    }

    // ──────────────────────────────────────────────────
    // ENVIAR RESPUESTA AL SERVIDOR
    // ──────────────────────────────────────────────────
    function rehabilitarControles() {
        document.querySelectorAll('.btn-opcion').forEach(b => b.disabled = false);
        const btnEnviar = document.getElementById('btn-enviar-texto');
        if (btnEnviar) btnEnviar.disabled = false;
        const campo = document.getElementById('campo-texto-libre');
        if (campo) campo.disabled = false;
        const btnImg = document.getElementById('btn-enviar-imagen');
        if (btnImg) {
            btnImg.disabled = false;
            btnImg.textContent = '✅ Enviar';
        }
        const btnRetomar = document.getElementById('btn-retomar');
        if (btnRetomar) btnRetomar.disabled = false;
    }

    async function enviarRespuesta(opcionId, texto, preguntaId) {
        if (yaRespondio) return;

        const horaEnvio = new Date().toISOString();

        try {
            const resp = await fetch(URL_RESPUESTA, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                },
                body: JSON.stringify({
                    jugador_id:  JUGADOR_ID,
                    partida_id:  PARTIDA_ID,
                    pregunta_id: preguntaId || preguntaIdActual,
                    opcion_id:   opcionId,
                    contenido:   texto,
                    hora_envio:  horaEnvio,
                    csrf_token:  CSRF_TOKEN,
                }),
            });

            const datos = await resp.json();

            if (datos.exito) {
                yaRespondio = true;
                mostrarEstadoEnviado();
                mostrarToast('✅ Respuesta enviada correctamente', 'exito');
            } else {
                mostrarToast(datos.mensaje || 'Error al enviar respuesta', 'error');
                rehabilitarControles();
            }
        } catch (err) {
            mostrarToast('Error de conexión. Intenta de nuevo.', 'error');
            rehabilitarControles();
        }
    }

    function mostrarEstadoEnviado() {
        const cuerpo = document.getElementById('cuerpo-pregunta');
        if (!cuerpo) return;

        // Mantener enunciado y agregar estado
        const enunciado = cuerpo.querySelector('.enunciado-jugador');
        const imagen    = cuerpo.querySelector('.imagen-pregunta');

        let html = '';
        if (imagen) html += imagen.outerHTML;
        if (enunciado) html += enunciado.outerHTML;
        html += htmlEstadoEnviado();

        const ayuda = cuerpo.querySelector('.ayuda-biblica');
        if (ayuda) html += ayuda.outerHTML;

        cuerpo.innerHTML = html;
        
        // Scroll to top to show sent state
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ──────────────────────────────────────────────────
    // BANNER DE GANADOR
    // ──────────────────────────────────────────────────
    function mostrarBannerGanador(mensaje, colorGanador) {
        if (bannerGanadorVisible) return;
        bannerGanadorVisible = true;

        // Quitar banner anterior si existe
        const anterior = document.getElementById('banner-ganador');
        if (anterior) anterior.remove();

        const colorSeguro = /^#[0-9A-Fa-f]{3,8}$/.test(colorGanador || '') ? colorGanador : 'var(--dorado)';
        const banner = document.createElement('div');
        banner.id        = 'banner-ganador';
        banner.className = 'banner-ganador';
        banner.innerHTML = `
            <div class="banner-ganador-contenido" style="border-color:${colorSeguro}">
                <div class="banner-ganador-texto">${escapeHtml(mensaje || '🏆 ¡Se declaró un ganador!')}</div>
            </div>
        `;

        document.body.appendChild(banner);
        // El banner permanece visible hasta que el admin avance a la siguiente pregunta.
        // Se oculta únicamente desde ocultarBannerGanador() al detectar cambio de pregunta.
    }

    function ocultarBannerGanador() {
        const banner = document.getElementById('banner-ganador');
        if (banner) {
            banner.style.opacity = '0';
            banner.style.transition = 'opacity 0.5s ease';
            setTimeout(() => banner.remove(), 500);
        }
        bannerGanadorVisible = false;
    }

    // ──────────────────────────────────────────────────
    // UTILIDAD: ESCAPE HTML
    // ──────────────────────────────────────────────────
    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // ──────────────────────────────────────────────────
    // COMPRIMIR IMAGEN BASE64 ANTES DE ENVIAR
    // ──────────────────────────────────────────────────
    function comprimirImagenBase64(srcBase64, maxAncho, calidad, callback) {
        const img = new Image();
        img.onload = function () {
            const canvas = document.createElement('canvas');
            let ancho = img.width;
            let alto  = img.height;

            // Reducir si es muy grande
            if (ancho > maxAncho) {
                alto  = Math.round(alto * maxAncho / ancho);
                ancho = maxAncho;
            }

            canvas.width  = ancho;
            canvas.height = alto;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, ancho, alto);

            const base64 = canvas.toDataURL('image/jpeg', calidad);
            callback(base64);
        };
        img.onerror = function() {
            // Si falla, enviar original
            callback(srcBase64);
        };
        img.src = srcBase64;
    }

    // Iniciar
    init();
});
