<?php
session_start();
require_once 'config/database.php';

$es_admin = $_SESSION['es_admin'] ?? false;
if (!$es_admin) {
    die("Acceso denegado. Solo el administrador puede ver esta información.");
}

$id_comprador = intval($_GET['id'] ?? 0);
$filtro = $_GET['filtro'] ?? 'todos';

// Datos del dueño
$stmt = $pdo->prepare("SELECT * FROM compradores WHERE id_comprador=?");
$stmt->execute([$id_comprador]);
$dueno = $stmt->fetch();

if (!$dueno) die("Dueño no encontrado.");

// 1. HISTORIAL DE COMPRAS (Lo que el dueño nos vendió)
// Usamos el nombre del dueño para buscar en la tabla de lotes
$sql_compras = "SELECT l.*, COUNT(a.id_unico) as total_animales, SUM(a.costo_compra) as total_dinero
                FROM lotes l 
                LEFT JOIN animales a ON l.id_lote = a.id_lote 
                WHERE l.nombre_ganadero = ? 
                GROUP BY l.id_lote ORDER BY l.fecha_carga DESC";
$stmt = $pdo->prepare($sql_compras);
$stmt->execute([$dueno['nombre']]);
$compras = $stmt->fetchAll();

// 2. HISTORIAL DE VENTAS (Lo que el dueño nos compró)
$sql_ventas = "SELECT v.*, COUNT(vd.id_detalle) AS total_animales 
               FROM ventas v 
               LEFT JOIN venta_detalle vd ON v.id_venta = vd.id_venta 
               WHERE v.id_comprador_cliente = ? AND v.validada = 1";
if ($filtro === 'con_descuento') $sql_ventas .= " AND v.descuento > 0";
elseif ($filtro === 'sin_descuento') $sql_ventas .= " AND v.descuento = 0";
$sql_ventas .= " GROUP BY v.id_venta ORDER BY v.fecha DESC";
$stmt = $pdo->prepare($sql_ventas);
$stmt->execute([$id_comprador]);
$ventas = $stmt->fetchAll();

// 3. ANIMALES RECHAZADOS / MUERTOS (Que nos vendió este dueño)
// Cruzamos el nombre del dueño con el nombre del ganadero en el lote
$stmt = $pdo->prepare("SELECT r.*, l.nombre_archivo FROM animales_rechazados r 
                       JOIN lotes l ON r.id_lote = l.id_lote 
                       WHERE l.nombre_ganadero = ? ORDER BY r.fecha DESC");
$stmt->execute([$dueno['nombre']]);
$rechazados = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial del Dueño - <?= e($dueno['nombre']) ?></title>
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
        .btn-naranja { background: #f57c00; }
        .btn-volver { background: #666; }
        .alerta-roja { color: #c62828; font-weight: bold; }
    </style>
</head>
<body>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h2>Perfil del Dueño / Ganadero: <?= e($dueno['nombre']) ?></h2>
            <!-- Botón dinámico para regresar al buscador de donde vino -->
            <a href="busqueda_duenos.php" class="btn btn-volver">Volver a Búsqueda Avanzada</a>
        </div>
        
        <p><strong>ID:</strong> <?= e($dueno['id_comprador']) ?> | <strong>Teléfono:</strong> <?= e($dueno['telefono'] ?? 'N/A') ?> | <strong>Dirección:</strong> <?= e($dueno['direccion'] ?? 'N/A') ?></p>

        <h3>1. Historial de Animales que NOS VENDIÓ (Compras)</h3>
        <?php if (empty($compras)): ?><p>No hay registros de compras a este dueño.</p><?php else: ?>
            <table>
                <tr><th>Lote / Archivo</th><th>Fecha Llegada</th><th>Animales</th><th>Inversión</th><th>Acciones</th></tr>
                <?php foreach ($compras as $c): ?>
                    <tr>
                        <td><?= e($c['nombre_archivo'] ?? 'Lote #'.$c['id_lote']) ?></td>
                        <td><?= e($c['fecha_carga']) ?></td>
                        <td><?= e($c['total_animales']) ?></td>
                        <td>$<?= e(number_format($c['total_dinero'] ?? 0, 2)) ?></td>
                        <td><a href="ticket_detalle.php?lote=<?= e($c['id_lote']) ?>" class="btn">Ver Ticket</a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>2. Historial de Animales que NOS COMPRÓ (Ventas)</h3>
        <?php if (empty($ventas)): ?><p>No hay registros de ventas a este dueño.</p><?php else: ?>
            <table>
                <tr><th>Ticket</th><th>Fecha</th><th>Animales</th><th>Total</th><th>Descuento</th><th>Acciones</th></tr>
                <?php foreach ($ventas as $v): ?>
                    <tr>
                        <td>#<?= e(str_pad($v['id_venta'], 6, '0', STR_PAD_LEFT)) ?></td>
                        <td><?= e($v['fecha']) ?></td>
                        <td><?= e($v['total_animales']) ?></td>
                        <td>$<?= e(number_format($v['total_venta'], 2)) ?></td>
                        <td><?= e($v['descuento'] > 0 ? $v['descuento'].'%' : 'No') ?></td>
                        <td><a href="ticket_detalle.php?id=<?= e($v['id_venta']) ?>" class="btn">Ver Ticket</a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>3. Animales Rechazados o Muertos (Que nos entregó)</h3>
        <?php if (empty($rechazados)): ?><p>Este dueño no tiene animales rechazados o muertos registrados.</p><?php else: ?>
            <table>
                <tr><th>ID Animal</th><th>Tipo</th><th>Peso</th><th>Motivo</th><th>Observación</th><th>Fecha</th></tr>
                <?php foreach ($rechazados as $r): ?>
                    <tr>
                        <td><?= e($r['id_unico']) ?></td>
                        <td><?= e($r['tipo']) ?></td>
                        <td><?= e($r['peso']) ?> kg</td>
                        <td class="alerta-roja"><?= e($r['motivo']) ?></td>
                        <td><?= e($r['observacion']) ?></td>
                        <td><?= e($r['fecha']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>