<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$errores = [];
$exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_usuario'])) {
    $usuario = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';
    $nombre = trim($_POST['nombre'] ?? '');
    $modulo = $_POST['modulo'] ?? '';
    $modulos_validos = ['registro','veterinario','venta','engorda','almacen','dietas','administracion'];

    $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE usuario=?");
    $stmt->execute([$usuario]);
    if ($usuario === '' || $password === '' || $nombre === '' || !in_array($modulo, $modulos_validos, true)) {
        $errores[] = "Todos los campos son obligatorios y el módulo debe ser válido.";
    } else if ($stmt->fetch()) {
        $errores[] = "El usuario '$usuario' ya existe.";
    } else {
        $pdo->prepare("INSERT INTO usuarios (usuario, password, modulo, nombre) VALUES (?,?,?,?)")
            ->execute([$usuario, password_hash($password, PASSWORD_DEFAULT), $modulo, $nombre]);

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Crear usuario', "Creo a $usuario con modulo $modulo"]);

        $exito = "Usuario '$usuario' creado correctamente.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Usuario</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { background: #f4f6f8; padding: 40px; font-family: 'Segoe UI', sans-serif; }
        .card { background: white; padding: 30px; border-radius: 12px; max-width: 500px; margin: 0 auto; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
        label { display: block; margin: 12px 0; font-weight: bold; }
        input, select { width: 100%; padding: 10px; font-size: 1em; border: 1px solid #ccc; border-radius: 6px; margin-top: 5px; }
        .btn { padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 1em; margin-top: 15px; }
        .alert-success { background: #e8f5e9; color: #2e7d32; padding: 12px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #2e7d32; }
        .alert-error { background: #ffebee; color: #c62828; padding: 12px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #c62828; }
    </style>
</head>
<body>
    <div class="card">
        <h2 style="color:#2e7d32; margin:0 0 20px 0;">Crear Nuevo Usuario</h2>

        <?php foreach ($errores as $e): ?>
            <div class="alert-error"><?= e($e) ?></div>
        <?php endforeach; ?>
        <?php if ($exito): ?>
            <div class="alert-success"><?= e($exito) ?></div>
        <?php endif; ?>

        <form method="POST">
            <label>Nombre de usuario:
                <input type="text" name="usuario" required>
            </label>
            <label>Contrasena:
                <input type="text" name="password" required>
            </label>
            <label>Nombre completo:
                <input type="text" name="nombre" required>
            </label>
            <label>Modulo (rol):
                <select name="modulo">
                    <option value="registro">Registro</option>
                    <option value="veterinario">Veterinario</option>
                    <option value="venta">Venta</option>
                    <option value="engorda">Engorda</option>
                    <option value="almacen">Almacen</option>
                    <option value="dietas">Dietas</option>
                    <option value="administracion">Administracion</option>
                </select>
            </label>
            <button type="submit" name="crear_usuario" value="1" class="btn">Crear Usuario</button>
        </form>

        <p style="text-align:center; margin-top:20px;">
            <a href="javascript:window.close()">Cerrar esta ventana</a>
        </p>
    </div>
</body>
</html>