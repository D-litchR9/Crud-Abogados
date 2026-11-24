<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/conexion.php';

date_default_timezone_set('America/Bogota');

$rol = $_SESSION['usuario_rol'] ?? '';
$id  = (isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id'])) ? (int)$_GET['id'] : 0;

// A donde vuelve cada perfil
$volver = ['cliente' => 'panel_cliente.php', 'abogado' => 'panel_abogado.php', 'admin' => 'panel.php'];
if (!isset($volver[$rol])) {
    header("Location: ../auth/login.php");
    exit();
}

// Cada perfil solo ve lo que le corresponde
$sql = "SELECT c.id, c.titulo, c.descripcion, c.estado, c.fecha_creacion,
               cl.nombre AS cliente_nombre, cl.correo AS cliente_correo, cl.telefono AS cliente_telefono,
               u.nombre AS abogado_nombre
        FROM casos c
        INNER JOIN clientes cl ON c.cliente_id = cl.id
        LEFT JOIN usuarios u ON c.usuario_id = u.id
        WHERE c.id = :id";
$params = ['id' => $id];

if ($rol === 'cliente') {
    $sql .= " AND c.cliente_id = :cid";
    $params['cid'] = (int)($_SESSION['cliente_id'] ?? 0);
} elseif ($rol === 'abogado') {
    $sql .= " AND c.usuario_id = :uid";
    $params['uid'] = (int)$_SESSION['usuario_id'];
}

$stmt = $conexion->prepare($sql . " LIMIT 1");
$stmt->execute($params);
$caso = $stmt->fetch();
if (!$caso) {
    http_response_code(404);
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$esNuevo = isset($_GET['nuevo']) && $_GET['nuevo'] === '1';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprobante de Radicación - Malvados y Asociados</title>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/styleCliente.css">
</head>
<body class="dark-theme">

    <header class="topbar no-imprimir">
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
                    <p class="user-name"><?php echo e($_SESSION['usuario_nombre']); ?></p>
                    <p class="user-role"><?php echo e(ucfirst($rol)); ?></p>
                </div>
            </div>
            <form action="../auth/logout.php" method="POST" class="logout-form">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn-logout">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Cerrar Sesión
                </button>
            </form>
        </div>
    </header>

    <main class="dashboard-main">
        <div class="comprobante-wrap">

        <?php if (!$caso): ?>
            <div class="comprobante text-center">
                <i class="fa-regular fa-circle-xmark" style="font-size:2.5rem;color:#EF4444;"></i>
                <h2 class="mt-3">Comprobante no encontrado</h2>
                <p class="text-muted">El expediente no existe o no tiene permiso para verlo.</p>
                <a href="<?php echo e($volver[$rol]); ?>" class="btn-cliente mt-2"><i class="fa-solid fa-arrow-left"></i> Volver</a>
            </div>
        <?php else:
            $radicado = '#' . str_pad($caso['id'], 3, '0', STR_PAD_LEFT);
            $clase = 'status-default';
            if ($caso['estado'] === 'Abierto')    $clase = 'status-open';
            if ($caso['estado'] === 'En Proceso') $clase = 'status-process';
        ?>

            <?php if ($esNuevo): ?>
                <div class="alert alert-success d-flex align-items-center gap-2 no-imprimir" role="alert">
                    <i class="fa-solid fa-circle-check"></i>
                    Su solicitud fue registrada correctamente. Guarde o imprima este comprobante.
                </div>
            <?php endif; ?>

            <div class="comprobante">
                <div class="comp-head">
                    <div class="comp-marca">
                        <div class="logo-icon"><i class="fa-solid fa-scale-balanced"></i></div>
                        <div>
                            <strong>Malvados y Asociados</strong>
                            <span>Comprobante de radicación de expediente</span>
                        </div>
                    </div>
                    <div class="comp-numero">
                        <span>Radicado N°</span>
                        <strong><?php echo e($radicado); ?></strong>
                    </div>
                </div>

                <div class="comp-grid">
                    <div class="comp-item">
                        <span>Cliente</span>
                        <p><?php echo e($caso['cliente_nombre']); ?></p>
                    </div>
                    <div class="comp-item">
                        <span>Fecha y hora de radicación</span>
                        <p><?php echo $caso['fecha_creacion'] ? date('d/m/Y H:i', strtotime($caso['fecha_creacion'])) : '-'; ?></p>
                    </div>
                    <div class="comp-item">
                        <span>Correo</span>
                        <p><?php echo e($caso['cliente_correo'] ?: '-'); ?></p>
                    </div>
                    <div class="comp-item">
                        <span>Teléfono</span>
                        <p><?php echo e($caso['cliente_telefono'] ?: '-'); ?></p>
                    </div>
                    <div class="comp-item">
                        <span>Abogado a cargo</span>
                        <p><?php echo e($caso['abogado_nombre'] ?? 'Pendiente de asignación'); ?></p>
                    </div>
                    <div class="comp-item">
                        <span>Estado</span>
                        <p><span class="status-badge"><span class="status-dot <?php echo $clase; ?>"></span><?php echo e($caso['estado']); ?></span></p>
                    </div>
                </div>

                <div class="comp-item comp-bloque">
                    <span>Título del caso</span>
                    <p class="comp-titulo"><?php echo e($caso['titulo']); ?></p>
                </div>

                <div class="comp-item comp-bloque">
                    <span>Descripción</span>
                    <p class="comp-desc"><?php echo nl2br(e($caso['descripcion'] ?: 'Sin descripción.')); ?></p>
                </div>

                <p class="comp-nota">
                    Este comprobante certifica el registro de la solicitud en el sistema del bufete.
                    Conserve el número de radicado para cualquier consulta.
                    Documento generado el <?php echo date('d/m/Y H:i'); ?>.
                </p>
            </div>

            <div class="comp-acciones no-imprimir">
                <a href="<?php echo e($volver[$rol]); ?>" class="btn-cliente sec"><i class="fa-solid fa-arrow-left"></i> Volver</a>
                <button type="button" class="btn-cliente" onclick="window.print()"><i class="fa-solid fa-print"></i> Imprimir / Guardar PDF</button>
            </div>
        <?php endif; ?>

        </div>
    </main>
</body>
</html>