<?php
session_start();
require_once '../config/database.php';
requiere_admin();

$errores = [];
$exito = '';
$modulos_validos = ['registro','veterinario','venta','engorda','almacen','dietas','administracion'];

// Editar usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_usuario'])) {
    $id = intval($_POST['id_usuario']);
    $usuario = trim($_POST['usuario_edit'] ?? '');
    $password = $_POST['password_edit'] ?? '';
    $nombre = trim($_POST['nombre_edit'] ?? '');
    $modulo = $_POST['modulo_edit'] ?? '';

    $stmt = $pdo->prepare("SELECT usuario FROM usuarios WHERE id_usuario=?");
    $stmt->execute([$id]);
    $actual = $stmt->fetch();
    $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE usuario=? AND id_usuario<>?");
    $stmt->execute([$usuario, $id]);

    if (!$actual) {
        $errores[] = "El usuario no existe.";
    } else if ($usuario === '' || $nombre === '' || !in_array($modulo, $modulos_validos, true)) {
        $errores[] = "Datos inválidos: usuario, nombre y módulo son obligatorios.";
    } else if ($stmt->fetch()) {
        $errores[] = "Ya existe otro usuario con el nombre '$usuario'.";
    } else if ($actual['usuario'] === 'admin' && ($usuario !== 'admin' || $modulo !== 'administracion')) {
        $errores[] = "Al admin principal solo se le puede cambiar el nombre completo y la contraseña.";
    } else {
        if (!empty($password)) {
            $pdo->prepare("UPDATE usuarios SET usuario=?, password=?, nombre=?, modulo=? WHERE id_usuario=?")
                ->execute([$usuario, password_hash($password, PASSWORD_DEFAULT), $nombre, $modulo, $id]);
        } else {
            $pdo->prepare("UPDATE usuarios SET usuario=?, nombre=?, modulo=? WHERE id_usuario=?")
                ->execute([$usuario, $nombre, $modulo, $id]);
        }

        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Editar usuario', "Edito a $usuario, modulo: $modulo"]);

        $exito = "Usuario actualizado.";
    }
}

// Eliminar usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_usuario'])) {
    $id = intval($_POST['id_usuario']);
    $stmt = $pdo->prepare("SELECT usuario FROM usuarios WHERE id_usuario=?");
    $stmt->execute([$id]);
    $u = $stmt->fetch();

    if ($u && $u['usuario'] === 'admin') {
        $errores[] = "No puedes eliminar al admin principal.";
    } else if ($u && $u['usuario'] === $_SESSION['usuario']) {
        $errores[] = "No puedes eliminar tu propio usuario mientras tienes la sesión abierta.";
    } else {
        $pdo->prepare("DELETE FROM usuarios WHERE id_usuario=?")->execute([$id]);
        $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
            ->execute([$_SESSION['usuario'], 'Eliminar usuario', "Elimino a " . ($u['usuario'] ?? 'ID ' . $id)]);
        $exito = "Usuario eliminado.";
    }
}

$usuarios = $pdo->query("SELECT * FROM usuarios ORDER BY id_usuario")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administracion - Usuarios</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { overflow-y: auto !important; height: auto !important; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 0.9em; }
        th { background: #2e7d32; color: white; }
        .btn-mini { padding: 6px 12px; font-size: 0.85em; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .btn-danger { background: #c62828; }
        .btn-azul { background: #1976d2; }
        .modal { display: none; position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:1000; }
        .modal.abierto { display: flex; }
        .modal form { background: white; padding: 30px; border-radius: 10px; max-width: 500px; width: 90%; }
    </style>
    <script>
        function editarUsuario(id, usuario, nombre, modulo) {
            document.getElementById('edit-id').value = id;
            document.getElementById('edit-usuario').value = usuario;
            document.getElementById('edit-nombre').value = nombre;
            document.getElementById('edit-modulo').value = modulo;
            document.getElementById('modal-editar').classList.add('abierto');
        }
        function cerrarModalEditar() { document.getElementById('modal-editar').classList.remove('abierto'); }
    </script>
</head>
<body>
    <header class="main-header">
        <h1>Administracion - Usuarios</h1>
        <div class="header-links">
            <a href="admin_ventas.php" style="color:white; margin-left:10px;">Ventas</a>
            <a href="admin_gastos.php" style="color:white; margin-left:10px;">Gastos</a>
            <a href="admin_ganancias.php" style="color:white; margin-left:10px;">Ganancias</a>
            <a href="admin_cargar.php" style="color:white; margin-left:10px;">Cargar Animales</a>
            <a href="admin_usuarios.php" style="color:white; margin-left:10px;">Usuarios</a>
            <a href="admin_bitacora.php" style="color:white; margin-left:10px;">Bitacora</a>
            <a href="admin_alertas.php" style="color:white; margin-left:10px;">Alertas</a>
            <a href="admin_informacion.php" style="color:white; margin-left:10px;">Información</a>
            <a href="buscar.php" style="color:white; margin-left:10px;">Buscar</a>
            <a href="../logout.php" style="color:white; margin-left:10px;">Salir</a>
        </div>
    </header>
    <main style="padding:20px;">

        <?php foreach ($errores as $e): ?>
            <p style="color:red; padding:10px; background:#ffebee; border-left:4px solid red;"><?= e($e) ?></p>
        <?php endforeach; ?>
        <?php if ($exito): ?>
            <p style="color:green; padding:10px; background:#e8f5e9; border-left:4px solid #2e7d32;"><?= e($exito) ?></p>
        <?php endif; ?>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
            <h3 style="margin:0;">Usuarios Registrados</h3>
            <a href="admin_usuarios_crear.php" target="_blank" class="btn-mini btn-azul" style="text-decoration:none; padding:10px 20px;">+ Agregar Nuevo Usuario</a>
        </div>

        <table>
            <tr><th>ID</th><th>Usuario</th><th>Nombre</th><th>Modulo</th><th>Accion</th></tr>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><?= e($u['id_usuario']) ?></td>
                    <td><?= e($u['usuario']) ?></td>
                    <td><?= e($u['nombre']) ?></td>
                    <td><?= e($u['modulo']) ?></td>
                    <td>
                        <button class="btn-mini" onclick="editarUsuario(<?= (int)$u['id_usuario'] ?>, <?= e(json_encode($u['usuario'])) ?>, <?= e(json_encode($u['nombre'])) ?>, <?= e(json_encode($u['modulo'])) ?>)">Editar</button>
                        <?php if ($u['usuario'] !== 'admin'): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Eliminar usuario?');">
                                <input type="hidden" name="id_usuario" value="<?= e($u['id_usuario']) ?>">
                                <button type="submit" name="eliminar_usuario" value="1" class="btn-mini btn-danger">X</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>

    </main>

    <div class="modal" id="modal-editar">
        <form method="POST">
            <h3>Editar Usuario</h3>
            <input type="hidden" name="id_usuario" id="edit-id">
            <label style="display:block; margin:8px 0;">Usuario:
                <input type="text" name="usuario_edit" id="edit-usuario" required style="width:100%; padding:8px;">
            </label>
            <label style="display:block; margin:8px 0;">Contrasena (vacio = sin cambio):
                <input type="text" name="password_edit" style="width:100%; padding:8px;">
            </label>
            <label style="display:block; margin:8px 0;">Nombre:
                <input type="text" name="nombre_edit" id="edit-nombre" required style="width:100%; padding:8px;">
            </label>
            <label style="display:block; margin:8px 0;">Modulo:
                <select name="modulo_edit" id="edit-modulo" style="width:100%; padding:8px;">
                    <option value="registro">Registro</option>
                    <option value="veterinario">Veterinario</option>
                    <option value="venta">Venta</option>
                    <option value="engorda">Engorda</option>
                    <option value="almacen">Almacen</option>
                    <option value="dietas">Dietas</option>
                    <option value="administracion">Administracion</option>
                </select>
            </label>
            <button type="submit" name="editar_usuario" value="1" class="btn-mini" style="padding:10px 20px;">Guardar</button>
            <button type="button" onclick="cerrarModalEditar()" class="btn-mini" style="padding:10px 20px; background:#666;">Cancelar</button>
        </form>
    </div>
</body>
</html>