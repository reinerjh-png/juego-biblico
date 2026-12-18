<?php
/**
 * jugador/resultados.php — Pantalla de resultados finales para jugadores
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

if (!jugadorEstaRegistrado()) {
    redirigir('index.php');
}

$db       = obtenerConexion();
$sesion   = obtenerSesionJugador();
$jugId    = $sesion['jugador_id'];
$partId   = $sesion['partida_id'];
$grupoId  = $sesion['grupo_id'];

// Obtener detalles de la partida y verificar jugador activo
$stmtP = $db->prepare("
    SELECT p.estado, p.codigo_sala
    FROM partidas p
    JOIN jugadores j ON j.partida_id = p.id AND j.id = ? AND j.activo = 1
    WHERE p.id = ?
");
$stmtP->execute([$jugId, $partId]);
$partida = $stmtP->fetch();

if (!$partida || $partida['estado'] === 'cancelada') {
    limpiarSesionJugador();
    redirigir('index.php');
}

if ($partida['estado'] === 'esperando') {
    redirigir('jugador/sala_espera.php');
} elseif ($partida['estado'] === 'en_juego') {
    redirigir('jugador/pregunta.php');
}

$puntajes = obtenerPuntajesPorPartida($partId);
$empate   = analizarEmpatePuntajes($puntajes);

// Calcular posición considerando empates
$posicionJugador = -1;
$puntosJugador   = 0;
foreach ($puntajes as $p) {
    if ((int)$p['id'] === $grupoId) {
        $puntosJugador = (int)$p['total_puntos'];
        $posicionJugador = 1;
        foreach ($puntajes as $otro) {
            if ((int)$otro['total_puntos'] > $puntosJugador) {
                $posicionJugador++;
            }
        }
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="<?= htmlspecialchars(obtenerTokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Resultados Finales — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css?v=<?= VERSION_APP ?>">
    <style>
        .confeti {
            position: fixed;
            width: 10px;
            height: 10px;
            background-color: #f00;
            z-index: 9999;
            pointer-events: none;
            top: -10px;
            animation: caer 3s linear infinite;
        }
        @keyframes caer {
            0% { transform: translateY(0) rotate(0deg); opacity: 1; }
            100% { transform: translateY(100vh) rotate(360deg); opacity: 0; }
        }
    </style>
</head>
<body class="pagina-admin" style="display:flex;align-items:center;min-height:100dvh">

<!-- Confeti si quedó primero -->
<?php if ($posicionJugador === 1): ?>
<div id="confeti-container">
</div>
<script>
    function crearConfeti() {
        const colores = ['#F0C96E', '#C9A84C', '#2DC653', '#4CC9F0', '#F72585', '#E63946'];
        const container = document.getElementById('confeti-container');
        for (let i = 0; i < 50; i++) {
            const confeti = document.createElement('div');
            confeti.className = 'confeti';
            confeti.style.left = Math.random() * 100 + 'vw';
            confeti.style.backgroundColor = colores[Math.floor(Math.random() * colores.length)];
            confeti.style.animationDuration = Math.random() * 2 + 2 + 's';
            confeti.style.animationDelay = Math.random() * 2 + 's';
            container.appendChild(confeti);
        }
        // Desvanecer el confeti para que la celebración dure exactamente 7 segundos en total
        setTimeout(detenerConfeti, 6200);
    }
    crearConfeti();
</script>
<?php endif; ?>

<main class="pagina-resultados-jugador animar-entrar">
    
    <?php if ($posicionJugador === 1 && !$empate['empate_primero']): ?>
        <h1 style="font-size:3rem;margin-bottom:0.5rem">🏆</h1>
        <h2 style="color:var(--dorado-claro);font-size:2rem;margin-bottom:1rem">¡FELICIDADES!</h2>
        <p style="font-size:1.1rem;color:var(--blanco-suave)">Tu equipo es el Campeón</p>
    <?php elseif ($posicionJugador === 1 && $empate['empate_primero']): ?>
        <h1 style="font-size:3rem;margin-bottom:0.5rem">🤝</h1>
        <h2 style="color:var(--dorado-claro);font-size:1.8rem;margin-bottom:1rem">¡EMPATE EN EL 1.º LUGAR!</h2>
        <p style="font-size:1.1rem;color:var(--blanco-suave)">Tu equipo compartió el primer puesto</p>
    <?php else: ?>
        <h1 style="font-size:3rem;margin-bottom:0.5rem">🌟</h1>
        <h2 style="color:var(--dorado-claro);font-size:1.5rem;margin-bottom:1rem">Juego Terminado</h2>
        <p style="font-size:1.1rem;color:var(--blanco-suave)">
            ¡Gran esfuerzo! Quedaron en el <strong style="color:var(--dorado)">puesto #<?= $posicionJugador ?></strong>
        </p>
    <?php endif; ?>

    <div class="tarjeta" style="margin-top:2rem;padding:2rem 1.5rem">
        <h3 style="margin-bottom:1.5rem;font-size:1.1rem;color:var(--texto-secundario)">Tabla de Posiciones</h3>
        
        <div style="display:flex;flex-direction:column;gap:0.75rem">
            <?php foreach ($puntajes as $idx => $p): 
                $esMiGrupo = ((int)$p['id'] === $grupoId);
            ?>
            <div style="
                display:flex;align-items:center;justify-content:space-between;
                padding:1rem;border-radius:var(--radio-md);
                background:<?= $esMiGrupo ? 'rgba(201,168,76,0.1)' : 'var(--fondo-card)' ?>;
                border:1px solid <?= $esMiGrupo ? 'var(--dorado)' : 'var(--borde-sutil)' ?>;
            ">
                <div style="display:flex;align-items:center;gap:1rem">
                    <strong style="color:var(--dorado);font-family:var(--fuente-titulo);font-size:1.2rem">
                        <?= $idx + 1 ?>
                    </strong>
                    <div style="display:flex;align-items:center;gap:0.5rem">
                        <div style="width:12px;height:12px;border-radius:50%;background:<?= htmlspecialchars($p['color_hex']) ?>"></div>
                        <span style="font-weight:600;color:var(--blanco-suave)">
                            <?= htmlspecialchars($p['nombre']) ?> <?= $esMiGrupo ? '(Tú)' : '' ?>
                        </span>
                    </div>
                </div>
                <strong style="font-family:var(--fuente-titulo);color:var(--dorado-claro);font-size:1.2rem">
                    <?= $p['total_puntos'] ?>
                </strong>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Zona donde se carga la elección de castigos por AJAX -->
    <div id="zona-castigo" style="margin-top:2rem;">
        <div class="spinner"></div> Sincronizando resultados...
    </div>

    <div style="margin-top:3rem;margin-bottom:2rem">
        <a href="<?= RUTA_BASE ?>index.php" class="btn btn-contorno btn-grande">
            🏠 Volver al Inicio
        </a>
    </div>

</main>

<script>
    const JUGADOR_ID = <?= $jugId ?>;
    const PARTIDA_ID = <?= $partId ?>;
    const BASE_URL = '<?= htmlspecialchars(RUTA_BASE, ENT_QUOTES, 'UTF-8') ?>';
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let pollInterval = null;
    let _ultimaClaveUI = null; // Clave del último estado renderizado (evita parpadeo)

    // ─── Acciones del jugador ──────────────────────────────────

    async function votar(voto) {
        const btnSi = document.getElementById('btn-votar-si');
        const btnNo = document.getElementById('btn-votar-no');
        try {
            if (btnSi) btnSi.disabled = true;
            if (btnNo) btnNo.disabled = true;

            const resp = await fetch(BASE_URL + 'api/votar_castigo.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                },
                body: JSON.stringify({ voto: voto, csrf_token: CSRF_TOKEN })
            });
            const resData = await resp.json();
            if (!resData.exito) {
                if (btnSi) btnSi.disabled = false;
                if (btnNo) btnNo.disabled = false;
                alert(resData.mensaje || 'No se pudo registrar el voto.');
                return;
            }
            _ultimaClaveUI = null;
            obtenerEstadoCastigo();
        } catch(e) {
            if (btnSi) btnSi.disabled = false;
            if (btnNo) btnNo.disabled = false;
        }
    }

    async function asignarCastigo(id) {
        const botones = document.querySelectorAll('.btn-elegir-castigo');
        try {
            botones.forEach(b => b.disabled = true);
            const resp = await fetch(BASE_URL + 'api/seleccionar_castigo.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN,
                },
                body: JSON.stringify({ castigo_id: id, csrf_token: CSRF_TOKEN })
            });
            const resData = await resp.json();
            if (!resData.exito) {
                botones.forEach(b => b.disabled = false);
                alert(resData.mensaje || 'No se pudo asignar el castigo.');
                return;
            }
            _ultimaClaveUI = null;
            obtenerEstadoCastigo();
        } catch(e) {
            botones.forEach(b => b.disabled = false);
        }
    }

    // ─── Polling principal ─────────────────────────────────────

    async function obtenerEstadoCastigo() {
        try {
            const res = await fetch(
                BASE_URL + 'api/estado_castigo.php?partida_id=' + PARTIDA_ID
            );
            const data = await res.json();

            const zona = document.getElementById('zona-castigo');

            // Sin módulo de castigo en esta partida
            if (!data.con_castigo) {
                if (pollInterval) clearInterval(pollInterval);
                zona.innerHTML = '';
                return;
            }

            if (data.estado === 'empate') {
                if (pollInterval) clearInterval(pollInterval);
                renderizarSiCambio('empate', () => {
                    zona.innerHTML = `
                    <div class="alerta alerta-info animar-entrar" style="margin-top:2rem">
                        🤝 Hubo un empate en el marcador, por lo que no se aplicará castigo automático.
                    </div>`;
                });
                return;
            }

            // ── Castigo ya asignado ──────────────────────────
            if (data.estado === 'asignado') {
                if (pollInterval) clearInterval(pollInterval);
                if (data.soy_perdedor) {
                    renderizarSiCambio('asignado-perdedor', () => {
                        zona.innerHTML = `
                        <div class="sobre-castigo animar-entrar">
                            <span class="sobre-icono">⚡</span>
                            <h3 style="color:var(--error);margin-bottom:0.5rem">¡TIENEN UN CASTIGO!</h3>
                            <p style="color:var(--blanco-suave)">El equipo ganador decidió que deben:</p>
                            <div class="sobre-castigo-texto" style="margin-top:1rem;padding:1rem;border:1px dashed rgba(230,57,70,0.5);border-radius:var(--radio-md)">
                                "${escapeHtml(data.descripcion)}"
                            </div>
                        </div>`;
                    });
                } else {
                    renderizarSiCambio('asignado-ganador', () => {
                        zona.innerHTML = `
                        <div class="alerta alerta-exito animar-entrar" style="margin-top:2rem">
                            El castigo <strong>"${escapeHtml(data.descripcion)}"</strong> ha sido asignado
                            al equipo <strong>${escapeHtml(data.nombre_perdedor)}</strong>.
                        </div>`;
                    });
                }
                return;
            }

            // ── Fase de votación ─────────────────────────────
            if (data.estado === 'votacion') {

                // --- Votación rechazada ---
                if (data.decision === 'rechazado') {
                    if (pollInterval) clearInterval(pollInterval);
                    renderizarSiCambio('rechazado', () => {
                        zona.innerHTML = `
                        <div class="alerta animar-entrar" style="margin-top:2rem">
                            El equipo ganador decidió que <strong>no habrá castigo</strong> en esta partida.
                        </div>`;
                    });
                    return;
                }

                // --- Votación aprobada → eligiendo castigo ---
                if (data.decision === 'aprobado') {
                    if (data.es_ganador) {
                        // Clave estable: no cambia aunque el servidor repita los mismos castigos
                        renderizarSiCambio('aprobado-ganador-eligiendo', () => {
                            let html = `
                            <div class="tarjeta animar-entrar">
                                <h3 style="color:var(--dorado);margin-bottom:1rem">Elijan el castigo</h3>
                                <p style="color:var(--blanco-suave);margin-bottom:1rem">
                                    La votación fue aprobada. Selecciona un castigo rápidamente para el equipo perdedor:
                                </p>
                                <div style="display:flex;flex-direction:column;gap:0.5rem">`;
                            data.castigos.forEach(c => {
                                html += `<button class="btn btn-contorno btn-elegir-castigo"
                                    onclick="asignarCastigo(${c.id})"
                                    style="text-align:left;padding:0.75rem">
                                    ⚡ ${escapeHtml(c.descripcion)}
                                </button>`;
                            });
                            html += `</div></div>`;
                            zona.innerHTML = html;
                        });
                    } else {
                        renderizarSiCambio('aprobado-esperando-seleccion', () => {
                            zona.innerHTML = `
                            <div class="alerta animar-entrar" style="margin-top:2rem">
                                La votación fue aprobada. El equipo ganador está seleccionando el castigo...
                                <div class="spinner" style="display:inline-block;width:15px;height:15px;margin-left:0.5rem"></div>
                            </div>`;
                        });
                    }
                    return;
                }

                // --- Votación pendiente ---
                if (data.decision === 'pendiente') {
                    if (data.es_ganador && !data.ya_voto) {
                        // Clave incluye conteo para refrescar el contador sin parpadear botones
                        renderizarSiCambio(`pendiente-votar-${data.votos_si}-${data.votos_no}`, () => {
                            zona.innerHTML = `
                            <div class="tarjeta animar-entrar">
                                <h3 style="color:var(--dorado-claro);margin-bottom:0.5rem">¿Castigar al equipo perdedor?</h3>
                                <p style="color:var(--blanco-suave);margin-bottom:1.5rem">Todos los integrantes de tu equipo deben votar.</p>
                                <div style="display:flex;gap:1rem;justify-content:center">
                                    <button id="btn-votar-si" class="btn btn-dorado btn-grande" style="flex:1" onclick="votar(1)">SÍ 👍</button>
                                    <button id="btn-votar-no" class="btn btn-contorno btn-grande" style="flex:1;border-color:var(--error);color:var(--error)" onclick="votar(0)">NO 👎</button>
                                </div>
                                <p style="font-size:0.85rem;color:var(--texto-secundario);margin-top:1rem;text-align:center">
                                    Votos actuales: <strong style="color:var(--exito)">${data.votos_si} Sí</strong>
                                    | <strong style="color:var(--error)">${data.votos_no} No</strong><br>
                                    De ${data.total_ganadores} integrantes en total
                                </p>
                            </div>`;
                        });

                    } else if (data.es_ganador && data.ya_voto) {
                        renderizarSiCambio(`pendiente-ya-voto-${data.votos_si}-${data.votos_no}`, () => {
                            zona.innerHTML = `
                            <div class="tarjeta animar-entrar" style="text-align:center">
                                <h3 style="color:var(--dorado-claro);margin-bottom:1rem">¡Has Votado!</h3>
                                <p style="color:var(--blanco-suave);">Esperando a tus compañeros de equipo...
                                    <div class="spinner" style="display:inline-block;width:15px;height:15px;margin-left:0.5rem"></div>
                                </p>
                                <p style="font-size:0.85rem;color:var(--texto-secundario);margin-top:1rem">
                                    Votos actuales: <strong style="color:var(--exito)">${data.votos_si} Sí</strong>
                                    | <strong style="color:var(--error)">${data.votos_no} No</strong><br>
                                    De ${data.total_ganadores} integrantes en total
                                </p>
                            </div>`;
                        });

                    } else {
                        renderizarSiCambio('pendiente-perdedor-espera', () => {
                            zona.innerHTML = `
                            <div class="alerta animar-entrar" style="margin-top:2rem">
                                El equipo ganador está votando si aplicarles un castigo...
                                <div class="spinner" style="display:inline-block;width:15px;height:15px;margin-left:0.5rem"></div>
                            </div>`;
                        });
                    }
                }
            }

        } catch(e) {}
    }

    // ─── Helpers ───────────────────────────────────────────────

    /**
     * Solo llama a renderFn() si la clave de estado cambió.
     * Evita re-renderizar el DOM cuando el servidor devuelve el mismo estado,
     * eliminando el parpadeo cíclico en todos los estados de la UI.
     */
    function renderizarSiCambio(clave, renderFn) {
        if (_ultimaClaveUI === clave) return;
        _ultimaClaveUI = clave;
        renderFn();
    }

    /**
     * Detiene y elimina el confeti cuando inicia la fase de castigo.
     * Solo actúa la primera vez (idempotente).
     */
    function detenerConfeti() {
        const container = document.getElementById('confeti-container');
        if (container) {
            container.style.transition = 'opacity 0.8s ease';
            container.style.opacity = '0';
            setTimeout(() => container.remove(), 800);
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Iniciar polling
    obtenerEstadoCastigo();
    pollInterval = setInterval(obtenerEstadoCastigo, 3000);

</script>
</body>
</html>
