<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$errores = [];
$exito = '';
$seccion = $_GET['seccion'] ?? 'capacitacion';
if (!in_array($seccion, ['capacitacion', 'tecnico', 'videos'], true)) $seccion = 'capacitacion';

// Solo se permiten documentos, imágenes y videos (nunca scripts como .php)
$extensiones_permitidas = ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','jpg','jpeg','png','gif','mp4','webm'];
function nombre_archivo_seguro($nombre_original, $permitidas) {
    $ext = strtolower(pathinfo($nombre_original, PATHINFO_EXTENSION));
    if (!in_array($ext, $permitidas, true)) return null;
    $base = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($nombre_original, PATHINFO_FILENAME));
    return time() . '_' . substr($base, 0, 80) . '.' . $ext;
}
$accion = $_GET['accion'] ?? 'lista';
$id_editar = intval($_GET['id_editar'] ?? 0);

// ==========================================
// CREAR TEXTO O SUBIR ARCHIVO
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_archivo'])) {
    $titulo = trim($_POST['titulo'] ?? '');
    $contenido = $_POST['contenido'] ?? '';
    $link = trim($_POST['link_video'] ?? '');
    $archivo_adjunto = null;
    if ($titulo === '') $errores[] = "El título es obligatorio.";
    // Solo enlaces http/https (evita enlaces javascript: maliciosos)
    if ($link !== '' && !preg_match('#^https?://#i', $link)) $errores[] = "El link del video debe empezar con http:// o https://";

    // Si se está subiendo un archivo físico
    if (empty($errores) && isset($_FILES['archivo']) && $_FILES['archivo']['error'] === 0) {
        $nombre_archivo = nombre_archivo_seguro($_FILES['archivo']['name'], $extensiones_permitidas);
        $ruta_destino = '../uploads/' . $nombre_archivo;
        if (!$nombre_archivo) {
            $errores[] = "Tipo de archivo no permitido. Permitidos: " . implode(', ', $extensiones_permitidas);
        } else if (move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta_destino)) {
            $archivo_adjunto = $nombre_archivo;
        }
    }

    if (empty($errores)) {
        $pdo->prepare("INSERT INTO info_archivos (categoria, titulo, contenido, link_video, archivo_adjunto) VALUES (?,?,?,?,?)")
            ->execute([$seccion, $titulo, $contenido, $link, $archivo_adjunto]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Crear Archivo Info', "Creó '$titulo' en la sección $seccion."]);
        $exito = "Registro guardado correctamente.";
        $accion = 'lista';
    }
}

// EDITAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_archivo'])) {
    $id = intval($_POST['id_archivo']);
    $titulo = trim($_POST['titulo'] ?? '');
    $contenido = $_POST['contenido'] ?? '';
    $link = trim($_POST['link_video'] ?? '');
    if ($titulo === '') $errores[] = "El título es obligatorio.";
    if ($link !== '' && !preg_match('#^https?://#i', $link)) $errores[] = "El link del video debe empezar con http:// o https://";

    $stmt = $pdo->prepare("SELECT archivo_adjunto FROM info_archivos WHERE id_archivo=?");
    $stmt->execute([$id]);
    $archivo_actual = $stmt->fetch()['archivo_adjunto'] ?? null;
    $archivo_adjunto = $archivo_actual;

    if (empty($errores) && isset($_FILES['archivo']) && $_FILES['archivo']['error'] === 0) {
        $nombre_archivo = nombre_archivo_seguro($_FILES['archivo']['name'], $extensiones_permitidas);
        $ruta_destino = '../uploads/' . $nombre_archivo;
        if (!$nombre_archivo) {
            $errores[] = "Tipo de archivo no permitido. Permitidos: " . implode(', ', $extensiones_permitidas);
        } else if (move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta_destino)) {
            if ($archivo_actual && file_exists('../uploads/' . $archivo_actual)) {
                unlink('../uploads/' . $archivo_actual);
            }
            $archivo_adjunto = $nombre_archivo;
        }
    }

    if (empty($errores)) {
        $pdo->prepare("UPDATE info_archivos SET titulo=?, contenido=?, link_video=?, archivo_adjunto=?, fecha_modificacion=NOW() WHERE id_archivo=?")
            ->execute([$titulo, $contenido, $link, $archivo_adjunto, $id]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Editar Archivo Info', "Editó el archivo '$titulo'."]);
        $exito = "Actualizado correctamente.";
        $accion = 'lista';
    } else {
        $accion = 'editar';
        $id_editar = $id;
    }
}

// ELIMINAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_archivo'])) {
    $id = intval($_POST['id_archivo']);
    $stmt = $pdo->prepare("SELECT archivo_adjunto FROM info_archivos WHERE id_archivo=?");
    $stmt->execute([$id]);
    $archivo = $stmt->fetch()['archivo_adjunto'] ?? null;
    if ($archivo && file_exists('../uploads/' . $archivo)) {
        unlink('../uploads/' . $archivo);
    }

    $pdo->prepare("DELETE FROM info_archivos WHERE id_archivo=?")->execute([$id]);
    $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
        ->execute([$_SESSION['usuario'], 'Eliminar Archivo Info', "Eliminó el archivo con ID $id."]);
    $exito = "Eliminado correctamente.";
}

$archivos = $pdo->prepare("SELECT * FROM info_archivos WHERE categoria=? ORDER BY fecha_creacion DESC");
$archivos->execute([$seccion]);
$lista = $archivos->fetchAll();

$archivo_editar = null;
if ($id_editar > 0) {
    $stmt = $pdo->prepare("SELECT * FROM info_archivos WHERE id_archivo=?");
    $stmt->execute([$id_editar]);
    $archivo_editar = $stmt->fetch();
    $accion = 'editar';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administración - Información</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 20px; background: white; border-radius: 6px; text-decoration: none; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; margin: 2px; }
        .btn-danger { background: #c62828; }
        .btn-azul { background: #1976d2; }
        .btn-naranja { background: #f57c00; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .header-acciones { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;}
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administración - Información</h1>
        <div class="header-links">
            <a href="admin_ventas.php" style="color:white; margin-left:10px;">Ventas</a>
            <a href="admin_gastos.php" style="color:white; margin-left:10px;">Gastos</a>
            <a href="admin_ganancias.php" style="color:white; margin-left:10px;">Ganancias</a>
            <a href="admin_alertas.php" style="color:white; margin-left:10px;">Alertas</a>
            <a href="admin_informacion.php" style="color:white; margin-left:10px; font-weight:bold; text-decoration:underline;">Información</a>
            <a href="admin_cargar.php" style="color:white; margin-left:10px;">Cargar Animales</a>
            <a href="admin_usuarios.php" style="color:white; margin-left:10px;">Usuarios</a>
            <a href="admin_bitacora.php" style="color:white; margin-left:10px;">Bitacora</a>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <a href="?seccion=capacitacion" class="tab <?= e($seccion === 'capacitacion' ? 'active' : '') ?>">Capacitación</a>
            <a href="?seccion=tecnico" class="tab <?= e($seccion === 'tecnico' ? 'active' : '') ?>">Manual Técnico</a>
            <a href="?seccion=videos" class="tab <?= e($seccion === 'videos' ? 'active' : '') ?>">Videos</a>
        </div>

        <?php if ($accion === 'lista'): ?>
            <!-- VISTA DE LISTA -->
            <div class="header-acciones">
                <h3 style="margin:0;">Documentos de <?= e(ucfirst($seccion)) ?></h3>
                <div>
                    <a href="?seccion=<?= e($seccion) ?>&accion=crear" class="btn-mini btn-azul" style="padding:10px 20px; font-size:1em;">+ Crear Documento</a>
                    <a href="?seccion=<?= e($seccion) ?>&accion=subir" class="btn-mini btn-naranja" style="padding:10px 20px; font-size:1em;">+ Subir Archivo</a>
                </div>
            </div>

            <div class="card">
                <table>
                    <tr><th>Título</th><th>Fecha Creación</th><th>Tipo</th><th>Acciones</th></tr>
                    <?php if (empty($lista)): ?>
                        <tr><td colspan="4" style="text-align:center;">No hay archivos en esta sección.</td></tr>
                    <?php else: foreach ($lista as $a): ?>
                        <tr>
                            <td><strong><?= e($a['titulo']) ?></strong></td>
                            <td><?= e($a['fecha_creacion']) ?></td>
                            <td><?= e($a['archivo_adjunto'] ? 'Archivo Físico' : 'Documento de Texto') ?></td>
                            <td>
                                <a href="../ver_info.php?id=<?= e($a['id_archivo']) ?>" target="_blank" class="btn-mini">Ver</a>
                                <a href="?seccion=<?= e($seccion) ?>&accion=editar&id_editar=<?= e($a['id_archivo']) ?>" class="btn-mini btn-azul">Editar</a>
                                
                                <?php if ($a['archivo_adjunto']): ?>
                                    <!-- Si es archivo físico, descarga el original -->
                                    <a href="../uploads/<?= e($a['archivo_adjunto']) ?>" download class="btn-mini btn-naranja">Descargar</a>
                                <?php else: ?>
                                    <!-- Si es solo texto, genera el TXT al vuelo -->
                                    <a href="../descargar_texto.php?id=<?= e($a['id_archivo']) ?>" class="btn-mini btn-naranja">Descargar Texto</a>
                                <?php endif; ?>

                                <form method="POST" style="display:inline;" onsubmit="return confirm('Eliminar archivo?');">
                                    <input type="hidden" name="id_archivo" value="<?= e($a['id_archivo']) ?>">
                                    <button type="submit" name="eliminar_archivo" value="1" class="btn-mini btn-danger">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </table>
            </div>

        <?php elseif ($accion === 'crear'): ?>
            <!-- VISTA CREAR DOCUMENTO DE TEXTO -->
            <div class="card">
                <h3>Crear Documento de Texto</h3>
                <form method="POST">
                    <label>Título del Documento:</label>
                    <input type="text" name="titulo" required style="width:100%; padding:8px; margin-bottom:10px;">
                    
                    <?php if ($seccion === 'videos'): ?>
                        <label>Link del Video (YouTube, etc):</label>
                        <input type="text" name="link_video" required style="width:100%; padding:8px; margin-bottom:10px;">
                    <?php endif; ?>

                    <label>Contenido:</label>
                    <textarea name="contenido" rows="10" required style="width:100%; padding:8px; margin-bottom:15px;"></textarea>
                    
                    <button type="submit" name="guardar_archivo" value="1" class="btn-mini" style="padding:10px 20px;">Guardar Documento</button>
                    <a href="?seccion=<?= e($seccion) ?>" class="btn-mini btn-danger" style="padding:10px 20px; text-decoration:none;">Cancelar</a>
                </form>
            </div>

        <?php elseif ($accion === 'subir'): ?>
            <!-- VISTA SUBIR ARCHIVO FÍSICO -->
            <div class="card">
                <h3>Subir Archivo (PDF, Word, Imagen)</h3>
                <form method="POST" enctype="multipart/form-data">
                    <label>Nombre o Título (para identificarlo):</label>
                    <input type="text" name="titulo" required style="width:100%; padding:8px; margin-bottom:10px;">
                    
                    <label>Selecciona el Archivo:</label>
                    <input type="file" name="archivo" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="margin-bottom:15px; display:block;">
                    
                    <button type="submit" name="guardar_archivo" value="1" class="btn-mini" style="padding:10px 20px;">Subir Archivo</button>
                    <a href="?seccion=<?= e($seccion) ?>" class="btn-mini btn-danger" style="padding:10px 20px; text-decoration:none;">Cancelar</a>
                </form>
            </div>

        <?php elseif ($accion === 'editar' && $archivo_editar): ?>
            <!-- VISTA EDICIÓN -->
            <div class="card">
                <h3>Editar Registro</h3>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="id_archivo" value="<?= e($archivo_editar['id_archivo']) ?>">
                    
                    <label>Título:</label>
                    <input type="text" name="titulo" value="<?= htmlspecialchars($archivo_editar['titulo']) ?>" required style="width:100%; padding:8px; margin-bottom:10px;">
                    
                    <?php if ($seccion === 'videos'): ?>
                        <label>Link del Video:</label>
                        <input type="text" name="link_video" value="<?= htmlspecialchars($archivo_editar['link_video']) ?>" style="width:100%; padding:8px; margin-bottom:10px;">
                    <?php endif; ?>

                    <label>Contenido / Texto:</label>
                    <textarea name="contenido" rows="8" style="width:100%; padding:8px; margin-bottom:10px;"><?= htmlspecialchars($archivo_editar['contenido']) ?></textarea>

                    <label>Cambiar Archivo Físico (opcional):</label>
                    <input type="file" name="archivo" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="margin-bottom:15px; display:block;">
                    
                    <button type="submit" name="editar_archivo" value="1" class="btn-mini" style="padding:10px 20px;">Guardar Cambios</button>
                    <a href="?seccion=<?= e($seccion) ?>" class="btn-mini btn-danger" style="padding:10px 20px; text-decoration:none;">Cancelar</a>
                </form>
            </div>
        <?php endif; ?>

    </main>
</body>
</html>