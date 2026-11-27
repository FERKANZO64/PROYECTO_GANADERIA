<?php
session_start();
require_once 'config/database.php';

// Los tickets contienen precios y datos de clientes: solo admin
if (!es_admin()) {
    die("<div style='padding:20px; font-family:sans-serif;'>Acceso denegado. Solo el administrador puede ver los tickets. <a href='busqueda_publica.php'>Volver</a></div>");
}

// El peso con el que llegó el animal se calcula desde su costo de compra (costo = peso * precio por kg)
function peso_llegada($a) {
    return ($a['precio_kg_compra'] > 0) ? round($a['costo_compra'] / $a['precio_kg_compra'], 2) : null;
}

$id_lote = intval($_GET['lote'] ?? 0);
$id_venta = intval($_GET['id'] ?? 0);

if ($id_lote > 0) {
    // ---- TICKET DE COMPRA (lote que nos vendió un ganadero) ----
    $stmt = $pdo->prepare("SELECT * FROM lotes WHERE id_lote = ?");
    $stmt->execute([$id_lote]);
    $lote = $stmt->fetch();
    if (!$lote) die("Lote no encontrado.");

    $stmt = $pdo->prepare("SELECT * FROM animales WHERE id_lote = ? ORDER BY id_unico");
    $stmt->execute([$id_lote]);
    $animales = $stmt->fetchAll();
    $total_compra = 0; foreach ($animales as $a) $total_compra += $a['costo_compra'];
} else {
    // ---- TICKET DE VENTA ----
    $stmt = $pdo->prepare("SELECT v.*, c.nombre AS comprador FROM ventas v LEFT JOIN compradores c ON v.id_comprador_cliente = c.id_comprador WHERE v.id_venta = ?");
    $stmt->execute([$id_venta]);
    $venta = $stmt->fetch();

    if (!$venta) die("Ticket no encontrado.");

    // Animales en este ticket
    $stmt = $pdo->prepare("SELECT vd.*, a.tipo, a.sexo, a.costo_compra, a.precio_kg_compra, a.raza
                           FROM venta_detalle vd
                           JOIN animales a ON vd.id_animal = a.id_unico
                           WHERE vd.id_venta = ?");
    $stmt->execute([$id_venta]);
    $animales = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= e($id_lote > 0 ? 'Ticket de Compra - Lote #' . $id_lote : 'Ticket #' . str_pad($id_venta, 6, '0', STR_PAD_LEFT)) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { padding: 20px; background: #f4f6f8; font-family: sans-serif; }
        .card { background: white; padding: 20px; border-radius: 10px; max-width: 1100px; margin: 0 auto; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn { padding: 5px 10px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-size: 0.85em; }
    </style>
</head>
<body>
    <div class="card">
    <?php if ($id_lote > 0): ?>
        <h2>Ticket de Compra - Lote #<?= e($id_lote) ?></h2>
        <p><strong>Ganadero:</strong> <?= e($lote['nombre_ganadero']) ?> | <strong>Origen:</strong> <?= e($lote['origen']) ?></p>
        <p><strong>Fecha de carga:</strong> <?= e($lote['fecha_carga']) ?> | <strong>Archivo:</strong> <?= e($lote['nombre_archivo']) ?></p>
        <p><strong>Recibidos:</strong> <?= e($lote['recibidos']) ?> | <strong>Rechazados:</strong> <?= e($lote['rechazados']) ?> | <strong>Pendientes:</strong> <?= e($lote['pendientes']) ?></p>

        <table>
            <tr><th>ID Animal</th><th>Tipo</th><th>Raza</th><th>Peso al llegar</th><th>Precio Compra (por kg)</th><th>Costo Compra</th><th>Estado</th><th>Acción</th></tr>
            <?php foreach ($animales as $a): ?>
                <tr>
                    <td><strong><?= e($a['id_unico']) ?></strong></td>
                    <td><?= e($a['tipo']) ?></td>
                    <td><?= e($a['raza']) ?></td>
                    <td><?= e(peso_llegada($a) ?? $a['peso']) ?> kg</td>
                    <td>$<?= e(number_format($a['precio_kg_compra'], 2)) ?>/kg</td>
                    <td>$<?= e(number_format($a['costo_compra'], 2)) ?></td>
                    <td><?= e($a['estado']) ?></td>
                    <td><a href="modulos/historial_animal.php?id=<?= urlencode($a['id_unico']) ?>" target="_blank" class="btn">Ver Historial</a></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <h3 style="text-align:right; margin-top:20px;">Total Pagado al Ganadero: $<?= e(number_format($total_compra, 2)) ?></h3>
    <?php else: ?>
        <h2>Ticket de Venta #<?= e(str_pad($id_venta, 6, '0', STR_PAD_LEFT)) ?></h2>
        <p><strong>Comprador:</strong> <?= e($venta['comprador']) ?></p>
        <p><strong>Fecha:</strong> <?= e($venta['fecha']) ?> | <strong>Descuento Aplicado:</strong> <?= e($venta['descuento']) ?>%</p>
        <p><strong>Origen:</strong> Ganadería El Rosario | <strong>Destino:</strong> <?= e($venta['destino']) ?></p>

        <table>
            <tr><th>ID Animal</th><th>Tipo</th><th>Raza</th><th>Peso Compra (al llegar)</th><th>Precio Compra (por kg)</th><th>Peso Venta (al salir)</th><th>Precio Venta Final</th><th>Acción</th></tr>
            <?php foreach ($animales as $a): ?>
                <tr>
                    <td><strong><?= e($a['id_animal']) ?></strong></td>
                    <td><?= e($a['tipo']) ?></td>
                    <td><?= e($a['raza']) ?></td>
                    <td><?= e(peso_llegada($a) ?? $a['peso']) ?> kg</td>
                    <td>$<?= e(number_format($a['precio_kg_compra'], 2)) ?>/kg</td>
                    <td style="color:green; font-weight:bold;"><?= e($a['peso']) ?> kg</td>
                    <td style="color:green; font-weight:bold;">$<?= e(number_format($a['precio'], 2)) ?></td>
                    <td><a href="modulos/historial_animal.php?id=<?= urlencode($a['id_animal']) ?>" target="_blank" class="btn">Ver Historial</a></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <h3 style="text-align:right; margin-top:20px;">Total Pagado: $<?= e(number_format($venta['total_venta'], 2)) ?></h3>
    <?php endif; ?>
    </div>
</body>
</html>
