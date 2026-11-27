<?php
session_start();
require_once '../config/database.php';
requiere_admin();

// Filtro de fechas
$desde = $_GET['desde'] ?? date('Y-m-01');
$hasta = $_GET['hasta'] ?? date('Y-m-d');

// Total vendido en el rango
$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_venta),0) AS total, COUNT(*) AS cantidad FROM ventas WHERE validada=1 AND fecha BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$v = $stmt->fetch();
$total_vendido = $v['total'];
$cantidad_ventas = $v['cantidad'];

// Total animales vendidos
$stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM venta_detalle vd JOIN ventas v ON vd.id_venta = v.id_venta WHERE v.validada=1 AND v.fecha BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$total_animales = $stmt->fetch()['total'];

// Gastos del rango
$stmt = $pdo->prepare("SELECT COALESCE(SUM(costo),0) AS total FROM tratamientos WHERE fecha BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$gasto_medicina = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(costo),0) AS total FROM pedidos_stock WHERE tipo='ingrediente' AND validado=1 AND fecha BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$gasto_comida = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(costo_compra),0) AS total FROM animales WHERE fecha_ingreso BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$gasto_compra_animales = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(costo),0) AS total FROM pedidos_stock WHERE tipo='medicamento' AND validado=1 AND fecha BETWEEN ? AND ?");
$stmt->execute([$desde, $hasta]);
$gasto_reposicion = $stmt->fetch()['total'];

// La medicina aplicada sale del stock ya comprado (reposición): no se suma para no contarla dos veces
$total_gastos = $gasto_comida + $gasto_compra_animales + $gasto_reposicion;
$ganancia_neta = $total_vendido - $total_gastos;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Ganancias</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .positivo { color: green; font-weight: bold; }
        .negativo { color: red; font-weight: bold; }
        .resumen-box { background: #f0f0f0; padding: 30px; border-radius: 12px; margin: 20px 0; max-width: 700px; }
        .filtro-fechas { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 15px; align-items: end; }
        .filtro-fechas input { padding: 8px; font-size: 1em; border: 1px solid #ccc; border-radius: 4px; }
        .filtro-fechas button { padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 6px; cursor: pointer; }
        .resumen-box h4 { margin: 20px 0 10px 0; border-bottom: 2px solid #999; padding-bottom: 5px; }
        .resumen-box p { margin: 8px 0; font-size: 1.05em; }
        .resultado-final { margin-top: 25px; padding: 20px; background: white; border-radius: 8px; font-size: 1.3em; text-align: center; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Ganancias</h1>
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

        <h3>Reporte de Ganancias: <?= e(date('d/m/Y', strtotime($desde))) ?> al <?= e(date('d/m/Y', strtotime($hasta))) ?></h3>

        <div class="resumen-box">
            <h4>INGRESOS</h4>
            <p><strong>Animales Vendidos:</strong> <?= e($total_animales) ?></p>
            <p><strong>Total Vendido:</strong> <span class="positivo">$<?= e(number_format($total_vendido, 2)) ?></span></p>

            <h4>EGRESOS</h4>
            <p>Gasto en Alimento: $<?= e(number_format($gasto_comida, 2)) ?></p>
            <p>Medicina Aplicada (informativo, ya incluida en Reposición): $<?= e(number_format($gasto_medicina, 2)) ?></p>
            <p>Gasto en Compra de Animales: $<?= e(number_format($gasto_compra_animales, 2)) ?></p>
            <p>Gasto en Reposicion Medicamentos: $<?= e(number_format($gasto_reposicion, 2)) ?></p>
            <p style="border-top:1px solid #999; padding-top:10px; font-weight:bold;">
                Total Gastos: <span class="negativo">$<?= e(number_format($total_gastos, 2)) ?></span>
            </p>

            <div class="resultado-final">
                <?php if ($ganancia_neta >= 0): ?>
                    <span class="positivo">GANANCIA EN EL RANGO: $<?= e(number_format($ganancia_neta, 2)) ?></span>
                <?php else: ?>
                    <span class="negativo">PERDIDA EN EL RANGO: $<?= e(number_format(abs($ganancia_neta), 2)) ?></span>
                <?php endif; ?>
            </div>
        </div>

    </main>
</body>
</html>