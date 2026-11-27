<?php
session_start();
require_once 'config/database.php';

if (!es_admin()) {
    die("<div style='padding:20px; font-family:sans-serif;'>Acceso denegado. Solo el administrador puede ver esta informacion. <a href='busqueda_publica.php'>Volver</a></div>");
}

$id_comprador = intval($_GET['id'] ?? 0);
$tipo = ($_GET['tipo'] ?? 'muertos') === 'fuera_lote' ? 'fuera_lote' : 'muertos';

$stmt = $pdo->prepare("SELECT * FROM compradores WHERE id_comprador=?");
$stmt->execute([$id_comprador]);
$dueno = $stmt->fetch();
if (!$dueno) die("Dueño no encontrado.");

if ($tipo === 'muertos') {
    // Animales que llegaron muertos en los lotes de este dueño
    $stmt = $pdo->prepare("SELECT r.*, l.nombre_archivo, l.id_lote FROM animales_rechazados r
                           JOIN lotes l ON r.id_lote = l.id_lote
                           WHERE l.nombre_ganadero = ? AND r.motivo = 'Muerto' ORDER BY r.fecha DESC");
    $titulo = "Animales que llegaron MUERTOS";
} else {
    // Animales registrados de forma individual (fuera de un lote/archivo)
    $stmt = $pdo->prepare("SELECT a.*, l.id_lote, l.fecha_carga FROM animales a
                           JOIN lotes l ON a.id_lote = l.id_lote
                           WHERE l.nombre_ganadero = ? AND l.nombre_archivo = 'Registro Individual' ORDER BY l.fecha_carga DESC");
    $titulo = "Animales registrados FUERA DE LOTE";
}
$stmt->execute([$dueno['nombre']]);
$registros = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Alertas del Dueño - <?= e($dueno['nombre']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { padding: 20px; background: #f4f6f8; font-family: 'Segoe UI', sans-serif; overflow-y: auto; }
        .card { background: white; padding: 20px; border-radius: 10px; max-width: 1200px; margin: 0 auto 20px auto; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h2 { color: #2e7d32; border-bottom: 2px solid #2e7d32; padding-bottom: 10px; }
        h3 { color: #1976d2; margin-top: 25px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn { padding: 6px 12px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-size: 0.9em; display: inline-block; }
        .btn-volver { background: #666; }
        .alerta-roja { color: #c62828; font-weight: bold; }
    </style>
</head>
<body>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h2>Alertas de: <?= e($dueno['nombre']) ?></h2>
            <a href="busqueda_duenos.php" class="btn btn-volver">Volver a Búsqueda Avanzada</a>
        </div>

        <h3><?= e($titulo) ?> (<?= count($registros) ?>)</h3>
        <?php if (empty($registros)): ?>
            <p>No hay registros.</p>
        <?php elseif ($tipo === 'muertos'): ?>
            <table>
                <tr><th>ID Animal</th><th>Tipo</th><th>Peso</th><th>Lote</th><th>Observación</th><th>Fecha</th></tr>
                <?php foreach ($registros as $r): ?>
                    <tr>
                        <td><?= e($r['id_unico']) ?></td>
                        <td><?= e($r['tipo']) ?></td>
                        <td><?= e($r['peso']) ?> kg</td>
                        <td><a href="ticket_detalle.php?lote=<?= (int)$r['id_lote'] ?>" class="btn">Lote #<?= (int)$r['id_lote'] ?></a></td>
                        <td class="alerta-roja"><?= e($r['observacion']) ?></td>
                        <td><?= e($r['fecha']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php else: ?>
            <table>
                <tr><th>ID Animal</th><th>Tipo</th><th>Peso</th><th>Estado</th><th>Lote</th><th>Fecha</th><th>Historial</th></tr>
                <?php foreach ($registros as $a): ?>
                    <tr>
                        <td><?= e($a['id_unico']) ?></td>
                        <td><?= e($a['tipo']) ?></td>
                        <td><?= e($a['peso']) ?> kg</td>
                        <td><?= e($a['estado']) ?></td>
                        <td><a href="ticket_detalle.php?lote=<?= (int)$a['id_lote'] ?>" class="btn">Lote #<?= (int)$a['id_lote'] ?></a></td>
                        <td><?= e($a['fecha_carga']) ?></td>
                        <td><a href="modulos/historial_animal.php?id=<?= urlencode($a['id_unico']) ?>" target="_blank" class="btn">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>
