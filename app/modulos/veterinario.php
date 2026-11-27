<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'veterinario')) {
    header('Location: ../login.php?modulo=veterinario');
    exit;
}
require_once '../config/database.php';

$errores = [];
$exito = '';
$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';

// SOLICITAR STOCK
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

        $pdo->prepare("INSERT INTO solicitudes_stock (area_solicitante, id_item, tipo_item, cantidad_solicitada, cantidad_original) VALUES (?,?,?,?,?)")
            ->execute(['Veterinario', $id_item, $tipo, $cantidad, $item['stock_minimo'] * 2]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Solicitar Stock', "Solicitó $cantidad de {$item['nombre']} para el área de Veterinario."]);
        $exito = "Solicitud de stock enviada a Administración.";
        }
    }
}

// CAMBIAR A ADMIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) {
        $_SESSION['es_admin'] = true;
        $exito = "Modo admin activado.";
    } else {
        $errores[] = "Contrasena de admin incorrecta.";
    }
}

// APLICAR TRATAMIENTO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aplicar_tratamiento'])) {
    $id_animal = $_POST['id_animal'] ?? '';
    $meds = $_POST['medicamentos'] ?? [];
    $aplicados = 0;

    $stmt = $pdo->prepare("SELECT id_unico, id_corral FROM animales WHERE id_unico=? AND estado='enfermeria'");
    $stmt->execute([$id_animal]);
    $animal_enf = $stmt->fetch();

    // Revisar primero que haya algo que aplicar y stock suficiente
    $a_aplicar = [];
    if ($animal_enf && is_array($meds)) {
        foreach ($meds as $id_med => $data) {
            $cantidad = floatval($data['cantidad'] ?? 0);
            if (isset($data['aplicar']) && $data['aplicar'] == '1' && $cantidad > 0) {
                $stmt = $pdo->prepare("SELECT nombre, precio, stock FROM medicamentos WHERE id_medicamento=?");
                $stmt->execute([intval($id_med)]);
                $med = $stmt->fetch();
                if (!$med) continue;
                if ($med['stock'] < $cantidad) {
                    $errores[] = "Sin stock suficiente de {$med['nombre']} (hay {$med['stock']}).";
                    continue;
                }
                $a_aplicar[] = [intval($id_med), $cantidad, $med['precio'] * $cantidad];
            }
        }
    }

    if (!$animal_enf) {
        $errores[] = "El animal no está en Enfermería.";
    } else if (empty($a_aplicar)) {
        $errores[] = "No se aplicó ningún medicamento (marca al menos uno con cantidad mayor a 0 y stock suficiente). El animal sigue en Enfermería.";
    } else {
        $pdo->beginTransaction();
        foreach ($a_aplicar as [$id_med, $cantidad, $costo]) {
            $pdo->prepare("INSERT INTO tratamientos (id_animal, id_medicamento, cantidad, costo, fecha) VALUES (?,?,?,?,CURDATE())")
                ->execute([$id_animal, $id_med, $cantidad, $costo]);
            $pdo->prepare("UPDATE medicamentos SET stock = stock - ? WHERE id_medicamento=?")
                ->execute([$cantidad, $id_med]);
            $pdo->prepare("UPDATE animales SET costo_medicina = costo_medicina + ? WHERE id_unico=?")
                ->execute([$costo, $id_animal]);
            $aplicados++;
        }

        // El animal curado pasa a un corral de venta directa (sale del grupo de engorda si tenía)
        $corral = corral_venta_directa_libre($pdo);
        $pdo->prepare("UPDATE historial_medico SET estado='curado', fecha_curado=CURDATE() WHERE id_animal=? AND estado='enfermo'")
            ->execute([$id_animal]);
        $pdo->prepare("UPDATE animales SET estado='curado', origen_estado=NULL, id_grupo=NULL, fase_engorda=NULL, id_corral=? WHERE id_unico=?")->execute([$corral, $id_animal]);
        if ($corral) $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + 1 WHERE id_corral=?")->execute([$corral]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Tratamiento Aplicado', "Aplicó $aplicados medicamentos al animal $id_animal y lo pasó a Curados."]);
        $pdo->commit();
        $exito = "Tratamiento aplicado. Animal $id_animal pasa a Curados" . ($corral ? " (Corral #$corral)." : ".");
        if (!$corral) $errores[] = "No hay corrales de Venta Directa con espacio; el animal quedó sin corral asignado.";
    }
}

// SIN ENFERMEDAD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sin_enfermedad'])) {
    $id = $_POST['id_animal'] ?? '';
    $stmt = $pdo->prepare("SELECT origen_estado, id_grupo FROM animales WHERE id_unico=? AND estado='enfermeria'");
    $stmt->execute([$id]);
    $animal_enf = $stmt->fetch();

    if (!$animal_enf) {
        $errores[] = "El animal no está en Enfermería.";
    } else {
        $origen = $animal_enf['origen_estado'] === 'engorda' ? 'engorda' : 'venta_directa';
        $corral = null;

        if ($origen === 'engorda' && $animal_enf['id_grupo']) {
            // Regresa al corral de su grupo de engorda
            $stmt = $pdo->prepare("SELECT id_corral FROM grupos_engorda WHERE id_grupo=? AND estado='activo'");
            $stmt->execute([$animal_enf['id_grupo']]);
            $corral = $stmt->fetch()['id_corral'] ?? null;
        }
        if (!$corral) {
            // Si no tiene grupo activo, regresa a venta directa
            $origen = 'venta_directa';
            $corral = corral_venta_directa_libre($pdo);
        }

        if (!$corral) {
            $errores[] = "No hay corrales disponibles para regresar al animal.";
        } else {
            $pdo->beginTransaction();
            if ($origen === 'venta_directa') {
                $pdo->prepare("UPDATE animales SET estado='venta_directa', origen_estado=NULL, id_grupo=NULL, fase_engorda=NULL, id_corral=? WHERE id_unico=?")->execute([$corral, $id]);
            } else {
                $pdo->prepare("UPDATE animales SET estado='engorda', origen_estado=NULL, id_corral=? WHERE id_unico=?")->execute([$corral, $id]);
            }
            $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + 1 WHERE id_corral=?")->execute([$corral]);
            $pdo->prepare("UPDATE historial_medico SET estado='curado', fecha_curado=CURDATE() WHERE id_animal=? AND estado='enfermo'")->execute([$id]);

            $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
                ->execute([$_SESSION['usuario'], 'Alta Sin Enfermedad', "Marcó al animal $id como sano y regresó a $origen (Corral #$corral)."]);
            $pdo->commit();
            $exito = "Animal $id regresa a $origen (Corral #$corral).";
        }
    }
}

// CONSULTAS
$busqueda = $_GET['buscar'] ?? '';
$resultado_busqueda = null;
if (!empty($busqueda)) {
    $stmt = $pdo->prepare("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.id_unico LIKE ?");
    $stmt->execute(["%$busqueda%"]);
    $resultado_busqueda = $stmt->fetchAll();
}

$enfermeria = $pdo->query("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.estado='enfermeria' ORDER BY a.id_unico")->fetchAll();
$curados = $pdo->query("SELECT a.*, h.fecha_curado, DATEDIFF(CURDATE(), h.fecha_curado) AS dias FROM animales a JOIN historial_medico h ON a.id_unico = h.id_animal WHERE a.estado='curado' AND h.estado='curado' AND h.id_historial = (SELECT MAX(id_historial) FROM historial_medico WHERE id_animal = a.id_unico AND estado='curado') ORDER BY h.fecha_curado")->fetchAll();

$medicamentos = $pdo->query("SELECT * FROM medicamentos ORDER BY nombre")->fetchAll();
$medicinas_vet = $pdo->query("SELECT * FROM medicamentos ORDER BY nombre")->fetchAll(); // Todo el inventario es de vet
$solicitudes_pendientes = $pdo->query("SELECT * FROM solicitudes_stock WHERE area_solicitante='Veterinario' AND estado='pendiente'")->fetchAll();
$items_pendientes = [];
foreach ($solicitudes_pendientes as $sp) $items_pendientes[] = $sp['id_item'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Veterinario</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 20px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; font-size: 0.9em; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .btn-azul { background: #1976d2; }
        .btn-naranja { background: #f57c00; }
        .btn-gris { background: #666; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; }
        .modal-pass form { background: white; padding: 30px; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .observacion { background: #fff3e0; padding: 10px; border-left: 4px solid #f57c00; margin-top: 10px; font-size: 0.9em; }
    </style>
    <script>
        function mostrarSub(id) {
            document.querySelectorAll('.submenu').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            event.target.classList.add('active');
        }
        function mostrarModalPass() { document.getElementById('modal-pass').classList.add('abierto'); }
        function cerrarModalPass() { document.getElementById('modal-pass').classList.remove('abierto'); }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Veterinario</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <?php if ($es_admin): ?>
                <a href="../login.php?modulo=registro" style="color:white; margin-left:10px;">Registro</a>
                <a href="../login.php?modulo=venta" style="color:white; margin-left:10px;">Venta</a>
                <a href="../login.php?modulo=engorda" style="color:white; margin-left:10px;">Engorda</a>
                <a href="../login.php?modulo=almacen" style="color:white; margin-left:10px;">Almacen</a>
                <a href="../login.php?modulo=dietas" style="color:white; margin-left:10px;">Dietas</a>
                <a href="admin_ventas.php" style="color:white; margin-left:10px;">Administracion</a>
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
            <div class="tab active" onclick="mostrarSub('sub-todos')">Todos en Enfermeria</div>
            <div class="tab" onclick="mostrarSub('sub-enfermos')">Tratamiento</div>
            <div class="tab" onclick="mostrarSub('sub-curados')">Curados</div>
            <div class="tab" onclick="mostrarSub('sub-inventario')">Mi Inventario</div>
        </div>

        <div id="sub-todos" class="submenu active">
            <h3>Animales en Enfermeria</h3>
            <table>
                <tr><th>ID</th><th>Tipo</th><th>Sexo</th><th>Peso</th><th>Ganadero</th></tr>
                <?php foreach ($enfermeria as $a): ?>
                    <tr><td><?= e($a['id_unico']) ?></td><td><?= e($a['tipo']) ?></td><td><?= e($a['sexo']) ?></td><td><?= e($a['peso']) ?> kg</td><td><?= e($a['ganadero']) ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div id="sub-enfermos" class="submenu">
            <h3>Tratamiento</h3>
            <?php foreach ($enfermeria as $a):
                $stmt2 = $pdo->prepare("SELECT h.descripcion, e.nombre AS enfermedad FROM historial_medico h LEFT JOIN enfermedades e ON h.id_enfermedad = e.id_enfermedad WHERE h.id_animal=? AND h.estado='enfermo'");
                $stmt2->execute([$a['id_unico']]);
                $historial = $stmt2->fetchAll();
                $obs = ''; $enfs = [];
                foreach ($historial as $h) { if (!empty($h['descripcion'])) $obs = $h['descripcion']; if (!empty($h['enfermedad'])) $enfs[] = $h['enfermedad']; }
            ?>
                <div class="card">
                    <h4><?= e($a['id_unico']) ?> - <?= e($a['tipo']) ?> - <?= e($a['peso']) ?> kg</h4>
                    <p><strong>Ganadero:</strong> <?= e($a['ganadero']) ?></p>
                    <p><strong>Enfermedades:</strong> <?= e(implode(', ', $enfs)) ?></p>
                    <div class="observacion"><strong>Observacion:</strong> <?= e($obs ?: 'Sin observacion') ?></div>

                    <form method="POST" style="margin-top:15px;">
                        <input type="hidden" name="id_animal" value="<?= e($a['id_unico']) ?>">
                        <table>
                            <tr><th>Medicamento</th><th>Stock</th><th>Precio</th><th>Aplicar</th><th>Cantidad</th></tr>
                            <?php foreach ($medicamentos as $m): ?>
                                <tr>
                                    <td><?= e($m['nombre']) ?></td><td><?= e($m['stock']) ?></td><td>$<?= e($m['precio']) ?></td>
                                    <td><input type="checkbox" name="medicamentos[<?= e($m['id_medicamento']) ?>][aplicar]" value="1"></td>
                                    <td><input type="number" step="0.01" name="medicamentos[<?= e($m['id_medicamento']) ?>][cantidad]" value="0" style="width:80px;"></td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                        <button type="submit" name="aplicar_tratamiento" value="1" class="btn-mini" style="margin-top:10px;">Aplicar Tratamiento</button>
                    </form>
                    <form method="POST" style="margin-top:10px;" onsubmit="return confirm('Regresa al origen?');">
                        <input type="hidden" name="id_animal" value="<?= e($a['id_unico']) ?>">
                        <button type="submit" name="sin_enfermedad" value="1" class="btn-mini btn-gris">Sin Enfermedad</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="sub-curados" class="submenu">
            <h3>Animales Curados</h3>
            <table>
                <tr><th>ID</th><th>Tipo</th><th>Peso</th><th>Días Curado</th></tr>
                <?php foreach ($curados as $c): ?>
                    <tr><td><?= e($c['id_unico']) ?></td><td><?= e($c['tipo']) ?></td><td><?= e($c['peso']) ?> kg</td><td><?= e($c['dias']) ?> días</td></tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div id="sub-inventario" class="submenu">
            <h3>Mi Inventario (Medicinas)</h3>
            <table>
                <tr><th>Medicamento</th><th>Stock Actual</th><th>Stock Mínimo</th><th>Acción</th></tr>
                <?php foreach ($medicinas_vet as $m): 
                    $pendiente = in_array($m['id_medicamento'], $items_pendientes);
                    $sugerido = $m['stock_minimo'] * 2;
                ?>
                    <tr>
                        <td><?= e($m['nombre']) ?></td>
                        <td style="<?= e($m['stock'] <= $m['stock_minimo'] ? 'color:red; font-weight:bold;' : '') ?>"><?= e($m['stock']) ?></td>
                        <td><?= e($m['stock_minimo']) ?></td>
                        <td>
                            <?php if ($m['stock'] <= $m['stock_minimo']): ?>
                                <?php if ($pendiente): ?>
                                    <span style="color:#f57c00;">Solicitud en proceso...</span>
                                <?php else: ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="id_item" value="<?= e($m['id_medicamento']) ?>">
                                        <input type="hidden" name="tipo_item" value="medicamento">
                                        <input type="number" name="cantidad" value="<?= e($sugerido) ?>" min="<?= e($sugerido) ?>" style="width:80px;">
                                        <button type="submit" name="solicitar_stock" value="1" class="btn-mini btn-naranja">Solicitar</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:green;">Stock OK</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </main>
</body>
</html>