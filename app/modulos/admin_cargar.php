<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$errores = [];
$exito = '';

// Subir archivo CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_csv'])) {
    $nombre_ganadero = trim($_POST['nombre_ganadero'] ?? '');
    $origen = trim($_POST['origen'] ?? '');
    $tipos_validos = ['becerro','becerra','toro','vaca','torete','vaquilla','novillo'];

    if ($nombre_ganadero === '') {
        $errores[] = "El nombre del ganadero es obligatorio.";
    } else if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== 0) {
        $errores[] = "Error al subir el archivo.";
    } else if (strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $errores[] = "El archivo debe ser .csv";
    } else {
        $archivo = $_FILES['archivo']['tmp_name'];
        $nombre_archivo = basename($_FILES['archivo']['name']);

        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO lotes (nombre_archivo, nombre_ganadero, origen, cargado_por, fecha_carga) VALUES (?,?,?,?,NOW())")
            ->execute([$nombre_archivo, $nombre_ganadero, $origen, $_SESSION['usuario']]);
        $id_lote = $pdo->lastInsertId();

        // Buscar o crear ganadero
        $stmt = $pdo->prepare("SELECT id_ganadero, id_region FROM ganaderos WHERE nombre=?");
        $stmt->execute([$nombre_ganadero]);
        $g = $stmt->fetch();
        if (!$g) {
            $region = 'centro';
            $id_region = '05';
            $pdo->prepare("INSERT INTO ganaderos (nombre, region, id_region) VALUES (?,?,?)")->execute([$nombre_ganadero, $region, $id_region]);
            $id_ganadero = $pdo->lastInsertId();
        } else {
            $id_ganadero = $g['id_ganadero'];
            $id_region = $g['id_region'];
        }

        $handle = fopen($archivo, 'r');
        $fila = 0;
        $registrados = 0;
        $omitidos = 0;
        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            $fila++;
            if ($fila == 1) continue; // Saltar encabezado

            $tipo = strtolower(trim($data[0] ?? ''));
            $peso = floatval($data[1] ?? 0);
            $edad = intval($data[2] ?? 0);
            $raza = trim($data[3] ?? '');
            $castrado = intval($data[4] ?? 0) ? 1 : 0;
            $obs = trim($data[5] ?? '');

            if (!in_array($tipo, $tipos_validos, true) || $peso <= 0 || $edad <= 0) { if (implode('', $data) !== '') $omitidos++; continue; }

            $sexo = in_array($tipo, ['toro','torete','becerro','novillo']) ? 'Macho' : 'Hembra';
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
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Cargar CSV', "Cargó $registrados animales del ganadero $nombre_ganadero (lote #$id_lote)."]);
        $pdo->commit();
        $exito = "Archivo procesado: $registrados animales registrados en el lote #$id_lote. Apareceran en Registro > Verificar Llegada.";
        if ($omitidos > 0) $errores[] = "Se omitieron $omitidos filas con datos inválidos (tipo válido: " . implode(', ', $tipos_validos) . "; peso y edad mayores a 0).";
    }
}

// Eliminar lote
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_lote'])) {
    $id_lote = intval($_POST['id_lote']);
    // No se puede borrar un lote con animales que ya forman parte de una venta (se perdería el historial de ventas)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM venta_detalle vd JOIN animales a ON vd.id_animal = a.id_unico WHERE a.id_lote=?");
    $stmt->execute([$id_lote]);
    if ($stmt->fetchColumn() > 0) {
        $errores[] = "No se puede eliminar el lote #$id_lote: tiene animales que ya están en una venta.";
    } else {
        $pdo->beginTransaction();
        // Liberar los lugares que ocupaban en los corrales
        $stmt = $pdo->prepare("SELECT id_corral FROM animales WHERE id_lote=? AND id_corral IS NOT NULL");
        $stmt->execute([$id_lote]);
        foreach ($stmt->fetchAll() as $c) liberar_corral($pdo, $c['id_corral']);
        // Borrar primero los registros que dependen de los animales (llaves foráneas)
        $pdo->prepare("DELETE t FROM tratamientos t JOIN animales a ON t.id_animal = a.id_unico WHERE a.id_lote=?")->execute([$id_lote]);
        $pdo->prepare("DELETE h FROM historial_medico h JOIN animales a ON h.id_animal = a.id_unico WHERE a.id_lote=?")->execute([$id_lote]);
        $pdo->prepare("DELETE FROM animales WHERE id_lote=?")->execute([$id_lote]);
        $pdo->prepare("DELETE FROM animales_rechazados WHERE id_lote=?")->execute([$id_lote]);
        $pdo->prepare("DELETE FROM lotes WHERE id_lote=?")->execute([$id_lote]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Eliminar Lote', "Eliminó el lote #$id_lote junto con sus animales."]);
        $pdo->commit();
        $exito = "Lote #$id_lote eliminado junto con sus animales.";
    }
}

$lotes = $pdo->query("SELECT * FROM lotes ORDER BY id_lote DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Cargar Animales</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .alert-success { background: #e8f5e9; color: #2e7d32; padding: 10px; border-radius: 4px; margin-bottom: 10px; border-left: 4px solid #2e7d32; }
        .alert-error { background: #ffebee; color: #c62828; padding: 10px; border-radius: 4px; margin-bottom: 10px; border-left: 4px solid #c62828; }
        form label { display: block; margin: 10px 0; }
        form input { padding: 8px; width: 100%; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Cargar Animales</h1>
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

        <?php foreach ($errores as $e): ?>
            <p class="alert-error"><?= e($e) ?></p>
        <?php endforeach; ?>
        <?php if ($exito): ?>
            <p class="alert-success"><?= e($exito) ?></p>
        <?php endif; ?>

        <div class="card">
            <h3>Subir Archivo CSV/Excel</h3>
            <p style="color:#666;">Formato esperado: tipo, peso, edad, raza, castrado (0/1), observaciones</p>
            <form method="POST" enctype="multipart/form-data" class="grid-3">
                <label>Nombre del Ganadero:
                    <input type="text" name="nombre_ganadero" required>
                </label>
                <label>Origen:
                    <input type="text" name="origen" placeholder="Ej: Ganadero del Norte" required>
                </label>
                <label>Archivo CSV:
                    <input type="file" name="archivo" accept=".csv" required>
                </label>
                <button type="submit" name="subir_csv" value="1" class="btn-mini" style="grid-column: 1 / -1; padding:10px;">Subir y Procesar</button>
            </form>
        </div>

        <div class="card">
            <h3>Lotes Cargados</h3>
            <table>
                <tr><th>#</th><th>Archivo</th><th>Ganadero</th><th>Origen</th><th>Total</th><th>Recibidos</th><th>Rechazados</th><th>Pendientes</th><th>Cargado por</th><th>Fecha</th><th>Accion</th></tr>
                <?php foreach ($lotes as $l): ?>
                    <tr>
                        <td><?= e($l['id_lote']) ?></td>
                        <td><?= e($l['nombre_archivo']) ?></td>
                        <td><?= e($l['nombre_ganadero']) ?></td>
                        <td><?= e($l['origen']) ?></td>
                        <td><?= e($l['total_animales']) ?></td>
                        <td><?= e($l['recibidos']) ?></td>
                        <td><?= e($l['rechazados']) ?></td>
                        <td><?= e($l['pendientes']) ?></td>
                        <td><?= e($l['cargado_por']) ?></td>
                        <td><?= e($l['fecha_carga']) ?></td>
                        <td>
                            <form method="POST" onsubmit="return confirm('Eliminar este lote y todos sus animales?');">
                                <input type="hidden" name="id_lote" value="<?= e($l['id_lote']) ?>">
                                <button type="submit" name="eliminar_lote" value="1" class="btn-mini btn-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

    </main>
</body>
</html>