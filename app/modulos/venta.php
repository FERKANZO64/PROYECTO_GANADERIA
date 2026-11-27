<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'venta')) {
    header('Location: ../login.php?modulo=venta');
    exit;
}
require_once '../config/database.php';

$errores = [];
$exito = '';
$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';
$submenu = $_GET['sub'] ?? 'venta';
if (!isset($_SESSION['carrito'])) $_SESSION['carrito'] = [];
// Estados en los que un animal se puede vender
$estados_vendibles = ['venta_directa', 'curado', 'engorda'];
// Un animal de venta directa además debe estar verificado (ya llegó)
$es_vendible = fn($a) => $a && in_array($a['estado'], $estados_vendibles, true) && ($a['verificado'] || $a['estado'] !== 'venta_directa');

// CAMBIAR ADMIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) { $_SESSION['es_admin'] = true; $exito = "Modo admin activado."; } else { $errores[] = "Contrasena incorrecta."; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['volver_miembro']) && !es_admin_real()) { $_SESSION['es_admin'] = false; $exito = "Modo miembro activado."; }

// AGREGAR AL CARRITO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar'])) {
    $id = $_POST['id_animal'] ?? '';
    $stmt = $pdo->prepare("SELECT estado, verificado FROM animales WHERE id_unico=?"); $stmt->execute([$id]); $chk = $stmt->fetch();
    if (!$es_vendible($chk)) { $errores[] = "El animal $id no está disponible para venta."; }
    elseif (!in_array($id, $_SESSION['carrito'])) { $_SESSION['carrito'][] = $id; $exito = "Animal $id agregado."; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar'])) { $_SESSION['carrito'] = array_values(array_diff($_SESSION['carrito'], [$_POST['id_animal']])); $exito = "Animal eliminado."; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vaciar'])) { $_SESSION['carrito'] = []; $exito = "Lista vaciada."; }

// VALIDAR VENTA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar_venta'])) {
    if (empty($_SESSION['carrito'])) { $errores[] = "No hay animales en la lista."; } else {
        $id_comprador_cliente = intval($_POST['id_comprador_cliente'] ?? 0);
        $tipo_venta = ($_POST['tipo_venta'] ?? 'pie') === 'canal' ? 'canal' : 'pie';
        $descuento = $es_admin ? min(3, max(0, floatval($_POST['descuento'] ?? 0))) : 0;
        $stmt = $pdo->prepare("SELECT nombre FROM compradores WHERE id_comprador=? AND activo=1"); $stmt->execute([$id_comprador_cliente]); $comprador = $stmt->fetch();
        if (!$comprador) { $errores[] = "Debes seleccionar un comprador."; } else {
            $nombre_comprador = $comprador['nombre'];
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO ventas (fecha, tipo, descuento, destino, id_comprador_cliente, id_comprador, estado, fecha_limite_pendiente) VALUES (CURDATE(), ?, ?, ?, ?, ?, 'pendiente', DATE_ADD(CURDATE(), INTERVAL 5 DAY))")->execute([$tipo_venta, $descuento, $nombre_comprador, $id_comprador_cliente, $_SESSION['usuario']]);
            $id_venta = $pdo->lastInsertId();
            $total_venta = 0; $total_costo = 0; $vendidos = 0; $pendientes = 0; $no_disponibles = [];
            foreach ($_SESSION['carrito'] as $id) {
                // FOR UPDATE bloquea la fila para que dos ventas no tomen el mismo animal
                $stmt = $pdo->prepare("SELECT * FROM animales WHERE id_unico=? FOR UPDATE"); $stmt->execute([$id]); $a = $stmt->fetch();
                if (!$es_vendible($a)) { $no_disponibles[] = $id; continue; }
                $dias = (int)(new DateTime($a['fecha_ingreso']))->diff(new DateTime())->format('%a');
                $costo_total = $a['costo_compra'] + $a['costo_medicina'] + $a['costo_comida'];
                $precio_con_ganancia = $costo_total * 1.05;
                if ($dias < 3) { $precio_final = $precio_con_ganancia; $pendiente = 1; $pendientes++; } else {
                    if ($tipo_venta === 'pie') { $precio_final = $precio_con_ganancia; } else {
                        $peso_canal = $a['peso'] * 0.75; $precio_kg_canal = ($a['sexo'] === 'Macho') ? 120 : 90;
                        $precio_final = (($peso_canal * $precio_kg_canal) + $a['costo_medicina'] + $a['costo_comida']) * 1.05;
                    }
                    $pendiente = 0; $vendidos++;
                }
                $precio_final -= $precio_final * ($descuento / 100);
                $pdo->prepare("INSERT INTO venta_detalle (id_venta, id_animal, peso, raza, edad_meses, vino_de_enfermeria, precio, costo_total, pendiente, precio_original) VALUES (?,?,?,?,?,?,?,?,?,?)")->execute([$id_venta, $id, $a['peso'], $a['raza'], $a['edad_meses'], ($a['costo_medicina'] > 0 ? 1 : 0), $precio_final, $costo_total, $pendiente, $precio_con_ganancia]);
                if ($pendiente == 0) { $pdo->prepare("UPDATE animales SET estado='vendido', fecha_venta=CURDATE() WHERE id_unico=?")->execute([$id]); liberar_corral($pdo, $a['id_corral']); }
                // Pendiente: queda APARTADO (sigue en su corral pero ya no se puede agregar a otra venta)
                else { $pdo->prepare("UPDATE animales SET estado='apartado', origen_estado=? WHERE id_unico=?")->execute([$a['estado'], $id]); }
                $total_venta += $precio_final; $total_costo += $costo_total;
            }
            if ($vendidos + $pendientes === 0) {
                $pdo->rollBack();
                $errores[] = "Ninguno de los animales de la lista está disponible. No se registró la venta.";
                $_SESSION['carrito'] = [];
            } else {
                $ganancia = $total_venta - $total_costo; $estado_venta = ($pendientes > 0) ? 'pendiente' : 'completada';
                $pdo->prepare("UPDATE ventas SET total_venta=?, total_costo=?, ganancia=?, validada=1, estado=? WHERE id_venta=?")->execute([$total_venta, $total_costo, $ganancia, $estado_venta, $id_venta]);
                $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Venta Realizada', "Vendió $vendidos animales a $nombre_comprador (Ticket #$id_venta) por $total_venta. Pendientes: $pendientes."]);
                $pdo->commit();
                $_SESSION['carrito'] = []; $exito = "Venta #$id_venta registrada. Vendidos: $vendidos | Pendientes: $pendientes.";
            }
            if ($no_disponibles) $errores[] = "No se incluyeron (ya no estaban disponibles): " . implode(', ', $no_disponibles);
        }
    }
}

// COMPLETAR/CANCELAR PENDIENTE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['completar_pendiente'])) {
    $id_detalle = intval($_POST['id_detalle']);
    $stmt = $pdo->prepare("SELECT vd.*, v.id_venta, a.id_corral FROM venta_detalle vd JOIN ventas v ON vd.id_venta = v.id_venta JOIN animales a ON vd.id_animal = a.id_unico WHERE vd.id_detalle=? AND vd.pendiente=1"); $stmt->execute([$id_detalle]); $d = $stmt->fetch();
    if ($d) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE venta_detalle SET pendiente=0 WHERE id_detalle=?")->execute([$id_detalle]);
        $pdo->prepare("UPDATE animales SET estado='vendido', origen_estado=NULL, fecha_venta=CURDATE() WHERE id_unico=?")->execute([$d['id_animal']]);
        liberar_corral($pdo, $d['id_corral']);
        $stmt = $pdo->prepare("SELECT SUM(precio) AS tv, SUM(costo_total) AS tc FROM venta_detalle WHERE id_venta=?"); $stmt->execute([$d['id_venta']]); $totales = $stmt->fetch();
        $stmt = $pdo->prepare("SELECT COUNT(*) AS pend FROM venta_detalle WHERE id_venta=? AND pendiente=1"); $stmt->execute([$d['id_venta']]); $pend = $stmt->fetch()['pend'];
        $estado = ($pend == 0) ? 'completada' : 'pendiente';
        $pdo->prepare("UPDATE ventas SET total_venta=?, total_costo=?, ganancia=?, estado=? WHERE id_venta=?")->execute([$totales['tv'], $totales['tc'], $totales['tv'] - $totales['tc'], $estado, $d['id_venta']]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Completar Pendiente', "Vendió el animal pendiente {$d['id_animal']} de la venta #{$d['id_venta']}."]);
        $pdo->commit();
        $exito = "Animal pendiente vendido.";
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancelar_pendiente'])) {
    $id_detalle = intval($_POST['id_detalle']);
    $stmt = $pdo->prepare("SELECT vd.*, v.id_venta, a.origen_estado FROM venta_detalle vd JOIN ventas v ON vd.id_venta = v.id_venta JOIN animales a ON vd.id_animal = a.id_unico WHERE vd.id_detalle=? AND vd.pendiente=1"); $stmt->execute([$id_detalle]); $d = $stmt->fetch();
    if ($d) {
        $pdo->beginTransaction();
        // El animal nunca salió de su corral: solo regresa a su estado anterior
        $estado_previo = in_array($d['origen_estado'], $estados_vendibles, true) ? $d['origen_estado'] : 'venta_directa';
        $pdo->prepare("UPDATE animales SET estado=?, origen_estado=NULL WHERE id_unico=?")->execute([$estado_previo, $d['id_animal']]);
        $pdo->prepare("DELETE FROM venta_detalle WHERE id_detalle=?")->execute([$id_detalle]);
        $stmt = $pdo->prepare("SELECT SUM(precio) AS tv, SUM(costo_total) AS tc FROM venta_detalle WHERE id_venta=?"); $stmt->execute([$d['id_venta']]); $totales = $stmt->fetch();
        $stmt = $pdo->prepare("SELECT COUNT(*) AS pend FROM venta_detalle WHERE id_venta=? AND pendiente=1"); $stmt->execute([$d['id_venta']]); $pend = $stmt->fetch()['pend'];
        $estado = ($pend == 0) ? 'completada' : 'pendiente';
        $pdo->prepare("UPDATE ventas SET total_venta=?, total_costo=?, ganancia=?, estado=? WHERE id_venta=?")->execute([$totales['tv'] ?? 0, $totales['tc'] ?? 0, ($totales['tv'] ?? 0) - ($totales['tc'] ?? 0), $estado, $d['id_venta']]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Cancelar Pendiente', "Canceló la venta pendiente del animal {$d['id_animal']}."]);
        $pdo->commit();
        $exito = "Pendiente cancelado. Animal regresado.";
    }
}

// CONSULTAS
$busqueda = $_GET['buscar'] ?? ''; $resultado_busqueda = null;
if (!empty($busqueda)) { $stmt = $pdo->prepare("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.id_unico LIKE ?"); $stmt->execute(["%$busqueda%"]); $resultado_busqueda = $stmt->fetchAll(); }
$animales = $pdo->query("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.estado IN ('venta_directa','curado','engorda') AND (a.verificado=1 OR a.estado<>'venta_directa') ORDER BY a.id_corral, a.id_unico")->fetchAll();
$por_corral = []; foreach ($animales as $a) $por_corral[$a['id_corral']][] = $a;
$corrales = $pdo->query("SELECT * FROM corrales WHERE tipo IN ('venta_directa','venta_normal') ORDER BY id_corral")->fetchAll();
$compradores = $pdo->query("SELECT * FROM compradores WHERE activo=1 ORDER BY nombre")->fetchAll();
$pendientes = $pdo->query("SELECT vd.*, v.fecha, v.id_venta, a.id_unico, a.tipo, a.sexo FROM venta_detalle vd JOIN ventas v ON vd.id_venta = v.id_venta JOIN animales a ON vd.id_animal = a.id_unico WHERE vd.pendiente = 1 ORDER BY v.id_venta DESC")->fetchAll();
$ventas = $pdo->query("SELECT v.*, c.nombre AS comprador_nombre, COUNT(vd.id_detalle) AS total_animales FROM ventas v LEFT JOIN compradores c ON v.id_comprador_cliente = c.id_comprador LEFT JOIN venta_detalle vd ON v.id_venta = vd.id_venta WHERE v.validada = 1 GROUP BY v.id_venta ORDER BY v.id_venta DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Venta</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 18px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; font-size: 0.9em; text-decoration: none; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .venta-container { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .columna { background: #f9f9f9; padding: 15px; border-radius: 8px; }
        .corral { background: white; margin-bottom: 10px; border-radius: 6px; border: 1px solid #ddd; }
        .corral-header { padding: 12px; cursor: pointer; border-radius: 6px; font-weight: bold; display: flex; justify-content: space-between; color: white; }
        .corral-header.venta_directa { background: #2e7d32; } .corral-header.venta_normal { background: #1976d2; }
        .corral-body { padding: 10px; display: none; } .corral-body.abierto { display: block; }
        .animal-item { display: flex; justify-content: space-between; align-items: center; padding: 8px; border-bottom: 1px solid #eee; font-size: 0.9em; }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; margin: 2px; }
        .btn-danger { background: #c62828; } .btn-azul { background: #1976d2; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; } .modal-pass form { background: white; padding: 30px; border-radius: 10px; }
        .buscador { background: white; padding: 10px; border-radius: 6px; margin-bottom: 15px; }
    </style>
    <script>
        function mostrarSub(id) { document.querySelectorAll('.submenu').forEach(s => s.classList.remove('active')); document.querySelectorAll('.tab').forEach(t => t.classList.remove('active')); document.getElementById(id).classList.add('active'); event.target.classList.add('active'); }
        function toggleCorral(id) { document.getElementById('corral-' + id).classList.toggle('abierto'); }
        function mostrarModalPass() { document.getElementById('modal-pass').classList.add('abierto'); }
        function cerrarModalPass() { document.getElementById('modal-pass').classList.remove('abierto'); }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Venta de Ganado</h1>
        <div>
            <?php if ($es_admin): ?>
                <?php if ($_SESSION['modulo'] !== 'administracion' && $_SESSION['modulo'] !== 'admin'): ?>
                    <form method="POST" style="display:inline;"><button type="submit" name="volver_miembro" value="1" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Miembro</button></form>
                <?php endif; ?>
                <?php if ($_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin'): ?>
                    <a href="../login.php?modulo=registro" style="color:white; margin-left:10px;">Registro</a>
                    <a href="../login.php?modulo=veterinario" style="color:white; margin-left:10px;">Veterinario</a>
                    <a href="../login.php?modulo=engorda" style="color:white; margin-left:10px;">Engorda</a>
                    <a href="../login.php?modulo=almacen" style="color:white; margin-left:10px;">Almacen</a>
                    <a href="../login.php?modulo=dietas" style="color:white; margin-left:10px;">Dietas</a>
                    <a href="admin_ventas.php" style="color:white; margin-left:10px;">Administracion</a>
                <?php endif; ?>
            <?php else: ?>
                <button onclick="mostrarModalPass()" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Cambiar a Admin</button>
            <?php endif; ?>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:15px;">Salir</a>
        </div>
    </header>

    <div class="modal-pass" id="modal-pass"><form method="POST"><h3>Contrasena Admin</h3><input type="password" name="admin_password" required style="width:100%; padding:10px; margin:10px 0;"><button type="submit" name="cambiar_admin" value="1" class="btn-mini">Activar Admin</button><button type="button" onclick="cerrarModalPass()" class="btn-mini" style="background:#666;">Cancelar</button></form></div>

    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <a href="?sub=venta" class="tab <?= e($submenu === 'venta' ? 'active' : '') ?>">Venta (Corrales)</a>
            <a href="?sub=busqueda" class="tab <?= e($submenu === 'busqueda' ? 'active' : '') ?>">Busqueda Rapida</a>
            <a href="?sub=pendientes" class="tab <?= e($submenu === 'pendientes' ? 'active' : '') ?>">Pendientes (<?= count($pendientes) ?>)</a>
            <a href="?sub=realizadas" class="tab <?= e($submenu === 'realizadas' ? 'active' : '') ?>">Ventas Realizadas</a>
        </div>

        <!-- SUBMENÚ 1: VENTA -->
        <div id="sub-venta" class="submenu <?= e($submenu === 'venta' ? 'active' : '') ?>">
            <div class="venta-container">
                <div class="columna">
                    <h3>Corrales</h3>
                    <?php foreach ($corrales as $c): $animales_corral = $por_corral[$c['id_corral']] ?? []; ?>
                        <div class="corral">
                            <div class="corral-header <?= e($c['tipo']) ?>" onclick="toggleCorral(<?= e($c['id_corral']) ?>)"><span>Corral #<?= e($c['id_corral']) ?></span><span><?= count($animales_corral) ?>/<?= e($c['capacidad_maxima']) ?></span></div>
                            <div class="corral-body" id="corral-<?= e($c['id_corral']) ?>">
                                <?php if (empty($animales_corral)): ?><p>Sin animales.</p><?php else: foreach ($animales_corral as $a): ?>
                                    <div class="animal-item"><span><?= e($a['id_unico']) ?> - <?= e($a['tipo']) ?> - <?= e($a['peso']) ?> kg</span><form method="POST" style="display:inline;"><input type="hidden" name="id_animal" value="<?= e($a['id_unico']) ?>"><button type="submit" name="agregar" value="1" class="btn-mini">+</button></form></div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="columna">
                    <h3>Lista de Venta</h3>
                    <?php if (empty($_SESSION['carrito'])): ?><p>No hay animales.</p><?php else: ?>
                        <table><tr><th>ID</th><th>Tipo</th><th>Peso</th><th>X</th></tr>
                        <?php foreach ($_SESSION['carrito'] as $id): $stmt = $pdo->prepare("SELECT * FROM animales WHERE id_unico=?"); $stmt->execute([$id]); $a = $stmt->fetch(); if (!$a) continue; ?>
                            <tr><td><?= e($a['id_unico']) ?></td><td><?= e($a['tipo']) ?></td><td><?= e($a['peso']) ?> kg</td><td><form method="POST" style="display:inline;"><input type="hidden" name="id_animal" value="<?= e($a['id_unico']) ?>"><button type="submit" name="eliminar" value="1" class="btn-mini btn-danger">X</button></form></td></tr>
                        <?php endforeach; ?>
                        </table>
                        <form method="POST" style="margin-top:20px;">
                            <label>Comprador: <select name="id_comprador_cliente" required style="width:100%; padding:8px;"><option value="">-- Seleccionar --</option><?php foreach ($compradores as $c): ?><option value="<?= e($c['id_comprador']) ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?></select></label>
                            <label>Tipo: <select name="tipo_venta" style="width:100%; padding:8px;"><option value="pie">Pie (5%)</option><option value="canal">Canal (0.75 peso)</option></select></label>
                            <?php if ($es_admin): ?><label>Descuento: <select name="descuento" style="width:100%; padding:8px;"><option value="0">0%</option><option value="1">1%</option><option value="2">2%</option><option value="3">3%</option></select></label><?php endif; ?>
                            <button type="submit" name="validar_venta" value="1" class="btn-mini" style="padding:12px 24px; width:100%;">Validar Venta</button>
                        </form>
                        <form method="POST" style="margin-top:10px;"><button type="submit" name="vaciar" value="1" class="btn-mini btn-danger" style="width:100%;">Vaciar Lista</button></form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SUBMENÚ 2: BUSQUEDA -->
        <div id="sub-busqueda" class="submenu <?= e($submenu === 'busqueda' ? 'active' : '') ?>">
            <div class="buscador">
                <form method="GET"><input type="hidden" name="sub" value="busqueda"><input type="text" name="buscar" placeholder="Buscar por ID" value="<?= htmlspecialchars($busqueda) ?>"><button type="submit" class="btn-mini">Buscar</button></form>
            </div>
            <?php if ($resultado_busqueda !== null): ?>
                <table><tr><th>ID</th><th>Tipo</th><th>Peso</th><th>Estado</th><th>Accion</th></tr>
                    <?php foreach ($resultado_busqueda as $r): ?>
                        <tr><td><?= e($r['id_unico']) ?></td><td><?= e($r['tipo']) ?></td><td><?= e($r['peso']) ?> kg</td><td><?= e($r['estado']) ?></td><td><?php if ($es_vendible($r) && !in_array($r['id_unico'], $_SESSION['carrito'])): ?><form method="POST" style="display:inline;"><input type="hidden" name="id_animal" value="<?= e($r['id_unico']) ?>"><button type="submit" name="agregar" value="1" class="btn-mini">+ Agregar</button></form><?php elseif (in_array($r['id_unico'], $_SESSION['carrito'])): ?>En lista<?php else: ?>No disponible<?php endif; ?></td></tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>

        <!-- SUBMENÚ 3: PENDIENTES -->
        <div id="sub-pendientes" class="submenu <?= e($submenu === 'pendientes' ? 'active' : '') ?>">
            <h3>Pendientes</h3>
            <table><tr><th>Venta</th><th>ID</th><th>Tipo</th><th>Peso</th><th>Precio</th><th>Acciones</th></tr>
                <?php foreach ($pendientes as $p): ?>
                    <tr><td>#<?= e($p['id_venta']) ?></td><td><?= e($p['id_animal']) ?></td><td><?= e($p['tipo']) ?></td><td><?= e($p['peso']) ?> kg</td><td>$<?= e(number_format($p['precio'], 2)) ?></td><td><form method="POST" style="display:inline;"><input type="hidden" name="id_detalle" value="<?= e($p['id_detalle']) ?>"><button type="submit" name="completar_pendiente" value="1" class="btn-mini">Vender</button></form><form method="POST" style="display:inline;"><input type="hidden" name="id_detalle" value="<?= e($p['id_detalle']) ?>"><button type="submit" name="cancelar_pendiente" value="1" class="btn-mini btn-danger">X</button></form></td></tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- SUBMENÚ 4: REALIZADAS -->
        <div id="sub-realizadas" class="submenu <?= e($submenu === 'realizadas' ? 'active' : '') ?>">
            <h3>Ventas Realizadas</h3>
            <?php foreach ($ventas as $v): $detalles = $pdo->prepare("SELECT vd.*, a.tipo, a.sexo FROM venta_detalle vd JOIN animales a ON vd.id_animal = a.id_unico WHERE vd.id_venta=?"); $detalles->execute([$v['id_venta']]); $items = $detalles->fetchAll(); ?>
                <details style="background:white; padding:15px; border-radius:6px; margin-bottom:15px;">
                    <summary style="cursor:pointer; font-weight:bold;">Venta #<?= e($v['id_venta']) ?> - <?= e($v['fecha']) ?> - <?= e($v['comprador_nombre']) ?> - <?= e($v['estado']) ?></summary>
                    <table><tr><th>ID</th><th>Tipo</th><th>Peso</th><th>Precio</th></tr><?php foreach ($items as $d): ?><tr><td><?= e($d['id_animal']) ?></td><td><?= e($d['tipo']) ?></td><td><?= e($d['peso']) ?> kg</td><td>$<?= e(number_format($d['precio'], 2)) ?></td></tr><?php endforeach; ?></table>
                </details>
            <?php endforeach; ?>
        </div>
    </main>
</body>
</html>