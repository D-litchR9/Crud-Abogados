<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
if ($_SESSION['usuario_rol'] !== 'admin') {
    header("Location: panel.php");
    exit();
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';

exigir_post_csrf();

$id = (int)($_POST['id'] ?? 0);
if ($id < 1) {
    $_SESSION['error'] = 'Identificador de expediente no válido.';
} else {
    $stmt = $conexion->prepare("DELETE FROM casos WHERE id = :id LIMIT 1");
    $stmt->execute(['id' => $id]);
    if ($stmt->rowCount() > 0) {
        registrar_auditoria($conexion, (int)$_SESSION['usuario_id'], 'eliminar', 'caso', $id);
        $_SESSION['exito'] = 'Expediente eliminado correctamente.';
    } else {
        $_SESSION['error'] = 'El expediente no existe.';
    }
}

header("Location: panel.php");
exit();