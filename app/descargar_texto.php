<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    die("Acceso denegado.");
}
require_once 'config/database.php';

$id = intval($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM info_archivos WHERE id_archivo=?");
$stmt->execute([$id]);
$info = $stmt->fetch();

if (!$info) {
    die("Documento no encontrado.");
}

// Nombre del archivo que se descargará
// Solo letras, números, guion y guion bajo (evita romper la cabecera HTTP)
$nombre_archivo = preg_replace('/[^A-Za-z0-9_-]/', '_', $info['titulo']) . '.txt';

// Cabeceras para forzar la descarga
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');

// Contenido que tendrá el archivo
echo "====================================\n";
echo "TITULO: " . $info['titulo'] . "\n";
echo "FECHA: " . $info['fecha_creacion'] . "\n";
if ($info['link_video']) {
    echo "LINK DE VIDEO: " . $info['link_video'] . "\n";
}
echo "====================================\n\n";
echo $info['contenido'];
exit;
?>