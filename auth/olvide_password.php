<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();
require_once '../config/conexion.php';
require_once '../config/validaciones.php';
require_once '../config/correo.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: ../modulos/panel.php');
    exit();
}

$error = '';
$mensaje = '';
$enlaceLocal = '';
$paso = 'solicitar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $error = 'La sesión del formulario expiró. Recargue e intente nuevamente.';
    } elseif (($_POST['accion'] ?? '') === 'solicitar') {
        $correo = mb_strtolower(trim($_POST['correo'] ?? ''));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $error = 'Ingrese un correo válido.';
        } else {
            $mensaje = 'Si existe una cuenta con ese correo, recibirá instrucciones para restablecerla.';
            $stmt = $conexion->prepare('SELECT id, correo FROM usuarios WHERE correo = :correo LIMIT 1');
            $stmt->execute(['correo' => $correo]);
            $usuario = $stmt->fetch();

            if ($usuario) {
                $conexion->prepare(
                    'UPDATE tokens_recuperacion SET usado_en = NOW() WHERE usuario_id = :id AND usado_en IS NULL'
                )->execute(['id' => (int)$usuario['id']]);

                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $stmtToken = $conexion->prepare(
                    'INSERT INTO tokens_recuperacion (usuario_id, token_hash, expira_en)
                     VALUES (:usuario_id, :token_hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
                );
                $stmtToken->execute([
                    'usuario_id' => (int)$usuario['id'],
                    'token_hash' => $tokenHash,
                ]);

                $configCorreo = [];
                $tokenUrl = '';
                try {
                    $configCorreo = configuracion_correo();
                    $baseUrl = rtrim((string)($configCorreo['base_url'] ?? ''), '/');
                    $esquema = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME));
                    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL)
                        || !in_array($esquema, ['http', 'https'], true)) {
                        throw new RuntimeException('Falta configurar una APP_BASE_URL válida para el enlace de recuperación.');
                    }

                    $tokenUrl = $baseUrl . '/auth/olvide_password.php?token=' . urlencode($token);
                    enviar_correo_recuperacion($configCorreo, (string)$usuario['correo'], $tokenUrl);
                } catch (Throwable $e) {
                    error_log('No se pudo enviar el correo de recuperación: ' . $e->getMessage());
                    if (($configCorreo['environment'] ?? '') === 'local' && $tokenUrl !== '') {
                        $enlaceLocal = $tokenUrl;
                        $mensaje = '';
                    } else {
                        try {
                            $conexion->prepare(
                                'UPDATE tokens_recuperacion SET usado_en = NOW() WHERE token_hash = :token_hash'
                            )->execute(['token_hash' => $tokenHash]);
                        } catch (PDOException $errorInvalidacion) {
                            error_log('No se pudo invalidar el token de recuperación no enviado: ' . $errorInvalidacion->getMessage());
                        }
                    }
                }
            }
        }
    } elseif (($_POST['accion'] ?? '') === 'restablecer') {
        $token = trim($_POST['token'] ?? '');
        $nueva = trim($_POST['password'] ?? '');
        $confirmar = trim($_POST['confirmar'] ?? '');

        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            $error = 'El enlace de recuperación no es válido.';
        } elseif ($nueva !== $confirmar) {
            $error = 'Las contraseñas no coinciden.';
            $paso = 'restablecer';
        } else {
            $errorPassword = validar_campo($nueva, 'password', 'Nueva contraseña');
            if ($errorPassword) {
                $error = $errorPassword;
                $paso = 'restablecer';
            } else {
                $stmt = $conexion->prepare(
                    'SELECT tr.id, tr.usuario_id
                     FROM tokens_recuperacion tr
                     WHERE tr.token_hash = :hash
                       AND tr.usado_en IS NULL
                       AND tr.expira_en >= NOW()
                     LIMIT 1'
                );
                $stmt->execute(['hash' => hash('sha256', $token)]);
                $registro = $stmt->fetch();

                if (!$registro) {
                    $error = 'El enlace expiró o ya fue utilizado.';
                } else {
                    $conexion->beginTransaction();
                    $upd = $conexion->prepare('UPDATE usuarios SET password = :password WHERE id = :id');
                    $upd->execute([
                        'password' => password_hash($nueva, PASSWORD_DEFAULT),
                        'id' => (int)$registro['usuario_id'],
                    ]);
                    $conexion->prepare(
                        'UPDATE tokens_recuperacion SET usado_en = NOW()
                         WHERE usuario_id = :usuario_id AND usado_en IS NULL'
                    )->execute(['usuario_id' => (int)$registro['usuario_id']]);
                    $conexion->commit();

                    header('Location: login.php?reset=ok');
                    exit();
                }
                $paso = 'restablecer';
            }
        }
    }
}

$token = trim($_GET['token'] ?? '');
if ($token !== '') {
    $paso = 'restablecer';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña - Malvados y Asociados</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/styles.css">
</head>
<body class="dark-theme">
<main class="dashboard-main form-layout auth-layout">
    <div class="form-wrapper auth-wrapper">
        <div class="auth-brand">
            <div class="logo-icon"><i class="fa-solid fa-key"></i></div>
            <h2>Recuperar Contraseña</h2>
        </div>
        <div class="form-card">
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($mensaje): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($enlaceLocal !== ''): ?>
                <div class="alert alert-warning" role="status">
                    No se envió el correo. Configure SMTP en <code>config/correo.local.php</code>.
                    Este enlace de prueba solo funciona en este XAMPP:
                    <a href="<?php echo htmlspecialchars($enlaceLocal, ENT_QUOTES, 'UTF-8'); ?>">abrir recuperación</a>
                </div>
            <?php endif; ?>

            <?php if ($paso === 'restablecer' && $token !== ''): ?>
                <form method="POST" action="olvide_password.php" class="custom-form validar-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="accion" value="restablecer">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label>Nueva contraseña</label>
                        <input type="password" name="password" required data-validar="password" data-label="Nueva contraseña" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Confirmar contraseña</label>
                        <input type="password" name="confirmar" required data-validar="requerido" data-label="Confirmar contraseña" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-success w-100">Cambiar contraseña</button>
                </form>
            <?php else: ?>
                <form method="POST" action="olvide_password.php" class="custom-form validar-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="accion" value="solicitar">
                    <div class="form-group">
                        <label>Correo electrónico</label>
                        <input type="email" name="correo" required data-validar="email" data-label="Correo" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-success w-100">Enviar enlace seguro</button>
                </form>
            <?php endif; ?>
            <div class="auth-footer">
                <a href="login.php" class="auth-link">Volver al inicio de sesión</a>
            </div>
        </div>
    </div>
</main>
<?php notificaciones($error, $mensaje); ?>
</body>
</html>
