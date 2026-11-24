<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();

// CONTROL DE ACCESO: solo el perfil Cliente solicita casos
if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (($_SESSION['usuario_rol'] ?? '') !== 'cliente') {
    header("Location: panel.php");
    exit();
}

require_once '../config/conexion.php';
require_once '../config/validaciones.php';

$cliente_id  = $_SESSION['cliente_id'] ?? null;
$error       = '';
$titulo      = '';
$descripcion = '';

// Token anti-CSRF del formulario
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function campo_post(string $k): string {
    return (isset($_POST[$k]) && is_string($_POST[$k])) ? trim($_POST[$k]) : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo      = campo_post('titulo');
    $descripcion = campo_post('descripcion');
    $token       = campo_post('csrf');

    if (!$cliente_id) {
        $error = 'Su cuenta no está vinculada a un perfil de cliente. Comuníquese con el bufete.';
    } elseif (!hash_equals($_SESSION['csrf'], $token)) {
        $error = 'El formulario expiró. Intente de nuevo.';
    } else {
        $error = validar_campo($titulo, 'texto', 'Título del caso');
        if (!$error) {
            $largo = mb_strlen($descripcion);
            if ($largo < 10)        $error = 'La descripción debe tener al menos 10 caracteres.';
            elseif ($largo > 1000)  $error = 'La descripción no puede superar los 1000 caracteres.';
        }
    }

    if (!$error) {
        try {
            // Queda Abierto y sin abogado: el administrador lo asigna despues
            $stmt = $conexion->prepare(
                "INSERT INTO casos (titulo, descripcion, estado, usuario_id, cliente_id)
                 VALUES (:titulo, :descripcion, 'Abierto', NULL, :cliente_id)"
            );
            $stmt->execute([
                'titulo'      => $titulo,
                'descripcion' => $descripcion,
                'cliente_id'  => (int)$cliente_id,
            ]);
            $nuevo_id = (int)$conexion->lastInsertId();
            registrar_auditoria($conexion, (int)$_SESSION['usuario_id'], 'solicitar', 'caso', $nuevo_id, ['titulo' => $titulo]);

            $_SESSION['csrf'] = bin2hex(random_bytes(16)); // evita reenvios del mismo formulario
            header("Location: comprobante_caso.php?id=" . $nuevo_id . "&nuevo=1");
            exit();
        } catch (PDOException $ex) {
            $error = 'No se pudo registrar la solicitud. Intente de nuevo.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitar Caso - Malvados y Asociados</title>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/styleCliente.css">
</head>
<body class="dark-theme">

    <header class="topbar">
        <div class="topbar-left">
            <div class="logo-icon"><i class="fa-solid fa-scale-balanced"></i></div>
            <div class="brand-text">
                <h1>Malvados y Asociados</h1>
                <p>Gestión de expedientes</p>
            </div>
        </div>
        <div class="topbar-right">
            <div class="user-profile">
                <div class="user-details">
                    <p class="user-name"><?php echo htmlspecialchars($_SESSION['usuario_nombre']); ?></p>
                    <p class="user-role">Cliente</p>
                </div>
            </div>
            <span class="badge-admin">Cliente</span>
            <form action="../auth/logout.php" method="POST" class="logout-form">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn-logout">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Cerrar Sesión
                </button>
            </form>
        </div>
    </header>

    <main class="dashboard-main form-layout">
        <div class="form-wrapper">
            <div class="form-card">

                <div class="form-header-card">
                    <div class="icon-box icon-gold-bg d-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-briefcase"></i>
                    </div>
                    <div class="form-title-text">
                        <span class="subtitle">NUEVA SOLICITUD</span>
                        <h2 class="mb-1">Solicitar un Nuevo Caso</h2>
                        <p class="mb-0">Cuéntenos su situación. El bufete asignará un abogado y usted recibirá su comprobante.</p>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                        <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form action="solicitar_caso.php" method="POST" class="custom-form validar-form" novalidate>
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">

                    <div class="form-group full-width">
                        <label for="titulo">Título del caso</label>
                        <div class="input-with-icon">
                            <i class="fa-regular fa-file-lines"></i>
                            <input type="text" id="titulo" name="titulo" required maxlength="150"
                                   data-validar="texto" data-label="Título del caso"
                                   value="<?php echo htmlspecialchars($titulo); ?>"
                                   placeholder="Ej. Reclamación por incumplimiento de contrato">
                        </div>
                    </div>

                    <div class="form-group full-width">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" rows="6" required minlength="10" maxlength="1000"
                                  placeholder="Describa los hechos, fechas y lo que necesita del bufete (mínimo 10 caracteres)..."><?php echo htmlspecialchars($descripcion); ?></textarea>
                    </div>

                    <div class="alert d-flex align-items-center gap-3 mt-2 mb-0" role="alert"
                         style="background-color: rgba(59, 130, 246, 0.1); color: #93C5FD; border: 1px solid rgba(59, 130, 246, 0.45);">
                        <i class="fa-regular fa-file-lines fs-5"></i>
                        <span style="font-size: 0.875rem;">Al enviar la solicitud se generará su número de expediente y un comprobante imprimible.</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-4 pt-4 border-top border-secondary">
                        <a href="panel_cliente.php" class="btn btn-outline-secondary text-white d-flex align-items-center gap-2">
                            <i class="fa-solid fa-chevron-left"></i> Volver a Mis Casos
                        </a>
                        <button type="submit" class="btn btn-success d-flex align-items-center gap-2 px-4 py-2">
                            <i class="fa-solid fa-paper-plane"></i> Enviar solicitud
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <?php notificaciones($error); ?>
</body>
</html>
