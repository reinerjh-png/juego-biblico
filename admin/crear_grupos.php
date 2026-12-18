<?php
/**
 * admin/crear_grupos.php — Configurar grupos/equipos de la nueva partida
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db      = obtenerConexion();
$error   = '';
$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirCsrfHtml();
    $cantidadGrupos = (int)($_POST['cantidad_grupos'] ?? 0);
    $jugadoresPorGrupo = $_POST['jugadores_por_grupo'] ?? [];
    $clonarDe = (int)($_GET['clonar_de'] ?? $_POST['clonar_de'] ?? 0);

    if ($cantidadGrupos < MIN_GRUPOS || $cantidadGrupos > MAX_GRUPOS) {
        $error = "La cantidad de grupos debe estar entre " . MIN_GRUPOS . " y " . MAX_GRUPOS . ".";
    } else {
        try {
            $db->beginTransaction();

            // Generar código único de 8 caracteres
            $codigoSala = '';
            for ($intento = 0; $intento < 10; $intento++) {
                $candidato = generarCodigoSala();
                $stmtChk = $db->prepare("SELECT id FROM partidas WHERE codigo_sala = ? LIMIT 1");
                $stmtChk->execute([$candidato]);
                if (!$stmtChk->fetchColumn()) {
                    $codigoSala = $candidato;
                    break;
                }
            }
            if ($codigoSala === '') {
                throw new RuntimeException('No se pudo generar un código de sala único.');
            }

            $conCastigo = isset($_POST['con_castigo']) ? 1 : 0;
            $stmt = $db->prepare("
                INSERT INTO partidas (codigo_sala, estado, total_preguntas, con_castigo, pregunta_actual) 
                VALUES (?, 'esperando', 0, ?, 0)
            ");
            $stmt->execute([$codigoSala, $conCastigo]);
            $partidaId = (int)$db->lastInsertId();

            // Crear los grupos
            $colores = COLORES_GRUPOS;
            for ($i = 0; $i < $cantidadGrupos; $i++) {
                $color        = $colores[$i % count($colores)];
                $maxJugadores = max(1, min((int)($jugadoresPorGrupo[$i] ?? 4), MAX_JUGADORES_GRUPO));

                $stmt2 = $db->prepare("
                    INSERT INTO grupos (partida_id, nombre, color_hex, maximo_jugadores)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt2->execute([$partidaId, 'Equipo ' . $color['nombre'], $color['hex'], $maxJugadores]);
            }

            // Lógica de clonación
            if ($clonarDe > 0) {
                $stmtPregsOrg = $db->prepare("SELECT * FROM preguntas WHERE partida_id = ? ORDER BY orden ASC");
                $stmtPregsOrg->execute([$clonarDe]);
                $preguntasOrg = $stmtPregsOrg->fetchAll();
                $totalClonadas = 0;

                foreach ($preguntasOrg as $preg) {
                    $stmtInsPreg = $db->prepare("
                        INSERT INTO preguntas (partida_id, orden, tipo, enunciado, resena_biblica, imagen_url, respuesta_correcta, estado)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente')
                    ");
                    $stmtInsPreg->execute([
                        $partidaId, $preg['orden'], $preg['tipo'], $preg['enunciado'],
                        $preg['resena_biblica'], $preg['imagen_url'], $preg['respuesta_correcta']
                    ]);
                    $nuevaPregId = (int)$db->lastInsertId();
                    $totalClonadas++;

                    if ($preg['tipo'] === 'opcion_multiple') {
                        $stmtOpc = $db->prepare("SELECT * FROM opciones WHERE pregunta_id = ?");
                        $stmtOpc->execute([$preg['id']]);
                        foreach ($stmtOpc->fetchAll() as $opc) {
                            $db->prepare("INSERT INTO opciones (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)")
                               ->execute([$nuevaPregId, $opc['texto'], $opc['es_correcta']]);
                        }
                    }
                }

                if ($totalClonadas > 0) {
                    $db->prepare("UPDATE partidas SET total_preguntas = ? WHERE id = ?")->execute([$totalClonadas, $partidaId]);
                }
            }

            $db->commit();

            // Redirigir a editar partida (pestaña preguntas)
            header("Location: " . RUTA_BASE . "admin/editar_partida.php?partida_id=" . $partidaId . "&tab=preguntas");
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = 'Ocurrió un error al crear la partida. Intenta de nuevo.';
        }
    }
}

$coloresDisponibles = COLORES_GRUPOS;
$clonarDe = (int)($_GET['clonar_de'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Crear Grupos — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css">
</head>
<body class="pagina-admin">
<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo" class="icono" style="width:36px;height:auto;filter:drop-shadow(0 0 8px rgba(201,168,76,0.5));">
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= NOMBRE_APP ?> · Admin</span>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/dashboard.php">← Dashboard</a>
    </nav>
</header>

<main class="admin-contenido" style="max-width:900px">
    <h1 style="margin-bottom:0.25rem">Crear Nueva Partida</h1>
    <p style="color:var(--texto-secundario);margin-bottom:2rem">Configura los equipos que participarán en esta ronda.</p>

    <?php if ($error): ?>
    <div class="alerta alerta-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($clonarDe > 0): ?>
    <div class="alerta alerta-info" style="margin-bottom:1.5rem">
        🔄 <strong>Clonación Activa:</strong> Las preguntas de la partida anterior se copiarán automáticamente a esta nueva partida. Solo necesitas definir los equipos para jugar otra vez.
    </div>
    <?php endif; ?>

    <form method="POST" action="crear_grupos.php<?= $clonarDe > 0 ? '?clonar_de=' . $clonarDe : '' ?>" id="form-grupos">
        <?= campoCsrf() ?>
        <input type="hidden" name="clonar_de" value="<?= $clonarDe ?>">
        <!-- Cantidad de grupos -->
        <div class="tarjeta" style="margin-bottom:1.5rem">
            <h2 style="font-size:1.2rem;margin-bottom:1rem">¿Cuántos equipos participarán?</h2>
            <div style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:0.75rem">
                    <button type="button" id="btn-menos" class="btn btn-contorno" style="width:48px;height:48px;padding:0;font-size:1.3rem;flex-shrink:0" aria-label="Reducir grupos">−</button>
                    <span id="display-cantidad" style="font-family:var(--fuente-titulo);font-size:2.5rem;color:var(--dorado-claro);min-width:2.5rem;text-align:center">2</span>
                    <button type="button" id="btn-mas" class="btn btn-contorno" style="width:48px;height:48px;padding:0;font-size:1.3rem;flex-shrink:0" aria-label="Agregar grupos">+</button>
                </div>
                <p style="color:var(--texto-secundario)">equipos (mínimo <?= MIN_GRUPOS ?>, máximo <?= MAX_GRUPOS ?>)</p>
            </div>
            <input type="hidden" name="cantidad_grupos" id="cantidad_grupos" value="2">
        </div>

        <!-- Configuración por grupo -->
        <div id="contenedor-grupos" class="grid-grupos-config" style="margin-bottom:1.5rem"></div>

        <!-- Opciones de castigo -->
        <div class="tarjeta" style="margin-bottom:1.5rem">
            <h2 style="font-size:1.2rem;margin-bottom:1rem">Opciones adicionales</h2>
            <div class="grupo-campo" style="display:flex;align-items:center;gap:0.75rem">
                <input type="checkbox" name="con_castigo" id="con_castigo" value="1" checked style="width:20px;height:20px;accent-color:var(--exito);cursor:pointer">
                <label for="con_castigo" class="etiqueta" style="margin:0;cursor:pointer">
                    Habilitar selección de castigo para el equipo perdedor al final de la partida.
                </label>
            </div>
        </div>

        <div style="display:flex;gap:0.75rem;flex-direction:column;margin-top:1.5rem">
            <button type="submit" class="btn btn-dorado btn-grande btn-bloque">
                Crear Partida y Configurar Preguntas →
            </button>
            <a href="<?= RUTA_BASE ?>admin/dashboard.php" class="btn btn-contorno btn-bloque"  style="text-align:center">Cancelar</a>
        </div>
    </form>
</main>

<script>
const COLORES = <?= json_encode(COLORES_GRUPOS) ?>;
let cantidadActual = 2;

function actualizarGrupos() {
    const contenedor = document.getElementById('contenedor-grupos');
    contenedor.innerHTML = '';

    for (let i = 0; i < cantidadActual; i++) {
        const color = COLORES[i % COLORES.length];
        const div = document.createElement('div');
        div.className = 'tarjeta-grupo-config';
        div.style.borderColor  = color.hex;
        div.style.boxShadow    = `0 0 20px ${color.hex}22`;

        div.innerHTML = `
            <div class="grupo-config-nombre" style="color:${color.hex}">
                ⬤ Equipo ${color.nombre}
            </div>
            <div class="grupo-campo">
                <label class="etiqueta" for="jugadores_${i}">Máximo de jugadores</label>
                <input type="number" 
                       id="jugadores_${i}"
                       name="jugadores_por_grupo[${i}]"
                       class="campo-texto"
                       min="1" max="10" value="4"
                       style="max-width:120px">
            </div>
        `;
        contenedor.appendChild(div);
    }
}

document.getElementById('btn-menos').addEventListener('click', function() {
    if (cantidadActual > <?= MIN_GRUPOS ?>) {
        cantidadActual--;
        document.getElementById('display-cantidad').textContent = cantidadActual;
        document.getElementById('cantidad_grupos').value = cantidadActual;
        actualizarGrupos();
    }
});

document.getElementById('btn-mas').addEventListener('click', function() {
    if (cantidadActual < <?= MAX_GRUPOS ?>) {
        cantidadActual++;
        document.getElementById('display-cantidad').textContent = cantidadActual;
        document.getElementById('cantidad_grupos').value = cantidadActual;
        actualizarGrupos();
    }
});

// Inicializar
actualizarGrupos();
</script>
</body>
</html>
