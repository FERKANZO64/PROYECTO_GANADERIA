<?php
session_start();
if (!isset($_SESSION['usuario']) || (!$_SESSION['es_admin'] && $_SESSION['modulo'] !== 'engorda' && $_SESSION['modulo'] !== 'administracion' && $_SESSION['modulo'] !== 'admin')) {
    header('Location: ../login.php?modulo=engorda');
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
        $errores[] = "Ya existe una solicitud pendiente.";
    } else {
        $tabla = ($tipo === 'ingrediente') ? 'ingredientes' : 'medicamentos';
        $col_id = ($tipo === 'ingrediente') ? 'id_ingrediente' : 'id_medicamento';
        $stmt = $pdo->prepare("SELECT nombre, stock_minimo FROM $tabla WHERE $col_id=?");
        $stmt->execute([$id_item]);
        $item = $stmt->fetch();
        if (!$item) { $errores[] = "Producto no encontrado."; } else {
        $pdo->prepare("INSERT INTO solicitudes_stock (area_solicitante, id_item, tipo_item, cantidad_solicitada, cantidad_original) VALUES (?,?,?,?,?)")->execute(['Engorda', $id_item, $tipo, $cantidad, $item['stock_minimo'] * 2]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Solicitar Stock', "Solicitó $cantidad de {$item['nombre']} para Engorda."]);
        $exito = "Solicitud enviada a Administración.";
        }
    }
}

// CAMBIAR ADMIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) { $_SESSION['es_admin'] = true; $exito = "Modo admin activado."; } else { $errores[] = "Contrasena incorrecta."; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['volver_miembro']) && !es_admin_real()) { $_SESSION['es_admin'] = false; $exito = "Modo miembro activado."; }

// Tipo de corral que corresponde a cada fase
$corral_por_fase = ['inicio' => 'engorda_inicio_%', 'desarrollo' => 'engorda_desarrollo_%', 'engorda' => 'engorda_final_%'];
$fase_por_peso = fn($peso) => ($peso < 300) ? 'inicio' : (($peso < 400) ? 'desarrollo' : 'engorda');

// Busca un corral de la fase y sexo indicados con al menos $minimo lugares libres (primero los del mismo sexo, luego los mixtos)
function buscar_corral_engorda($pdo, $patron_tipo, $sexo, $minimo = 1) {
    $stmt = $pdo->prepare("SELECT id_corral, (capacidad_maxima - capacidad_actual) AS libre FROM corrales
                           WHERE tipo LIKE ? AND (sexo_corral=? OR sexo_corral='Mixto' OR sexo_corral IS NULL) AND (capacidad_maxima - capacidad_actual) >= ?
                           ORDER BY (sexo_corral=?) DESC, id_corral LIMIT 1");
    $stmt->execute([$patron_tipo, $sexo, $minimo, $sexo]);
    return $stmt->fetch();
}

// ENVIAR A ENFERMERÍA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_enfermeria'])) {
    $res = enviar_a_enfermeria($pdo, $_POST['id_unico'] ?? '', intval($_POST['id_enfermedad'] ?? 0), trim($_POST['descripcion'] ?? ''));
    if ($res === true) { $exito = "Animal {$_POST['id_unico']} enviado a Enfermería."; } else { $errores[] = $res; }
}

// ASIGNAR DIETA A UNA FASE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_dieta'])) {
    $fase = $_POST['fase'] ?? '';
    $id_dieta = intval($_POST['id_dieta'] ?? 0);
    if (!isset($corral_por_fase[$fase])) { $errores[] = "Fase inválida."; }
    else if ($id_dieta === 0) {
        $pdo->prepare("DELETE FROM fase_dieta WHERE fase=?")->execute([$fase]);
        $exito = "La fase $fase quedó sin dieta asignada.";
    } else {
        $pdo->prepare("INSERT INTO fase_dieta (fase, id_dieta) VALUES (?,?) ON DUPLICATE KEY UPDATE id_dieta=VALUES(id_dieta)")->execute([$fase, $id_dieta]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Asignar Dieta', "Asignó la dieta #$id_dieta a la fase $fase."]);
        $exito = "Dieta asignada a la fase $fase.";
    }
}

// CREAR GRUPOS AUTO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_grupos_auto'])) {
    $stmt = $pdo->query("SELECT id_unico, sexo, peso, id_corral FROM animales WHERE estado='venta_directa' AND verificado=1 AND DATEDIFF(CURDATE(), fecha_ingreso) >= 10 AND id_grupo IS NULL ORDER BY sexo, peso DESC");
    $disponibles = $stmt->fetchAll();
    $creados = 0; $agrupados = 0; $sin_lugar = 0;

    // Separar por sexo y por fase (según el peso de cada animal)
    $listas = [];
    foreach ($disponibles as $a) $listas[$a['sexo']][$fase_por_peso($a['peso'])][] = $a;

    $pdo->beginTransaction();
    foreach ($listas as $sexo => $por_fase_lista) {
        foreach ($por_fase_lista as $fase => $lista) {
            while (!empty($lista)) {
                $c = buscar_corral_engorda($pdo, $corral_por_fase[$fase], $sexo);
                if (!$c) { $sin_lugar += count($lista); break; }
                $id_corral = $c['id_corral'];
                // Solo se mete al corral lo que cabe
                $chunk = array_splice($lista, 0, (int)$c['libre']);
                $peso_total = 0; foreach ($chunk as $x) $peso_total += $x['peso'];
                $peso_promedio = $peso_total / count($chunk);

                $pdo->prepare("INSERT INTO grupos_engorda (id_corral, sexo, fase, fecha_creacion, peso_promedio_ingreso) VALUES (?,?,?,CURDATE(),?)")->execute([$id_corral, $sexo, $fase, $peso_promedio]);
                $id_grupo = $pdo->lastInsertId();
                foreach ($chunk as $a) {
                    liberar_corral($pdo, $a['id_corral']); // deja libre su lugar de venta directa
                    $pdo->prepare("UPDATE animales SET estado='engorda', fase_engorda=?, fecha_engorda=CURDATE(), id_corral=?, id_grupo=? WHERE id_unico=?")->execute([$fase, $id_corral, $id_grupo, $a['id_unico']]);
                }
                $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + ? WHERE id_corral=?")->execute([count($chunk), $id_corral]);
                $creados++; $agrupados += count($chunk);
            }
        }
    }
    $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Crear Grupos', "Creó $creados grupos de engorda con $agrupados animales."]);
    $pdo->commit();
    $exito = "Se crearon $creados grupos automáticamente ($agrupados animales).";
    if ($sin_lugar > 0) $errores[] = "$sin_lugar animales no se agruparon porque no hay corrales de su fase y sexo con espacio.";
    if (empty($disponibles)) $exito = "No hay animales de venta directa verificados con 10 días o más para agrupar.";
}

// SIMULAR DÍA (POR FASE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simular_dia_fase'])) {
    $fase = $_POST['fase'] ?? '';
    $ganancias_fase = ['inicio' => 0.8, 'desarrollo' => 1.2, 'engorda' => 1.5];
    if (!isset($ganancias_fase[$fase])) {
        $errores[] = "Fase inválida.";
    } else {
    $ganancia_peso = $ganancias_fase[$fase];
    $consumo_pct_peso = 0.025; // cada animal come 2.5% de su peso al día

    // Dieta de la fase: costo por kg y proporción de cada ingrediente
    $stmt = $pdo->prepare("SELECT di.id_ingrediente, di.porcentaje, i.nombre, i.stock, i.precio FROM fase_dieta fd JOIN dieta_ingrediente di ON fd.id_dieta = di.id_dieta JOIN ingredientes i ON di.id_ingrediente = i.id_ingrediente WHERE fd.fase=?");
    $stmt->execute([$fase]); $ingredientes_dieta = $stmt->fetchAll();
    $costo_kg_dieta = 0; foreach ($ingredientes_dieta as $ing) $costo_kg_dieta += ($ing['porcentaje'] / 100) * $ing['precio'];

    $stmt = $pdo->prepare("SELECT id_grupo, id_corral, sexo FROM grupos_engorda WHERE fase=? AND estado='activo'");
    $stmt->execute([$fase]); $grupos = $stmt->fetchAll();
    $total_animales = 0; $kg_consumidos = 0; $avisos = [];

    $pdo->beginTransaction();
    foreach ($grupos as $g) {
        // Solo los animales que siguen en engorda (no los que están en enfermería, apartados o vendidos)
        $stmt = $pdo->prepare("SELECT id_unico, peso FROM animales WHERE id_grupo=? AND estado='engorda'");
        $stmt->execute([$g['id_grupo']]); $animales = $stmt->fetchAll();
        if (count($animales) > 0) {
            $peso_total = 0; foreach ($animales as $a) $peso_total += $a['peso'];
            $peso_promedio = $peso_total / count($animales);
            foreach ($animales as $a) {
                $kg_animal = $a['peso'] * $consumo_pct_peso;
                $kg_consumidos += $kg_animal;
                $pdo->prepare("UPDATE animales SET peso=?, costo_comida = costo_comida + ?, fecha_ultimo_peso=CURDATE() WHERE id_unico=?")
                    ->execute([$a['peso'] + $ganancia_peso, $ingredientes_dieta ? $kg_animal * $costo_kg_dieta : 0, $a['id_unico']]);
            }
            $total_animales += count($animales);
            $nuevo_promedio = $peso_promedio + $ganancia_peso;
            $nueva_fase = false;
            if ($fase === 'inicio' && $nuevo_promedio >= 300) $nueva_fase = 'desarrollo';
            if ($fase === 'desarrollo' && $nuevo_promedio >= 400) $nueva_fase = 'engorda';
            if ($nueva_fase) {
                $pdo->prepare("UPDATE grupos_engorda SET fase=? WHERE id_grupo=?")->execute([$nueva_fase, $g['id_grupo']]);
                $pdo->prepare("UPDATE animales SET fase_engorda=? WHERE id_grupo=?")->execute([$nueva_fase, $g['id_grupo']]);
                // Mover el grupo completo a un corral de su nueva fase (si hay espacio)
                $nuevo = buscar_corral_engorda($pdo, $corral_por_fase[$nueva_fase], $g['sexo'], count($animales));
                if ($nuevo) {
                    $pdo->prepare("UPDATE corrales SET capacidad_actual = GREATEST(0, capacidad_actual - ?) WHERE id_corral=?")->execute([count($animales), $g['id_corral']]);
                    $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + ? WHERE id_corral=?")->execute([count($animales), $nuevo['id_corral']]);
                    $pdo->prepare("UPDATE grupos_engorda SET id_corral=? WHERE id_grupo=?")->execute([$nuevo['id_corral'], $g['id_grupo']]);
                    $pdo->prepare("UPDATE animales SET id_corral=? WHERE id_grupo=? AND estado='engorda'")->execute([$nuevo['id_corral'], $g['id_grupo']]);
                    $avisos[] = "Grupo #{$g['id_grupo']} pasó a fase $nueva_fase (Corral #{$nuevo['id_corral']}).";
                } else {
                    $avisos[] = "Grupo #{$g['id_grupo']} pasó a fase $nueva_fase, pero no hay corral de esa fase con espacio; sigue en el Corral #{$g['id_corral']}.";
                }
            }
        }
    }

    // Descontar del inventario el alimento consumido
    if ($ingredientes_dieta && $kg_consumidos > 0) {
        foreach ($ingredientes_dieta as $ing) {
            $necesario = $kg_consumidos * $ing['porcentaje'] / 100;
            if ($ing['stock'] < $necesario) $avisos[] = "Stock insuficiente de {$ing['nombre']} (se necesitaban " . number_format($necesario, 2) . " kg, había {$ing['stock']} kg). Solicita reposición.";
            $pdo->prepare("UPDATE ingredientes SET stock = GREATEST(0, stock - ?) WHERE id_ingrediente=?")->execute([$necesario, $ing['id_ingrediente']]);
        }
    } else if ($total_animales > 0) {
        $avisos[] = "La fase $fase no tiene dieta asignada: no se descontó alimento ni se cargó costo de comida.";
    }

    $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")->execute([$_SESSION['usuario'], 'Simular Día', "Simuló un día de engorda en fase $fase para $total_animales animales (" . number_format($kg_consumidos, 2) . " kg de alimento)."]);
    $pdo->commit();
    $exito = "Día simulado en fase $fase. $total_animales animales ganaron +$ganancia_peso kg y consumieron " . number_format($kg_consumidos, 2) . " kg de alimento.";
    foreach ($avisos as $av) $errores[] = $av;
    }
}

// CONSULTAS
$stmt = $pdo->query("SELECT a.*, g.nombre AS ganadero, c.id_corral AS num_corral FROM animales a LEFT JOIN ganaderos g ON a.id_ganadero=g.id_ganadero LEFT JOIN corrales c ON a.id_corral=c.id_corral WHERE a.estado='engorda' ORDER BY a.fase_engorda, a.id_grupo, a.id_unico");
$animales_engorda = $stmt->fetchAll();
$por_fase = ['inicio' => [], 'desarrollo' => [], 'engorda' => []];
$grupos_por_fase = ['inicio' => [], 'desarrollo' => [], 'engorda' => []];
foreach ($animales_engorda as $a) { $f = $a['fase_engorda'] ?: $fase_por_peso($a['peso']); $por_fase[$f][] = $a; $grupos_por_fase[$f][$a['id_grupo'] ?: 'sin_grupo'][] = $a; }
$enfermedades = $pdo->query("SELECT * FROM enfermedades ORDER BY nombre")->fetchAll();
$disponibles = $pdo->query("SELECT a.*, DATEDIFF(CURDATE(), a.fecha_ingreso) AS dias FROM animales a WHERE a.estado='venta_directa' AND a.id_grupo IS NULL ORDER BY a.sexo, a.peso DESC")->fetchAll();
$dietas = $pdo->query("SELECT * FROM dietas")->fetchAll();
$fase_dietas = [];
$stmt = $pdo->query("SELECT fd.fase, fd.id_dieta, d.nombre FROM fase_dieta fd JOIN dietas d ON fd.id_dieta = d.id_dieta");
while ($row = $stmt->fetch()) $fase_dietas[$row['fase']] = $row;
// Inventario de comida para engorda
$comida_engorda = $pdo->query("SELECT * FROM ingredientes ORDER BY nombre")->fetchAll();
$solicitudes_pendientes = $pdo->query("SELECT * FROM solicitudes_stock WHERE area_solicitante='Engorda' AND estado='pendiente'")->fetchAll();
$items_pendientes = []; foreach ($solicitudes_pendientes as $sp) $items_pendientes[] = $sp['id_item'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Engorda</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab { padding: 10px 18px; background: white; border-radius: 6px; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; font-size: 0.9em; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .submenu { display: none; }
        .submenu.active { display: block; }
        .grupo-header { background: #e8f5e9; padding: 10px; border-radius: 6px; margin-top: 15px; font-weight: bold; border-left: 4px solid #2e7d32; display:flex; justify-content:space-between; align-items:center; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; margin: 2px; }
        .btn-danger { background: #c62828; }
        .btn-naranja { background: #f57c00; }
        .btn-azul { background: #1976d2; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; }
        .modal-pass form { background: white; padding: 30px; border-radius: 10px; }
    </style>
    <script>
        function mostrarSub(id) { document.querySelectorAll('.submenu').forEach(s => s.classList.remove('active')); document.querySelectorAll('.tab').forEach(t => t.classList.remove('active')); document.getElementById(id).classList.add('active'); event.target.classList.add('active'); }
        function mostrarModalPass() { document.getElementById('modal-pass').classList.add('abierto'); }
        function cerrarModalPass() { document.getElementById('modal-pass').classList.remove('abierto'); }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Engorda</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <?php if ($es_admin): ?>
                <a href="../login.php?modulo=registro" style="color:white; margin-left:10px;">Registro</a>
                <a href="../login.php?modulo=veterinario" style="color:white; margin-left:10px;">Veterinario</a>
                <a href="../login.php?modulo=venta" style="color:white; margin-left:10px;">Venta</a>
                <a href="../login.php?modulo=almacen" style="color:white; margin-left:10px;">Almacen</a>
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
    <div class="modal-pass" id="modal-pass"><form method="POST"><h3>Contrasena Admin</h3><input type="password" name="admin_password" required style="width:100%; padding:10px; margin:10px 0;"><button type="submit" name="cambiar_admin" value="1" class="btn-mini">Activar Admin</button><button type="button" onclick="cerrarModalPass()" class="btn-mini" style="background:#666;">Cancelar</button></form></div>

    <main style="padding:20px;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <div class="tab active" onclick="mostrarSub('sub-inicio')">Fase: Inicio (<?= count($por_fase['inicio']) ?>)</div>
            <div class="tab" onclick="mostrarSub('sub-desarrollo')">Fase: Desarrollo (<?= count($por_fase['desarrollo']) ?>)</div>
            <div class="tab" onclick="mostrarSub('sub-engorda')">Fase: Engorda (<?= count($por_fase['engorda']) ?>)</div>
            <div class="tab" onclick="mostrarSub('sub-crear')">Crear Grupos</div>
            <div class="tab" onclick="mostrarSub('sub-inventario')">Mi Inventario</div>
        </div>

        <?php foreach (['inicio', 'desarrollo', 'engorda'] as $fase): ?>
        <div id="sub-<?= e($fase) ?>" class="submenu <?= e($fase === 'inicio' ? 'active' : '') ?>">
            <h3>Fase <?= e(ucfirst($fase)) ?></h3>
            <form method="POST" style="margin-bottom:15px;"><input type="hidden" name="fase" value="<?= e($fase) ?>"><button type="submit" name="simular_dia_fase" value="1" class="btn-mini btn-naranja" style="padding:10px 20px;">Simular Día en <?= e(ucfirst($fase)) ?></button></form>
            <form method="POST" style="margin-bottom:15px;">
                <input type="hidden" name="fase" value="<?= e($fase) ?>">
                <label>Dieta de esta fase:
                    <select name="id_dieta">
                        <option value="0">-- Sin dieta --</option>
                        <?php foreach ($dietas as $d): ?><option value="<?= e($d['id_dieta']) ?>" <?= e(($fase_dietas[$fase]['id_dieta'] ?? 0) == $d['id_dieta'] ? 'selected' : '') ?>><?= e($d['nombre']) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" name="asignar_dieta" value="1" class="btn-mini btn-azul">Guardar Dieta</button>
            </form>
            <?php if (empty($grupos_por_fase[$fase])): ?><p>No hay grupos en esta fase.</p><?php else: foreach ($grupos_por_fase[$fase] as $id_grupo => $animales): 
                $peso_total = 0; foreach ($animales as $a) $peso_total += $a['peso']; $promedio = $peso_total / count($animales);
            ?>
                <div class="grupo-header"><span><?= e($id_grupo === 'sin_grupo' ? 'Animales sin grupo asignado' : 'Corral #' . $animales[0]['num_corral'] . ' (Grupo #' . $id_grupo . ')') ?> - <?= count($animales) ?> animales - Promedio: <?= e(number_format($promedio, 1)) ?> kg</span></div>
                <table><tr><th>ID</th><th>Tipo</th><th>Sexo</th><th>Peso</th><th>Ganadero</th><th>Historial</th><th>Enfermería</th></tr>
                <?php foreach ($animales as $a): ?><tr><td><?= e($a['id_unico']) ?></td><td><?= e($a['tipo']) ?></td><td><?= e($a['sexo']) ?></td><td><?= e($a['peso']) ?> kg</td><td><?= e($a['ganadero']) ?></td><td><?php if ($es_admin): ?><a href="historial_animal.php?id=<?= e($a['id_unico']) ?>" target="_blank" class="btn-mini" style="background:#666; text-decoration:none; padding:4px 8px;">Ver</a><?php endif; ?></td>
                    <td><form method="POST" style="display:inline;" onsubmit="return confirm('Enviar a Enfermería?');"><input type="hidden" name="id_unico" value="<?= e($a['id_unico']) ?>"><select name="id_enfermedad" required><option value="">Enfermedad...</option><?php foreach ($enfermedades as $enf): ?><option value="<?= e($enf['id_enfermedad']) ?>"><?= e($enf['nombre']) ?></option><?php endforeach; ?></select><input type="text" name="descripcion" placeholder="Observación" style="width:110px;"><button type="submit" name="enviar_enfermeria" value="1" class="btn-mini btn-danger">Enviar</button></form></td></tr><?php endforeach; ?>
                </table>
            <?php endforeach; endif; ?>
        </div>
        <?php endforeach; ?>

        <div id="sub-crear" class="submenu">
            <h3>Crear Grupos de Engorda</h3>
            <p>Agrupa a todos los animales de venta directa verificados (con 10 días o más) por sexo y fase, en corrales de su fase y sexo con espacio disponible.</p>
            <form method="POST" style="margin-bottom:20px;"><button type="submit" name="crear_grupos_auto" value="1" class="btn-mini btn-naranja" style="padding:12px 24px; font-size:1.1em;">Calcular y Crear Grupos Automáticamente</button></form>
        </div>

        <div id="sub-inventario" class="submenu">
            <h3>Mi Inventario (Comida)</h3>
            <table>
                <tr><th>Ingrediente</th><th>Stock Actual</th><th>Stock Mínimo</th><th>Acción</th></tr>
                <?php foreach ($comida_engorda as $m): $pendiente = in_array($m['id_ingrediente'], $items_pendientes); $sugerido = $m['stock_minimo'] * 2; ?>
                    <tr>
                        <td><?= e($m['nombre']) ?></td><td style="<?= e($m['stock'] <= $m['stock_minimo'] ? 'color:red; font-weight:bold;' : '') ?>"><?= e($m['stock']) ?></td><td><?= e($m['stock_minimo']) ?></td>
                        <td><?php if ($m['stock'] <= $m['stock_minimo']): ?><?php if ($pendiente): ?><span style="color:#f57c00;">Solicitud en proceso...</span><?php else: ?><form method="POST" style="display:inline;"><input type="hidden" name="id_item" value="<?= e($m['id_ingrediente']) ?>"><input type="hidden" name="tipo_item" value="ingrediente"><input type="number" name="cantidad" value="<?= e($sugerido) ?>" min="<?= e($sugerido) ?>" style="width:80px;"><button type="submit" name="solicitar_stock" value="1" class="btn-mini btn-naranja">Solicitar</button></form><?php endif; ?><?php else: ?><span style="color:green;">Stock OK</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </main>
</body>
</html>