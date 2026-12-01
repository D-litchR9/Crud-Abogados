<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/correo.php';

$archivoLocal = __DIR__ . '/../config/correo.local.php';
if (!is_file($archivoLocal)) {
    fwrite(STDERR, "FALLO: falta config/correo.local.php. Copie config/correo.local.example.php y complete SMTP.\n");
    exit(1);
}
echo "OK: configuración local encontrada.\n";

try {
    $config = configuracion_correo();
    $campos = ['host', 'port', 'username', 'password', 'encryption', 'from_email', 'from_name'];
    $faltantes = [];
    foreach ($campos as $campo) {
        $configurado = isset($config[$campo]) && trim((string)$config[$campo]) !== '';
        echo ($configurado ? 'OK: ' : 'FALTA: ') . "SMTP {$campo}.\n";
        if (!$configurado) {
            $faltantes[] = $campo;
        }
    }
    if ($faltantes) {
        throw new RuntimeException('Complete estos campos en config/correo.local.php: ' . implode(', ', $faltantes) . '.');
    }

    $baseUrl = rtrim((string)($config['base_url'] ?? ''), '/');
    $esquema = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME));
    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL)
        || !in_array($esquema, ['http', 'https'], true)) {
        throw new RuntimeException('base_url debe ser una URL HTTP o HTTPS válida.');
    }
    echo "OK: URL base válida.\n";

    $mailer = crear_mailer_smtp($config);
    if (!$mailer->smtpConnect()) {
        throw new RuntimeException('El servidor SMTP rechazó la conexión.');
    }
    $mailer->smtpClose();
    echo "OK: conexión y autenticación SMTP aceptadas.\n";

    $destinatario = $argv[1] ?? '';
    $enviarPrueba = in_array('--enviar', $argv, true);
    if ($enviarPrueba) {
        if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Uso: php scripts/probar_correo.php correo@dominio.com --enviar');
        }

        $correoPrueba = crear_mailer_smtp($config);
        $correoPrueba->addAddress($destinatario);
        $correoPrueba->Subject = 'Prueba de correo - Malvados y Asociados';
        $correoPrueba->Body = "La configuración SMTP del sistema está funcionando.\n"
            . 'URL de la aplicación: ' . $baseUrl;
        $correoPrueba->send();
        echo "OK: el servidor SMTP aceptó el mensaje de prueba para {$destinatario}.\n";
    } else {
        echo "INFO: no se envió ningún correo. Agregue un destinatario y --enviar para probar la entrega.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'FALLO: ' . $e->getMessage() . "\n");
    exit(1);
}
