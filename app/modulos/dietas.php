<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'dietas' && $_SESSION['modulo'] !== 'engorda')) {
    header('Location: ../login.php?modulo=dietas');
    exit;
}
require_once '../config/database.php';

$errores = [];
$exito = '';
$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';

// Cambiar a admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) {
        $_SESSION['es_admin'] = true;
        $exito = "Modo admin activado.";
    } else {
        $errores[] = "Contrasena de admin incorrecta.";
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['volver_miembro']) && !es_admin_real()) {
    $_SESSION['es_admin'] = false;
    $exito = "Modo miembro activado.";
}

// CREAR DIETA con validacion de stock y sustitucion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_dieta'])) {
    if (!$es_admin) {
        $errores[] = "Solo el admin puede crear dietas.";
    } else {
        $nombre = trim($_POST['nombre'] ?? '');
        $total_kg = floatval($_POST['total_kg']);
        $ingredientes_sel = [];
        foreach (($_POST['ingredientes'] ?? []) as $id_ing => $porc) {
            $porc = floatval($porc);
            if ($porc < 0) { $errores[] = "Los porcentajes no pueden ser negativos."; break; }
            if ($porc > 0) $ingredientes_sel[intval($id_ing)] = $porc;
        }
        $suma = array_sum($ingredientes_sel);

        if ($errores) {
            // ya se reportó el error
        } else if ($nombre === '' || $total_kg <= 0) {
            $errores[] = "El nombre y el total (kg, mayor a 0) son obligatorios.";
        } else if (empty($ingredientes_sel)) {
            $errores[] = "Debes seleccionar al menos un ingrediente.";
        } else if (abs($suma - 100) > 0.01) {
            $errores[] = "La suma debe ser 100%. Actual: $suma%";
        } else {
            // Revisar stock: se compara el stock (kg) contra los kg que la dieta necesita de cada ingrediente
            $sustituciones = []; $sin_sustituto = [];
            foreach ($ingredientes_sel as $id_ing => $porc) {
                $stmt = $pdo->prepare("SELECT nombre, stock FROM ingredientes WHERE id_ingrediente=?");
                $stmt->execute([$id_ing]);
                $ing = $stmt->fetch();
                if (!$ing) { $sin_sustituto[] = "ID $id_ing"; continue; }
                $necesario = ($porc / 100) * $total_kg;
                if ($ing['stock'] >= $necesario) continue;

                // Sustituto: un ingrediente que NO esté ya en la dieta y que tenga los kg necesarios
                $usados = array_keys($ingredientes_sel);
                $marcadores = implode(',', array_fill(0, count($usados), '?'));
                $stmt2 = $pdo->prepare("SELECT id_ingrediente, nombre FROM ingredientes WHERE stock >= ? AND id_ingrediente NOT IN ($marcadores) ORDER BY stock DESC LIMIT 1");
                $stmt2->execute(array_merge([$necesario], $usados));
                $sustituto = $stmt2->fetch();
                if ($sustituto) {
                    unset($ingredientes_sel[$id_ing]);
                    $ingredientes_sel[$sustituto['id_ingrediente']] = $porc;
                    $sustituciones[] = "{$ing['nombre']} → {$sustituto['nombre']}";
                } else {
                    $sin_sustituto[] = $ing['nombre'];
                }
            }

            if (!empty($sin_sustituto)) {
                $errores[] = "No hay stock suficiente ni sustituto disponible para: " . implode(", ", $sin_sustituto) . ". No se creó la dieta.";
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO dietas (nombre, total_kg, creada_por) VALUES (?,?,?)")
                    ->execute([$nombre, $total_kg, $_SESSION['usuario']]);
                $id_dieta = $pdo->lastInsertId();

                foreach ($ingredientes_sel as $id_ing => $porc) {
                    $pdo->prepare("INSERT INTO dieta_ingrediente (id_dieta, id_ingrediente, porcentaje) VALUES (?,?,?)")
                        ->execute([$id_dieta, $id_ing, $porc]);
                }
                $detalle = "Creó la dieta '$nombre' ($total_kg kg)." . ($sustituciones ? " Sustituciones: " . implode(", ", $sustituciones) : "");
                $pdo->prepare("INSERT INTO historial_dietas (id_dieta, modificacion, fecha, usuario) VALUES (?,?,CURDATE(),?)")->execute([$id_dieta, $detalle, $_SESSION['usuario']]);
                $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Crear Dieta', $detalle]);
                $pdo->commit();
                $exito = "Dieta '$nombre' creada correctamente." . ($sustituciones ? " Se sustituyeron ingredientes sin stock: " . implode(", ", $sustituciones) : "");
            }
        }
    }
}

// ELIMINAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_dieta'])) {
    if (!$es_admin) {
        $errores[] = "Solo admin.";
    } else {
        $id = intval($_POST['id_dieta']);
        $pdo->prepare("DELETE FROM dieta_ingrediente WHERE id_dieta=?")->execute([$id]);
        $pdo->prepare("DELETE FROM fase_dieta WHERE id_dieta=?")->execute([$id]);
        $pdo->prepare("DELETE FROM historial_dietas WHERE id_dieta=?")->execute([$id]);
        $pdo->prepare("DELETE FROM dietas WHERE id_dieta=?")->execute([$id]);
        $exito = "Dieta eliminada.";
    }
}

$dietas = $pdo->query("SELECT d.*, u.nombre AS creador FROM dietas d LEFT JOIN usuarios u ON d.creada_por = u.usuario ORDER BY d.id_dieta DESC")->fetchAll();
$ingredientes = $pdo->query("SELECT * FROM ingredientes ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Dietas</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 20px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; font-size: 0.9em; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .card { background: white; padding: 15px; border-radius: 8px; margin-bottom: 15px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; }
        .modal-pass form { background: white; padding: 30px; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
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
        <?php if ($es_admin): ?>
        window.addEventListener('DOMContentLoaded', cerrarModalPass);
        <?php endif; ?>
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Dietas</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <?php if ($es_admin): ?>
                <a href="../login.php?modulo=registro" style="color:white; margin-left:10px;">Registro</a>
                <a href="../login.php?modulo=veterinario" style="color:white; margin-left:10px;">Veterinario</a>
                <a href="../login.php?modulo=venta" style="color:white; margin-left:10px;">Venta</a>
                <a href="../login.php?modulo=engorda" style="color:white; margin-left:10px;">Engorda</a>
                <a href="../login.php?modulo=almacen" style="color:white; margin-left:10px;">Almacen</a>
                <a href="admin_ventas.php" style="color:white; margin-left:10px;">Administracion</a>
                <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
                <form method="POST" style="display:inline;">
                    <button type="submit" name="volver_miembro" value="1" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Volver a Miembro</button>
                </form>
            <?php else: ?>
                <button onclick="mostrarModalPass()" style="color:white; background:transparent; border:1px solid white; padding:6px 12px; border-radius:4px; cursor:pointer;">Cambiar a Admin</button>
            <?php endif; ?>
            <a href="buscar.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:15px;">Salir</a>
        </div>
    </header>

    <div class="modal-pass" id="modal-pass">
        <form method="POST">
            <h3>Contrasena de Admin</h3>
            <input type="password" name="admin_password" required placeholder="Contrasena" style="width:100%; padding:10px; margin:10px 0;">
            <button type="submit" name="cambiar_admin" value="1" class="btn-mini" style="padding:10px 20px;">Activar Admin</button>
            <button type="button" onclick="cerrarModalPass()" class="btn-mini" style="padding:10px 20px; background:#666;">Cancelar</button>
        </form>
    </div>

    <main style="padding:20px;">

        <?php foreach ($errores as $e): ?>
            <p style="color:red; padding:10px; background:#ffebee; border-left:4px solid red;"><?= e($e) ?></p>
        <?php endforeach; ?>
        <?php if ($exito): ?>
            <p style="color:green; padding:10px; background:#e8f5e9; border-left:4px solid #2e7d32;"><?= e($exito) ?></p>
        <?php endif; ?>

        <div class="tabs">
            <div class="tab active" onclick="mostrarSub('sub-ver')">Ver Dietas</div>
            <?php if ($es_admin): ?>
                <div class="tab" onclick="mostrarSub('sub-crear')">Crear Dieta</div>
            <?php endif; ?>
            <div class="tab" onclick="mostrarSub('sub-inventario')">Inventario Alimento</div>
        </div>

        <!-- VER DIETAS -->
        <div id="sub-ver" class="submenu active">
            <h3>Dietas Registradas</h3>
            <?php if (empty($dietas)): ?>
                <p>No hay dietas creadas.</p>
            <?php else: ?>
                <?php foreach ($dietas as $d):
                    $ings = $pdo->prepare("SELECT di.porcentaje, i.nombre, i.stock FROM dieta_ingrediente di JOIN ingredientes i ON di.id_ingrediente = i.id_ingrediente WHERE di.id_dieta=?");
                    $ings->execute([$d['id_dieta']]);
                    $lista = $ings->fetchAll();
                ?>
                    <div class="card">
                        <h4><?= e($d['nombre']) ?> (<?= e($d['total_kg']) ?> kg)</h4>
                        <p><strong>Creada por:</strong> <?= e($d['creador'] ?? 'N/A') ?></p>
                        <p><strong>Ingredientes:</strong></p>
                        <ul>
                            <?php foreach ($lista as $l): 
                                $stock_bajo = $l['stock'] < ($l['porcentaje'] / 100) * $d['total_kg'];
                            ?>
                                <li>
                                    <?= e($l['nombre']) ?> - <?= e($l['porcentaje']) ?>%
                                    <?php if ($stock_bajo): ?>
                                        <span style="color:red; font-weight:bold;">[STOCK BAJO]</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($es_admin): ?>
                            <form method="POST" onsubmit="return confirm('Eliminar esta dieta?');">
                                <input type="hidden" name="id_dieta" value="<?= e($d['id_dieta']) ?>">
                                <button type="submit" name="eliminar_dieta" value="1" class="btn-mini btn-danger">Eliminar Dieta</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- CREAR DIETA -->
        <?php if ($es_admin): ?>
        <div id="sub-crear" class="submenu">
            <h3>Crear Nueva Dieta</h3>
            <form method="POST" style="background:white; padding:20px; border-radius:8px;">
                <label>Nombre:
                    <input type="text" name="nombre" required style="width:100%; padding:8px; margin:5px 0;">
                </label>
                <label>Total (kg):
                    <input type="number" name="total_kg" value="1000" required style="width:100%; padding:8px; margin:5px 0;">
                </label>
                <p><strong>Porcentajes (deben sumar 100%):</strong></p>
                <table>
                    <tr><th>Ingrediente</th><th>Stock</th><th>Porcentaje</th></tr>
                    <?php foreach ($ingredientes as $i): ?>
                        <tr>
                            <td><?= e($i['nombre']) ?></td>
                            <td><?= e($i['stock']) ?> kg</td>
                            <td><input type="number" step="0.01" name="ingredientes[<?= e($i['id_ingrediente']) ?>]" value="0" style="width:100px; padding:5px;"></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <button type="submit" name="crear_dieta" value="1" class="btn-mini" style="padding:10px 20px; margin-top:10px;">Crear Dieta</button>
                <p style="color:#666; font-size:0.85em; margin-top:10px;">Si un ingrediente no tiene stock, se sustituira automaticamente.</p>
            </form>
        </div>
        <?php endif; ?>

        <!-- INVENTARIO ALIMENTO -->
        <div id="sub-inventario" class="submenu">
            <h3>INVENTARIO - CUBICULO 1 (ALIMENTO)</h3>
            <table>
                <tr><th>Ingrediente</th><th>Stock</th><th>Precio</th></tr>
                <?php foreach ($ingredientes as $i): ?>
                    <tr>
                        <td><?= e($i['nombre']) ?></td>
                        <td><?= e($i['stock']) ?> kg</td>
                        <td>$<?= e($i['precio']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

    </main>
</body>
</html>