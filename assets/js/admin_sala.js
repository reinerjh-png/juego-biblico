/**
 * admin_sala.js — Lógica del panel de control del administrador durante el juego
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const PARTIDA_ID = parseInt(document.body.dataset.partidaId || '0', 10);
    const BASE_URL   = document.body.dataset.baseUrl || (window.location.pathname.includes('/juego-biblico') ? '/juego-biblico/' : '/');
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const URL_ESTADO    = BASE_URL + 'api/estado_juego.php?partida_id=' + PARTIDA_ID + '&admin=1';
    const URL_GANADOR   = BASE_URL + 'api/seleccionar_ganador.php';
    const URL_SIGUIENTE = BASE_URL + 'api/siguiente_pregunta.php';

    let preguntaIdActual = null;
    let ganadorDeclarado = false;
    let avanzandoPregunta = false;

    function init() {
        Polling.iniciar(URL_ESTADO, manejarEstado, 1500);

        const btnSiguiente = document.getElementById('btn-siguiente-pregunta');
        if (btnSiguiente) {
            btnSiguiente.addEventListener('click', avanzarPregunta);
        }
    }

    function manejarEstado(datos, cambio) {
        if (!datos) return;

        actualizarPuntajes(datos.puntajes || []);

        if (datos.estado === 'finalizada') {
            Polling.detener();
            window.location.href = BASE_URL + 'admin/resultados.php?partida_id=' + PARTIDA_ID;
            return;
        }

        if (datos.estado === 'cancelada' || datos.estado === 'no_encontrada') {
            Polling.detener();
            window.location.href = BASE_URL + 'admin/dashboard.php';
            return;
        }

        if (!datos.pregunta_id) return;

        const nuevaPregunta = datos.pregunta_id !== preguntaIdActual;
        if (nuevaPregunta) {
            preguntaIdActual = datos.pregunta_id;
            ganadorDeclarado = false;
            avanzandoPregunta = false;
            renderizarPregunta(datos);
            limpiarRespuestas();
            ocultarBotonSiguiente();
        }

        if (datos.ganador_declarado && !ganadorDeclarado) {
            ganadorDeclarado = true;
            mostrarGanadorAdmin(datos.mensaje_ganador, datos.color_ganador);
            mostrarBotonSiguiente(datos.pregunta_actual, datos.total_preguntas);
        }

        if (cambio && Array.isArray(datos.respuestas)) {
            actualizarRespuestas(datos.respuestas);
        }
    }

    function renderizarPregunta(datos) {
        const contenedor = document.getElementById('enunciado-activo');
        if (!contenedor) return;

        contenedor.innerHTML = '';
        contenedor.style.animation = 'none';
        contenedor.offsetHeight;
        contenedor.style.animation = 'aparecer 0.4s ease';

        const labels = { opcion_multiple: 'Opción Múltiple', texto_libre: 'Texto Libre', imagen: 'Imagen' };
        const badge = document.createElement('span');
        badge.className = `badge-tipo badge-${datos.tipo}`;
        badge.textContent = labels[datos.tipo] || datos.tipo;
        contenedor.appendChild(badge);

        const progreso = document.createElement('p');
        progreso.className = 'progreso-pregunta-admin';
        progreso.textContent = `Pregunta ${datos.pregunta_actual} de ${datos.total_preguntas}`;
        contenedor.appendChild(progreso);

        const barra = document.createElement('div');
        barra.className = 'barra-progreso';
        const relleno = document.createElement('div');
        relleno.className = 'barra-relleno';
        const totalPregs = Math.max(1, Number(datos.total_preguntas) || 1);
        relleno.style.width = ((datos.pregunta_actual / totalPregs) * 100) + '%';
        barra.appendChild(relleno);
        contenedor.appendChild(barra);

        if (datos.imagen_url) {
            const img = document.createElement('img');
            img.src = datos.imagen_url;
            img.alt = 'Imagen de la pregunta';
            img.className = 'imagen-pregunta-admin';
            contenedor.appendChild(img);
        }

        const enunciado = document.createElement('h2');
        enunciado.className = 'enunciado-admin';
        enunciado.textContent = datos.enunciado || '';
        contenedor.appendChild(enunciado);

        if (datos.tipo === 'opcion_multiple' && Array.isArray(datos.opciones) && datos.opciones.length) {
            const letras = ['A', 'B', 'C', 'D'];
            const listaOpciones = document.createElement('ul');
            listaOpciones.className = 'opciones-admin-lista';
            datos.opciones.forEach((op, idx) => {
                const li = document.createElement('li');
                const strong = document.createElement('strong');
                strong.textContent = `${letras[idx] || idx + 1}) `;
                li.appendChild(strong);
                li.appendChild(document.createTextNode(op.texto || ''));
                listaOpciones.appendChild(li);
            });
            contenedor.appendChild(listaOpciones);
        }

        if (datos.respuesta_correcta) {
            const respCorrecta = document.createElement('div');
            respCorrecta.className = 'respuesta-correcta-admin';
            const strong = document.createElement('strong');
            strong.textContent = '✓ Respuesta: ';
            respCorrecta.appendChild(strong);
            respCorrecta.appendChild(document.createTextNode(datos.respuesta_correcta));
            contenedor.appendChild(respCorrecta);
        }

        if (datos.resena) {
            const details = document.createElement('details');
            details.className = 'ayuda-biblica';
            const summary = document.createElement('summary');
            summary.textContent = '📖 Ver Reseña Bíblica';
            const contenido = document.createElement('div');
            contenido.className = 'ayuda-biblica-contenido';
            contenido.textContent = datos.resena;
            details.appendChild(summary);
            details.appendChild(contenido);
            contenedor.appendChild(details);
        }
    }

    function crearFilaRespuesta(resp) {
        const fila = document.createElement('div');
        fila.className = 'fila-respuesta' + (resp.es_ganadora ? ' es-ganadora' : '');
        fila.id = 'resp-' + resp.id;

        const headerDiv = document.createElement('div');
        const nickSpan = document.createElement('span');
        nickSpan.className = 'respuesta-nickname';
        nickSpan.textContent = resp.nickname || '';

        const badgeEquipo = document.createElement('span');
        badgeEquipo.className = 'badge-equipo';
        const color = /^#[0-9A-Fa-f]{3,8}$/.test(resp.color_hex || '') ? resp.color_hex : '#888888';
        badgeEquipo.style.background = `${color}22`;
        badgeEquipo.style.color = color;
        badgeEquipo.style.borderColor = `${color}44`;
        badgeEquipo.style.marginLeft = '0.5rem';
        badgeEquipo.textContent = resp.nombre_grupo || '';

        headerDiv.appendChild(nickSpan);
        headerDiv.appendChild(badgeEquipo);
        fila.appendChild(headerDiv);

        const horaSpan = document.createElement('span');
        horaSpan.className = 'respuesta-hora';
        horaSpan.textContent = resp.hora_envio || '';
        fila.appendChild(horaSpan);

        if (!resp.es_ganadora && !ganadorDeclarado) {
            const btnGanador = document.createElement('button');
            btnGanador.type = 'button';
            btnGanador.className = 'btn-seleccionar-ganador';
            btnGanador.title = 'Seleccionar como ganador';
            btnGanador.textContent = '🏆 Ganador';
            btnGanador.addEventListener('click', function () {
                seleccionarGanador(resp.id, resp.jugador_id, resp.grupo_id);
            });
            fila.appendChild(btnGanador);
        }

        if (resp.contenido_tipo === 'imagen' && resp.contenido_display && resp.contenido_display.startsWith('data:image/')) {
            const imgContainer = document.createElement('div');
            imgContainer.className = 'respuesta-imagen-container';

            const img = document.createElement('img');
            img.src = resp.contenido_display;
            img.alt = `Imagen enviada por ${resp.nickname || 'jugador'}`;
            img.className = 'respuesta-imagen-thumb';
            img.title = 'Clic para ver en tamaño completo';
            img.addEventListener('click', function () {
                window.abrirImagenCompleta(img.src, resp.nickname || '');
            });

            const hint = document.createElement('span');
            hint.style.cssText = 'font-size:0.75rem;color:var(--texto-tenue);display:block;margin-top:0.25rem';
            hint.textContent = '📷 Imagen enviada — clic para ampliar';

            imgContainer.appendChild(img);
            imgContainer.appendChild(hint);
            fila.appendChild(imgContainer);
        } else {
            const contDiv = document.createElement('div');
            contDiv.className = 'respuesta-contenido';
            contDiv.textContent = resp.contenido_display || '';
            if (resp.es_opcion_correcta) {
                const marca = document.createElement('span');
                marca.style.color = 'var(--exito)';
                marca.textContent = ' [✓ Correcta]';
                contDiv.appendChild(marca);
            }
            fila.appendChild(contDiv);
        }

        return fila;
    }

    function actualizarRespuestas(respuestas) {
        const tabla = document.getElementById('tabla-respuestas-vivo');
        if (!tabla) return;

        if (respuestas.length === 0) {
            if (!tabla.querySelector('.fila-respuesta')) {
                tabla.innerHTML = '<p class="placeholder-respuestas" style="color:var(--texto-tenue);text-align:center;padding:1.5rem 0.5rem;font-size:0.9rem">Esperando respuestas de los jugadores...</p>';
            }
            return;
        }

        const placeholder = tabla.querySelector('.placeholder-respuestas');
        if (placeholder) placeholder.remove();

        // Actualizar estado de filas ya existentes (resaltar ganador y ocultar botones)
        respuestas.forEach(resp => {
            const existente = document.getElementById('resp-' + resp.id);
            if (existente) {
                if (resp.es_ganadora) {
                    existente.classList.add('es-ganadora');
                }
                if (ganadorDeclarado || resp.es_ganadora) {
                    const btn = existente.querySelector('.btn-seleccionar-ganador');
                    if (btn) btn.remove();
                }
            }
        });

        // Insertar nuevas respuestas manteniendo orden DESC (más reciente arriba)
        for (let i = respuestas.length - 1; i >= 0; i--) {
            const resp = respuestas[i];
            if (!document.getElementById('resp-' + resp.id)) {
                const fila = crearFilaRespuesta(resp);
                tabla.insertBefore(fila, tabla.firstChild);
            }
        }
    }

    function limpiarRespuestas() {
        const tabla = document.getElementById('tabla-respuestas-vivo');
        if (tabla) {
            tabla.innerHTML = '<p class="placeholder-respuestas" style="color:var(--texto-tenue);text-align:center;padding:1.5rem 0.5rem;font-size:0.9rem">Esperando respuestas de los jugadores...</p>';
        }
    }

    window.seleccionarGanador = async function (respuestaId, jugadorId, grupoId) {
        if (ganadorDeclarado) return;

        try {
            const resp = await fetch(URL_GANADOR, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                },
                body: JSON.stringify({
                    respuesta_id: respuestaId,
                    jugador_id: jugadorId,
                    grupo_id: grupoId,
                    pregunta_id: preguntaIdActual,
                    partida_id: PARTIDA_ID,
                    csrf_token: CSRF_TOKEN,
                }),
            });

            const datos = await resp.json();
            if (datos.exito) {
                mostrarToast('🏆 ¡Ganador seleccionado!', 'exito');
                Polling.consultar();
            } else {
                mostrarToast(datos.mensaje || 'Error al seleccionar ganador', 'error');
            }
        } catch (err) {
            mostrarToast('Error de conexión', 'error');
        }
    };

    async function avanzarPregunta() {
        if (avanzandoPregunta) return;
        avanzandoPregunta = true;

        const btn = document.getElementById('btn-siguiente-pregunta');
        if (btn) btn.disabled = true;

        try {
            const resp = await fetch(URL_SIGUIENTE, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                },
                body: JSON.stringify({
                    partida_id: PARTIDA_ID,
                    csrf_token: CSRF_TOKEN,
                }),
            });

            const datos = await resp.json();
            if (datos.exito) {
                if (datos.juego_finalizado) {
                    Polling.detener();
                    window.location.href = BASE_URL + 'admin/resultados.php?partida_id=' + PARTIDA_ID;
                    return;
                }
                Polling.consultar();
            } else {
                avanzandoPregunta = false;
                mostrarToast(datos.mensaje || 'Error', 'error');
                if (btn) btn.disabled = false;
            }
        } catch (err) {
            avanzandoPregunta = false;
            mostrarToast('Error de conexión', 'error');
            if (btn) btn.disabled = false;
        }
    }

    function mostrarGanadorAdmin(mensaje, colorGanador) {
        const zona = document.getElementById('zona-ganador-admin');
        if (!zona) return;
        zona.style.display = 'block';
        zona.textContent = mensaje || '🏆 ¡Ganador declarado!';
        const color = /^#[0-9A-Fa-f]{3,8}$/.test(colorGanador || '') ? colorGanador : 'var(--dorado)';
        zona.style.borderColor = color;
        zona.style.color = color;
    }

    function mostrarBotonSiguiente(actual, total) {
        const btn = document.getElementById('btn-siguiente-pregunta');
        if (!btn) return;
        btn.style.display = 'flex';
        btn.disabled = false;
        btn.textContent = (actual >= total) ? '🏁 Ver Resultados Finales' : 'Siguiente Pregunta →';
    }

    function ocultarBotonSiguiente() {
        const btn = document.getElementById('btn-siguiente-pregunta');
        if (btn) {
            btn.style.display = 'none';
            btn.disabled = false;
            btn.textContent = 'Siguiente Pregunta →';
        }

        const zona = document.getElementById('zona-ganador-admin');
        if (zona) zona.style.display = 'none';
    }

    function actualizarPuntajes(puntajes) {
        const contenedor = document.getElementById('puntajes-live');
        if (!contenedor || !puntajes.length) return;

        contenedor.innerHTML = '';
        puntajes.forEach(p => {
            const fila = document.createElement('div');
            fila.className = 'puntaje-fila';

            const grupo = document.createElement('div');
            grupo.className = 'puntaje-grupo';

            const punto = document.createElement('div');
            punto.className = 'punto-color';
            const color = /^#[0-9A-Fa-f]{3,8}$/.test(p.color_hex || '') ? p.color_hex : '#888888';
            punto.style.background = color;

            const nombre = document.createElement('span');
            nombre.textContent = p.nombre || '';

            grupo.appendChild(punto);
            grupo.appendChild(nombre);

            const numero = document.createElement('span');
            numero.className = 'puntaje-numero';
            numero.textContent = String(p.total_puntos ?? 0);

            fila.appendChild(grupo);
            fila.appendChild(numero);
            contenedor.appendChild(fila);
        });
    }

    init();
});

window.abrirImagenCompleta = function (src, nickname) {
    const existing = document.getElementById('imagen-lightbox');
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.id = 'imagen-lightbox';
    overlay.className = 'imagen-lightbox-overlay';

    const closeBtn = document.createElement('button');
    closeBtn.className = 'imagen-lightbox-close';
    closeBtn.title = 'Cerrar';
    closeBtn.textContent = '✕';

    const img = document.createElement('img');
    img.src = src;
    img.alt = `Respuesta de ${nickname || ''}`;

    const caption = document.createElement('p');
    caption.className = 'imagen-lightbox-caption';
    caption.appendChild(document.createTextNode('📷 Imagen de '));
    const strong = document.createElement('strong');
    strong.textContent = nickname || '';
    caption.appendChild(strong);
    caption.appendChild(document.createTextNode(' — clic fuera para cerrar'));

    overlay.appendChild(closeBtn);
    overlay.appendChild(img);
    overlay.appendChild(caption);

    overlay.addEventListener('click', function (e) {
        if (e.target === overlay || e.target.classList.contains('imagen-lightbox-close')) {
            overlay.style.opacity = '0';
            overlay.style.transition = 'opacity 0.2s ease';
            setTimeout(() => overlay.remove(), 200);
        }
    });

    const onKey = function (e) {
        if (e.key === 'Escape') {
            overlay.remove();
            document.removeEventListener('keydown', onKey);
        }
    };
    document.addEventListener('keydown', onKey);

    document.body.appendChild(overlay);
};
