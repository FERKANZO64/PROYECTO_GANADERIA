<?php
// =====================================================
// DATOS DE PRUEBA: reacomoda la engorda por sexo/fase y agrega 100 animales
// Uso (con los contenedores encendidos):
//   docker exec -i proyecto_ganaderia_el_rosario-php-apache-1 php < scripts/datos_prueba.php
// =====================================================
$pdo = new PDO("mysql:host=mysql;dbname=ganaderia_rosario;charset=utf8mb4", "rosario_user", "rosario123",
               [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
mt_srand(2026); // mismos datos cada vez

$hoy = new DateTime('today');
function fecha($dias_atras) { global $hoy; return (clone $hoy)->modify("-$dias_atras days")->format('Y-m-d'); }
function azar($min, $max) { return mt_rand((int)($min * 10), (int)($max * 10)) / 10; }

$ganaderos = $pdo->query("SELECT id_ganadero, nombre, id_region FROM ganaderos ORDER BY id_ganadero")->fetchAll();
$med = [];
foreach ($pdo->query("SELECT id_medicamento, nombre, precio FROM medicamentos") as $m) $med[$m['nombre']] = $m;
$vacuna = $med['Vacuna Básica']; $desp = $med['Desparasitante Básico']; $antib = $med['Antibiótico X'];
$enfermedades = $pdo->query("SELECT id_enfermedad FROM enfermedades")->fetchAll(PDO::FETCH_COLUMN);
$razas = ['Angus', 'Hereford', 'Charolais', 'Brahman', 'Simmental', 'Beefmaster', 'Suizo'];

$pdo->beginTransaction();

// -----------------------------------------------------
// 1) Todos los corrales con capacidad máxima de 600
// -----------------------------------------------------
$pdo->exec("UPDATE corrales SET capacidad_maxima = 600");

// -----------------------------------------------------
// 2) Grupos de engorda: uno por sexo y fase, cada uno en un corral de su sexo
// -----------------------------------------------------
$corral_grupo = [
    'Macho'  => ['inicio' => 6, 'desarrollo' => 11, 'engorda' => 16],
    'Hembra' => ['inicio' => 8, 'desarrollo' => 13, 'engorda' => 18],
];
$pdo->exec("UPDATE animales SET id_grupo = NULL");
$pdo->exec("DELETE FROM grupos_engorda");
$grupo = [];
foreach ($corral_grupo as $sexo => $fases) {
    foreach ($fases as $fase => $corral) {
        $pdo->prepare("INSERT INTO grupos_engorda (id_corral, sexo, fase, fecha_creacion, peso_promedio_ingreso) VALUES (?,?,?,?,0)")
            ->execute([$corral, $sexo, $fase, fecha(30)]);
        $grupo[$sexo][$fase] = $pdo->lastInsertId();
    }
}
$fase_por_peso = fn($p) => $p < 300 ? 'inicio' : ($p < 400 ? 'desarrollo' : 'engorda');

// Animales que ya estaban en engorda: se acomodan en el grupo de su sexo y fase
foreach ($pdo->query("SELECT id_unico, sexo, peso FROM animales WHERE estado='engorda'")->fetchAll() as $a) {
    $f = $fase_por_peso($a['peso']);
    $pdo->prepare("UPDATE animales SET verificado=1, fase_engorda=?, id_grupo=?, id_corral=?, fecha_engorda=COALESCE(fecha_engorda, fecha_ingreso) WHERE id_unico=?")
        ->execute([$f, $grupo[$a['sexo']][$f], $corral_grupo[$a['sexo']][$f], $a['id_unico']]);
}
// Animal en venta directa que se había quedado con grupo y corral de engorda
$pdo->exec("UPDATE animales SET id_grupo=NULL, fase_engorda=NULL, id_corral=1 WHERE estado='venta_directa' AND (id_grupo IS NOT NULL OR id_corral BETWEEN 6 AND 20)");

// -----------------------------------------------------
// 3) Funciones para crear animales nuevos
// -----------------------------------------------------
$lotes = [];
function lote($nombre_archivo, $g, $fecha, $origen) {
    global $pdo, $lotes;
    $clave = $nombre_archivo . '|' . $g['id_ganadero'] . '|' . $fecha;
    if (!isset($lotes[$clave])) {
        $pdo->prepare("INSERT INTO lotes (nombre_archivo, nombre_ganadero, origen, fecha_carga, cargado_por, total_animales, recibidos, pendientes) VALUES (?,?,?,?, 'registro', 0, 0, 0)")
            ->execute([$nombre_archivo, $g['nombre'], $origen, $fecha . ' 08:00:00']);
        $lotes[$clave] = $pdo->lastInsertId();
    }
    return $lotes[$clave];
}

function tipo_para($sexo, $peso) {
    if ($sexo === 'Macho') return $peso < 250 ? 'becerro' : ($peso < 420 ? 'torete' : (mt_rand(0, 1) ? 'novillo' : 'toro'));
    return $peso < 250 ? 'becerra' : ($peso < 420 ? 'vaquilla' : 'vaca');
}

// $op: estado, verificado, id_corral, peso, peso_llegada, dias (días desde el ingreso), extra
function crear_animal($sexo, $op) {
    global $pdo, $ganaderos, $razas, $vacuna, $desp;
    $g = $ganaderos[mt_rand(0, count($ganaderos) - 1)];
    do {
        $id = '00' . $g['id_region'] . str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $c = $pdo->prepare("SELECT 1 FROM animales WHERE id_unico=?"); $c->execute([$id]);
    } while ($c->fetch());

    $fecha_ingreso = fecha($op['dias']);
    $peso_llegada = $op['peso_llegada'] ?? $op['peso'];
    $precio_kg = $sexo === 'Macho' ? 80 : 70;
    $verificado = $op['verificado'] ?? 1;
    $archivo = $verificado ? 'pruebas_' . strtolower(str_replace(' ', '_', $g['nombre'])) . '.csv' : ($op['archivo'] ?? 'llegada.csv');
    $id_lote = lote($archivo, $g, $fecha_ingreso, $op['origen_lote'] ?? 'Zacatecas');

    $x = $op['extra'] ?? [];
    $pdo->prepare("INSERT INTO animales (id_unico, tipo, sexo, raza, peso, edad_meses, id_ganadero, estado, vivo, fecha_ingreso, costo_compra, precio_kg_compra,
                   costo_medicina, costo_comida, id_corral, id_lote, verificado, castrado, origen, fase_engorda, fecha_engorda, id_grupo, origen_estado, fecha_ultimo_peso)
                   VALUES (?,?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$id, tipo_para($sexo, $peso_llegada), $sexo, $razas[mt_rand(0, count($razas) - 1)], $op['peso'], mt_rand(6, 30), $g['id_ganadero'],
                   $op['estado'], $fecha_ingreso, round($peso_llegada * $precio_kg, 2), $precio_kg,
                   $vacuna['precio'] + $desp['precio'], $x['costo_comida'] ?? 0, $op['id_corral'] ?? null, $id_lote, $verificado,
                   ($sexo === 'Macho' && mt_rand(0, 2) === 0) ? 1 : 0, $g['nombre'], $x['fase'] ?? null, $x['fecha_engorda'] ?? null,
                   $x['id_grupo'] ?? null, $x['origen_estado'] ?? null, $op['estado'] === 'engorda' ? fecha(0) : null]);

    // Vacuna y desparasitante de ingreso (como hace Registro)
    foreach ([$vacuna, $desp] as $m) {
        $pdo->prepare("INSERT INTO tratamientos (id_animal, id_medicamento, cantidad, costo, fecha) VALUES (?,?,1,?,?)")->execute([$id, $m['id_medicamento'], $m['precio'], $fecha_ingreso]);
        $pdo->prepare("UPDATE medicamentos SET stock = stock - 1 WHERE id_medicamento=?")->execute([$m['id_medicamento']]);
    }
    $pdo->prepare("UPDATE lotes SET total_animales = total_animales + 1, recibidos = recibidos + ?, pendientes = pendientes + ? WHERE id_lote=?")
        ->execute([$verificado, 1 - $verificado, $id_lote]);
    if (!empty($op['id_corral'])) $pdo->prepare("UPDATE corrales SET capacidad_actual = capacidad_actual + 1 WHERE id_corral=?")->execute([$op['id_corral']]);
    return $id;
}

$cuenta = ['llegada' => 0, 'venta_directa' => 0, 'curado' => 0, 'engorda' => 0, 'enfermeria' => 0];

// -----------------------------------------------------
// 4) LLEGADA (20): sin verificar, en 2 lotes pendientes (hoy y ayer)
// -----------------------------------------------------
for ($i = 0; $i < 20; $i++) {
    $sexo = $i % 2 ? 'Hembra' : 'Macho';
    crear_animal($sexo, ['estado' => 'venta_directa', 'verificado' => 0, 'peso' => azar(150, 380), 'dias' => $i < 12 ? 0 : 1,
                         'archivo' => $i < 12 ? 'llegada_hoy.csv' : 'Registro Individual', 'origen_lote' => $i < 12 ? 'Chihuahua' : 'Sin Origen']);
    $cuenta['llegada']++;
}

// -----------------------------------------------------
// 5) VENTA DIRECTA (25): 8 con 0-2 días (venta quedará pendiente), 9 con 3-9 días, 8 con 10-40 días (se pueden agrupar a engorda)
// -----------------------------------------------------
$corral_vd = [1, 2, 3, 4];
for ($i = 0; $i < 25; $i++) {
    $dias = $i < 8 ? mt_rand(0, 2) : ($i < 17 ? mt_rand(3, 9) : mt_rand(10, 40));
    crear_animal($i % 2 ? 'Hembra' : 'Macho', ['estado' => 'venta_directa', 'peso' => azar(180, 450), 'dias' => $dias, 'id_corral' => $corral_vd[$i % 4]]);
    $cuenta['venta_directa']++;
}

// -----------------------------------------------------
// 6) CURADOS (5): salieron de enfermería hace 1-5 días, en venta directa
// -----------------------------------------------------
for ($i = 0; $i < 5; $i++) {
    $id = crear_animal($i % 2 ? 'Hembra' : 'Macho', ['estado' => 'curado', 'peso' => azar(200, 400), 'dias' => mt_rand(15, 30), 'id_corral' => 2]);
    $enf = fecha(mt_rand(6, 12)); $cur = fecha(mt_rand(1, 5));
    $pdo->prepare("INSERT INTO historial_medico (id_animal, id_enfermedad, descripcion, fecha, estado, fecha_curado) VALUES (?,?,?,?, 'curado', ?)")
        ->execute([$id, $enfermedades[array_rand($enfermedades)], 'Caso de prueba (curado)', $enf, $cur]);
    $pdo->prepare("INSERT INTO tratamientos (id_animal, id_medicamento, cantidad, costo, fecha) VALUES (?,?,1,?,?)")->execute([$id, $antib['id_medicamento'], $antib['precio'], $enf]);
    $pdo->prepare("UPDATE medicamentos SET stock = stock - 1 WHERE id_medicamento=?")->execute([$antib['id_medicamento']]);
    $pdo->prepare("UPDATE animales SET costo_medicina = costo_medicina + ? WHERE id_unico=?")->execute([$antib['precio'], $id]);
    $cuenta['curado']++;
}

// -----------------------------------------------------
// 7) ENGORDA (35) repartidos por sexo y fase.
//    Prueba de la regla del promedio: en "inicio machos" hay animales de más de 300 kg,
//    pero el grupo sigue en inicio porque su PROMEDIO es menor a 300.
//    "desarrollo machos" tiene promedio cercano a 400: con pocos días simulados pasa a final.
// -----------------------------------------------------
$plan_engorda = [
    ['Macho',  'inicio',     8, [[260, 299], [300, 315]]],  // incluye algunos > 300 kg
    ['Hembra', 'inicio',     7, [[200, 295]]],
    ['Macho',  'desarrollo', 6, [[385, 405]]],              // promedio ~395 kg (cerca de 400)
    ['Hembra', 'desarrollo', 5, [[305, 390]]],
    ['Macho',  'engorda',    5, [[410, 520]]],
    ['Hembra', 'engorda',    4, [[400, 470]]],
];
$ganancia = ['inicio' => 0.8, 'desarrollo' => 1.2, 'engorda' => 1.5];
foreach ($plan_engorda as [$sexo, $fase, $n, $rangos]) {
    for ($i = 0; $i < $n; $i++) {
        $r = $rangos[($i < 2 && count($rangos) > 1) ? 1 : 0];
        $peso = azar($r[0], $r[1]);
        $dias_engorda = mt_rand(10, 40);
        $dias = $dias_engorda + mt_rand(10, 20);
        crear_animal($sexo, ['estado' => 'engorda', 'peso' => $peso, 'peso_llegada' => max(120, round($peso - $dias_engorda * $ganancia[$fase] - mt_rand(5, 20), 1)),
            'dias' => $dias, 'id_corral' => $corral_grupo[$sexo][$fase],
            'extra' => ['fase' => $fase, 'id_grupo' => $grupo[$sexo][$fase], 'fecha_engorda' => fecha($dias_engorda),
                        'costo_comida' => round($dias_engorda * $peso * 0.025 * 7.5, 2)]]);
        $cuenta['engorda']++;
    }
}

// -----------------------------------------------------
// 8) ENFERMERÍA (15): 10 vienen de venta directa y 5 de engorda (regresan a su grupo al darlos de alta)
// -----------------------------------------------------
for ($i = 0; $i < 15; $i++) {
    $sexo = $i % 2 ? 'Hembra' : 'Macho';
    $de_engorda = $i >= 10;
    $peso = $de_engorda ? azar(220, 290) : azar(150, 380);
    $extra = $de_engorda ? ['origen_estado' => 'engorda', 'fase' => 'inicio', 'id_grupo' => $grupo[$sexo]['inicio'], 'fecha_engorda' => fecha(15)]
                         : ['origen_estado' => 'venta_directa'];
    $id = crear_animal($sexo, ['estado' => 'enfermeria', 'peso' => $peso, 'dias' => mt_rand(3, 30), 'extra' => $extra]);
    $pdo->prepare("INSERT INTO historial_medico (id_animal, id_enfermedad, descripcion, fecha, estado) VALUES (?,?,?,?, 'enfermo')")
        ->execute([$id, $enfermedades[array_rand($enfermedades)], 'Caso de prueba: revisar y tratar', fecha(mt_rand(0, 3))]);
    $cuenta['enfermeria']++;
}

// -----------------------------------------------------
// 9) Recalcular ocupación de corrales y promedio de ingreso de cada grupo
// -----------------------------------------------------
$pdo->exec("UPDATE corrales c SET capacidad_actual = (SELECT COUNT(*) FROM animales a WHERE a.id_corral = c.id_corral AND a.estado NOT IN ('vendido','enfermeria'))");
$pdo->exec("UPDATE grupos_engorda g SET peso_promedio_ingreso = COALESCE((SELECT ROUND(AVG(a.peso),2) FROM animales a WHERE a.id_grupo = g.id_grupo AND a.estado='engorda'), 0)");
$pdo->exec("INSERT INTO bitacora (usuario, accion, detalle) VALUES ('sistema', 'Datos de Prueba', 'Se reacomodó la engorda por sexo/fase y se agregaron 100 animales de prueba.')");

$pdo->commit();
echo "Animales agregados: " . array_sum($cuenta) . "\n";
foreach ($cuenta as $k => $v) echo "  $k: $v\n";
