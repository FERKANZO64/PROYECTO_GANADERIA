<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$errores = [];
$exito = '';

// Validar Solicitud
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar_solicitud'])) {
    $id = intval($_POST['id_solicitud']);
    $stmt = $pdo->prepare("SELECT * FROM solicitudes_stock WHERE id_solicitud=? AND estado='pendiente'");
    $stmt->execute([$id]);
    $s = $stmt->fetch();

    if ($s) {
        $pdo->beginTransaction();
        if ($s['tipo_item'] === 'ingrediente') {
            $pdo->prepare("UPDATE ingredientes SET stock = stock + ? WHERE id_ingrediente=?")->execute([$s['cantidad_solicitada'], $s['id_item']]);
            $stmt_item = $pdo->prepare("SELECT nombre, precio FROM ingredientes WHERE id_ingrediente=?");
        } else {
            $pdo->prepare("UPDATE medicamentos SET stock = stock + ? WHERE id_medicamento=?")->execute([$s['cantidad_solicitada'], $s['id_item']]);
            $stmt_item = $pdo->prepare("SELECT nombre, precio FROM medicamentos WHERE id_medicamento=?");
        }
        $stmt_item->execute([$s['id_item']]);
        $item = $stmt_item->fetch();
        $nombre_item = $item['nombre'] ?? ('ID ' . $s['id_item']);

        // Registrar la compra para que aparezca en Gastos y Ganancias
        $costo = $s['cantidad_solicitada'] * ($item['precio'] ?? 0);
        $pdo->prepare("INSERT INTO pedidos_stock (tipo, id_item, cantidad, costo, fecha, validado) VALUES (?,?,?,?,CURDATE(),1)")
            ->execute([$s['tipo_item'], $s['id_item'], $s['cantidad_solicitada'], $costo]);

        $pdo->prepare("UPDATE solicitudes_stock SET estado='validada', fecha_resolucion=NOW(), resuelto_por=? WHERE id_solicitud=?")->execute([$_SESSION['usuario'], $id]);
        
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Validar Stock', "Se validó el pedido #$id de {$s['cantidad_solicitada']} de $nombre_item para el área {$s['area_solicitante']}."]);
        
        $pdo->commit();
        $exito = "Solicitud validada y stock repuesto (costo registrado: $" . number_format($costo, 2) . ").";
    }
}

// Rechazar Solicitud
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rechazar_solicitud'])) {
    $id = intval($_POST['id_solicitud']);
    $motivo = trim($_POST['motivo_rechazo'] ?? '');
    
    $stmt = $pdo->prepare("SELECT * FROM solicitudes_stock WHERE id_solicitud=? AND estado='pendiente'");
    $stmt->execute([$id]);
    $s = $stmt->fetch();

    if ($s) {
        $pdo->prepare("UPDATE solicitudes_stock SET estado='rechazada', motivo_rechazo=?, fecha_resolucion=NOW(), resuelto_por=? WHERE id_solicitud=?")
            ->execute([$motivo, $_SESSION['usuario'], $id]);
            
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Rechazar Stock', "Se rechazó el pedido #$id de {$s['area_solicitante']}. Motivo: $motivo"]);
            
        $exito = "Solicitud rechazada. El artículo vuelve a estar disponible para pedir.";
    }
}

// Consultar pendientes
$pendientes = $pdo->query("SELECT s.*, 
    CASE WHEN s.tipo_item='ingrediente' THEN i.nombre ELSE m.nombre END AS nombre_item
    FROM solicitudes_stock s
    LEFT JOIN ingredientes i ON s.tipo_item='ingrediente' AND s.id_item=i.id_ingrediente
    LEFT JOIN medicamentos m ON s.tipo_item='medicamento' AND s.id_item=m.id_medicamento
    WHERE s.estado='pendiente' ORDER BY s.fecha_solicitud ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administración - Alertas y Solicitudes</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #c62828; color: white; }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .modal { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal.abierto { display: flex; }
        .modal form { background: white; padding: 30px; border-radius: 10px; max-width: 400px; width: 90%; }
    </style>
    <script>
        function mostrarModalRechazo(id) {
            document.getElementById('rechazo-id').value = id;
            document.getElementById('modal-rechazo').classList.add('abierto');
        }
        function cerrarModalRechazo() { document.getElementById('modal-rechazo').classList.remove('abierto'); }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Administración - Alertas de Stock</h1>
        <div class="header-links">
            <a href="admin_ventas.php" style="color:white; margin-left:10px;">Ventas</a>
            <a href="admin_gastos.php" style="color:white; margin-left:10px;">Gastos</a>
            <a href="admin_ganancias.php" style="color:white; margin-left:10px;">Ganancias</a>
            <a href="admin_alertas.php" style="color:white; margin-left:10px; font-weight:bold; text-decoration:underline;">Alertas</a>
            <a href="admin_informacion.php" style="color:white; margin-left:10px;">Información</a>
            <a href="admin_cargar.php" style="color:white; margin-left:10px;">Cargar Animales</a>
            <a href="admin_usuarios.php" style="color:white; margin-left:10px;">Usuarios</a>
            <a href="admin_bitacora.php" style="color:white; margin-left:10px;">Bitacora</a>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <h3>Solicitudes de Reposición Pendientes</h3>
        <?php if (empty($pendientes)): ?>
            <p>No hay solicitudes pendientes.</p>
        <?php else: ?>
            <table>
                <tr><th>Fecha</th><th>Área</th><th>Producto</th><th>Cantidad Original</th><th>Cantidad Solicitada</th><th>Acciones</th></tr>
                <?php foreach ($pendientes as $p): ?>
                    <tr>
                        <td><?= e($p['fecha_solicitud']) ?></td>
                        <td><strong><?= e($p['area_solicitante']) ?></strong></td>
                        <td><?= e($p['nombre_item']) ?></td>
                        <td><?= e($p['cantidad_original']) ?></td>
                        <td style="color:green; font-weight:bold;"><?= e($p['cantidad_solicitada']) ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="id_solicitud" value="<?= e($p['id_solicitud']) ?>">
                                <button type="submit" name="validar_solicitud" value="1" class="btn-mini">Validar y Reponer</button>
                            </form>
                            <button type="button" onclick="mostrarModalRechazo(<?= e($p['id_solicitud']) ?>)" class="btn-mini btn-danger">Rechazar</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </main>

    <div class="modal" id="modal-rechazo">
        <form method="POST">
            <h3>Rechazar Solicitud</h3>
            <input type="hidden" name="id_solicitud" id="rechazo-id">
            <label>Motivo del rechazo:</label>
            <textarea name="motivo_rechazo" rows="3" required style="width:100%; padding:8px; margin:10px 0;"></textarea>
            <button type="submit" name="rechazar_solicitud" value="1" class="btn-mini btn-danger">Confirmar Rechazo</button>
            <button type="button" onclick="cerrarModalRechazo()" class="btn-mini" style="background:#666;">Cancelar</button>
        </form>
    </div>
</body>
</html>