<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header('Location: ../login.php');
    exit;
}
require_once '../config/database.php';

$id = $_GET['id'] ?? '';
$stmt = $pdo->prepare("SELECT a.*, g.nombre AS ganadero, g.region FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.id_unico=?");
$stmt->execute([$id]);
$animal = $stmt->fetch();

if (!$animal) die("Animal no encontrado.");

// Tratamientos (medicina)
$stmt = $pdo->prepare("SELECT t.*, m.nombre AS medicamento FROM tratamientos t LEFT JOIN medicamentos m ON t.id_medicamento=m.id_medicamento WHERE t.id_animal=? ORDER BY t.fecha");
$stmt->execute([$id]);
$tratamientos = $stmt->fetchAll();

// Venta (si es que se vendió)
$stmt = $pdo->prepare("SELECT vd.*, v.id_venta, v.fecha AS fecha_venta, v.tipo AS tipo_venta, c.nombre AS comprador, v.descuento 
                       FROM venta_detalle vd 
                       JOIN ventas v ON vd.id_venta = v.id_venta 
                       LEFT JOIN compradores c ON v.id_comprador_cliente = c.id_comprador 
                       WHERE vd.id_animal=?");
$stmt->execute([$id]);
$venta = $stmt->fetch();

// Peso con el que llegó: costo de compra / precio por kg
$peso_inicial = ($animal['precio_kg_compra'] > 0) ? round($animal['costo_compra'] / $animal['precio_kg_compra'], 2) : $animal['peso'];
$dias_totales = (int)(new DateTime($animal['fecha_ingreso']))->diff(new DateTime())->format('%a');
$costo_total = $animal['costo_compra'] + $animal['costo_medicina'] + $animal['costo_comida'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial Animal - <?= e($id) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Bloquea el scroll del body para que no se mueva toda la página */
        body { padding: 20px; background: #f4f6f8; font-family: 'Segoe UI', sans-serif; overflow: hidden; height: 100vh; margin: 0; display: flex; justify-content: center; align-items: center; }
        
        /* Contenedor principal con scroll interno */
        .card { 
            background: white; 
            padding: 25px; 
            border-radius: 10px; 
            width: 95%; 
            max-width: 900px; 
            max-height: 90vh; /* Máximo 90% de la altura de la pantalla */
            overflow-y: auto; /* Aquí se genera la barra de desplazamiento */
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
        }

        /* Personalización de la barra de scroll */
        .card::-webkit-scrollbar { width: 10px; }
        .card::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 5px; }
        .card::-webkit-scrollbar-thumb { background: #2e7d32; border-radius: 5px; }
        .card::-webkit-scrollbar-thumb:hover { background: #1b5e20; }

        h3 { color: #2e7d32; border-bottom: 2px solid #2e7d32; padding-bottom: 5px; margin-top: 25px; font-size: 1.1em; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .ticket { background: #fff3e0; padding: 15px; border-left: 5px solid #f57c00; border-radius: 6px; margin: 15px 0; font-size: 1em; }
    </style>
</head>
<body>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h2 style="color: #2e7d32; margin:0;">Historial del Animal: <?= e($animal['id_unico']) ?></h2>
            <a href="javascript:window.close()" style="color:#c62828; text-decoration:none; font-weight:bold;">Cerrar Ventana [X]</a>
        </div>
        
        <p><a href="javascript:history.back()" style="color:#1976d2; font-weight:bold; text-decoration:none;">&larr; Volver a la pagina anterior</a></p>

        <h3>Informacion General</h3>
        <table>
            <tr><td><strong>ID Unico:</strong></td><td><?= e($animal['id_unico']) ?></td></tr>
            <tr><td><strong>Tipo / Sexo:</strong></td><td><?= e($animal['tipo']) ?> / <?= e($animal['sexo']) ?></td></tr>
            <tr><td><strong>Edad:</strong></td><td><?= e($animal['edad_meses']) ?> meses</td></tr>
            <tr><td><strong>Ganadero de Origen:</strong></td><td><?= e($animal['ganadero']) ?> (<?= e($animal['region']) ?>)</td></tr>
            <tr><td><strong>Fecha de Ingreso:</strong></td><td><?= e($animal['fecha_ingreso']) ?> (<?= e($dias_totales) ?> dias en el sistema)</td></tr>
            <tr><td><strong>Estado Actual:</strong></td><td><?= e(strtoupper($animal['estado'])) ?></td></tr>
        </table>

        <h3>Peso y Costos</h3>
        <table>
            <tr><th>Peso Inicial</th><th>Peso Actual</th><th>Costo Compra</th><th>Costo Medicina</th><th>Costo Comida</th><th>Costo Total</th></tr>
            <tr>
                <td><?= e($peso_inicial) ?> kg</td>
                <td><?= e($animal['peso']) ?> kg</td>
                <td>$<?= e(number_format($animal['costo_compra'], 2)) ?></td>
                <td>$<?= e(number_format($animal['costo_medicina'], 2)) ?></td>
                <td>$<?= e(number_format($animal['costo_comida'], 2)) ?></td>
                <td style="font-weight:bold; color:#2e7d32;">$<?= e(number_format($costo_total, 2)) ?></td>
            </tr>
        </table>

        <h3>Medicina Suministrada</h3>
        <?php if (empty($tratamientos)): ?>
            <p>Sin tratamientos registrados.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>Medicamento</th><th>Cantidad</th><th>Costo</th></tr>
                <?php foreach ($tratamientos as $t): ?>
                    <tr>
                        <td><?= e($t['fecha']) ?></td>
                        <td><?= e($t['medicamento']) ?></td>
                        <td><?= e($t['cantidad']) ?></td>
                        <td>$<?= e(number_format($t['costo'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if ($venta): ?>
            <h3>Informacion de Venta</h3>
            <div class="ticket">
                <strong>Ticket de Venta Unico:</strong> #<?= e(str_pad($venta['id_venta'], 6, '0', STR_PAD_LEFT)) ?><br>
                <small>(Todos los animales vendidos en el mismo lote comparten el mismo ticket).</small>
            </div>
            <table>
                <tr><th>Comprador</th><th>Fecha Venta</th><th>Tipo</th><th>Peso al Vender</th><th>Precio Venta</th><th>Descuento</th></tr>
                <tr>
                    <td><?= e($venta['comprador']) ?></td>
                    <td><?= e($venta['fecha_venta']) ?></td>
                    <td><?= e(strtoupper($venta['tipo_venta'])) ?></td>
                    <td><?= e($venta['peso']) ?> kg</td>
                    <td style="font-weight:bold; color:green;">$<?= e(number_format($venta['precio'], 2)) ?></td>
                    <td><?= e($venta['descuento']) ?>%</td>
                </tr>
            </table>
        <?php endif; ?>
        
        <!-- Espacio extra al final para que el scroll no quede pegado al borde -->
        <div style="height: 20px;"></div>
    </div>
</body>
</html>