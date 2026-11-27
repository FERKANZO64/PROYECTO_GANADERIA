<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'almacen')) {
    header('Location: ../login.php?modulo=almacen');
    exit;
}
require_once '../config/database.php';

$errores = [];
$exito = '';
$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';
$seccion = $_GET['seccion'] ?? 'alimento';

// SOLICITAR STOCK (Central de Inventario)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['solicitar_stock'])) {
    $id_item = intval($_POST['id_item']);
    $tipo = $_POST['tipo_item'];
    $cantidad = floatval($_POST['cantidad']);

    $stmt = $pdo->prepare("SELECT id_solicitud FROM solicitudes_stock WHERE id_item=? AND tipo_item=? AND estado='pendiente'");
    $stmt->execute([$id_item, $tipo]);
    if (!in_array($tipo, ['ingrediente', 'medicamento'], true) || $cantidad <= 0) {
        $errores[] = "Solicitud de stock inválida.";
    } elseif ($stmt->fetch()) {
        $errores[] = "Ya existe una solicitud pendiente para este producto.";
    } else {
        $tabla = ($tipo === 'ingrediente') ? 'ingredientes' : 'medicamentos';
        $col_id = ($tipo === 'ingrediente') ? 'id_ingrediente' : 'id_medicamento';
        $stmt = $pdo->prepare("SELECT nombre, stock_minimo FROM $tabla WHERE $col_id=?");
        $stmt->execute([$id_item]);
        $item = $stmt->fetch();
        if (!$item) { $errores[] = "Producto no encontrado."; } else {
        $pdo->prepare("INSERT INTO solicitudes_stock (area_solicitante, id_item, tipo_item, cantidad_solicitada, cantidad_original) VALUES (?,?,?,?,?)")->execute(['Almacen Central', $id_item, $tipo, $cantidad, $item['stock_minimo'] * 2]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Solicitar Stock', "Solicitó $cantidad de {$item['nombre']} desde Almacén Central."]);
        $exito = "Solicitud enviada a Administración.";
        }
    }
}

// CAMBIAR A ADMIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) { $_SESSION['es_admin'] = true; $exito = "Modo admin activado."; } else { $errores[] = "Contrasena incorrecta."; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['volver_miembro']) && !es_admin_real()) { $_SESSION['es_admin'] = false; $exito = "Modo miembro activado."; }

// EDITAR STOCK (Solo Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_stock'])) {
    if (!$es_admin) { $errores[] = "Solo el admin puede editar stock directamente."; } else {
        $tipo = $_POST['tipo_editar']; $id_item = intval($_POST['id_item_editar']); $nuevo_stock = floatval($_POST['nuevo_stock']);
        $tabla = ($tipo === 'ingrediente') ? 'ingredientes' : 'medicamentos'; $col_id = ($tipo === 'ingrediente') ? 'id_ingrediente' : 'id_medicamento';
        if ($nuevo_stock < 0) { $errores[] = "El stock no puede ser negativo."; } else {
        $pdo->prepare("UPDATE $tabla SET stock=? WHERE $col_id=?")->execute([$nuevo_stock, $id_item]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Editar Stock', "Cambió el stock del $tipo #$id_item manualmente a $nuevo_stock."]);
        $exito = "Stock actualizado a $nuevo_stock.";
        }
    }
}

// AGREGAR NUEVOS PRODUCTOS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_medicamento'])) {
    if (!$es_admin) { $errores[] = "Solo admin."; } else {
        $tipo_med = ($_POST['tipo_medicamento'] ?? '') === 'vacuna' ? 'vacuna' : 'medicina';
        $pdo->prepare("INSERT INTO medicamentos (nombre, tipo, precio, stock, stock_minimo) VALUES (?,?,?,0,?)")->execute([trim($_POST['nombre']), $tipo_med, max(0, floatval($_POST['precio'])), max(0, intval($_POST['stock_minimo']))]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Nuevo Medicamento', "Agregó el medicamento {$_POST['nombre']}."]);
        $exito = "Medicamento agregado.";
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_ingrediente'])) {
    if (!$es_admin) { $errores[] = "Solo admin."; } else {
        $pdo->prepare("INSERT INTO ingredientes (nombre, stock, stock_minimo, precio) VALUES (?,0,?,?)")->execute([$_POST['nombre'], floatval($_POST['stock_minimo']), floatval($_POST['precio'])]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Nuevo Ingrediente', "Agregó el ingrediente {$_POST['nombre']}."]);
        $exito = "Ingrediente agregado.";
    }
}

// ELIMINAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_item'])) {
    if (!$es_admin) { $errores[] = "Solo admin."; } else {
        $tipo = $_POST['tipo_eliminar']; $id_item = intval($_POST['id_item_eliminar']);
        $tabla = ($tipo === 'ingrediente') ? 'ingredientes' : 'medicamentos'; $col_id = ($tipo === 'ingrediente') ? 'id_ingrediente' : 'id_medicamento';
        try {
            $pdo->prepare("DELETE FROM $tabla WHERE $col_id=?")->execute([$id_item]);
            $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Eliminar Producto', "Eliminó el $tipo #$id_item del almacén."]);
            $exito = "Eliminado correctamente.";
        } catch (PDOException $ex) {
            // 23000 = el producto está usado en tratamientos o dietas (llave foránea)
            if ($ex->getCode() !== '23000') throw $ex;
            $errores[] = "No se puede eliminar: el producto ya se usó en tratamientos o dietas. Puedes dejar su stock en 0.";
        }
    }
}

$ingredientes = $pdo->query("SELECT * FROM ingredientes ORDER BY nombre")->fetchAll();
$medicamentos = $pdo->query("SELECT * FROM medicamentos ORDER BY nombre")->fetchAll();
$solicitudes_pendientes = $pdo->query("SELECT * FROM solicitudes_stock WHERE estado='pendiente'")->fetchAll();
// Separado por tipo: el ingrediente #3 y el medicamento #3 son productos distintos
$items_pendientes = ['ingrediente' => [], 'medicamento' => []]; foreach ($solicitudes_pendientes as $sp) $items_pendientes[$sp['tipo_item']][] = $sp['id_item'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Almacen</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 18px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; font-size: 0.9em; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .btn-azul { background: #1976d2; }
        .btn-naranja { background: #f57c00; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; }
        .modal-pass form { background: white; padding: 30px; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .cubiculo-titulo { background: #1976d2; color: white; padding: 10px; border-radius: 6px; margin-bottom: 15px; font-weight: bold; }
    </style>
    <script>
        function mostrarSub(id) { document.querySelectorAll('.submenu').forEach(s => s.classList.remove('active')); document.querySelectorAll('.tab').forEach(t => t.classList.remove('active')); document.getElementById(id).classList.add('active'); event.target.classList.add('active'); }
        function mostrarModalPass() { document.getElementById('modal-pass').classList.add('abierto'); }
        function cerrarModalPass() { document.getElementById('modal-pass').classList.remove('abierto'); }
        <?php if ($es_admin): ?> window.addEventListener('DOMContentLoaded', cerrarModalPass); <?php endif; ?>
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Almacen Central</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <?php if ($es_admin): ?>
                <a href="../login.php?modulo=registro" style="color:white; margin-left:10px;">Registro</a>
                <a href="../login.php?modulo=veterinario" style="color:white; margin-left:10px;">Veterinario</a>
                <a href="../login.php?modulo=venta" style="color:white; margin-left:10px;">Venta</a>
                <a href="../login.php?modulo=engorda" style="color:white; margin-left:10px;">Engorda</a>
                <a href="../login.php?modulo=dietas" style="color:white; margin-left:10px;">Dietas</a>
                <a href="admin_ventas.php" style="color:white; margin-left:10px;">Administracion</a>
                <form method="POST" style="display:inline;"><button type="submit" name="volver_miembro" value="1" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Volver a Miembro</button></form>
            <?php else: ?>
                <button onclick="mostrarModalPass()" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Cambiar a Admin</button>
            <?php endif; ?>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>

    <div class="modal-pass" id="modal-pass">
        <form method="POST">
            <h3>Contrasena Admin</h3>
            <input type="password" name="admin_password" required style="width:100%; padding:10px; margin:10px 0;">
            <button type="submit" name="cambiar_admin" value="1" class="btn-mini">Activar Admin</button>
            <button type="button" onclick="cerrarModalPass()" class="btn-mini" style="background:#666;">Cancelar</button>
        </form>
    </div>

    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <div class="tab active" onclick="mostrarSub('sub-alimento')">Cubiculo 1: Alimento</div>
            <div class="tab" onclick="mostrarSub('sub-medicina')">Cubiculo 2: Medicina</div>
            <div class="tab" onclick="mostrarSub('sub-solicitar')">Reponer Stock (Solicitar)</div>
            <?php if ($es_admin): ?>
                <div class="tab" onclick="mostrarSub('sub-add-alimento')">Agregar Alimento</div>
                <div class="tab" onclick="mostrarSub('sub-add-medicina')">Agregar Medicina</div>
            <?php endif; ?>
        </div>

        <!-- CUBICULO 1: ALIMENTO -->
        <div id="sub-alimento" class="submenu active">
            <div class="cubiculo-titulo">INVENTARIO - CUBICULO 1 (ALIMENTO)</div>
            <table>
                <tr><th>Ingrediente</th><th>Stock</th><th>Minimo</th><th>Precio</th><th>Admin</th></tr>
                <?php foreach ($ingredientes as $i): ?>
                    <tr>
                        <td><?= e($i['nombre']) ?></td>
                        <td style="<?= e($i['stock'] <= $i['stock_minimo'] ? 'color:red; font-weight:bold;' : '') ?>"><?= e($i['stock']) ?></td>
                        <td><?= e($i['stock_minimo']) ?></td>
                        <td>$<?= e($i['precio']) ?></td>
                        <td>
                            <?php if ($es_admin): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="tipo_editar" value="ingrediente"><input type="hidden" name="id_item_editar" value="<?= e($i['id_ingrediente']) ?>">
                                    <input type="number" name="nuevo_stock" placeholder="Nuevo stock" required style="width:100px;">
                                    <button type="submit" name="editar_stock" value="1" class="btn-mini btn-azul">Editar</button>
                                </form>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Eliminar?');">
                                    <input type="hidden" name="tipo_eliminar" value="ingrediente"><input type="hidden" name="id_item_eliminar" value="<?= e($i['id_ingrediente']) ?>">
                                    <button type="submit" name="eliminar_item" value="1" class="btn-mini btn-danger">X</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- CUBICULO 2: MEDICINA -->
        <div id="sub-medicina" class="submenu">
            <div class="cubiculo-titulo">INVENTARIO - CUBICULO 2 (MEDICINA Y VACUNAS)</div>
            <table>
                <tr><th>Nombre</th><th>Tipo</th><th>Stock</th><th>Minimo</th><th>Precio</th><th>Admin</th></tr>
                <?php foreach ($medicamentos as $m): ?>
                    <tr>
                        <td><?= e($m['nombre']) ?></td>
                        <td><?= e($m['tipo']) ?></td>
                        <td style="<?= e($m['stock'] <= $m['stock_minimo'] ? 'color:red; font-weight:bold;' : '') ?>"><?= e($m['stock']) ?></td>
                        <td><?= e($m['stock_minimo']) ?></td>
                        <td>$<?= e($m['precio']) ?></td>
                        <td>
                            <?php if ($es_admin): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="tipo_editar" value="medicamento"><input type="hidden" name="id_item_editar" value="<?= e($m['id_medicamento']) ?>">
                                    <input type="number" name="nuevo_stock" placeholder="Nuevo stock" required style="width:100px;">
                                    <button type="submit" name="editar_stock" value="1" class="btn-mini btn-azul">Editar</button>
                                </form>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Eliminar?');">
                                    <input type="hidden" name="tipo_eliminar" value="medicamento"><input type="hidden" name="id_item_eliminar" value="<?= e($m['id_medicamento']) ?>">
                                    <button type="submit" name="eliminar_item" value="1" class="btn-mini btn-danger">X</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- REPONER STOCK (SOLICITAR) -->
        <div id="sub-solicitar" class="submenu">
            <h3>Solicitar Reposición de Stock</h3>
            <p>Como Almacén Central, puedes solicitar el reabastecimiento de cualquier producto que esté por debajo del mínimo.</p>
            
            <h4>Alimento Bajo de Stock</h4>
            <table>
                <tr><th>Ingrediente</th><th>Stock Actual</th><th>Minimo</th><th>Acción</th></tr>
                <?php foreach ($ingredientes as $i): if ($i['stock'] <= $i['stock_minimo']): $pendiente = in_array($i['id_ingrediente'], $items_pendientes['ingrediente']); $sugerido = $i['stock_minimo'] * 2; ?>
                    <tr>
                        <td><?= e($i['nombre']) ?></td><td style="color:red;"><?= e($i['stock']) ?></td><td><?= e($i['stock_minimo']) ?></td>
                        <td><?php if ($pendiente): ?><span style="color:#f57c00;">Solicitud en proceso...</span><?php else: ?><form method="POST" style="display:inline;"><input type="hidden" name="id_item" value="<?= e($i['id_ingrediente']) ?>"><input type="hidden" name="tipo_item" value="ingrediente"><input type="number" name="cantidad" value="<?= e($sugerido) ?>" min="<?= e($sugerido) ?>" style="width:80px;"><button type="submit" name="solicitar_stock" value="1" class="btn-mini btn-naranja">Solicitar</button></form><?php endif; ?></td>
                    </tr>
                <?php endif; endforeach; ?>
            </table>

            <h4 style="margin-top:20px;">Medicinas Bajas de Stock</h4>
            <table>
                <tr><th>Medicamento</th><th>Stock Actual</th><th>Minimo</th><th>Acción</th></tr>
                <?php foreach ($medicamentos as $m): if ($m['stock'] <= $m['stock_minimo']): $pendiente = in_array($m['id_medicamento'], $items_pendientes['medicamento']); $sugerido = $m['stock_minimo'] * 2; ?>
                    <tr>
                        <td><?= e($m['nombre']) ?></td><td style="color:red;"><?= e($m['stock']) ?></td><td><?= e($m['stock_minimo']) ?></td>
                        <td><?php if ($pendiente): ?><span style="color:#f57c00;">Solicitud en proceso...</span><?php else: ?><form method="POST" style="display:inline;"><input type="hidden" name="id_item" value="<?= e($m['id_medicamento']) ?>"><input type="hidden" name="tipo_item" value="medicamento"><input type="number" name="cantidad" value="<?= e($sugerido) ?>" min="<?= e($sugerido) ?>" style="width:80px;"><button type="submit" name="solicitar_stock" value="1" class="btn-mini btn-naranja">Solicitar</button></form><?php endif; ?></td>
                    </tr>
                <?php endif; endforeach; ?>
            </table>
        </div>

        <!-- AGREGAR -->
        <?php if ($es_admin): ?>
        <div id="sub-add-alimento" class="submenu">
            <h3>Agregar Alimento</h3>
            <form method="POST" style="background:white; padding:20px; border-radius:8px; max-width:500px;">
                <label>Nombre: <input type="text" name="nombre" required style="width:100%; padding:8px;"></label>
                <label>Precio: <input type="number" step="0.01" name="precio" required style="width:100%; padding:8px;"></label>
                <label>Stock minimo: <input type="number" step="0.01" name="stock_minimo" value="500" required style="width:100%; padding:8px;"></label>
                <button type="submit" name="agregar_ingrediente" value="1" class="btn-mini" style="margin-top:10px;">Agregar</button>
            </form>
        </div>
        <div id="sub-add-medicina" class="submenu">
            <h3>Agregar Medicina</h3>
            <form method="POST" style="background:white; padding:20px; border-radius:8px; max-width:500px;">
                <label>Nombre: <input type="text" name="nombre" required style="width:100%; padding:8px;"></label>
                <label>Tipo: <select name="tipo_medicamento" style="width:100%; padding:8px;"><option value="medicina">Medicina</option><option value="vacuna">Vacuna</option></select></label>
                <label>Precio: <input type="number" step="0.01" name="precio" required style="width:100%; padding:8px;"></label>
                <label>Stock minimo: <input type="number" name="stock_minimo" value="50" required style="width:100%; padding:8px;"></label>
                <button type="submit" name="agregar_medicamento" value="1" class="btn-mini" style="margin-top:10px;">Agregar</button>
            </form>
        </div>
        <?php endif; ?>

    </main>
</body>
</html>