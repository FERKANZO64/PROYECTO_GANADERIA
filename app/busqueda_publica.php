<?php
session_start();
require_once 'config/database.php';

$es_admin = $_SESSION['es_admin'] ?? false;
$errores = [];
$exito = '';

// Cambiar a admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_admin'])) {
    $pass = $_POST['admin_password'] ?? '';
    if (password_admin_valida($pdo, $pass)) {
        $_SESSION['es_admin'] = true;
        // Solo si entra como invitado toma la identidad del admin; si ya hay sesión se conserva el usuario real
        if (!isset($_SESSION['usuario'])) {
            session_regenerate_id(true);
            $_SESSION['usuario'] = 'admin';
            $_SESSION['nombre'] = 'Administrador';
            $_SESSION['modulo'] = 'administracion';
        }
        $es_admin = true;
        $exito = "Modo admin activado.";
    } else {
        $errores[] = "Contrasena incorrecta.";
    }
}

// Volver a miembro
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['volver_miembro']) && !es_admin_real()) {
    if (!es_admin_real()) {
        $_SESSION['es_admin'] = false;
        $es_admin = false;
    }
    $exito = "Modo miembro activado.";
}

$seccion = $_GET['seccion'] ?? 'animales';
// La información de dueños/compradores es solo para el admin
if ($seccion === 'duenos' && !$es_admin) $seccion = 'animales';

// --- LÓGICA PARA ANIMALES ---
$busqueda = $_GET['buscar'] ?? '';
$filtro_estado = $_GET['estado'] ?? 'todos';
$filtro_ganadero = $_GET['ganadero'] ?? '';
$filtro_operacion = $_GET['operacion'] ?? 'todos';
$animales = [];

if ($seccion === 'animales') {
    $sql = "SELECT a.*, g.nombre AS ganadero, g.region, v.id_venta 
            FROM animales a 
            LEFT JOIN ganaderos g ON a.id_ganadero = g.id_ganadero 
            LEFT JOIN venta_detalle vd ON a.id_unico = vd.id_animal
            LEFT JOIN ventas v ON vd.id_venta = v.id_venta
            WHERE 1=1";
    $params = [];
    if (!empty($busqueda)) { $sql .= " AND a.id_unico LIKE ?"; $params[] = "%$busqueda%"; }
    if ($filtro_estado !== 'todos') { $sql .= " AND a.estado = ?"; $params[] = $filtro_estado; }
    if (!empty($filtro_ganadero)) { $sql .= " AND a.id_ganadero = ?"; $params[] = $filtro_ganadero; }
    if ($filtro_operacion === 'vendidos') { $sql .= " AND a.estado = 'vendido'"; }
    $sql .= " ORDER BY a.id_unico ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $animales = $stmt->fetchAll();
}

// --- LÓGICA PARA DUEÑOS (COMPRADORES) ---
$filtro_dueno = $_GET['dueno_filtro'] ?? 'todos';
$duenos_lista = [];

if ($seccion === 'duenos') {
    // Traemos a los compradores y calculamos sus compras
    $sql = "SELECT c.id_comprador, c.nombre, c.telefono, c.direccion,
                   COUNT(DISTINCT v.id_venta) AS total_tickets,
                   SUM(v.total_venta) AS total_dinero,
                   COUNT(vd.id_detalle) AS total_animales,
                   SUM(CASE WHEN v.descuento > 0 THEN 1 ELSE 0 END) AS tickets_con_descuento
            FROM compradores c
            JOIN ventas v ON c.id_comprador = v.id_comprador_cliente
            LEFT JOIN venta_detalle vd ON v.id_venta = vd.id_venta
            WHERE v.validada = 1
            GROUP BY c.id_comprador";
    
    if ($filtro_dueno === 'con_descuento') {
        $sql .= " HAVING tickets_con_descuento > 0";
    } else if ($filtro_dueno === 'sin_descuento') {
        $sql .= " HAVING tickets_con_descuento = 0";
    }
    
    if ($filtro_dueno === 'con_descuento') {
        // Ordenar por porcentaje de compras con descuento (de mayor a menor)
        $sql .= " ORDER BY (tickets_con_descuento / total_tickets) DESC";
    } else {
        // Por defecto, ordenar por cantidad de animales (de mayor a menor)
        $sql .= " ORDER BY total_animales DESC";
    }

    $duenos_lista = $pdo->query($sql)->fetchAll();
}

$ganaderos_select = $pdo->query("SELECT id_ganadero, nombre FROM ganaderos ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Buscador General - Ganadería El Rosario</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f4f6f8; padding: 20px; font-family: 'Segoe UI', sans-serif; overflow-y: auto !important; height: auto !important; }
        .header-links a, .header-links button { color: white; text-decoration: none; margin-left: 10px; padding: 6px 12px; border-radius: 4px; background: transparent; border: 1px solid white; font-size: 0.9em; cursor: pointer; }
        .header-links a:hover, .header-links button:hover { background: rgba(255,255,255,0.2); }
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; max-width: 1200px; margin: 0 auto 20px auto; }
        .tab { padding: 10px 20px; background: white; border-radius: 6px; text-decoration: none; color: #333; font-weight: bold; border: 2px solid #ddd; cursor: pointer; }
        .tab.active { background: #2e7d32; color: white; border-color: #2e7d32; }
        .buscador-box { max-width: 1200px; margin: 0 auto 20px auto; background: white; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .buscador-grid { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr auto; gap: 10px; align-items: end; }
        .buscador-box label { font-size: 0.85em; font-weight: bold; color: #333; display: block; margin-bottom: 5px; }
        .buscador-box input, .buscador-box select { padding: 10px; font-size: 0.95em; border: 2px solid #ddd; border-radius: 6px; width: 100%; box-sizing: border-box; }
        .buscador-box button { padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 6px; font-size: 1em; cursor: pointer; height: 42px; }
        .tabla-contenedor { max-width: 1200px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1); max-height: 70vh; overflow-y: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 15px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; position: sticky; top: 0; }
        tr:hover { background: #f9f9f9; }
        .btn-mini { padding: 5px 10px; font-size: 0.85em; background: #1976d2; color: white; border: none; border-radius: 4px; text-decoration: none; }
        .modal-pass { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal-pass.abierto { display: flex; }
        .modal-pass form { background: white; padding: 30px; border-radius: 10px; text-align:center; }
    </style>
    <script>
        function mostrarModalPass() { document.getElementById('modal-pass').classList.add('abierto'); }
        function cerrarModalPass() { document.getElementById('modal-pass').classList.remove('abierto'); }
        <?php if ($es_admin): ?>
        window.addEventListener('DOMContentLoaded', cerrarModalPass);
        <?php endif; ?>
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Buscador General</h1>
        <div class="header-links">
            <span style="color:white; margin-right:10px;"><?= e($_SESSION['usuario'] ?? 'Invitado') ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <?php if ($es_admin): ?>
                <a href="login.php?modulo=registro" style="color:white;">Registro</a>
                <a href="login.php?modulo=veterinario" style="color:white;">Veterinario</a>
                <a href="login.php?modulo=venta" style="color:white;">Venta</a>
                <a href="login.php?modulo=engorda" style="color:white;">Engorda</a>
                <a href="login.php?modulo=almacen" style="color:white;">Almacen</a>
                <a href="login.php?modulo=dietas" style="color:white;">Dietas</a>
                <a href="modulos/admin_ventas.php" style="color:white;">Administracion</a>
                <form method="POST" style="display:inline;"><button type="submit" name="volver_miembro" value="1">Volver a Miembro</button></form>
            <?php else: ?>
                <a href="index.php">Volver al Menú</a>
                <button onclick="mostrarModalPass()">Cambiar a Admin</button>
            <?php endif; ?>
        </div>
    </header>

    <div class="modal-pass" id="modal-pass">
        <form method="POST">
            <h3>Contrasena Admin</h3>
            <input type="password" name="admin_password" required style="width:100%; padding:10px; margin:10px 0;">
            <button type="submit" name="cambiar_admin" value="1" style="background:#2e7d32; color:white; padding:10px 20px; border:none; border-radius:4px; cursor:pointer;">Activar</button>
            <button type="button" onclick="cerrarModalPass()" style="background:#666; color:white; padding:10px 20px; border:none; border-radius:4px; cursor:pointer; margin-left:10px;">Cancelar</button>
        </form>
    </div>

    <main style="max-width: 1200px; margin: 0 auto;">
        <?php foreach ($errores as $e): ?><p style="color:red; padding:10px; background:#ffebee;"><?= e($e) ?></p><?php endforeach; ?>
        <?php if ($exito): ?><p style="color:green; padding:10px; background:#e8f5e9;"><?= e($exito) ?></p><?php endif; ?>

        <div class="tabs">
            <a href="?seccion=animales" class="tab <?= e($seccion === 'animales' ? 'active' : '') ?>">Buscar Animales</a>
            <?php if ($es_admin): ?>
                <a href="busqueda_duenos.php" class="tab" style="background:#1976d2; color:white; border-color:#1976d2;">Búsqueda Avanzada de Dueños (Admin)</a>
            <?php endif; ?>
        </div>

        <?php if ($seccion === 'animales'): ?>
            <div class="buscador-box">
                <form method="GET">
                    <input type="hidden" name="seccion" value="animales">
                    <div class="buscador-grid">
                        <div><label>ID del Animal</label><input type="text" name="buscar" value="<?= htmlspecialchars($busqueda) ?>"></div>
                        <div><label>Ubicación / Estado</label>
                            <select name="estado">
                                <option value="todos">Cualquier ubicación</option>
                                <option value="venta_directa" <?= e($filtro_estado === 'venta_directa' ? 'selected' : '') ?>>Venta Directa</option>
                                <option value="engorda" <?= e($filtro_estado === 'engorda' ? 'selected' : '') ?>>En Engorda</option>
                                <option value="enfermeria" <?= e($filtro_estado === 'enfermeria' ? 'selected' : '') ?>>En Enfermería</option>
                                <option value="vendido" <?= e($filtro_estado === 'vendido' ? 'selected' : '') ?>>Vendidos</option>
                            </select>
                        </div>
                        <div><label>Dueño / Ganadero</label>
                            <select name="ganadero">
                                <option value="">Todos</option>
                                <?php foreach ($ganaderos_select as $g): ?>
                                    <option value="<?= e($g['id_ganadero']) ?>" <?= e($filtro_ganadero == $g['id_ganadero'] ? 'selected' : '') ?>><?= e($g['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div><label>Operación</label>
                            <select name="operacion">
                                <option value="todos">Comprados y Vendidos</option>
                                <option value="vendidos" <?= e($filtro_operacion === 'vendidos' ? 'selected' : '') ?>>Solo Vendidos</option>
                            </select>
                        </div>
                        <div><button type="submit">Buscar</button></div>
                    </div>
                </form>
            </div>

            <div class="tabla-contenedor">
                <table>
                    <tr><th>ID</th><th>Tipo</th><th>Sexo</th><th>Peso</th><th>Estado</th><th>Ubicación</th><th>Ganadero</th><th>Historial</th></tr>
                    <?php if (empty($animales)): ?><tr><td colspan="8" style="text-align:center;">No hay animales.</td></tr><?php else: foreach ($animales as $r): ?>
                        <tr>
                            <td><strong><?= e($r['id_unico']) ?></strong></td>
                            <td><?= e($r['tipo']) ?></td>
                            <td><?= e($r['sexo']) ?></td>
                            <td><?= e($r['peso']) ?> kg</td>
                            <td><?= e(strtoupper($r['estado'])) ?></td>
                            <td><?= e($r['estado'] === 'vendido' ? 'Vendido (Ticket #' . $r['id_venta'] . ')' : $r['estado']) ?></td>
                            <td><?= e($r['ganadero'] ?? 'N/A') ?></td>
                            <td><?php if ($es_admin): ?><a href="modulos/historial_animal.php?id=<?= e($r['id_unico']) ?>" target="_blank" class="btn-mini">Ver Historial</a><?php else: ?>Solo Admin<?php endif; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </table>
            </div>

        <?php elseif ($seccion === 'duenos'): ?>
            <div class="buscador-box">
                <form method="GET">
                    <input type="hidden" name="seccion" value="duenos">
                    <div class="buscador-grid" style="grid-template-columns: 1fr auto;">
                        <div><label>Filtro de Compras</label>
                            <select name="dueno_filtro">
                                <option value="todos">Todos los dueños (Ordenados por cantidad)</option>
                                <option value="con_descuento" <?= e($filtro_dueno === 'con_descuento' ? 'selected' : '') ?>>Solo Dueños que han pedido Descuento</option>
                                <option value="sin_descuento" <?= e($filtro_dueno === 'sin_descuento' ? 'selected' : '') ?>>Solo Dueños que NO piden Descuento</option>
                            </select>
                        </div>
                        <div><button type="submit">Filtrar</button></div>
                    </div>
                </form>
            </div>

            <div class="tabla-contenedor">
                <table>
                    <tr><th>ID Dueño</th><th>Nombre</th><th>Teléfono</th><th>Total Compras (Tickets)</th><th>Total Animales</th><th>Dinero Total</th><th>Acción</th></tr>
                    <?php if (empty($duenos_lista)): ?><tr><td colspan="7" style="text-align:center;">No hay dueños con esas características.</td></tr><?php else: foreach ($duenos_lista as $d): ?>
                        <tr>
                            <td><?= e($d['id_comprador']) ?></td>
                            <td><strong><?= e($d['nombre']) ?></strong></td>
                            <td><?= e($d['telefono'] ?? 'N/A') ?></td>
                            <td><?= e($d['total_tickets']) ?></td>
                            <td><?= e($d['total_animales']) ?></td>
                            <td>$<?= e(number_format($d['total_dinero'], 2)) ?></td>
                            <td><a href="historial_dueno.php?id=<?= e($d['id_comprador']) ?>&filtro=<?= e($filtro_dueno) ?>" target="_blank" class="btn-mini">Ver Historial de Compras</a></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>