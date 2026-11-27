<?php
session_start();
require_once '../config/database.php';
requiere_admin();

// Solo mostrar las últimas 500 entradas para no saturar
$bitacora = $pdo->query("SELECT * FROM bitacora ORDER BY id_bitacora DESC LIMIT 500")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Bitacora</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Bitacora</h1>
        <div class="header-links">
            <a href="admin_ventas.php" style="color:white; margin-left:10px;">Ventas</a>
            <a href="admin_gastos.php" style="color:white; margin-left:10px;">Gastos</a>
            <a href="admin_ganancias.php" style="color:white; margin-left:10px;">Ganancias</a>
            <a href="admin_alertas.php" style="color:white; margin-left:10px;">Alertas</a>
            <a href="admin_informacion.php" style="color:white; margin-left:10px;">Información</a>
            <a href="admin_cargar.php" style="color:white; margin-left:10px;">Cargar Animales</a>
            <a href="admin_usuarios.php" style="color:white; margin-left:10px;">Usuarios</a>
            <a href="admin_bitacora.php" style="color:white; margin-left:10px; font-weight:bold; text-decoration:underline;">Bitacora</a>
            <a href="../busqueda_publica.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">
        <h3>Registro de Acciones (Ultimas 500)</h3>
        <?php if (empty($bitacora)): ?>
            <p>No hay registros en la bitacora.</p>
        <?php else: ?>
            <table>
                <tr><th>#</th><th>Usuario</th><th>Acción</th><th>Detalle</th><th>Fecha</th></tr>
                <?php foreach ($bitacora as $b): ?>
                    <tr>
                        <td><?= e($b['id_bitacora']) ?></td>
                        <td><?= e($b['usuario']) ?></td>
                        <td><strong><?= e($b['accion']) ?></strong></td>
                        <td><?= e($b['detalle']) ?></td>
                        <td><?= e($b['fecha']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>