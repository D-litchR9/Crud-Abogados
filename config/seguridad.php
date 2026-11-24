<?php
const PREGUNTAS_SEGURIDAD = [
    '¿Cuál es el nombre de tu primera mascota?',
    '¿En qué ciudad naciste?',
    '¿Cuál es el nombre de tu mejor amigo de la infancia?',
    '¿Cuál es tu comida favorita?',
    '¿Cuál es el nombre de la empresa?',
];

function normalizar_respuesta(string $texto): string
{
    return mb_strtolower(trim($texto), 'UTF-8');
}

function iniciar_sesion_segura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' .
        htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_valido(): bool
{
    $token = $_POST['csrf'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf'])
        && is_string($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function exigir_post_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
        http_response_code(403);
        exit('Solicitud no válida o expirada.');
    }
}

function require_login(): void
{
    if (empty($_SESSION['usuario_id'])) {
        header('Location: ../auth/login.php');
        exit();
    }
}

function require_role(string|array $roles, string $redirect = '../auth/login.php'): void
{
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($_SESSION['usuario_rol'] ?? '', $roles, true)) {
        header('Location: ' . $redirect);
        exit();
    }
}

function regenerar_sesion(): void
{
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function registrar_auditoria(PDO $conexion, ?int $usuarioId, string $accion, string $entidad, ?int $entidadId = null, array $detalle = []): void
{
    try {
        $stmt = $conexion->prepare(
            'INSERT INTO auditoria (usuario_id, accion, entidad, entidad_id, detalle)
             VALUES (:usuario_id, :accion, :entidad, :entidad_id, :detalle)'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'detalle' => $detalle ? json_encode($detalle, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (PDOException $e) {
        error_log('No se pudo registrar la auditoría: ' . $e->getMessage());
    }
}