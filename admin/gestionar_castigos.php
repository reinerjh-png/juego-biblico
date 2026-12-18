<?php
/**
 * admin/gestionar_castigos.php — CRUD de castigos
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db      = obtenerConexion();
$mensaje = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirCsrfHtml();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'agregar') {
        $desc = limpiarTexto($_POST['descripcion'] ?? '');
        if (mb_strlen($desc, 'UTF-8') < 5) {
            $error = 'La descripción debe tener al menos 5 caracteres.';
        } else {
            $db->prepare("INSERT INTO castigos (descripcion, activo) VALUES (?, 1)")->execute([$desc]);
            $mensaje = 'Castigo agregado correctamente.';
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['castigo_id'] ?? 0);
        if ($id) {
            $db->prepare("DELETE FROM castigos WHERE id = ?")->execute([$id]);
            $mensaje = 'Castigo eliminado.';
        }
    }

    if ($accion === 'toggle') {
        $id = (int)($_POST['castigo_id'] ?? 0);
        if ($id) {
            $db->prepare("UPDATE castigos SET activo = NOT activo WHERE id = ?")->execute([$id]);
        }
        redirigir('admin/gestionar_castigos.php');
    }

    if ($accion === 'editar') {
        $id   = (int)($_POST['castigo_id'] ?? 0);
        $desc = limpiarTexto($_POST['descripcion'] ?? '');
        if ($id && mb_strlen($desc, 'UTF-8') >= 5) {
            $db->prepare("UPDATE castigos SET descripcion = ? WHERE id = ?")->execute([$desc, $id]);
            $mensaje = 'Castigo actualizado.';
        } else {
            $error = 'La descripción debe tener al menos 5 caracteres.';
        }
    }
}

$castigos = $db->query("SELECT * FROM castigos ORDER BY activo DESC, id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Castigos — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css">
</head>
<body class="pagina-admin">
<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo" class="icono" style="width:36px;height:auto;filter:drop-shadow(0 0 8px rgba(201,168,76,0.5));">
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Gestión de Castigos</span>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/dashboard.php">← Dashboard</a>
    </nav>
</header>

<main class="admin-contenido" style="max-width:780px">
    <h1 style="margin-bottom:0.25rem">⚡ Catálogo de Castigos</h1>
    <p style="color:var(--texto-secundario);margin-bottom:2rem">
        Los castigos son asignados al equipo perdedor al finalizar el juego.
    </p>

    <?php if ($mensaje): ?>
    <div class="alerta alerta-exito"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alerta alerta-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Formulario para agregar -->
    <div class="tarjeta" style="margin-bottom:1.5rem">
        <h3 style="margin-bottom:1rem;font-size:1rem">➕ Nuevo Castigo</h3>
        <form method="POST" style="display:flex;gap:0.75rem;flex-wrap:wrap">
            <?= campoCsrf() ?>
            <input type="hidden" name="accion" value="agregar">
            <input type="text" 
                   name="descripcion" 
                   class="campo-texto"
                   style="flex:1;min-width:180px"
                   placeholder='Ej: "Cantar un versículo en voz alta"'
                   maxlength="255"
                   required>
            <button type="submit" class="btn btn-dorado" style="white-space:nowrap">
                Agregar
            </button>
        </form>
    </div>

    <!-- Lista de castigos -->
    <?php if (empty($castigos)): ?>
    <div class="tarjeta" style="text-align:center;padding:3rem">
        <span style="font-size:3rem;display:block;margin-bottom:1rem">😅</span>
        <p>No hay castigos registrados aún.<br>¡Agrega algunos para hacer el juego más divertido!</p>
    </div>
    <?php else: ?>
    <div class="lista-castigos" id="lista-castigos">
        <?php foreach ($castigos as $c): ?>
        <div class="item-castigo <?= !$c['activo'] ? 'castigo-inactivo' : '' ?>" 
             style="opacity:<?= $c['activo'] ? '1' : '0.5' ?>">
            
            <span style="font-size:1.25rem">⚡</span>

            <div class="castigo-texto" id="texto-castigo-<?= $c['id'] ?>">
                <?= htmlspecialchars($c['descripcion']) ?>
            </div>

            <div class="castigo-acciones">
                <!-- Toggle activo -->
                <form method="POST" style="display:inline">
                    <?= campoCsrf() ?>
                    <input type="hidden" name="accion" value="toggle">
                    <input type="hidden" name="castigo_id" value="<?= $c['id'] ?>">
                    <button type="submit" class="btn btn-contorno" 
                            style="padding:0.3rem 0.6rem;font-size:0.8rem"
                            title="<?= $c['activo'] ? 'Desactivar' : 'Activar' ?>">
                        <?= $c['activo'] ? '👁️' : '🔇' ?>
                    </button>
                </form>

                <!-- Editar inline -->
                <button type="button" class="btn btn-contorno" 
                        style="padding:0.3rem 0.6rem;font-size:0.8rem"
                        data-id="<?= $c['id'] ?>"
                        data-descripcion="<?= htmlspecialchars($c['descripcion'], ENT_QUOTES, 'UTF-8') ?>"
                        onclick="editarCastigo(this)"
                        title="Editar">
                    ✏️
                </button>

                <!-- Eliminar -->
                <form method="POST" style="display:inline" onsubmit="return confirm('¿Eliminar este castigo?')">
                    <?= campoCsrf() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="castigo_id" value="<?= $c['id'] ?>">
                    <button type="submit" class="btn" style="padding:0.35rem 0.6rem;font-size:0.8rem;min-height:36px;background:var(--error-suave);color:var(--error);border:1px solid rgba(230,57,70,0.3)">
                        🗑️
                    </button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

<!-- Modal de edición simple -->
<div id="modal-editar" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.7);z-index:999;display:none;align-items:center;justify-content:center">
    <div class="tarjeta" style="width:90%;max-width:480px">
        <h3 style="margin-bottom:1rem">✏️ Editar Castigo</h3>
        <form method="POST">
            <?= campoCsrf() ?>
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="castigo_id" id="editar-castigo-id">
            <div class="grupo-campo">
                <textarea name="descripcion" id="editar-descripcion" class="campo-area" rows="3" required maxlength="255"></textarea>
            </div>
            <div style="display:flex;gap:0.75rem;justify-content:flex-end">
                <button type="button" class="btn btn-contorno" onclick="cerrarModal()">Cancelar</button>
                <button type="submit" class="btn btn-dorado">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<script>
function editarCastigo(btn) {
    document.getElementById('editar-castigo-id').value = btn.dataset.id;
    document.getElementById('editar-descripcion').value = btn.dataset.descripcion;
    const modal = document.getElementById('modal-editar');
    modal.style.display = 'flex';
}

function cerrarModal() {
    document.getElementById('modal-editar').style.display = 'none';
}

document.getElementById('modal-editar').addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});
</script>
</body>
</html>
