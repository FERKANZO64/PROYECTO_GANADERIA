<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header('Location: ../login.php');
    exit;
}
require_once '../config/database.php';

$es_admin = $_SESSION['es_admin'] || $_SESSION['modulo'] === 'administracion' || $_SESSION['modulo'] === 'admin';
$modo = $_GET['modo'] ?? 'animal';
$busqueda = $_GET['buscar'] ?? '';
$resultados = [];

if (!empty($busqueda)) {
    if ($modo === 'animal') {
        // Buscar por ID de animal
        $stmt = $pdo->prepare("SELECT a.*, g.nombre AS ganadero, g.region 
                               FROM animales a 
                               LEFT JOIN ganaderos g ON a.id_ganadero = g.id_ganadero 
                               WHERE a.id_unico LIKE ?");
        $stmt->execute(["%$busqueda%"]);
        $resultados = $stmt->fetchAll();
    } else if ($modo === 'dueno') {
        // Buscar por nombre de ganadero
        $stmt = $pdo->prepare("SELECT * FROM ganaderos WHERE nombre LIKE ?");
        $stmt->execute(["%$busqueda%"]);
        $ganaderos = $stmt->fetchAll();
        foreach ($ganaderos as $g) {
            $stmt2 = $pdo->prepare("SELECT a.*, g.nombre AS ganadero FROM animales a 
                                    LEFT JOIN ganaderos g ON a.id_ganadero = g.id_ganadero 
                                    WHERE a.id_ganadero=? ORDER BY a.fecha_ingreso DESC");
            $stmt2->execute([$g['id_ganadero']]);
            $resultados[$g['nombre']] = $stmt2->fetchAll();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Buscar</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        .buscador { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .buscador input, .buscador select { padding: 10px; font-size: 1em; margin-right: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn-mini { padding: 8px 16px; font-size: 0.9em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .card { background: white; padding: 15px; border-radius: 8px; margin-bottom: 15px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        .ganadero-titulo { background: #1976d2; color: white; padding: 10px; border-radius: 6px; margin: 15px 0 10px 0; font-weight: bold; }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Buscar</h1>
        <div>
            <span style="color:white;"><?= e($_SESSION['nombre']) ?> <?= e($es_admin ? '(Admin)' : '') ?></span>
            <a href="../logout.php" style="color:white; margin-left:15px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">

        <div class="buscador">
            <form method="GET">
                <label>Buscar por:
                    <select name="modo">
                        <option value="animal" <?= e($modo === 'animal' ? 'selected' : '') ?>>ID del Animal</option>
                        <option value="dueno" <?= e($modo === 'dueno' ? 'selected' : '') ?>>Nombre del Dueño/Ganadero</option>
                    </select>
                </label>
                <input type="text" name="buscar" placeholder="Escribe para buscar..." value="<?= htmlspecialchars($busqueda) ?>" style="width: 400px;">
                <button type="submit" class="btn-mini">Buscar</button>
            </form>
        </div>

        <?php if (!empty($busqueda)): ?>
            <h3>Resultados para "<?= htmlspecialchars($busqueda) ?>"</h3>

            <?php if ($modo === 'animal'): ?>
                <?php if (empty($resultados)): ?>
                    <p>No se encontraron animales con ese ID.</p>
                <?php else: ?>
                    <table>
                        <tr>
                            <th>ID</th><th>Tipo</th><th>Sexo</th><th>Peso</th><th>Estado</th>
                            <th>Ubicacion</th><th>Ganadero</th><th>Fecha ingreso</th><th>Historial</th>
                        </tr>
                        <?php foreach ($resultados as $r): ?>
                            <tr>
                                <td><?= e($r['id_unico']) ?></td>
                                <td><?= e($r['tipo']) ?></td>
                                <td><?= e($r['sexo']) ?></td>
                                <td><?= e($r['peso']) ?> kg</td>
                                <td><?= e($r['estado']) ?></td>
                                <td>
                                    <?php if ($r['estado'] === 'engorda'): ?>
                                        Engorda - Fase <?= e($r['fase_engorda']) ?> (Corral <?= e($r['id_corral']) ?>)
                                    <?php elseif ($r['estado'] === 'enfermeria'): ?>
                                        Enfermeria
                                    <?php elseif ($r['estado'] === 'venta_directa'): ?>
                                        Venta Directa (Corral <?= e($r['id_corral']) ?>)
                                    <?php elseif ($r['estado'] === 'vendido'): ?>
                                        Vendido
                                    <?php elseif ($r['estado'] === 'curado'): ?>
                                        Curado (esperando salida)
                                    <?php else: ?>
                                        <?= e($r['estado']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($r['ganadero'] ?? 'N/A') ?></td>
                                <td><?= e($r['fecha_ingreso']) ?></td>
                                <td>
                                    <?php if (isset($_SESSION['es_admin']) && $_SESSION['es_admin']): ?>
                                        <a href="historial_animal.php?id=<?= e($r['id_unico']) ?>" target="_blank" class="btn-mini" style="background:#1976d2; padding:4px 8px; text-decoration:none; color:white; border-radius:4px;">Ver</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>

            <?php elseif ($modo === 'dueno'): ?>
                <?php if (empty($resultados)): ?>
                    <p>No se encontraron ganaderos con ese nombre.</p>
                <?php else: ?>
                    <?php foreach ($resultados as $ganadero => $animales): ?>
                        <div class="ganadero-titulo"><?= e($ganadero) ?> (<?= count($animales) ?> animales)</div>
                        <?php if (empty($animales)): ?>
                            <p>Este ganadero no tiene animales registrados.</p>
                        <?php else: ?>
                            <table>
                                <tr><th>ID</th><th>Tipo</th><th>Peso</th><th>Estado</th><th>Fecha ingreso</th></tr>
                                <?php foreach ($animales as $a): ?>
                                    <tr>
                                        <td><?= e($a['id_unico']) ?></td>
                                        <td><?= e($a['tipo']) ?></td>
                                        <td><?= e($a['peso']) ?> kg</td>
                                        <td><?= e($a['estado']) ?></td>
                                        <td><?= e($a['fecha_ingreso']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>

    </main>
</body>
</html>