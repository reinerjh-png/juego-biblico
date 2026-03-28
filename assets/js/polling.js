/**
 * polling.js — Núcleo de long-polling para sincronización en tiempo real
 * Maneja las peticiones periódicas al servidor y distribuye los eventos.
 */

'use strict';

const Polling = (function () {
    let intervalId       = null;
    let intervaloMs      = 2000;
    let urlEndpoint      = '';
    let callbackEstado   = null;
    let ultimoEstado     = null;
    let ejecutando       = false;

    /**
     * Inicia el polling
     * @param {string} url - Endpoint a consultar
     * @param {function} callback - Función a llamar con los datos recibidos
     * @param {number} intervalo - Milisegundos entre peticiones
     */
    function iniciar(url, callback, intervalo = 2000) {
        if (ejecutando) detener();

        urlEndpoint    = url;
        callbackEstado = callback;
        intervaloMs    = intervalo;
        ejecutando     = true;

        // Primera consulta inmediata
        consultar();

        intervalId = setInterval(consultar, intervaloMs);
    }

    /**
     * Realiza una consulta al servidor
     */
    async function consultar() {
        if (!ejecutando) return;

        try {
            const respuesta = await fetch(urlEndpoint, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });

            if (!respuesta.ok) {
                console.warn('[Polling] Respuesta HTTP:', respuesta.status);
                return;
            }

            const datos = await respuesta.json();

            // Detectar cambios y notificar
            const estadoActual = JSON.stringify(datos);
            const cambioDetectado = estadoActual !== ultimoEstado;
            ultimoEstado = estadoActual;

            if (callbackEstado) {
                callbackEstado(datos, cambioDetectado);
            }

        } catch (err) {
            console.warn('[Polling] Error de red:', err.message);
        }
    }

    /**
     * Detiene el polling
     */
    function detener() {
        if (intervalId) {
            clearInterval(intervalId);
            intervalId = null;
        }
        ejecutando = false;
        ultimoEstado = null;
    }

    /**
     * Cambia el intervalo en tiempo de ejecución
     */
    function cambiarIntervalo(nuevoIntervalo) {
        if (ejecutando) {
            detener();
            iniciar(urlEndpoint, callbackEstado, nuevoIntervalo);
        }
    }

    return { iniciar, detener, cambiarIntervalo, consultar };
})();

// ──────────────────────────────────────────────────────
// UTILIDADES DE NOTIFICACIÓN (TOASTS)
// ──────────────────────────────────────────────────────
function mostrarToast(mensaje, tipo = 'info') {
    let contenedor = document.getElementById('contenedor-toasts');
    if (!contenedor) {
        contenedor = document.createElement('div');
        contenedor.id = 'contenedor-toasts';
        document.body.appendChild(contenedor);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${tipo}`;
    toast.textContent = mensaje;

    contenedor.appendChild(toast);

    setTimeout(() => {
        toast.remove();
    }, 3100);
}

// ──────────────────────────────────────────────────────
// UTILIDADES DE DOM
// ──────────────────────────────────────────────────────
function $(selector, contexto = document) {
    return contexto.querySelector(selector);
}

function $$(selector, contexto = document) {
    return [...contexto.querySelectorAll(selector)];
}

function formatearHora(fecha) {
    if (!fecha) return '';
    const d = new Date(fecha);
    const mm = String(d.getMinutes()).padStart(2, '0');
    const ss = String(d.getSeconds()).padStart(2, '0');
    const ms = String(d.getMilliseconds()).padStart(3, '0');
    return `${mm}:${ss}.${ms}`;
}

function formatearHoraLocal() {
    const ahora = new Date();
    const mm = String(ahora.getMinutes()).padStart(2, '0');
    const ss = String(ahora.getSeconds()).padStart(2, '0');
    const ms = String(ahora.getMilliseconds()).padStart(3, '0');
    return `${mm}:${ss}.${ms}`;
}
