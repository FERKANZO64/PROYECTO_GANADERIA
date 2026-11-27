<?php
session_start();
require_once 'config/database.php';

$es_admin = $_SESSION['es_admin'] ?? false;
if (!$es_admin) {
    die("<div style='padding:20px; font-family:sans-serif;'>Acceso denegado. Solo el administrador puede ver esta informacion. <a href='busqueda_publica.php'>Volver</a></div>");
}

$filtro = $_GET['filtro'] ?? 'todos';
$invertir = $_GET['invertir'] ?? 'no';

// Consulta base para agrupar datos de los dueños
$sql = "SELECT c.id_comprador, c.nombre, c.telefono,
        (SELECT COUNT(*) FROM ventas v WHERE v.id_comprador_cliente = c.id_comprador AND v.validada = 1) AS total_compras_tickets,
        (SELECT COUNT(*) FROM venta_detalle vd JOIN ventas v ON vd.id_venta = v.id_venta WHERE v.id_comprador_cliente = c.id_comprador AND v.validada = 1) AS animales_comprados,
        (SELECT SUM(total_venta) FROM ventas v WHERE v.id_comprador_cliente = c.id_comprador AND v.validada = 1) AS dinero_comprado,
        (SELECT COUNT(*) FROM lotes l WHERE l.nombre_ganadero = c.nombre) AS total_ventas_tickets,
        (SELECT COUNT(*) FROM animales a JOIN lotes l ON a.id_lote = l.id_lote WHERE l.nombre_ganadero = c.nombre) AS animales_vendidos,
        (SELECT COUNT(*) FROM animales a JOIN lotes l ON a.id_lote = l.id_lote WHERE l.nombre_ganadero = c.nombre AND l.nombre_archivo = 'Registro Individual') AS fuera_lote,
        (SELECT COUNT(*) FROM animales_rechazados r JOIN lotes l ON r.id_lote = l.id_lote WHERE l.nombre_ganadero = c.nombre AND r.motivo = 'Muerto') AS animales_muertos,
        (SELECT COUNT(*) FROM animales_rechazados r JOIN lotes l ON r.id_lote = l.id_lote WHERE l.nombre_ganadero = c.nombre AND r.motivo = 'Rechazado') AS animales_lastimados
        FROM compradores c WHERE c.activo = 1";

// Aplicar filtros y ordenamiento
switch ($filtro) {
    case 'muertos':
        $sql .= " ORDER BY animales_muertos DESC";
        break;
    case 'lastimados':
        $sql .= " ORDER BY animales_lastimados DESC";
        break;
    case 'mas_animales_comprados':
        $sql .= " ORDER BY animales_comprados DESC";
        break;
    case 'mas_animales_vendidos':
        $sql .= " ORDER BY animales_vendidos DESC";
        break;
    default:
        $sql .= " ORDER BY c.nombre ASC";
}

// Lógica de inversión
if ($invertir === 'si' && $filtro !== 'todos') {
    $sql = str_replace(" DESC", " ASC", $sql);
}

$stmt = $pdo->query($sql);
$duenos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Búsqueda de Dueños - Ganadería El Rosario</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { background: #f4f6f8; padding: 20px; font-family: sans-serif; overflow-y: auto; }
        .card { background: white; padding: 20px; border-radius: 10px; max-width: 1200px; margin: 0 auto; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .filtros { background: #f9f9f9; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 15px; align-items: end; flex-wrap: wrap; border-left: 5px solid #2e7d32;}
        .filtros label { font-weight: bold; font-size: 0.9em; display: block; margin-bottom: 5px; }
        .filtros select { padding: 8px; border-radius: 4px; border: 1px solid #ccc; font-size: 1em; }
        .filtros button { padding: 9px 20px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn { padding: 5px 10px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-size: 0.85em; }
        .rojo { color: #c62828; font-weight: bold; }
        .verde { color: #2e7d32; font-weight: bold; }
    </style>
</head>
<body>
    <div class="card">
        <h2 style="color:#2e7d32;">Búsqueda Avanzada de Dueños / Ganaderos</h2>
        <p><a href="busqueda_publica.php" style="color:#666;">&larr; Volver al Buscador General</a></p>

        <form method="GET" class="filtros">
            <div>
                <label>Filtrar por:</label>
                <select name="filtro">
                    <option value="todos" <?= e($filtro === 'todos' ? 'selected' : '') ?>>Todos (Orden Alfabético)</option>
                    <option value="muertos" <?= e($filtro === 'muertos' ? 'selected' : '') ?>>Proveedores que nos vendieron más animales MUERTOS</option>
                    <option value="lastimados" <?= e($filtro === 'lastimados' ? 'selected' : '') ?>>Proveedores que nos vendieron más animales LASTIMADOS</option>
                    <option value="mas_animales_comprados" <?= e($filtro === 'mas_animales_comprados' ? 'selected' : '') ?>>Clientes que nos COMPRARON más animales</option>
                    <option value="mas_animales_vendidos" <?= e($filtro === 'mas_animales_vendidos' ? 'selected' : '') ?>>Proveedores que nos VENDIERON más animales</option>
                </select>
            </div>
            
            <?php if ($filtro !== 'todos'): ?>
            <div>
                <label>Invertir Orden:</label>
                <select name="invertir">
                    <option value="no" <?= e($invertir === 'no' ? 'selected' : '') ?>>Mayor a Menor</option>
                    <option value="si" <?= e($invertir === 'si' ? 'selected' : '') ?>>Menor a Mayor</option>
                </select>
            </div>
            <?php endif; ?>
            
            <div><button type="submit">Aplicar Filtro</button></div>
        </form>

        <table>
            <tr>
                <th>ID</th><th>Nombre del Dueño</th><th>Teléfono</th>
                <th>Compras (Clientes)</th><th>Ventas (Proveedor)</th>
                <th>Alertas de este Dueño</th>
                <th>Acciones</th>
            </tr>
            <?php if (empty($duenos)): ?>
                <tr><td colspan="8" style="text-align:center;">No hay dueños registrados.</td></tr>
            <?php else: foreach ($duenos as $d): ?>
                <tr>
                    <td><?= e($d['id_comprador']) ?></td>
                    <td><strong><?= e($d['nombre']) ?></strong></td>
                    <td><?= e($d['telefono'] ?? 'N/A') ?></td>
                    <td class="verde" style="text-align:center;"><?= e($d['animales_comprados']) ?> animales</td>
                    <td style="text-align:center;"><?= e($d['animales_vendidos']) ?> animales</td>
                    <td>
                        <div style="display:flex; gap:5px; flex-direction:column;">
                            <?php if ($d['animales_muertos'] > 0): ?>
                                <a href="detalle_alertas_dueno.php?id=<?= e($d['id_comprador']) ?>&tipo=muertos" class="btn" style="background:#c62828; text-align:center;">Ver <?= e($d['animales_muertos']) ?> Muertos</a>
                            <?php endif; ?>
                            
                            <?php if ($d['fuera_lote'] > 0): ?>
                                <a href="detalle_alertas_dueno.php?id=<?= e($d['id_comprador']) ?>&tipo=fuera_lote" class="btn btn-naranja" style="text-align:center;">Ver <?= e($d['fuera_lote']) ?> Fuera de Lote</a>
                            <?php endif; ?>
                            
                            <?php if ($d['animales_muertos'] == 0 && $d['fuera_lote'] == 0): ?>
                                <span style="color:green; font-size:0.85em;">Sin alertas</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td><a href="historial_dueno.php?id=<?= e($d['id_comprador']) ?>" class="btn">Ver Historial Completo</a></td>
                </tr>
            <?php endforeach; endif; ?>
        </table>
    </div>
</body>
</html>