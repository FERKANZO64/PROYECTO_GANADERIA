<?php
// ============================================
// FUNCIONES COMPARTIDAS (se cargan desde database.php)
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Escapa texto para imprimirlo en HTML (evita XSS)
function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// ¿La sesión actual tiene permisos de administrador?
function es_admin() {
    return !empty($_SESSION['es_admin']);
}

// ¿El usuario inició sesión directamente como administración?
function es_admin_real() {
    return isset($_SESSION['modulo']) && in_array($_SESSION['modulo'], ['administracion', 'admin'], true);
}

// Protege las páginas de administración
function requiere_admin() {
    if (!isset($_SESSION['usuario']) || !es_admin()) {
        header('Location: ../login.php?modulo=administracion');
        exit;
    }
}

// Verifica una contraseña (acepta hash o texto plano antiguo)
function verificar_password($plana, $guardada) {
    $info = password_get_info($guardada);
    if (!empty($info['algo'])) {
        return password_verify($plana, $guardada);
    }
    return hash_equals((string)$guardada, (string)$plana);
}

// Si la contraseña estaba en texto plano, la convierte a hash
function actualizar_hash_si_necesario($pdo, $id_usuario, $plana, $guardada) {
    $info = password_get_info($guardada);
    if (empty($info['algo']) || password_needs_rehash($guardada, PASSWORD_DEFAULT)) {
        $pdo->prepare("UPDATE usuarios SET password=? WHERE id_usuario=?")
            ->execute([password_hash($plana, PASSWORD_DEFAULT), $id_usuario]);
    }
}

// Valida la contraseña del usuario admin (para "Cambiar a Admin")
function password_admin_valida($pdo, $plana) {
    $stmt = $pdo->prepare("SELECT id_usuario, password FROM usuarios WHERE usuario='admin'");
    $stmt->execute();
    $u = $stmt->fetch();
    if ($u && $plana !== '' && verificar_password($plana, $u['password'])) {
        actualizar_hash_si_necesario($pdo, $u['id_usuario'], $plana, $u['password']);
        return true;
    }
    return false;
}

// Registra una acción en la bitácora
function bitacora($pdo, $accion, $detalle) {
    $pdo->prepare("INSERT INTO bitacora (usuario, accion, detalle) VALUES (?,?,?)")
        ->execute([$_SESSION['usuario'] ?? 'invitado', $accion, $detalle]);
}

// Libera un lugar del corral
function liberar_corral($pdo, $id_corral) {
    if ($id_corral) {
        $pdo->prepare("UPDATE corrales SET capacidad_actual = GREATEST(0, capacidad_actual - 1) WHERE id_corral=?")->execute([$id_corral]);
    }
}

// Busca un corral de venta directa con espacio
function corral_venta_directa_libre($pdo) {
    $c = $pdo->query("SELECT id_corral FROM corrales WHERE tipo='venta_directa' AND capacidad_actual < capacidad_maxima ORDER BY id_corral LIMIT 1")->fetch();
    return $c ? $c['id_corral'] : null;
}

// Envía un animal a enfermería (registra la enfermedad y libera su corral)
function enviar_a_enfermeria($pdo, $id_unico, $id_enfermedad, $descripcion) {
    $stmt = $pdo->prepare("SELECT estado, id_corral FROM animales WHERE id_unico=?");
    $stmt->execute([$id_unico]);
    $a = $stmt->fetch();
    if (!$a) return "El animal $id_unico no existe.";
    if (!in_array($a['estado'], ['venta_directa', 'curado', 'engorda'], true)) {
        return "El animal $id_unico no puede enviarse a enfermería (estado: {$a['estado']}).";
    }
    $origen = ($a['estado'] === 'engorda') ? 'engorda' : 'venta_directa';

    liberar_corral($pdo, $a['id_corral']);
    $pdo->prepare("UPDATE animales SET estado='enfermeria', origen_estado=?, id_corral=NULL WHERE id_unico=?")
        ->execute([$origen, $id_unico]);
    $pdo->prepare("INSERT INTO historial_medico (id_animal, id_enfermedad, descripcion, fecha, estado) VALUES (?,?,?,CURDATE(),'enfermo')")
        ->execute([$id_unico, $id_enfermedad ?: null, $descripcion]);
    bitacora($pdo, 'Enviar a Enfermería', "Envió al animal $id_unico a enfermería (origen: $origen).");
    return true;
}

// ============================================
// PROTECCIÓN CSRF (automática en todos los formularios POST)
// ============================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die("<div style='padding:20px; font-family:sans-serif;'>La sesión expiró o la solicitud no es válida. <a href='javascript:history.back()'>Regresa</a> y vuelve a intentarlo.</div>");
    }
}

// Inserta el token en cada <form method="POST"> de la página
ob_start(function ($html) {
    $campo = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
    return preg_replace('/(<form\b[^>]*method=["\']post["\'][^>]*>)/i', '$1' . $campo, $html);
});
