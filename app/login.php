<?php
session_start();
require_once 'config/database.php';

$modulo = $_GET['modulo'] ?? $_POST['modulo'] ?? '';
$modulos_validos = ['registro','veterinario','venta','almacen','dietas','administracion','engorda'];

if (!in_array($modulo, $modulos_validos)) {
    header('Location: index.php');
    exit;
}

// Si ya es admin logueado, dejar pasar sin pedir contraseña
if (isset($_SESSION['usuario']) && es_admin()) {
    $destinos = [
        'registro'       => 'modulos/registro.php',
        'veterinario'    => 'modulos/veterinario.php',
        'venta'          => 'modulos/venta.php',
        'almacen'        => 'modulos/almacen.php',
        'dietas'         => 'modulos/dietas.php',
        'administracion' => 'modulos/admin_ventas.php',
        'engorda'        => 'modulos/engorda.php',
    ];
    header('Location: ' . $destinos[$modulo]);
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = $_POST['usuario'] ?? '';
    $password = $_POST['password'] ?? '';
    $modulo = $_POST['modulo'] ?? '';

    if (!in_array($modulo, $modulos_validos)) {
        header('Location: index.php');
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE usuario=?");
    $stmt->execute([$usuario]);
    $user = $stmt->fetch();
    if ($user && !verificar_password($password, $user['password'])) {
        $user = false;
    }

    if ($user && ($user['modulo'] === $modulo || $user['modulo'] === 'admin' || $user['modulo'] === 'administracion')) {
        actualizar_hash_si_necesario($pdo, $user['id_usuario'], $password, $user['password']);
        session_regenerate_id(true);
        $_SESSION['usuario']  = $user['usuario'];
        $_SESSION['modulo']   = $user['modulo'];
        $_SESSION['nombre']   = $user['nombre'];
        $_SESSION['es_admin'] = ($user['modulo'] === 'admin' || $user['modulo'] === 'administracion');
        if ($_SESSION['modulo'] === 'admin') $_SESSION['modulo'] = 'administracion';

        $destinos = [
            'registro'       => 'modulos/registro.php',
            'veterinario'    => 'modulos/veterinario.php',
            'venta'          => 'modulos/venta.php',
            'almacen'        => 'modulos/almacen.php',
            'dietas'         => 'modulos/dietas.php',
            'administracion' => 'modulos/admin_ventas.php',
            'engorda'        => 'modulos/engorda.php',
        ];
        header('Location: ' . $destinos[$modulo]);
        exit;
    } else {
        $error = 'Credenciales invalidas para este modulo.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Login - <?= htmlspecialchars($modulo) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div style="display:flex; justify-content:center; align-items:center; height:100vh; background:#f4f6f8;">
        <form method="POST" style="background:white; padding:40px; border-radius:12px; box-shadow:0 4px 20px rgba(0,0,0,0.1); width:350px;">
            <h2 style="text-align:center; color:#2e7d32;">Acceso: <?= htmlspecialchars(ucfirst($modulo)) ?></h2>
            <?php if ($error): ?><p style="color:red; text-align:center;"><?= e($error) ?></p><?php endif; ?>
            <input type="hidden" name="modulo" value="<?= htmlspecialchars($modulo) ?>">
            <label style="display:block; margin:10px 0;">Usuario:
                <input type="text" name="usuario" required style="width:100%; padding:8px;">
            </label>
            <label style="display:block; margin:10px 0;">Contrasena:
                <input type="password" name="password" required style="width:100%; padding:8px;">
            </label>
            <button type="submit" style="width:100%; padding:12px; background:#2e7d32; color:white; border:none; border-radius:6px;">Entrar</button>
            <p style="text-align:center; margin-top:15px;"><a href="index.php">Volver al menu</a></p>
        </form>
    </div>
</body>
</html>