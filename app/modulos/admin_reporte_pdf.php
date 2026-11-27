<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$id = intval($_GET['id'] ?? 0);
$venta = $pdo->prepare("SELECT v.*, c.nombre AS comprador_nombre, c.telefono, c.direccion FROM ventas v LEFT JOIN compradores c ON v.id_comprador_cliente=c.id_comprador WHERE v.id_venta=?");
$venta->execute([$id]);
$v = $venta->fetch();

if (!$v) {
    die("Venta no encontrada.");
}

$detalles = $pdo->prepare("SELECT vd.*, a.tipo, a.sexo, a.raza, a.edad_meses, g.nombre AS ganadero FROM venta_detalle vd LEFT JOIN animales a ON vd.id_animal = a.id_unico LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE vd.id_venta=?");
$detalles->execute([$id]);
$items = $detalles->fetchAll();

$ganancia_real = $v['total_venta'] - $v['total_costo'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Venta #<?= e($id) ?></title>
    <style>
        body { font-family: Arial, sans-serif; padding: 30px; }
        h1 { color: #2e7d32; border-bottom: 3px solid #2e7d32; padding-bottom: 10px; }
        h3 { color: #1976d2; margin-top: 25px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .resumen { margin-top: 20px; padding: 15px; background: #f0f0f0; border-radius: 6px; }
        .positivo { color: green; font-weight: bold; }
        .negativo { color: red; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()" style="padding:10px 20px; background:#2e7d32; color:white; border:none; border-radius:4px; cursor:pointer; margin-bottom:20px;">Imprimir / Guardar como PDF</button>

    <h1>Reporte de Venta #<?= e($id) ?></h1>

    <table>
        <tr><th style="width:30%;">Dato</th><th>Valor</th></tr>
        <tr><td><strong>Fecha</strong></td><td><?= e($v['fecha']) ?></td></tr>
        <tr><td><strong>Tipo de Venta</strong></td><td><?= e($v['tipo']) ?></td></tr>
        <tr><td><strong>Estado</strong></td><td><?= e(strtoupper($v['estado'])) ?></td></tr>
        <tr><td><strong>Comprador</strong></td><td><?= e($v['comprador_nombre'] ?? 'N/A') ?></td></tr>
        <tr><td><strong>Telefono</strong></td><td><?= e($v['telefono'] ?? 'N/A') ?></td></tr>
        <tr><td><strong>Direccion</strong></td><td><?= e($v['direccion'] ?? 'N/A') ?></td></tr>
        <tr><td><strong>Origen</strong></td><td>Ganaderia El Rosario (Fresnillo, Zacatecas)</td></tr>
        <tr><td><strong>Destino</strong></td><td><?= e($v['destino'] ?? 'N/A') ?></td></tr>
        <tr><td><strong>Descuento</strong></td><td><?= e($v['descuento']) ?>%</td></tr>
    </table>

    <h3>Animales Vendidos</h3>
    <table>
        <tr>
            <th>ID</th><th>Tipo</th><th>Sexo</th><th>Especie</th><th>Edad</th>
            <th>Peso</th><th>Ganadero</th><th>Precio Venta</th><th>Costo</th><th>Estado</th>
        </tr>
        <?php foreach ($items as $d): ?>
            <tr>
                <td><?= e($d['id_animal']) ?></td>
                <td><?= e($d['tipo']) ?></td>
                <td><?= e($d['sexo']) ?></td>
                <td><?= e($d['raza']) ?></td>
                <td><?= e($d['edad_meses']) ?> meses</td>
                <td><?= e($d['peso']) ?> kg</td>
                <td><?= e($d['ganadero']) ?></td>
                <td>$<?= e(number_format($d['precio'], 2)) ?></td>
                <td>$<?= e(number_format($d['costo_total'], 2)) ?></td>
                <td><?= e($d['pendiente'] ? 'PENDIENTE' : 'VENDIDO') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <div class="resumen">
        <p><strong>Total Costo:</strong> $<?= e(number_format($v['total_costo'], 2)) ?></p>
        <p><strong>Total Venta:</strong> $<?= e(number_format($v['total_venta'], 2)) ?></p>
        <p><strong>Ganancia Real:</strong> 
            <span class="<?= e($ganancia_real >= 0 ? 'positivo' : 'negativo') ?>">
                $<?= e(number_format($ganancia_real, 2)) ?>
            </span>
        </p>
    </div>
</body>
</html>