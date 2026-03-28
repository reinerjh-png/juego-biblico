<?php
/**
 * admin/crear_preguntas.php — Crear/editar las preguntas de la ronda
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db        = obtenerConexion();
$partidaId = (int)($_GET['partida_id'] ?? 0);
$nueva     = isset($_GET['nueva']);
$error     = '';
$mensaje   = '';

if (!$partidaId) {
    redirigir('admin/dashboard.php');
}

// Verificar que la partida existe
$stmtP = $db->prepare("SELECT * FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$partida = $stmtP->fetch();
if (!$partida) redirigir('admin/dashboard.php');

// ──────────────────────────────────────────────────
// PROCESAR GUARDADO DE PREGUNTAS
// ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'agregar_pregunta') {
        $tipo             = $_POST['tipo'] ?? 'opcion_multiple';
        $enunciado        = limpiarTexto($_POST['enunciado'] ?? '');
        $resena           = limpiarTexto($_POST['resena_biblica'] ?? '');
        $respuestaCorrecta= limpiarTexto($_POST['respuesta_correcta'] ?? '');

        if (empty($enunciado)) {
            $error = 'El enunciado no puede estar vacío.';
        } else {
            // Calcular orden
            $stmtOrden = $db->prepare("SELECT COALESCE(MAX(orden), 0) + 1 FROM preguntas WHERE partida_id = ?");
            $stmtOrden->execute([$partidaId]);
            $orden = (int)$stmtOrden->fetchColumn();

            // Manejar imagen si aplica
            $imagenUrl = null;
            if ($tipo === 'imagen' && isset($_FILES['imagen_pregunta']) && $_FILES['imagen_pregunta']['error'] === UPLOAD_ERR_OK) {
                $imagenUrl = subirImagenPregunta($_FILES['imagen_pregunta']);
                if (!$imagenUrl) {
                    $error = 'Error al subir la imagen. Verifica formato (jpg/png/webp) y tamaño (máx 2MB).';
                }
            }

            if (!$error) {
                $stmtIns = $db->prepare("
                    INSERT INTO preguntas (partida_id, orden, tipo, enunciado, resena_biblica, imagen_url, respuesta_correcta)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([$partidaId, $orden, $tipo, $enunciado, $resena ?: null, $imagenUrl, $respuestaCorrecta ?: null]);
                $preguntaId = (int)$db->lastInsertId();

                // Guardar opciones si es opción múltiple
                if ($tipo === 'opcion_multiple') {
                    $opciones        = $_POST['opciones'] ?? [];
                    $correctaIndex   = (int)($_POST['opcion_correcta'] ?? -1);

                    foreach ($opciones as $idx => $opcionTexto) {
                        $opcionTexto = limpiarTexto($opcionTexto);
                        if (!empty($opcionTexto)) {
                            $esCorrecta = ($idx === $correctaIndex) ? 1 : 0;
                            $stmtOp = $db->prepare("
                                INSERT INTO opciones (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)
                            ");
                            $stmtOp->execute([$preguntaId, $opcionTexto, $esCorrecta]);

                            if ($esCorrecta) {
                                $db->prepare("UPDATE preguntas SET respuesta_correcta = ? WHERE id = ?")
                                   ->execute([$opcionTexto, $preguntaId]);
                            }
                        }
                    }
                }

                // Actualizar total_preguntas en la partida
                $stmtTotal = $db->prepare("
                    UPDATE partidas SET total_preguntas = (
                        SELECT COUNT(*) FROM preguntas WHERE partida_id = ?
                    ) WHERE id = ?
                ");
                $stmtTotal->execute([$partidaId, $partidaId]);

                $mensaje = '✅ Pregunta agregada correctamente.';
            }
        }
    }

    if ($accion === 'editar_pregunta') {
        $pregId = (int)($_POST['pregunta_id_editar'] ?? 0);
        $tipo             = $_POST['tipo'] ?? 'opcion_multiple';
        $enunciado        = limpiarTexto($_POST['enunciado'] ?? '');
        $resena           = limpiarTexto($_POST['resena_biblica'] ?? '');
        $respuestaCorrecta= limpiarTexto($_POST['respuesta_correcta'] ?? '');

        if (!$pregId || empty($enunciado)) {
            $error = 'Datos incompletos para editar.';
        } else {
            $stmtUpd = $db->prepare("
                UPDATE preguntas 
                SET tipo = ?, enunciado = ?, resena_biblica = ?, respuesta_correcta = ?
                WHERE id = ? AND partida_id = ?
            ");
            $stmtUpd->execute([$tipo, $enunciado, $resena ?: null, $respuestaCorrecta ?: null, $pregId, $partidaId]);

            // Si hay imagen nueva, actualizarla (opcional)
            if ($tipo === 'imagen' && isset($_FILES['imagen_pregunta']) && $_FILES['imagen_pregunta']['error'] === UPLOAD_ERR_OK) {
                $imgUrl = subirImagenPregunta($_FILES['imagen_pregunta']);
                if ($imgUrl) {
                    $db->prepare("UPDATE preguntas SET imagen_url = ? WHERE id = ?")->execute([$imgUrl, $pregId]);
                }
            }

            if ($tipo === 'opcion_multiple') {
                $db->prepare("DELETE FROM opciones WHERE pregunta_id = ?")->execute([$pregId]);
                $opciones        = $_POST['opciones'] ?? [];
                $correctaIndex   = (int)($_POST['opcion_correcta'] ?? -1);

                foreach ($opciones as $idx => $opcionTexto) {
                    $opcionTexto = limpiarTexto($opcionTexto);
                    if (!empty($opcionTexto)) {
                        $esCorrecta = ($idx === $correctaIndex) ? 1 : 0;
                        $stmtOp = $db->prepare("
                            INSERT INTO opciones (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)
                        ");
                        $stmtOp->execute([$pregId, $opcionTexto, $esCorrecta]);

                        if ($esCorrecta) {
                            $db->prepare("UPDATE preguntas SET respuesta_correcta = ? WHERE id = ?")
                               ->execute([$opcionTexto, $pregId]);
                        }
                    }
                }
            }
            $mensaje = '✅ Pregunta modificada correctamente.';
        }
    }

    if ($accion === 'eliminar_pregunta') {
        $pregId = (int)($_POST['pregunta_id'] ?? 0);
        if ($pregId) {
            $db->prepare("DELETE FROM preguntas WHERE id = ? AND partida_id = ?")->execute([$pregId, $partidaId]);
            // Reordenar
            $todasPregs = $db->prepare("SELECT id FROM preguntas WHERE partida_id = ? ORDER BY orden ASC");
            $todasPregs->execute([$partidaId]);
            $listaIds = $todasPregs->fetchAll(PDO::FETCH_COLUMN);
            foreach ($listaIds as $nuevoOrden => $idPr) {
                $db->prepare("UPDATE preguntas SET orden = ? WHERE id = ?")->execute([$nuevoOrden + 1, $idPr]);
            }
            // Actualizar total
            $db->prepare("UPDATE partidas SET total_preguntas = (SELECT COUNT(*) FROM preguntas WHERE partida_id = ?) WHERE id = ?")
               ->execute([$partidaId, $partidaId]);
            $mensaje = '✅ Pregunta eliminada.';
        }
    }

    if ($accion === 'reordenar') {
        $orden = json_decode($_POST['orden_json'] ?? '[]', true);
        if (is_array($orden)) {
            foreach ($orden as $pos => $idPr) {
                $db->prepare("UPDATE preguntas SET orden = ? WHERE id = ? AND partida_id = ?")
                   ->execute([$pos + 1, (int)$idPr, $partidaId]);
            }
            echo json_encode(['exito' => true]);
            exit;
        }
    }
}

// Cargar preguntas existentes
$stmtPregs = $db->prepare("SELECT * FROM preguntas WHERE partida_id = ? ORDER BY orden ASC");
$stmtPregs->execute([$partidaId]);
$preguntas = $stmtPregs->fetchAll();

foreach ($preguntas as &$preg) {
    if ($preg['tipo'] === 'opcion_multiple') {
        $stmtOps = $db->prepare("SELECT * FROM opciones WHERE pregunta_id = ?");
        $stmtOps->execute([$preg['id']]);
        $preg['opciones'] = $stmtOps->fetchAll();
    }
}
unset($preg);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Crear Preguntas — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css?v=<?= VERSION_APP ?>">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
</head>
<body class="pagina-admin">
<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo" class="icono" style="width:36px;height:auto;filter:drop-shadow(0 0 8px rgba(201,168,76,0.5));">
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            Preguntas · <strong style="color:var(--dorado)"><?= htmlspecialchars($partida['codigo_sala']) ?></strong>
        </span>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/dashboard.php">← Dashboard</a>
        <?php if (count($preguntas) >= MIN_PREGUNTAS): ?>
        <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $partidaId ?>" class="btn btn-dorado" style="padding:0.4rem 0.85rem;font-size:0.85rem">
            ▶️ Iniciar Juego
        </a>
        <?php endif; ?>
    </nav>
</header>

<!-- Mobile Tabs (hidden on desktop) -->
<div class="mobile-tabs" id="mobile-tabs">
    <button class="mobile-tab active" data-tab="lista" onclick="switchTab('lista')">
        📋 Preguntas (<?= count($preguntas) ?>)
    </button>
    <button class="mobile-tab" data-tab="formulario" onclick="switchTab('formulario')">
        ➕ Agregar
    </button>
</div>

<main class="admin-contenido preguntas-layout">

<!-- Panel izquierdo: Lista de preguntas -->
<section class="preguntas-panel-lista active" id="panel-lista">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.85rem">
        <h2 style="margin:0;font-size:1.15rem">
            📋 Preguntas (<?= count($preguntas) ?>)
        </h2>
        <span style="font-size:0.8rem;color:var(--texto-secundario)">
            Arrastra para reordenar
        </span>
    </div>

    <?php if ($mensaje): ?>
    <div class="alerta alerta-exito" style="margin-bottom:0.85rem">
        <?= htmlspecialchars($mensaje) ?>
    </div>
    <?php endif; ?>

    <?php if (empty($preguntas)): ?>
    <div class="tarjeta" style="text-align:center;padding:2rem 1rem">
        <span style="font-size:2.5rem;display:block;margin-bottom:0.75rem">📝</span>
        <p>Agrega la primera pregunta desde el formulario.</p>
        <p style="font-size:0.85rem;margin-top:0.5rem">Mínimo <?= MIN_PREGUNTAS ?> preguntas para poder iniciar.</p>
        <!-- Mobile: button to switch to form tab -->
        <button class="btn btn-dorado" style="margin-top:1rem;display:none" id="btn-ir-formulario" 
                onclick="switchTab('formulario')">
            ➕ Agregar Pregunta
        </button>
    </div>
    <?php else: ?>
    <div id="lista-preguntas">
        <?php foreach ($preguntas as $preg): ?>
        <div class="tarjeta-pregunta" data-id="<?= $preg['id'] ?>">
            <div class="pregunta-cabecera">
                <span class="mango-arrastre" title="Arrastra para reordenar">⠿</span>
                <div class="numero-pregunta"><?= $preg['orden'] ?></div>
                <span class="badge-tipo badge-<?= $preg['tipo'] ?>">
                    <?= ['opcion_multiple'=>'Opción Múltiple','texto_libre'=>'Texto Libre','imagen'=>'Imagen'][$preg['tipo']] ?>
                </span>
                <div style="flex:1"></div>
                <button type="button" class="btn btn-contorno" 
                        style="padding:0.3rem 0.5rem;font-size:0.8rem;min-height:36px;margin-right:0.25rem"
                        onclick="cargarEdicion(this)"
                        data-json="<?= htmlspecialchars(json_encode($preg), ENT_QUOTES, 'UTF-8') ?>">
                    ✏️
                </button>
                <form method="POST" style="display:inline" onsubmit="return confirm('¿Eliminar esta pregunta?')">
                    <input type="hidden" name="accion" value="eliminar_pregunta">
                    <input type="hidden" name="pregunta_id" value="<?= $preg['id'] ?>">
                    <button type="submit" class="btn" style="padding:0.3rem 0.5rem;font-size:0.8rem;min-height:36px;background:var(--error-suave);color:var(--error);border:1px solid rgba(230,57,70,0.3)">🗑️</button>
                </form>
            </div>

            <p style="color:var(--blanco-suave);font-weight:600;line-height:1.4;margin-bottom:0.35rem;font-size:0.95rem">
                <?= htmlspecialchars($preg['enunciado']) ?>
            </p>

            <?php if ($preg['tipo'] === 'opcion_multiple' && !empty($preg['opciones'])): ?>
            <ul class="opciones-admin-lista">
                <?php foreach ($preg['opciones'] as $op): ?>
                <li style="color:<?= $op['es_correcta'] ? 'var(--exito)' : 'var(--texto-secundario)' ?>">
                    <?= $op['es_correcta'] ? '✓ ' : '○ ' ?>
                    <?= htmlspecialchars($op['texto']) ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if ($preg['resena_biblica']): ?>
            <p style="font-size:0.8rem;color:var(--dorado);margin-top:0.35rem">📖 Reseña bíblica disponible</p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (count($preguntas) >= MIN_PREGUNTAS): ?>
    <div style="margin-top:1.25rem;text-align:center">
        <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $partidaId ?>" 
           class="btn btn-dorado btn-grande btn-bloque">
            ▶️ Todo listo — Iniciar el Juego
        </a>
    </div>
    <?php else: ?>
    <div class="alerta alerta-info" style="margin-top:0.85rem;font-size:0.9rem">
        ℹ️ Necesitas al menos <?= MIN_PREGUNTAS ?> preguntas para iniciar. Faltan <?= MAX(0, MIN_PREGUNTAS - count($preguntas)) ?> más.
    </div>
    <?php endif; ?>
</section>

<!-- Panel derecho: Formulario nueva pregunta -->
<aside class="preguntas-panel-formulario" id="panel-formulario">
    <div class="tarjeta" style="position:sticky;top:80px">
        <h3 style="margin-bottom:1rem;font-size:1.05rem">➕ Agregar Pregunta</h3>

        <?php if ($error): ?>
        <div class="alerta alerta-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="form-pregunta">
            <input type="hidden" name="accion" id="form_accion" value="agregar_pregunta">
            <input type="hidden" name="pregunta_id_editar" id="pregunta_id_editar" value="">

            <!-- Tipo de pregunta -->
            <div class="grupo-campo">
                <label class="etiqueta" for="tipo">Tipo de pregunta</label>
                <select name="tipo" id="tipo" class="campo-select" onchange="cambiarTipo(this.value)">
                    <option value="opcion_multiple">📝 Opción Múltiple (4 opciones)</option>
                    <option value="texto_libre">✏️ Texto Libre</option>
                    <option value="imagen">🖼️ Con Imagen</option>
                </select>
            </div>

            <!-- Enunciado -->
            <div class="grupo-campo">
                <label class="etiqueta" for="enunciado">Enunciado de la pregunta</label>
                <textarea 
                    name="enunciado" 
                    id="enunciado" 
                    class="campo-area"
                    placeholder="¿Cuántos años vivió Matusalén?"
                    rows="3"
                    required></textarea>
            </div>

            <!-- Sección imagen (solo para tipo imagen) -->
            <div id="seccion-imagen" style="display:none" class="grupo-campo">
                <label class="etiqueta" for="imagen_pregunta">Imagen de la pregunta</label>
                <div class="admin-image-upload">
                    <input type="file" name="imagen_pregunta" id="imagen_pregunta" 
                           class="campo-texto" 
                           accept="image/*"
                           capture="environment"
                           style="padding:0.5rem"
                           onchange="previewAdminImage(this)">
                    <small style="color:var(--texto-tenue);font-size:0.8rem">📷 Tomar foto o elegir archivo · JPG/PNG/WebP · Máx 2MB</small>
                    <img id="admin-img-preview" class="admin-image-preview" alt="Vista previa" src="">
                </div>
            </div>

            <!-- Opciones múltiples -->
            <div id="seccion-opciones">
                <label class="etiqueta" style="margin-bottom:0.65rem">Opciones (marca la correcta)</label>
                <div id="lista-opciones-form">
                    <?php for ($i = 0; $i < 4; $i++): 
                        $letras = ['A', 'B', 'C', 'D'];
                    ?>
                    <div class="opcion-item" style="margin-bottom:0.5rem">
                        <input type="radio" name="opcion_correcta" value="<?= $i ?>" 
                               id="opcion_radio_<?= $i ?>"
                               <?= $i === 0 ? 'checked' : '' ?>
                               style="accent-color:var(--exito);width:20px;height:20px;cursor:pointer">
                        <label for="opcion_radio_<?= $i ?>" 
                               style="font-weight:700;color:var(--dorado);min-width:22px;cursor:pointer;font-size:0.9rem">
                            <?= $letras[$i] ?>)
                        </label>
                        <input type="text" 
                               name="opciones[<?= $i ?>]" 
                               class="campo-texto" style="padding:0.6rem 0.75rem"
                               placeholder="Opción <?= $letras[$i] ?>">
                    </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- Respuesta correcta (para texto libre e imagen) -->
            <div id="seccion-respuesta" style="display:none" class="grupo-campo">
                <label class="etiqueta" for="respuesta_correcta">Respuesta de referencia (solo para el admin)</label>
                <input type="text" name="respuesta_correcta" id="respuesta_correcta" 
                       class="campo-texto"
                       placeholder="Respuesta esperada...">
            </div>

            <!-- Reseña bíblica -->
            <div class="grupo-campo">
                <label class="etiqueta" for="resena_biblica">Reseña Bíblica (opcional)</label>
                <textarea 
                    name="resena_biblica" 
                    id="resena_biblica" 
                    class="campo-area"
                    placeholder="Génesis 5:27 — Contexto o versículo..."
                    rows="2"></textarea>
            </div>

            <div style="display:flex;gap:0.5rem;margin-top:0.85rem">
                <button type="submit" id="btn_submit_guardar" class="btn btn-dorado btn-bloque">
                    ✅ Agregar Pregunta
                </button>
                <button type="button" id="btn_cancelar_edicion" class="btn btn-contorno" style="display:none" onclick="cancelarEdicion()">
                    ❌ Cancelar
                </button>
            </div>
        </form>
    </div>
    
    <!-- Mobile: back to list button -->
    <div style="margin-top:1rem;display:none" id="btn-volver-lista-container">
        <button class="btn btn-contorno btn-bloque" onclick="switchTab('lista')">
            ← Ver Lista de Preguntas
        </button>
    </div>
</aside>
</main>

<script>
// ── Mobile Tabs ──
function switchTab(tab) {
    const listaPanel = document.getElementById('panel-lista');
    const formPanel  = document.getElementById('panel-formulario');
    const tabs = document.querySelectorAll('.mobile-tab');
    
    tabs.forEach(t => t.classList.remove('active'));
    
    if (tab === 'lista') {
        listaPanel.classList.add('active');
        formPanel.classList.remove('active');
        tabs[0].classList.add('active');
    } else {
        listaPanel.classList.remove('active');
        formPanel.classList.add('active');
        tabs[1].classList.add('active');
        // Scroll to top of form
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

// Show mobile-only elements
if (window.innerWidth <= 768) {
    const btnIr = document.getElementById('btn-ir-formulario');
    if (btnIr) btnIr.style.display = 'inline-flex';
    const btnVolver = document.getElementById('btn-volver-lista-container');
    if (btnVolver) btnVolver.style.display = 'block';
    
    // On desktop, show both panels by default
} else {
    const listaPanel = document.getElementById('panel-lista');
    const formPanel  = document.getElementById('panel-formulario');
    if (listaPanel) listaPanel.classList.add('active');
    if (formPanel) formPanel.classList.add('active');
}

// ── Question type switching ──
function cambiarTipo(tipo) {
    const secOpciones  = document.getElementById('seccion-opciones');
    const secRespuesta = document.getElementById('seccion-respuesta');
    const secImagen    = document.getElementById('seccion-imagen');

    secOpciones.style.display  = tipo === 'opcion_multiple' ? 'block' : 'none';
    secRespuesta.style.display = tipo !== 'opcion_multiple' ? 'block' : 'none';
    secImagen.style.display    = tipo === 'imagen' ? 'block' : 'none';

    // Requerido dinámico para opciones
    document.querySelectorAll('#lista-opciones-form input[type="text"]').forEach(inp => {
        inp.required = tipo === 'opcion_multiple';
    });
}

// Inicializar
cambiarTipo('opcion_multiple');

// ── Image preview for admin ──
function previewAdminImage(input) {
    const preview = document.getElementById('admin-img-preview');
    if (input.files && input.files[0] && preview) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            preview.classList.add('visible');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

// ── Edit question ──
function cargarEdicion(btn) {
    const data = JSON.parse(btn.getAttribute('data-json'));
    document.getElementById('form_accion').value = 'editar_pregunta';
    document.getElementById('pregunta_id_editar').value = data.id;
    document.getElementById('tipo').value = data.tipo;
    document.getElementById('enunciado').value = data.enunciado;
    document.getElementById('resena_biblica').value = data.resena_biblica || '';
    document.getElementById('respuesta_correcta').value = data.respuesta_correcta || '';
    
    cambiarTipo(data.tipo);

    if (data.tipo === 'opcion_multiple' && data.opciones) {
        data.opciones.forEach((op, idx) => {
            if (idx < 4) {
                document.querySelector(`input[name="opciones[${idx}]"]`).value = op.texto;
                if (op.es_correcta == 1) {
                    document.getElementById(`opcion_radio_${idx}`).checked = true;
                }
            }
        });
    }

    document.getElementById('btn_submit_guardar').innerHTML = '💾 Guardar Cambios';
    document.getElementById('btn_cancelar_edicion').style.display = 'block';
    
    // On mobile, switch to form tab
    if (window.innerWidth <= 768) {
        switchTab('formulario');
    }
    
    document.getElementById('form-pregunta').scrollIntoView({behavior: 'smooth'});
}

function cancelarEdicion() {
    document.getElementById('form-pregunta').reset();
    document.getElementById('form_accion').value = 'agregar_pregunta';
    document.getElementById('pregunta_id_editar').value = '';
    document.getElementById('btn_submit_guardar').innerHTML = '✅ Agregar Pregunta';
    document.getElementById('btn_cancelar_edicion').style.display = 'none';
    
    // Reset image preview
    const preview = document.getElementById('admin-img-preview');
    if (preview) {
        preview.src = '';
        preview.classList.remove('visible');
    }
    
    cambiarTipo('opcion_multiple');
}

// SortableJS para reordenar preguntas
const listaPreg = document.getElementById('lista-preguntas');
if (listaPreg) {
    new Sortable(listaPreg, {
        animation: 200,
        handle: '.mango-arrastre',
        onEnd: function () {
            const ids = [...listaPreg.querySelectorAll('.tarjeta-pregunta')].map(el => el.dataset.id);
            
            // Actualizar números visuales
            listaPreg.querySelectorAll('.numero-pregunta').forEach((el, idx) => {
                el.textContent = idx + 1;
            });

            // Persistir orden en servidor
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'accion=reordenar&orden_json=' + encodeURIComponent(JSON.stringify(ids)),
            });
        }
    });
}
</script>
</body>
</html>
