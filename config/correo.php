<?php

function configuracion_correo(): array
{
    $archivoLocal = __DIR__ . '/correo.local.php';
    $config = is_file($archivoLocal) ? require $archivoLocal : [];

    if (!is_array($config)) {
        throw new RuntimeException('config/correo.local.php debe devolver un arreglo de configuración.');
    }

    $variables = [
        'host' => 'SMTP_HOST',
        'port' => 'SMTP_PORT',
        'username' => 'SMTP_USERNAME',
        'password' => 'SMTP_PASSWORD',
        'encryption' => 'SMTP_ENCRYPTION',
        'from_email' => 'MAIL_FROM_ADDRESS',
        'from_name' => 'MAIL_FROM_NAME',
        'base_url' => 'APP_BASE_URL',
        'environment' => 'APP_ENV',
    ];

    foreach ($variables as $clave => $variable) {
        $valor = getenv($variable);
        if ($valor !== false && $valor !== '') {
            $config[$clave] = $valor;
        }
    }

    if (!isset($config['from_email']) || trim((string)$config['from_email']) === '') {
        $config['from_email'] = $config['username'] ?? '';
    }

    return $config;
}

function crear_mailer_smtp(array $config): \PHPMailer\PHPMailer\PHPMailer
{
    $camposObligatorios = [
        'host',
        'port',
        'username',
        'password',
        'encryption',
        'from_email',
        'from_name',
    ];

    foreach ($camposObligatorios as $campo) {
        if (!isset($config[$campo]) || trim((string)$config[$campo]) === '') {
            throw new RuntimeException("Falta configurar el campo «{$campo}» del correo SMTP.");
        }
    }
    if (!ctype_digit((string)$config['port']) || (int)$config['port'] < 1 || (int)$config['port'] > 65535) {
        throw new RuntimeException('SMTP_PORT debe ser un puerto válido entre 1 y 65535.');
    }

    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('No está instalada PHPMailer. Ejecute «composer install».');
    }
    require_once $autoload;

    $encryption = strtolower((string)$config['encryption']);
    if (!in_array($encryption, ['tls', 'ssl'], true)) {
        throw new RuntimeException('SMTP_ENCRYPTION debe ser «tls» o «ssl».');
    }

    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = (string)$config['host'];
    $mailer->SMTPAuth = true;
    $mailer->Username = (string)$config['username'];
    $mailer->Password = (string)$config['password'];
    $mailer->SMTPSecure = $encryption === 'ssl'
        ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->Port = (int)$config['port'];
    $mailer->Timeout = 15;
    $mailer->CharSet = 'UTF-8';
    $mailer->setFrom((string)$config['from_email'], (string)$config['from_name']);

    return $mailer;
}

function enviar_correo_recuperacion(array $config, string $destinatario, string $url): void
{
    $mailer = crear_mailer_smtp($config);
    $mailer->addAddress($destinatario);
    $mailer->Subject = 'Restablecer contraseña - Malvados y Asociados';
    $mailer->Body = "Use este enlace durante los próximos 30 minutos:\n{$url}\n\n"
        . 'Si usted no solicitó este cambio, ignore este mensaje.';
    $mailer->send();
}
