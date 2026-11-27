<?php
session_start();
require_once '../config/database.php';
requiere_admin();

// Filtro de fechas
$desde = $_GET['desde'] ?? date('Y-m-01');
$hasta = $_GET['hasta'] ?? date('Y-m-d');
$ver_historial = $_GET['ver_historial'] ?? '';

// Consulta de ventas en el rango de fechas
$stmt = $pdo->prepare("SELECT v.*, c.nombre AS comprador_nombre, COUNT(vd.id_detalle) AS total_animales 
                       FROM ventas v 
                       LEFT JOIN compradores c ON v.id_comprador_cliente = c.id_comprador 
                       LEFT JOIN venta_detalle vd ON v.id_venta = vd.id_venta 
                       WHERE v.validada=1 AND v.fecha BETWEEN ? AND ?
                       GROUP BY v.id_venta
                       ORDER BY v.id_venta DESC");
$stmt->execute([$desde, $hasta]);
$ventas = $stmt->fetchAll();

$total_venta_mes = 0;
$total_costo_mes = 0;
$total_animales_mes = 0;
foreach ($ventas as $v) {
    $total_venta_mes += $v['total_venta'];
    $total_costo_mes += $v['total_costo'];
    $total_animales_mes += $v['total_animales'];
}

// Historial de un animal
$animal_historial = null;
if (!empty($ver_historial)) {
    $stmt = $pdo->prepare("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.id_unico=?");
    $stmt->execute([$ver_historial]);
    $animal_historial = $stmt->fetch();

    if ($animal_historial) {
        // Tratamientos aplicados
        $stmt = $pdo->prepare("SELECT t.*, m.nombre AS medicamento FROM tratamientos t LEFT JOIN medicamentos m ON t.id_medicamento=m.id_medicamento WHERE t.id_animal=? ORDER BY t.fecha");
        $stmt->execute([$ver_historial]);
        $historial_tratamientos = $stmt->fetchAll();

        // Venta del animal
        $stmt = $pdo->prepare("SELECT vd.*, v.fecha AS fecha_venta, v.tipo AS tipo_venta, v.descuento, c.nombre AS comprador FROM venta_detalle vd JOIN ventas v ON vd.id_venta=v.id_venta LEFT JOIN compradores c ON v.id_comprador_cliente=c.id_comprador WHERE vd.id_animal=?");
        $stmt->execute([$ver_historial]);
        $venta_animal = $stmt->fetch();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Ventas</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .resumen-box { background: #e8f5e9; padding: 20px; border-radius: 10px; margin: 20px 0; }
        .filtro-fechas { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 15px; align-items: end; }
        .filtro-fechas input { padding: 8px; font-size: 1em; border: 1px solid #ccc; border-radius: 4px; }
        .filtro-fechas button { padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 6px; cursor: pointer; }
        details { background: white; padding: 15px; border-radius: 6px; margin: 10px 0; }
        .historial-box { background: #f9f9f9; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 6px solid #1976d2; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Ventas</h1>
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

        <?php if ($animal_historial): ?>
            <!-- HISTORIAL DETALLADO DE UN ANIMAL -->
            <div class="historial-box">
                <h3>Historial del Animal <?= e($animal_historial['id_unico']) ?></h3>
                <p><a href="admin_ventas.php?desde=<?= e($desde) ?>&hasta=<?= e($hasta) ?>" class="btn-mini" style="background:#666; padding:8px 16px; text-decoration:none; color:white; border-radius:4px;">Volver a Ventas</a></p>

                <h4>Informacion General</h4>
                <table>
                    <tr><td><strong>ID</strong></td><td><?= e($animal_historial['id_unico']) ?></td></tr>
                    <tr><td><strong>Tipo</strong></td><td><?= e($animal_historial['tipo']) ?></td></tr>
                    <tr><td><strong>Sexo</strong></td><td><?= e($animal_historial['sexo']) ?></td></tr>
                    <tr><td><strong>Raza</strong></td><td><?= e($animal_historial['raza']) ?></td></tr>
                    <tr><td><strong>Peso</strong></td><td><?= e($animal_historial['peso']) ?> kg</td></tr>
                    <tr><td><strong>Edad</strong></td><td><?= e($animal_historial['edad_meses']) ?> meses</td></tr>
                    <tr><td><strong>Castrado</strong></td><td><?= e($animal_historial['castrado'] ? 'Sí' : 'No') ?></td></tr>
                    <tr><td><strong>Ganadero</strong></td><td><?= e($animal_historial['ganadero']) ?></td></tr>
                    <tr><td><strong>Fecha Ingreso</strong></td><td><?= e($animal_historial['fecha_ingreso']) ?></td></tr>
                </table>

                <h4>Costos</h4>
                <table>
                    <tr><td><strong>Costo Compra</strong></td><td>$<?= e(number_format($animal_historial['costo_compra'], 2)) ?></td></tr>
                    <tr><td><strong>Costo Medicina</strong></td><td>$<?= e(number_format($animal_historial['costo_medicina'], 2)) ?></td></tr>
                    <tr><td><strong>Costo Comida</strong></td><td>$<?= e(number_format($animal_historial['costo_comida'], 2)) ?></td></tr>
                    <tr style="font-weight:bold; background:#eee;"><td><strong>Costo Total</strong></td><td>$<?= e(number_format($animal_historial['costo_compra'] + $animal_historial['costo_medicina'] + $animal_historial['costo_comida'], 2)) ?></td></tr>
                </table>

                <h4>Tratamientos Aplicados</h4>
                <?php if (empty($historial_tratamientos)): ?>
                    <p>Sin tratamientos.</p>
                <?php else: ?>
                    <table>
                        <tr><th>Fecha</th><th>Medicamento</th><th>Cantidad</th><th>Costo</th></tr>
                        <?php foreach ($historial_tratamientos as $t): ?>
                            <tr>
                                <td><?= e($t['fecha']) ?></td>
                                <td><?= e($t['medicamento']) ?></td>
                                <td><?= e($t['cantidad']) ?></td>
                                <td>$<?= e(number_format($t['costo'], 2)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>

                <h4>Datos de Venta</h4>
                <?php if ($venta_animal): ?>
                    <table>
                        <tr><td><strong>Comprador</strong></td><td><?= e($venta_animal['comprador']) ?></td></tr>
                        <tr><td><strong>Fecha de Venta</strong></td><td><?= e($venta_animal['fecha_venta']) ?></td></tr>
                        <tr><td><strong>Tipo de Venta</strong></td><td><?= e($venta_animal['tipo_venta']) ?></td></tr>
                        <tr><td><strong>Descuento</strong></td><td><?= e($venta_animal['descuento']) ?>%</td></tr>
                        <tr><td><strong>Peso de Venta</strong></td><td><?= e($venta_animal['peso']) ?> kg</td></tr>
                        <tr><td><strong>Precio de Venta</strong></td><td>$<?= e(number_format($venta_animal['precio'], 2)) ?></td></tr>
                        <tr style="font-weight:bold; background:#e8f5e9;"><td><strong>Ganancia</strong></td><td>$<?= e(number_format($venta_animal['precio'] - $venta_animal['costo_total'], 2)) ?></td></tr>
                    </table>
                <?php else: ?>
                    <p>Este animal no tiene datos de venta registrados.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- LISTA DE VENTAS -->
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

            <h3>Ventas del <?= e(date('d/m/Y', strtotime($desde))) ?> al <?= e(date('d/m/Y', strtotime($hasta))) ?></h3>

            <div class="resumen-box">
                <p><strong>Total de Animales Vendidos:</strong> <?= e($total_animales_mes) ?></p>
                <p><strong>Total Vendido:</strong> $<?= e(number_format($total_venta_mes, 2)) ?></p>
                <p><strong>Total Costo:</strong> $<?= e(number_format($total_costo_mes, 2)) ?></p>
                <p><strong>Ganancia Neta:</strong> <span style="color:<?= e(($total_venta_mes - $total_costo_mes) >= 0 ? 'green' : 'red') ?>; font-weight:bold;">
                    $<?= e(number_format($total_venta_mes - $total_costo_mes, 2)) ?>
                </span></p>
            </div>

            <?php if (empty($ventas)): ?>
                <p>No hay ventas en este rango de fechas.</p>
            <?php else: ?>
                <?php foreach ($ventas as $v): 
                    $detalles = $pdo->prepare("SELECT vd.*, a.tipo, a.sexo, a.raza FROM venta_detalle vd JOIN animales a ON vd.id_animal = a.id_unico WHERE vd.id_venta=?");
                    $detalles->execute([$v['id_venta']]);
                    $items = $detalles->fetchAll();
                ?>
                    <details>
                        <summary style="cursor:pointer; font-weight:bold; font-size:1.1em;">
                            Venta #<?= e($v['id_venta']) ?> - <?= e($v['fecha']) ?> - <?= e($v['comprador_nombre'] ?? 'Sin comprador') ?> 
                            - <?= e($v['total_animales']) ?> animales 
                            - Estado: <span style="color:<?= e($v['estado'] === 'completada' ? 'green' : 'orange') ?>;"><?= e(strtoupper($v['estado'])) ?></span>
                        </summary>

                        <table>
                            <tr><th>ID</th><th>Tipo</th><th>Sexo</th><th>Raza</th><th>Peso</th><th>Precio Venta</th><th>Costo</th><th>Pendiente</th><th>Historial</th></tr>
                            <?php foreach ($items as $d): ?>
                                <tr>
                                    <td><?= e($d['id_animal']) ?></td>
                                    <td><?= e($d['tipo']) ?></td>
                                    <td><?= e($d['sexo']) ?></td>
                                    <td><?= e($d['raza']) ?></td>
                                    <td><?= e($d['peso']) ?> kg</td>
                                    <td>$<?= e(number_format($d['precio'], 2)) ?></td>
                                    <td>$<?= e(number_format($d['costo_total'], 2)) ?></td>
                                    <td><?= e($d['pendiente'] ? 'Sí' : 'No') ?></td>
                                    <td><a href="historial_animal.php?id=<?= e($d['id_animal']) ?>" target="_blank" class="btn-mini" style="background:#1976d2; padding:4px 8px; text-decoration:none; color:white; border-radius:4px;">Ver Historial</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </table>

                        <p><strong>Total Venta:</strong> $<?= e(number_format($v['total_venta'], 2)) ?> | 
                           <strong>Total Costo:</strong> $<?= e(number_format($v['total_costo'], 2)) ?> | 
                           <strong>Ganancia:</strong> <span style="color:<?= e(($v['total_venta'] - $v['total_costo']) >= 0 ? 'green' : 'red') ?>;">
                           $<?= e(number_format($v['total_venta'] - $v['total_costo'], 2)) ?></span></p>

                        <p><a href="admin_reporte_pdf.php?id=<?= e($v['id_venta']) ?>" target="_blank" class="btn-mini" style="background:#f57c00; padding:6px 12px; text-decoration:none; color:white; border-radius:4px;">Descargar Reporte</a></p>
                    </details>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>

    </main>
</body>
</html>