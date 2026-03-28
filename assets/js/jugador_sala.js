/**
 * jugador_sala.js — Lógica del jugador durante el juego
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const JUGADOR_ID = parseInt(document.body.dataset.jugadorId || '0', 10);
    const PARTIDA_ID = parseInt(document.body.dataset.partidaId || '0', 10);
    const BASE_URL = window.location.pathname.includes('/juego-biblico') ? '/juego-biblico/' : '/';
    const URL_ESTADO   = BASE_URL + 'api/estado_juego.php?jugador_id=' + JUGADOR_ID + '&partida_id=' + PARTIDA_ID;
    const URL_RESPUESTA = BASE_URL + 'api/enviar_respuesta.php';

    // Estado local del cliente
    let preguntaIdActual           = sessionStorage.getItem('pregunta_id_actual') || null;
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

        if (datos.estado !== 'en_juego') return;
        if (!datos.pregunta_id) return;

        const cambioPreg = String(datos.pregunta_id) !== String(preguntaIdActual);

        // Nueva pregunta → resetear estado y renderizar
        if (cambioPreg) {
            preguntaIdActual = datos.pregunta_id;
            sessionStorage.setItem('pregunta_id_actual', preguntaIdActual);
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
                        ${escapeHtml(op.texto)}
                    </button>
                `;
            });
            html += '</div>';
        } else {
            // Texto libre o imagen con texto
            html += `
                <div class="contenedor-texto-libre">
                    <input type="text" 
                           class="campo-respuesta-libre" 
                           id="campo-texto-libre"
                           placeholder="Escribe tu respuesta aquí..."
                           maxlength="200"
                           autocomplete="off">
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

    function htmlEstadoEnviado() {
        return `
            <div class="estado-enviado">
                <span class="icono-enviado">✅</span>
                <h3>¡Respuesta enviada!</h3>
                <p>Esperando que el administrador declare al ganador...</p>
                <div class="spinner" style="margin-top:1rem"></div>
            </div>
        `;
    }

    // ──────────────────────────────────────────────────
    // VINCULAR EVENTOS A LA PREGUNTA RENDERIZADA
    // ──────────────────────────────────────────────────
    function vincularEventosPregunta(datos) {
        // Opciones múltiples
        document.querySelectorAll('.btn-opcion').forEach(btn => {
            btn.addEventListener('click', function () {
                if (yaRespondio) return;

                const opcionId    = this.dataset.opcionId;
                const opcionTexto = this.dataset.opcionTexto;

                // Feedback visual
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
    }

    // ──────────────────────────────────────────────────
    // ENVIAR RESPUESTA AL SERVIDOR
    // ──────────────────────────────────────────────────
    async function enviarRespuesta(opcionId, texto, preguntaId) {
        if (yaRespondio) return;

        const horaEnvio = new Date().toISOString();

        try {
            const resp = await fetch(URL_RESPUESTA, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    jugador_id:  JUGADOR_ID,
                    partida_id:  PARTIDA_ID,
                    pregunta_id: preguntaId || preguntaIdActual,
                    opcion_id:   opcionId,
                    contenido:   texto,
                    hora_envio:  horaEnvio,
                }),
            });

            const datos = await resp.json();

            if (datos.exito) {
                yaRespondio = true;
                mostrarEstadoEnviado();
                mostrarToast('✅ Respuesta enviada correctamente', 'exito');
            } else {
                mostrarToast(datos.mensaje || 'Error al enviar respuesta', 'error');
                // Rehabilitar botones
                document.querySelectorAll('.btn-opcion').forEach(b => b.disabled = false);
                const btnEnviar = document.getElementById('btn-enviar-texto');
                if (btnEnviar) btnEnviar.disabled = false;
                const campo = document.getElementById('campo-texto-libre');
                if (campo) campo.disabled = false;
            }
        } catch (err) {
            mostrarToast('Error de conexión. Reintentando...', 'error');
            document.querySelectorAll('.btn-opcion').forEach(b => b.disabled = false);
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

        const banner = document.createElement('div');
        banner.id        = 'banner-ganador';
        banner.className = 'banner-ganador';
        banner.innerHTML = `
            <div class="banner-ganador-contenido" style="border-color:${colorGanador || 'var(--dorado)'}">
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

    // Iniciar
    init();
});
