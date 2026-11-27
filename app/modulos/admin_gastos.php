<?php
session_start();
require_once '../config/database.php';
requiere_admin();

// Filtro de fechas
$desde = $_GET['desde'] ?? date('Y-m-01');
$hasta = $_GET['hasta'] ?? date('Y-m-d');

// Gasto en medicina (tratamientos aplicados en el rango)
$stmt = $pdo->prepare("SELECT t.*, a.id_unico AS animal, m.nombre AS medicamento FROM tratamientos t 
                       LEFT JOIN animales a ON t.id_animal = a.id_unico 
                       LEFT JOIN medicamentos m ON t.id_medicamento = m.id_medicamento 
                       WHERE t.fecha BETWEEN ? AND ? ORDER BY t.fecha DESC");
$stmt->execute([$desde, $hasta]);
$tratamientos = $stmt->fetchAll();

$total_medicina = 0;
foreach ($tratamientos as $t) $total_medicina += $t['costo'];

// Comida (pedidos de ingredientes validados)
$stmt = $pdo->prepare("SELECT p.*, i.nombre AS ingrediente FROM pedidos_stock p 
                       LEFT JOIN ingredientes i ON p.id_item = i.id_ingrediente 
                       WHERE p.tipo='ingrediente' AND p.validado=1 AND p.fecha BETWEEN ? AND ? 
                       ORDER BY p.fecha DESC");
$stmt->execute([$desde, $hasta]);
$pedidos_comida = $stmt->fetchAll();

$total_comida = 0;
foreach ($pedidos_comida as $p) $total_comida += $p['costo'];

// Compra de animales
$stmt = $pdo->prepare("SELECT id_unico, tipo, peso, costo_compra, fecha_ingreso, id_ganadero FROM animales WHERE fecha_ingreso BETWEEN ? AND ? ORDER BY fecha_ingreso DESC");
$stmt->execute([$desde, $hasta]);
$animales_comprados = $stmt->fetchAll();

$total_compra_animales = 0;
foreach ($animales_comprados as $a) $total_compra_animales += $a['costo_compra'];

// Reposicion de medicamentos
$stmt = $pdo->prepare("SELECT p.*, m.nombre AS medicamento FROM pedidos_stock p 
                       LEFT JOIN medicamentos m ON p.id_item = m.id_medicamento 
                       WHERE p.tipo='medicamento' AND p.validado=1 AND p.fecha BETWEEN ? AND ? 
                       ORDER BY p.fecha DESC");
$stmt->execute([$desde, $hasta]);
$pedidos_med = $stmt->fetchAll();

$total_reposicion_med = 0;
foreach ($pedidos_med as $p) $total_reposicion_med += $p['costo'];

// La medicina aplicada sale del stock que ya se pagó en 'Reposición', por eso NO se vuelve a sumar (sería contarla dos veces)
$total_gastos = $total_comida + $total_compra_animales + $total_reposicion_med;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Gastos</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .resumen-box { background: #fff3e0; padding: 20px; border-radius: 10px; margin: 20px 0; }
        .filtro-fechas { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 15px; align-items: end; }
        .filtro-fechas input { padding: 8px; font-size: 1em; border: 1px solid #ccc; border-radius: 4px; }
        .filtro-fechas button { padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 6px; cursor: pointer; }
        .total-line { font-weight: bold; padding: 10px; background: #eee; border-radius: 6px; margin-top: 10px; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Gastos</h1>
        <div class="header-links">
            <a href="admin_ventas.php" style="color:white; margin-left:10px;">Ventas</a>
            <a href="admin_gastos.php" style="color:white; margin-left:10px;">Gastos</a>
            <a href="admin_ganancias.php" style="color:white; margin-left:10px;">Ganancias</a>
            <a href="admin_cargar.php" style="color:white; margin-left:10px;">Cargar Animales</a>
            <a href="admin_usuarios.php" style="color:white; margin-left:10px;">Usuarios</a>
            <a href="admin_bitacora.php" style="color:white; margin-left:10px;">Bitacora</a>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="admin_alertas.php" style="color:white; margin-left:10px;">Alertas</a>
            <a href="admin_informacion.php" style="color:white; margin-left:10px;">Información</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">

        <div class="filtro-fechas">
            <form method="GET" style="display:flex; gap:15px; align-items:end; width:100%;">
                <label>Desde:
                    <input type="date" name="desde" value="<?= e($desde) ?>" required>
                </label>
                <label>Hasta:
                    <input type="date" name="hasta" value="<?= e($hasta) ?>" required>
                </label>
                <button type="submit">Filtrar por Fechas</button>
            </form>
        </div>

        <h3>Gastos del <?= e(date('d/m/Y', strtotime($desde))) ?> al <?= e(date('d/m/Y', strtotime($hasta))) ?></h3>

        <div class="resumen-box">
            <p><strong>Total Alimento:</strong> $<?= e(number_format($total_comida, 2)) ?></p>
            <p><strong>Medicina Aplicada (informativo, ya pagada en Reposición):</strong> $<?= e(number_format($total_medicina, 2)) ?></p>
            <p><strong>Total Compra de Animales:</strong> $<?= e(number_format($total_compra_animales, 2)) ?></p>
            <p><strong>Total Reposicion Medicamentos:</strong> $<?= e(number_format($total_reposicion_med, 2)) ?></p>
            <div class="total-line">TOTAL GASTOS EN EL RANGO: $<?= e(number_format($total_gastos, 2)) ?></div>
        </div>

        <h3>Detalle: Alimento Comprado</h3>
        <?php if (empty($pedidos_comida)): ?>
            <p>Sin compras de alimento en este rango.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>Ingrediente</th><th>Cantidad</th><th>Costo</th></tr>
                <?php foreach ($pedidos_comida as $p): ?>
                    <tr>
                        <td><?= e($p['fecha']) ?></td>
                        <td><?= e($p['ingrediente'] ?? 'N/A') ?></td>
                        <td><?= e($p['cantidad']) ?> kg</td>
                        <td>$<?= e(number_format($p['costo'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>Detalle: Medicina Aplicada</h3>
        <?php if (empty($tratamientos)): ?>
            <p>Sin tratamientos en este rango.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>Animal</th><th>Medicamento</th><th>Cantidad</th><th>Costo</th></tr>
                <?php foreach ($tratamientos as $t): ?>
                    <tr>
                        <td><?= e($t['fecha']) ?></td>
                        <td><?= e($t['animal']) ?></td>
                        <td><?= e($t['medicamento'] ?? 'N/A') ?></td>
                        <td><?= e($t['cantidad']) ?></td>
                        <td>$<?= e(number_format($t['costo'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>Detalle: Animales Comprados</h3>
        <?php if (empty($animales_comprados)): ?>
            <p>Sin compras de animales en este rango.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>ID</th><th>Tipo</th><th>Peso</th><th>Costo</th></tr>
                <?php foreach ($animales_comprados as $a): ?>
                    <tr>
                        <td><?= e($a['fecha_ingreso']) ?></td>
                        <td><?= e($a['id_unico']) ?></td>
                        <td><?= e($a['tipo']) ?></td>
                        <td><?= e($a['peso']) ?> kg</td>
                        <td>$<?= e(number_format($a['costo_compra'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>Detalle: Reposicion de Medicamentos</h3>
        <?php if (empty($pedidos_med)): ?>
            <p>Sin reposicion de medicamentos en este rango.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>Medicamento</th><th>Cantidad</th><th>Costo</th></tr>
                <?php foreach ($pedidos_med as $p): ?>
                    <tr>
                        <td><?= e($p['fecha']) ?></td>
                        <td><?= e($p['medicamento'] ?? 'N/A') ?></td>
                        <td><?= e($p['cantidad']) ?></td>
                        <td>$<?= e(number_format($p['costo'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

    </main>
</body>
</html>