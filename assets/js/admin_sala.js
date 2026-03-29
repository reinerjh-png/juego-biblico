/**
 * admin_sala.js — Lógica del panel de control del administrador durante el juego
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const PARTIDA_ID = parseInt(document.body.dataset.partidaId || '0', 10);
    const BASE_URL = window.location.pathname.includes('/juego-biblico') ? '/juego-biblico/' : '/';
    const URL_ESTADO = BASE_URL + 'api/estado_juego.php?partida_id=' + PARTIDA_ID + '&admin=1';
    const URL_GANADOR       = BASE_URL + 'api/seleccionar_ganador.php';
    const URL_SIGUIENTE     = BASE_URL + 'api/siguiente_pregunta.php';

    let preguntaIdActual = null;
    let ganadorDeclarado = false;
    let pollingActivo    = true;

    // ──────────────────────────────────────────────────
    // INICIALIZACIÓN
    // ──────────────────────────────────────────────────
    function init() {
        Polling.iniciar(URL_ESTADO, manejarEstado, 1500);

        // Botón de siguiente pregunta
        const btnSiguiente = document.getElementById('btn-siguiente-pregunta');
        if (btnSiguiente) {
            btnSiguiente.addEventListener('click', avanzarPregunta);
        }

        // Botón de ver resultados
        const btnResultados = document.getElementById('btn-ver-resultados');
        if (btnResultados) {
            btnResultados.addEventListener('click', function () {
                window.location.href = BASE_URL + 'admin/resultados.php';
            });
        }
    }

    // ──────────────────────────────────────────────────
    // MANEJAR ESTADO RECIBIDO DEL SERVIDOR
    // ──────────────────────────────────────────────────
    function manejarEstado(datos, cambio) {
        if (!datos) return;

        // Actualizar puntajes siempre
        actualizarPuntajes(datos.puntajes || []);

        if (datos.estado === 'finalizada') {
            Polling.detener();
            mostrarBotonResultados();
            return;
        }

        if (!datos.pregunta_id) return;

        // Detectar cambio de pregunta
        const nuevaPregunta = datos.pregunta_id !== preguntaIdActual;
        if (nuevaPregunta) {
            preguntaIdActual = datos.pregunta_id;
            ganadorDeclarado = false;
            renderizarPregunta(datos);
            limpiarRespuestas();
            ocultarBotonSiguiente();
        }

        // Actualizar tabla de respuestas solo si hay cambio
        if (cambio && datos.respuestas) {
            actualizarRespuestas(datos.respuestas);
        }

        // Si hay ganador declarado
        if (datos.ganador_declarado && !ganadorDeclarado) {
            ganadorDeclarado = true;
            mostrarGanadorAdmin(datos.mensaje_ganador, datos.color_ganador);
            mostrarBotonSiguiente(datos.pregunta_actual, datos.total_preguntas);
        }
    }

    // ──────────────────────────────────────────────────
    // RENDERIZAR PREGUNTA ACTIVA
    // ──────────────────────────────────────────────────
    function renderizarPregunta(datos) {
        const contenedor = document.getElementById('enunciado-activo');
        if (!contenedor) return;

        contenedor.innerHTML = '';
        contenedor.style.animation = 'none';
        contenedor.offsetHeight; // reflow
        contenedor.style.animation = 'aparecer 0.4s ease';

        // Tipo badge
        const labels = { opcion_multiple: 'Opción Múltiple', texto_libre: 'Texto Libre', imagen: 'Imagen' };
        const badge = document.createElement('span');
        badge.className = `badge-tipo badge-${datos.tipo}`;
        badge.textContent = labels[datos.tipo] || datos.tipo;
        contenedor.appendChild(badge);

        // Progreso
        const progreso = document.createElement('p');
        progreso.className = 'progreso-pregunta-admin';
        progreso.textContent = `Pregunta ${datos.pregunta_actual} de ${datos.total_preguntas}`;
        contenedor.appendChild(progreso);

        // Barra de progreso
        const barra = document.createElement('div');
        barra.className = 'barra-progreso';
        const relleno = document.createElement('div');
        relleno.className = 'barra-relleno';
        relleno.style.width = ((datos.pregunta_actual / datos.total_preguntas) * 100) + '%';
        barra.appendChild(relleno);
        contenedor.appendChild(barra);

        // Imagen si aplica
        if (datos.imagen_url) {
            const img = document.createElement('img');
            img.src  = datos.imagen_url;
            img.alt  = 'Imagen de la pregunta';
            img.className = 'imagen-pregunta-admin';
            contenedor.appendChild(img);
        }

        // Enunciado
        const enunciado = document.createElement('h2');
        enunciado.className = 'enunciado-admin';
        enunciado.textContent = datos.enunciado;
        contenedor.appendChild(enunciado);

        // Opciones si aplica
        if (datos.tipo === 'opcion_multiple' && datos.opciones?.length) {
            const letras = ['A', 'B', 'C', 'D'];
            const listaOpciones = document.createElement('ul');
            listaOpciones.className = 'opciones-admin-lista';
            datos.opciones.forEach((op, idx) => {
                const li = document.createElement('li');
                li.innerHTML = `<strong>${letras[idx]})</strong> ${op.texto}`;
                listaOpciones.appendChild(li);
            });
            contenedor.appendChild(listaOpciones);
        }

        // Respuesta correcta (visible para admin)
        if (datos.respuesta_correcta) {
            const respCorrecta = document.createElement('div');
            respCorrecta.className = 'respuesta-correcta-admin';
            respCorrecta.innerHTML = `<strong>✓ Respuesta:</strong> ${datos.respuesta_correcta}`;
            contenedor.appendChild(respCorrecta);
        }

        // Reseña bíblica
        if (datos.resena) {
            const details = document.createElement('details');
            details.className = 'ayuda-biblica';
            details.innerHTML = `
                <summary>📖 Ver Reseña Bíblica</summary>
                <div class="ayuda-biblica-contenido">${datos.resena}</div>
            `;
            contenedor.appendChild(details);
        }
    }

    // ──────────────────────────────────────────────────
    // TABLA DE RESPUESTAS EN VIVO
    // ──────────────────────────────────────────────────
    function actualizarRespuestas(respuestas) {
        const tabla = document.getElementById('tabla-respuestas-vivo');
        if (!tabla) return;

        respuestas.forEach(resp => {
            const idElem = 'resp-' + resp.id;
            if (document.getElementById(idElem)) return; // Ya existe

            const fila = document.createElement('div');
            fila.className = 'fila-respuesta' + (resp.es_ganadora ? ' es-ganadora' : '');
            fila.id = idElem;

            // Renderizar contenido según tipo
            let contenidoHtml = '';
            if (resp.contenido_tipo === 'imagen' && resp.contenido_display && resp.contenido_display.startsWith('data:image/')) {
                contenidoHtml = `
                    <div class="respuesta-imagen-container">
                        <img src="${resp.contenido_display}" 
                             alt="Imagen enviada por ${resp.nickname}"
                             class="respuesta-imagen-thumb"
                             onclick="abrirImagenCompleta(this.src, '${resp.nickname}')"
                             title="Clic para ver en tamaño completo">
                        <span style="font-size:0.75rem;color:var(--texto-tenue);display:block;margin-top:0.25rem">📷 Imagen enviada — clic para ampliar</span>
                    </div>`;
            } else {
                contenidoHtml = `<div class="respuesta-contenido">${resp.contenido_display}</div>`;
            }

            fila.innerHTML = `
                <div>
                    <span class="respuesta-nickname">${resp.nickname}</span>
                    <span class="badge-equipo" style="background:${resp.color_hex}22;color:${resp.color_hex};border-color:${resp.color_hex}44;margin-left:0.5rem">
                        ${resp.nombre_grupo}
                    </span>
                </div>
                <span class="respuesta-hora">${resp.hora_envio}</span>
                ${!resp.es_ganadora && !ganadorDeclarado ? `
                <button class="btn-seleccionar-ganador" 
                    onclick="seleccionarGanador(${resp.id}, ${resp.jugador_id}, ${resp.grupo_id})"
                    title="Seleccionar como ganador">
                    🏆 Ganador
                </button>` : ''}
                ${contenidoHtml}
            `;

            tabla.insertBefore(fila, tabla.firstChild);
        });
    }

    function limpiarRespuestas() {
        const tabla = document.getElementById('tabla-respuestas-vivo');
        if (tabla) tabla.innerHTML = '';
    }

    // ──────────────────────────────────────────────────
    // SELECCIONAR GANADOR
    // ──────────────────────────────────────────────────
    window.seleccionarGanador = async function (respuestaId, jugadorId, grupoId) {
        if (ganadorDeclarado) return;

        try {
            const resp = await fetch(URL_GANADOR, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    respuesta_id: respuestaId,
                    jugador_id: jugadorId,
                    grupo_id: grupoId,
                    pregunta_id: preguntaIdActual,
                    partida_id: PARTIDA_ID,
                }),
            });

            const datos = await resp.json();
            if (datos.exito) {
                mostrarToast('🏆 ¡Ganador seleccionado!', 'exito');
            } else {
                mostrarToast(datos.mensaje || 'Error al seleccionar ganador', 'error');
            }
        } catch (err) {
            mostrarToast('Error de conexión', 'error');
        }
    };

    // ──────────────────────────────────────────────────
    // AVANZAR PREGUNTA
    // ──────────────────────────────────────────────────
    async function avanzarPregunta() {
        const btn = document.getElementById('btn-siguiente-pregunta');
        if (btn) btn.disabled = true;

        try {
            const resp = await fetch(URL_SIGUIENTE, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ partida_id: PARTIDA_ID }),
            });

            const datos = await resp.json();
            if (datos.exito) {
                if (datos.juego_finalizado) {
                    mostrarBotonResultados();
                }
            } else {
                mostrarToast(datos.mensaje || 'Error', 'error');
                if (btn) btn.disabled = false;
            }
        } catch (err) {
            mostrarToast('Error de conexión', 'error');
            if (btn) btn.disabled = false;
        }
    }

    // ──────────────────────────────────────────────────
    // UI HELPERS
    // ──────────────────────────────────────────────────
    function mostrarGanadorAdmin(mensaje, colorGanador) {
        const zona = document.getElementById('zona-ganador-admin');
        if (!zona) return;
        zona.style.display = 'block';
        zona.textContent = mensaje || '🏆 ¡Ganador declarado!';
        zona.style.borderColor = colorGanador || 'var(--dorado)';
        zona.style.color = colorGanador || 'var(--dorado-claro)';
    }

    function mostrarBotonSiguiente(actual, total) {
        const btn = document.getElementById('btn-siguiente-pregunta');
        if (!btn) return;
        btn.style.display = 'flex';
        btn.disabled = false;

        if (actual >= total) {
            btn.textContent = '🏁 Ver Resultados Finales';
            btn.onclick = function () {
                window.location.href = BASE_URL + 'admin/resultados.php';
            };
        }
    }

    function ocultarBotonSiguiente() {
        const btn = document.getElementById('btn-siguiente-pregunta');
        if (btn) btn.style.display = 'none';

        const zona = document.getElementById('zona-ganador-admin');
        if (zona) zona.style.display = 'none';
    }

    function mostrarBotonResultados() {
        const btn = document.getElementById('btn-ver-resultados');
        if (btn) btn.style.display = 'flex';
        Polling.detener();
    }

    function actualizarPuntajes(puntajes) {
        const contenedor = document.getElementById('puntajes-live');
        if (!contenedor || !puntajes.length) return;

        contenedor.innerHTML = puntajes.map(p => `
            <div class="puntaje-fila">
                <div class="puntaje-grupo">
                    <div class="punto-color" style="background:${p.color_hex}"></div>
                    <span>${p.nombre}</span>
                </div>
                <span class="puntaje-numero">${p.total_puntos}</span>
            </div>
        `).join('');
    }

    // Iniciar
    init();
});

// ──────────────────────────────────────────────────────
// LIGHTBOX GLOBAL — abrir imagen a tamaño completo
// ──────────────────────────────────────────────────────
window.abrirImagenCompleta = function(src, nickname) {
    const existing = document.getElementById('imagen-lightbox');
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.id = 'imagen-lightbox';
    overlay.className = 'imagen-lightbox-overlay';
    overlay.innerHTML = `
        <button class="imagen-lightbox-close" title="Cerrar">\u2715</button>
        <img src="${src}" alt="Respuesta de ${nickname}">
        <p class="imagen-lightbox-caption">\uD83D\uDCF7 Imagen de <strong>${nickname}</strong> \u2014 clic fuera para cerrar</p>
    `;

    overlay.addEventListener('click', function(e) {
        if (e.target === overlay || e.target.classList.contains('imagen-lightbox-close')) {
            overlay.style.opacity = '0';
            overlay.style.transition = 'opacity 0.2s ease';
            setTimeout(() => overlay.remove(), 200);
        }
    });

    const onKey = function(e) {
        if (e.key === 'Escape') {
            overlay.remove();
            document.removeEventListener('keydown', onKey);
        }
    };
    document.addEventListener('keydown', onKey);

    document.body.appendChild(overlay);
};
