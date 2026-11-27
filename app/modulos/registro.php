<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'registro')) {
    header('Location: ../login.php?modulo=registro');
    exit;
}
require_once '../config/database.php';

$errores = [];
$exito = '';
$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';
$submenu = $_GET['sub'] ?? 'cargar';
$tipos_validos = ['becerro','becerra','toro','vaca','torete','vaquilla','novillo'];
$tipos_macho = ['toro','torete','becerro','novillo'];

// ============================================
// ENVIAR A ENFERMERÍA
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_enfermeria'])) {
    $res = enviar_a_enfermeria($pdo, $_POST['id_unico'] ?? '', intval($_POST['id_enfermedad'] ?? 0), trim($_POST['descripcion'] ?? ''));
    if ($res === true) { $exito = "Animal {$_POST['id_unico']} enviado a Enfermería."; } else { $errores[] = $res; }
    $submenu = 'todos';
}

// ============================================
// SOLICITAR STOCK
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['solicitar_stock'])) {
    $id_item = intval($_POST['id_item']);
    $tipo = $_POST['tipo_item'];
    $cantidad = floatval($_POST['cantidad']);

    // Verificar si ya hay una solicitud pendiente para este item
    $stmt = $pdo->prepare("SELECT id_solicitud FROM solicitudes_stock WHERE id_item=? AND tipo_item=? AND estado='pendiente'");
    $stmt->execute([$id_item, $tipo]);
    if (!in_array($tipo, ['ingrediente', 'medicamento'], true) || $cantidad <= 0) {
        $errores[] = "Solicitud de stock inválida.";
    } elseif ($stmt->fetch()) {
        $errores[] = "Ya existe una solicitud pendiente para este producto. Espera a que el admin la valide.";
    } else {
        $tabla = ($tipo === 'ingrediente') ? 'ingredientes' : 'medicamentos';
        $col_id = ($tipo === 'ingrediente') ? 'id_ingrediente' : 'id_medicamento';
        $stmt = $pdo->prepare("SELECT nombre, stock_minimo FROM $tabla WHERE $col_id=?");
        $stmt->execute([$id_item]);
        $item = $stmt->fetch();
        if (!$item) { $errores[] = "Producto no encontrado."; } else {

        $pdo->prepare("INSERT INTO solicitudes_stock (area_solicitante, id_item, tipo_item, cantidad_solicitada, cantidad_original) VALUES (?,?,?,?,?)")
            ->execute(['Registro', $id_item, $tipo, $cantidad, $item['stock_minimo'] * 2]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Solicitar Stock', "Solicitó $cantidad de {$item['nombre']} para el área de Registro."]);
        $exito = "Solicitud de stock enviada a Administración.";
        }
    }
}

// ============================================
// SUBMENÚ 1: CARGAR ARCHIVO
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_manual'])) {
    $id_lote = intval($_POST['id_lote']);
    $tipo = $_POST['tipo'] ?? '';
    $sexo = in_array($tipo, $tipos_macho) ? 'Macho' : 'Hembra';
    $peso = floatval($_POST['peso']);
    $edad = intval($_POST['edad']);
    $raza = trim($_POST['raza'] ?? '');
    $castrado = isset($_POST['castrado']) ? 1 : 0;
    $id_ganadero = intval($_POST['id_ganadero']);

    $stmt = $pdo->prepare("SELECT id_region, nombre AS ganadero FROM ganaderos WHERE id_ganadero=?");
    $stmt->execute([$id_ganadero]);
    $g = $stmt->fetch();

    if (!in_array($tipo, $tipos_validos, true) || $peso <= 0 || $edad <= 0 || !$g) {
        $errores[] = "Todos los campos son obligatorios, incluyendo el Proveedor (peso y edad mayores a 0).";
    } else {
        $pdo->beginTransaction();
        if ($id_lote === 0) {
            // Guardar el nombre del dueño seleccionado en el lote
            $pdo->prepare("INSERT INTO lotes (nombre_archivo, nombre_ganadero, origen, cargado_por, fecha_carga, total_animales, pendientes) VALUES (?,?,?,?,NOW(),0,0)")
                ->execute(['Registro Individual', $g['ganadero'], 'Sin Origen', $_SESSION['usuario']]);
            $id_lote = $pdo->lastInsertId();
        }
        $region = $g['id_region'];

        do {
            $id_unico = '00' . $region . str_pad(rand(0,999999), 6, '0', STR_PAD_LEFT);
            $check = $pdo->prepare("SELECT id_unico FROM animales WHERE id_unico=?");
            $check->execute([$id_unico]);
        } while ($check->fetch());

        $precio_kg = ($sexo === 'Macho') ? 80 : 70;
        $costo_compra = $peso * $precio_kg;

        // Vacuna y desparasitante de ingreso (solo si hay stock; se descuentan del inventario)
        $vacuna = $pdo->query("SELECT id_medicamento, precio, stock FROM medicamentos WHERE nombre='Vacuna Básica' LIMIT 1")->fetch();
        $desp = $pdo->query("SELECT id_medicamento, precio, stock FROM medicamentos WHERE nombre='Desparasitante Básico' LIMIT 1")->fetch();
        $avisos_stock = [];
        if ($vacuna && $vacuna['stock'] < 1) { $avisos_stock[] = 'Vacuna Básica'; $vacuna = false; }
        if ($desp && $desp['stock'] < 1) { $avisos_stock[] = 'Desparasitante Básico'; $desp = false; }
        $costo_medicina_inicial = ($vacuna ? $vacuna['precio'] : 0) + ($desp ? $desp['precio'] : 0);

        $pdo->prepare("INSERT INTO animales (id_unico, tipo, sexo, raza, peso, edad_meses, id_ganadero, estado, vivo, fecha_ingreso, costo_compra, precio_kg_compra, costo_medicina, id_lote, verificado, castrado, origen) 
                       VALUES (?,?,?,?,?,?,?,'venta_directa',1,CURDATE(),?,?,?,?,0,?,?)")
            ->execute([$id_unico, $tipo, $sexo, $raza, $peso, $edad, $id_ganadero, $costo_compra, $precio_kg, $costo_medicina_inicial, $id_lote, $castrado, $g['ganadero']]);

        foreach ([$vacuna, $desp] as $med_ingreso) {
            if (!$med_ingreso) continue;
            $pdo->prepare("INSERT INTO tratamientos (id_animal, id_medicamento, cantidad, costo, fecha) VALUES (?,?,1,?,CURDATE())")
                ->execute([$id_unico, $med_ingreso['id_medicamento'], $med_ingreso['precio']]);
            $pdo->prepare("UPDATE medicamentos SET stock = stock - 1 WHERE id_medicamento=?")->execute([$med_ingreso['id_medicamento']]);
        }

        $pdo->prepare("UPDATE lotes SET total_animales = total_animales + 1, pendientes = pendientes + 1 WHERE id_lote=?")->execute([$id_lote]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Registrar Animal', "Registró al animal $id_unico (Compra: $costo_compra) al ganadero {$g['ganadero']}."]);
        $pdo->commit();

        $exito = "Animal $id_unico registrado en el lote #$id_lote.";
        if ($avisos_stock) $errores[] = "Sin stock de: " . implode(', ', $avisos_stock) . ". No se aplicó al animal; solicita reposición.";
    }
}

// Subir CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_csv'])) {
    $id_ganadero_sel = intval($_POST['id_ganadero']);
    $origen = trim($_POST['origen'] ?? '');

    $stmt = $pdo->prepare("SELECT nombre, id_region FROM ganaderos WHERE id_ganadero=?");
    $stmt->execute([$id_ganadero_sel]);
    $g_info = $stmt->fetch();

    if (!$g_info) {
        $errores[] = "Debes seleccionar un proveedor/ganadero.";
    } else if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== 0) {
        $errores[] = "Error al subir el archivo.";
    } else if (strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $errores[] = "El archivo debe ser .csv";
    } else {
        $nombre_ganadero = $g_info['nombre'];
        $id_region = $g_info['id_region'];
        $id_ganadero = $id_ganadero_sel;

        $archivo = $_FILES['archivo']['tmp_name'];
        $nombre_archivo = basename($_FILES['archivo']['name']);

        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO lotes (nombre_archivo, nombre_ganadero, origen, cargado_por, fecha_carga) VALUES (?,?,?,?,NOW())")
            ->execute([$nombre_archivo, $nombre_ganadero, $origen, $_SESSION['usuario']]);
        $id_lote = $pdo->lastInsertId();

        $handle = fopen($archivo, 'r');
        $fila = 0; $registrados = 0; $omitidos = 0;
        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            $fila++;
            if ($fila == 1) continue;
            $tipo = strtolower(trim($data[0] ?? '')); $peso = floatval($data[1] ?? 0); $edad = intval($data[2] ?? 0);
            $raza = trim($data[3] ?? ''); $castrado = intval($data[4] ?? 0) ? 1 : 0; $obs = trim($data[5] ?? '');
            if (!in_array($tipo, $tipos_validos, true) || $peso <= 0 || $edad <= 0) { if (implode('', $data) !== '') $omitidos++; continue; }

            $sexo = in_array($tipo, $tipos_macho) ? 'Macho' : 'Hembra';
            $precio_kg = ($sexo === 'Macho') ? 80 : 70;
            $costo_compra = $peso * $precio_kg;

            do {
                $id_unico = '00' . $id_region . str_pad(rand(0,999999), 6, '0', STR_PAD_LEFT);
                $check = $pdo->prepare("SELECT id_unico FROM animales WHERE id_unico=?");
                $check->execute([$id_unico]);
            } while ($check->fetch());

            $pdo->prepare("INSERT INTO animales (id_unico, tipo, sexo, raza, peso, edad_meses, id_ganadero, estado, vivo, fecha_ingreso, costo_compra, precio_kg_compra, costo_medicina, id_lote, verificado, castrado, observaciones, origen) 
                           VALUES (?,?,?,?,?,?,?,'venta_directa',1,CURDATE(),?,?,0,?,0,?,?,?)")
                ->execute([$id_unico, $tipo, $sexo, $raza, $peso, $edad, $id_ganadero, $costo_compra, $precio_kg, $id_lote, $castrado, $obs, $nombre_ganadero]);
            $registrados++;
        }
        fclose($handle);

        $pdo->prepare("UPDATE lotes SET total_animales=?, pendientes=? WHERE id_lote=?")->execute([$registrados, $registrados, $id_lote]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Cargar CSV', "Cargó $registrados animales del ganadero $nombre_ganadero."]);
        $pdo->commit();
        $exito = "Archivo procesado: $registrados animales registrados en el lote #$id_lote.";
        if ($omitidos > 0) $errores[] = "Se omitieron $omitidos filas con datos inválidos (tipo válido: " . implode(', ', $tipos_validos) . "; peso y edad mayores a 0).";
    }
}

// SUBMENÚ 2: VERIFICAR LLEGADA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verificar_animal'])) {
    $id_unico = $_POST['id_unico'];
    $id_lote = intval($_POST['id_lote']);
    $resultado = $_POST['resultado'] ?? '';
    $observacion = trim($_POST['observacion'] ?? '');

    $stmt = $pdo->prepare("SELECT * FROM animales WHERE id_unico=? AND id_lote=? AND verificado=0");
    $stmt->execute([$id_unico, $id_lote]);
    $animal = $stmt->fetch();

    if (!$animal) {
        $errores[] = "El ID no coincide con ningun animal pendiente del lote.";
    } else if (!in_array($resultado, ['vivo', 'enfermo', 'muerto', 'rechazado'], true)) {
        $errores[] = "Resultado de verificación inválido.";
    } else {
        if ($resultado === 'vivo') {
            $id_corral = corral_venta_directa_libre($pdo);

            if ($id_corral) {
                $pdo->prepare("UPDATE animales SET verificado=1, estado='venta_directa', id_corral=?, observaciones=CONCAT_WS(' | ', NULLIF(observaciones,''), NULLIF(?,'')) WHERE id_unico=?")
                    ->execute([$id_corral, $observacion, $id_unico]);
                $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + 1 WHERE id_corral=?")->execute([$id_corral]);
                $pdo->prepare("UPDATE lotes SET recibidos = recibidos + 1, pendientes = GREATEST(0, pendientes - 1) WHERE id_lote=?")->execute([$id_lote]);
                $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
                    ->execute([$_SESSION['usuario'], 'Aceptar Animal', "Aceptó al animal $id_unico en Venta Directa."]);
                $exito = "Animal $id_unico aceptado en el Corral #$id_corral.";
            } else {
                $errores[] = "No hay corrales de Venta Directa disponibles. El animal sigue pendiente.";
            }
        } else if ($resultado === 'enfermo') {
            // Llega vivo pero enfermo: se recibe y pasa directo a Enfermería
            $pdo->prepare("UPDATE animales SET verificado=1, estado='venta_directa', observaciones=CONCAT_WS(' | ', NULLIF(observaciones,''), NULLIF(?,'')) WHERE id_unico=?")
                ->execute([$observacion, $id_unico]);
            $pdo->prepare("UPDATE lotes SET recibidos = recibidos + 1, pendientes = GREATEST(0, pendientes - 1) WHERE id_lote=?")->execute([$id_lote]);
            enviar_a_enfermeria($pdo, $id_unico, intval($_POST['id_enfermedad'] ?? 0), $observacion);
            $exito = "Animal $id_unico recibido y enviado a Enfermería.";
        } else {
            $motivo = ($resultado === 'muerto') ? 'Muerto' : 'Rechazado';
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO animales_rechazados (id_lote, id_unico, tipo, peso, motivo, observacion, id_ganadero) VALUES (?,?,?,?,?,?,?)")
                ->execute([$id_lote, $id_unico, $animal['tipo'], $animal['peso'], $motivo, $observacion, $animal['id_ganadero']]);
            // Primero se borran los registros dependientes (vacuna de ingreso, etc.) para no violar llaves foráneas
            $pdo->prepare("DELETE FROM tratamientos WHERE id_animal=?")->execute([$id_unico]);
            $pdo->prepare("DELETE FROM historial_medico WHERE id_animal=?")->execute([$id_unico]);
            $pdo->prepare("DELETE FROM animales WHERE id_unico=?")->execute([$id_unico]);
            $pdo->prepare("UPDATE lotes SET rechazados = rechazados + 1, pendientes = GREATEST(0, pendientes - 1) WHERE id_lote=?")->execute([$id_lote]);
            $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
                ->execute([$_SESSION['usuario'], 'Rechazar Animal', "Rechazó al animal $id_unico. Motivo: $motivo"]);
            $pdo->commit();
            $exito = "Animal $id_unico rechazado ($motivo).";
        }
    }
}

// CONSULTAS
$lotes = $pdo->query("SELECT * FROM lotes ORDER BY id_lote DESC")->fetchAll();
$ganaderos = $pdo->query("SELECT * FROM ganaderos ORDER BY region")->fetchAll();
$corrales = $pdo->query("SELECT * FROM corrales WHERE tipo='venta_directa' ORDER BY id_corral")->fetchAll();

$lote_verif = intval($_GET['lote_verif'] ?? 0);
$animales_verif = [];
if ($lote_verif > 0) {
    $stmt = $pdo->prepare("SELECT * FROM animales WHERE id_lote=? AND verificado=0 ORDER BY id_unico");
    $stmt->execute([$lote_verif]);
    $animales_verif = $stmt->fetchAll();
}

$stmt = $pdo->query("SELECT a.*, g.nombre AS ganadero FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero WHERE a.estado IN ('venta_directa','curado') ORDER BY a.fecha_ingreso DESC");
$todos_animales = $stmt->fetchAll();

$enfermedades = $pdo->query("SELECT * FROM enfermedades ORDER BY nombre")->fetchAll();
$rechazados = $pdo->query("SELECT r.*, l.nombre_archivo, l.nombre_ganadero FROM animales_rechazados r LEFT JOIN lotes l ON r.id_lote = l.id_lote ORDER BY r.fecha DESC")->fetchAll();

// Inventario de Registro (Solo vacunas y desparasitantes)
$medicinas_registro = $pdo->query("SELECT * FROM medicamentos WHERE nombre LIKE '%Vacuna%' OR nombre LIKE '%Desparasitante%' OR nombre LIKE '%Implante%'")->fetchAll();
$solicitudes_pendientes = $pdo->query("SELECT * FROM solicitudes_stock WHERE area_solicitante='Registro' AND estado='pendiente'")->fetchAll();
$items_pendientes = [];
foreach ($solicitudes_pendientes as $sp) $items_pendientes[] = $sp['id_item'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registro</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; padding: 10px; font-size: 13px; }
        .main-header { padding: 10px 15px; min-height: 50px; }
        .main-header h1 { font-size: 1.2em; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 20px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; text-decoration: none; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .btn-azul { background: #1976d2; }
        .btn-naranja { background: #f57c00; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .alert-success { background: #e8f5e9; color: #2e7d32; padding: 10px; border-radius: 4px; margin-bottom: 10px; border-left: 4px solid #2e7d32; }
        .alert-error { background: #ffebee; color: #c62828; padding: 10px; border-radius: 4px; margin-bottom: 10px; border-left: 4px solid #c62828; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
    </style>
    <script>
        function mostrarSub(id) {
            document.querySelectorAll('.submenu').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            event.target.classList.add('active');
        }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Registro</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?></span>
            <?php if ($es_admin): ?>
                <a href="../login.php?modulo=veterinario" style="color:white; margin-left:10px;">Veterinario</a>
                <a href="../login.php?modulo=venta" style="color:white; margin-left:10px;">Venta</a>
                <a href="../login.php?modulo=engorda" style="color:white; margin-left:10px;">Engorda</a>
                <a href="../login.php?modulo=almacen" style="color:white; margin-left:10px;">Almacen</a>
                <a href="../login.php?modulo=dietas" style="color:white; margin-left:10px;">Dietas</a>
                <a href="admin_ventas.php" style="color:white; margin-left:10px;">Administracion</a>
            <?php endif; ?>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>

    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p class="alert-error"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p class="alert-success"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <div class="tab <?= e($submenu === 'cargar' ? 'active' : '') ?>" onclick="mostrarSub('sub-cargar')">1. Cargar Archivo</div>
            <div class="tab <?= e($submenu === 'verificar' ? 'active' : '') ?>" onclick="mostrarSub('sub-verificar')">2. Verificar Llegada</div>
            <div class="tab <?= e($submenu === 'todos' ? 'active' : '') ?>" onclick="mostrarSub('sub-todos')">3. Animales</div>
            <div class="tab" onclick="mostrarSub('sub-inventario')">Mi Inventario</div>
            <div class="tab" onclick="mostrarSub('sub-rechazados')">Rechazados</div>
        </div>

        <!-- SUBMENÚ 1: CARGAR -->
        <div id="sub-cargar" class="submenu <?= e($submenu === 'cargar' ? 'active' : '') ?>">
            <div class="card">
                <h3>Subir Archivo CSV</h3>
                <form method="POST" enctype="multipart/form-data" class="grid-3">
                    <label>Proveedor:
                        <select name="id_ganadero" required>
                            <option value="">-- Seleccionar --</option>
                            <?php foreach ($ganaderos as $g): ?>
                                <option value="<?= e($g['id_ganadero']) ?>"><?= e($g['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Origen: <input type="text" name="origen" placeholder="Ej: Chihuahua" required></label>
                    <label>Archivo CSV: <input type="file" name="archivo" accept=".csv" required></label>
                    <button type="submit" name="subir_csv" value="1" class="btn-mini" style="grid-column: 1 / -1; padding:10px;">Subir y Procesar</button>
                </form>
            </div>
            <div class="card">
                <h3>Registrar Animal Manual</h3>
                <form method="POST" class="grid-3">
                    <label>Lote: <select name="id_lote" required><option value="0">Sin lote</option><?php foreach ($lotes as $l): ?><option value="<?= e($l['id_lote']) ?>">Lote #<?= e($l['id_lote']) ?></option><?php endforeach; ?></select></label>
                    <label>Tipo: <select name="tipo" required><option value="becerro">Becerro</option><option value="becerra">Becerra</option><option value="torete">Torete</option><option value="vaquilla">Vaquilla</option><option value="toro">Toro</option><option value="vaca">Vaca</option><option value="novillo">Novillo</option></select></label>
                    <label>Especie: <input type="text" name="raza" required></label>
                    <label>Peso: <input type="number" step="0.01" name="peso" required></label>
                    <label>Edad (meses): <input type="number" name="edad" required></label>
                    <label>Proveedor: <select name="id_ganadero" required><option value="">-- Seleccionar --</option><?php foreach ($ganaderos as $g): ?><option value="<?= e($g['id_ganadero']) ?>"><?= e($g['nombre']) ?></option><?php endforeach; ?></select></label>
                    <label><input type="checkbox" name="castrado" value="1"> Castrado</label>
                    <button type="submit" name="registrar_manual" value="1" class="btn-mini" style="grid-column: 1 / -1; padding:10px;">Registrar Animal</button>
                </form>
            </div>
        </div>

        <!-- SUBMENÚ 2: VERIFICAR -->
        <div id="sub-verificar" class="submenu <?= e($submenu === 'verificar' ? 'active' : '') ?>">
            <div class="card">
                <h3>Seleccionar Lote</h3>
                <form method="GET">
                    <input type="hidden" name="sub" value="verificar">
                    <select name="lote_verif" onchange="this.form.submit()">
                        <option value="">-- Seleccionar --</option>
                        <?php foreach ($lotes as $l): ?>
                            <option value="<?= e($l['id_lote']) ?>" <?= e($lote_verif == $l['id_lote'] ? 'selected' : '') ?>>Lote #<?= e($l['id_lote']) ?> - <?= e($l['pendientes']) ?> pendientes</option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <?php if ($lote_verif > 0): ?>
                <?php foreach ($animales_verif as $a): ?>
                    <form method="POST" class="card" style="border-left:4px solid #2e7d32;">
                        <input type="hidden" name="id_unico" value="<?= e($a['id_unico']) ?>">
                        <input type="hidden" name="id_lote" value="<?= e($lote_verif) ?>">
                        <p><strong>ID:</strong> <?= e($a['id_unico']) ?> | <strong>Tipo:</strong> <?= e($a['tipo']) ?> | <strong>Peso:</strong> <?= e($a['peso']) ?> kg</p>
                        <label>Observaciones: <textarea name="observacion" rows="1"></textarea></label>
                        <label style="margin-left:10px;">Enfermedad (si llega enfermo):
                            <select name="id_enfermedad"><option value="0">-- Ninguna --</option><?php foreach ($enfermedades as $enf): ?><option value="<?= e($enf['id_enfermedad']) ?>"><?= e($enf['nombre']) ?></option><?php endforeach; ?></select>
                        </label>
                        <div style="margin-top:10px;">
                            <button type="submit" name="verificar_animal" value="1" onclick="document.getElementById('res-<?= e($a['id_unico']) ?>').value='vivo'" class="btn-mini">Aceptar</button>
                            <button type="submit" name="verificar_animal" value="1" onclick="document.getElementById('res-<?= e($a['id_unico']) ?>').value='enfermo'" class="btn-mini btn-azul">Enfermo</button>
                            <button type="submit" name="verificar_animal" value="1" onclick="document.getElementById('res-<?= e($a['id_unico']) ?>').value='muerto'" class="btn-mini btn-danger">Muerto</button>
                            <button type="submit" name="verificar_animal" value="1" onclick="document.getElementById('res-<?= e($a['id_unico']) ?>').value='rechazado'" class="btn-mini btn-naranja">Rechazar</button>
                            <input type="hidden" name="resultado" id="res-<?= e($a['id_unico']) ?>" value="vivo">
                        </div>
                    </form>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- SUBMENÚ 3: TODOS -->
        <div id="sub-todos" class="submenu <?= e($submenu === 'todos' ? 'active' : '') ?>">
            <div class="card">
                <h3>Todos los Animales</h3>
                <table>
                    <tr><th>ID</th><th>Tipo</th><th>Peso</th><th>Estado</th><th>Ganadero</th><th>Acciones</th></tr>
                    <?php foreach ($todos_animales as $a): ?>
                        <tr>
                            <td><?= e($a['id_unico']) ?></td><td><?= e($a['tipo']) ?></td><td><?= e($a['peso']) ?> kg</td>
                            <td><?= e($a['estado']) ?></td><td><?= e($a['ganadero']) ?></td>
                            <td>
                                <?php if ($es_admin): ?><a href="historial_animal.php?id=<?= e($a['id_unico']) ?>" target="_blank" class="btn-mini" style="background:#1976d2; text-decoration:none;">Historial</a><?php endif; ?>
                                <?php if ($a['verificado']): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Enviar a Enfermería?');">
                                    <input type="hidden" name="id_unico" value="<?= e($a['id_unico']) ?>">
                                    <select name="id_enfermedad" required><option value="">Enfermedad...</option><?php foreach ($enfermedades as $enf): ?><option value="<?= e($enf['id_enfermedad']) ?>"><?= e($enf['nombre']) ?></option><?php endforeach; ?></select>
                                    <input type="text" name="descripcion" placeholder="Observación" style="width:120px;">
                                    <button type="submit" name="enviar_enfermeria" value="1" class="btn-mini btn-naranja">Enviar a Enfermería</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>

        <!-- SUBMENÚ 4: INVENTARIO -->
        <div id="sub-inventario" class="submenu">
            <div class="card">
                <h3>Mi Inventario (Vacunas e Implantes)</h3>
                <table>
                    <tr><th>Medicamento</th><th>Stock Actual</th><th>Stock Mínimo</th><th>Acción</th></tr>
                    <?php foreach ($medicinas_registro as $m): 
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
                                        <span style="color:#f57c00; font-weight:bold;">Solicitud en proceso...</span>
                                    <?php else: ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="id_item" value="<?= e($m['id_medicamento']) ?>">
                                            <input type="hidden" name="tipo_item" value="medicamento">
                                            <input type="number" name="cantidad" value="<?= e($sugerido) ?>" min="<?= e($sugerido) ?>" required style="width:80px;">
                                            <button type="submit" name="solicitar_stock" value="1" class="btn-mini btn-naranja">Solicitar Stock</button>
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
        </div>

        <!-- SUBMENÚ RECHAZADOS -->
        <div id="sub-rechazados" class="submenu">
            <div class="card">
                <h3>Animales Rechazados o Muertos</h3>
                <?php if (empty($rechazados)): ?><p>No hay animales rechazados.</p><?php else: ?>
                    <table>
                        <tr><th>ID</th><th>Tipo</th><th>Motivo</th><th>Observación</th><th>Fecha</th></tr>
                        <?php foreach ($rechazados as $r): ?>
                            <tr><td><?= e($r['id_unico']) ?></td><td><?= e($r['tipo']) ?></td><td><?= e($r['motivo']) ?></td><td><?= e($r['observacion']) ?></td><td><?= e($r['fecha']) ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>