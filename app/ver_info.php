<?php
session_start();
require_once 'config/database.php';

// Solo usuarios con sesión pueden ver los documentos internos
if (!isset($_SESSION['usuario'])) {
    die("<div style='padding:20px; font-family:sans-serif;'>Acceso denegado. <a href='index.php'>Inicia sesión</a> para ver este documento.</div>");
}

$id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM info_archivos WHERE id_archivo=?");
$stmt->execute([$id]);
$info = $stmt->fetch();

if (!$info) die("Archivo no encontrado.");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= e($info['titulo']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { background: #f4f6f8; padding: 40px; font-family: 'Segoe UI', sans-serif; }
        .card { background: white; padding: 30px; border-radius: 10px; max-width: 800px; margin: 0 auto; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        h1 { color: #2e7d32; }
        .contenido { margin-top: 20px; line-height: 1.6; font-size: 1.1em; white-space: pre-wrap; }
        .btn { padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 20px; }
        .btn-descargar { background: #f57c00; }
    </style>
</head>
<body>
    <div class="card">
        <h1><?= e($info['titulo']) ?></h1>
        <p style="color:#666;"><small>Creado: <?= e($info['fecha_creacion']) ?> | Última Modificación: <?= e($info['fecha_modificacion'] ?? 'N/A') ?></small></p>
        
        <?php if ($info['link_video'] && preg_match('#^https?://#i', $info['link_video'])): ?>
            <div style="background: #e8f5e9; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <strong>Link del Video:</strong><br>
                <a href="<?= e($info['link_video']) ?>" target="_blank" class="btn">Haz clic aquí para ver el video</a>
            </div>
        <?php endif; ?>

        <?php if ($info['archivo_adjunto']): ?>
            <div style="background: #fff3e0; padding: 15px; border-radius: 6px; margin: 20px 0;">
                <strong>Archivo Adjunto:</strong><br>
                <a href="uploads/<?= rawurlencode($info['archivo_adjunto']) ?>" target="_blank" class="btn">Abrir Archivo en el Navegador</a>
                <a href="uploads/<?= rawurlencode($info['archivo_adjunto']) ?>" download class="btn btn-descargar">Descargar Archivo</a>
            </div>
        <?php endif; ?>

        <div class="contenido"><?= htmlspecialchars($info['contenido']) ?></div>
    </div>
</body>
</html>