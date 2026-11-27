<?php
session_start();
require_once '../config/database.php';
requiere_admin();

// Rangos EXCLUYENTES (sin traslape)
$rangos = [
    'Inicio (menos de 300 kg)' => [0, 299.99],
    'Desarrollo (300-399 kg)' => [300, 399.99],
    'Engorda (400+ kg)'       => [400, 99999]
];
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Clasificación</title><link rel="stylesheet" href="../assets/css/style.css"></head>
<body>
    <header class="main-header"><h1>Clasificación</h1><a href="admin_ventas.php" style="color:white;">← Volver</a></header>
    <main style="padding:20px;">
        <h3>Animales por rango de peso (rangos excluyentes)</h3>
        <?php foreach ($rangos as $nombre => $r): 
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM animales WHERE peso BETWEEN ? AND ? AND estado IN ('venta_directa','engorda','curado')");
            $stmt->execute($r);
            $total = $stmt->fetch()['total'];
        ?>
            <p><strong><?= e($nombre) ?>:</strong> <?= e($total) ?> animales</p>
        <?php endforeach; ?>
    </main>
</body>
</html>