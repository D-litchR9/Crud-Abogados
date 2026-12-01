<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
if ($_SESSION['usuario_rol'] !== 'cliente') {
    header("Location: panel.php");
    exit();
}

require_once '../config/conexion.php';
require_once '../config/validaciones.php';

$usuarioId = (int)$_SESSION['usuario_id'];
$clienteId = isset($_SESSION['cliente_id']) ? (int)$_SESSION['cliente_id'] : 0;
$error = '';
$exito = '';
$perfil = null;
$casos = [];

if ($clienteId > 0) {
    $stmtPerfil = $conexion->prepare(
        "SELECT cl.id, cl.nombre, cl.telefono, cl.correo, u.correo AS correo_cuenta
         FROM usuarios u
         INNER JOIN clientes cl ON cl.id = u.cliente_id
         WHERE u.id = :uid AND u.cliente_id = :cid AND u.rol = 'cliente'
         LIMIT 1"
    );
    $stmtPerfil->execute(['uid' => $usuarioId, 'cid' => $clienteId]);
    $perfil = $stmtPerfil->fetch();
}

if (!$perfil) {
    $error = 'Su cuenta no está vinculada a un perfil de cliente válido. Comuníquese con el bufete.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $error = 'La sesión del formulario expiró. Recargue e intente nuevamente.';
    } else {
        $nombre = trim(is_string($_POST['nombre'] ?? null) ? $_POST['nombre'] : '');
        $correo = trim(is_string($_POST['correo'] ?? null) ? $_POST['correo'] : '');
        $telefono = trim(is_string($_POST['telefono'] ?? null) ? $_POST['telefono'] : '');
        $perfil['nombre'] = $nombre;
        $perfil['correo'] = $correo;
        $perfil['telefono'] = $telefono;

        $error = validar_campos([
            [$nombre, 'letras', 'Nombre'],
            [$correo, 'email', 'Correo'],
            [$telefono, 'telefono', 'Teléfono', false],
        ]);

        if (!$error) {
            $stmtCorreo = $conexion->prepare(
                'SELECT id FROM usuarios WHERE correo = :correo AND id <> :uid LIMIT 1'
            );
            $stmtCorreo->execute(['correo' => $correo, 'uid' => $usuarioId]);
            if ($stmtCorreo->fetch()) {
                $error = 'Ya existe una cuenta con ese correo.';
            }
        }

        if (!$error) {
            try {
                $conexion->beginTransaction();
                $stmtCuenta = $conexion->prepare(
                    "SELECT id FROM usuarios
                     WHERE id = :uid AND cliente_id = :cid AND rol = 'cliente'
                     FOR UPDATE"
                );
                $stmtCuenta->execute(['uid' => $usuarioId, 'cid' => $clienteId]);
                if (!$stmtCuenta->fetch()) {
                    $conexion->rollBack();
                    $error = 'Su cuenta ya no está vinculada a este perfil. Comuníquese con el bufete.';
                } else {
                    $stmtCliente = $conexion->prepare(
                        'UPDATE clientes SET nombre = :nombre, correo = :correo, telefono = :telefono WHERE id = :cid'
                    );
                    $stmtCliente->execute([
                        'nombre' => $nombre,
                        'correo' => $correo,
                        'telefono' => $telefono !== '' ? $telefono : null,
                        'cid' => $clienteId,
                    ]);

                    $stmtUsuario = $conexion->prepare(
                        "UPDATE usuarios
                         SET nombre = :nombre, correo = :correo
                         WHERE id = :uid AND cliente_id = :cid AND rol = 'cliente'"
                    );
                    $stmtUsuario->execute([
                        'nombre' => $nombre,
                        'correo' => $correo,
                        'uid' => $usuarioId,
                        'cid' => $clienteId,
                    ]);

                    $conexion->commit();
                    $_SESSION['usuario_nombre'] = $nombre;
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['cliente_perfil_exito'] = 'Sus datos personales se actualizaron correctamente.';
                    header('Location: panel_cliente.php#perfil');
                    exit();
                }
            } catch (PDOException $e) {
                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }
                error_log('No se pudo actualizar el perfil del cliente: ' . $e->getMessage());
                $error = 'No se pudieron actualizar sus datos. Verifique la información e intente nuevamente.';
            }
        }
    }
}

$exito = $_SESSION['cliente_perfil_exito'] ?? '';
unset($_SESSION['cliente_perfil_exito']);

// Las consultas del portal siempre se limitan al perfil enlazado a la sesión.
if ($perfil) {
    $stmtCasos = $conexion->prepare(
        "SELECT c.id, c.titulo, c.descripcion, c.estado, c.fecha_creacion,
                u.nombre AS abogado_nombre, u.correo AS abogado_correo
         FROM casos c
         LEFT JOIN usuarios u ON c.usuario_id = u.id AND u.rol = 'abogado'
         WHERE c.cliente_id = :cid
         ORDER BY CASE WHEN c.estado = 'Cerrado' THEN 1 ELSE 0 END, c.fecha_creacion DESC, c.id DESC"
    );
    $stmtCasos->execute(['cid' => $clienteId]);
    $casos = $stmtCasos->fetchAll();
}

$casosActivos = array_filter($casos, static function ($caso): bool {
    return $caso['estado'] !== 'Cerrado';
});
$casosHistoricos = array_filter($casos, static function ($caso): bool {
    return $caso['estado'] === 'Cerrado';
});
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Casos - Malvados y Asociados</title>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

    <main class="dashboard-main">

        <div class="page-header">
            <div class="header-titles">
                <span class="subtitle">Portal del Cliente</span>
                <h2>Estado de mis Casos</h2>
                <p>Consulte el avance de sus expedientes y el abogado a cargo.</p>
            </div>
            <div class="client-header-actions">
                <a href="#perfil" class="btn-cliente sec"><i class="fa-solid fa-user"></i> Mi perfil</a>
                <a href="solicitar_caso.php" class="btn-cliente">
                    <i class="fa-solid fa-plus"></i> Solicitar nuevo caso
                </a>
            </div>
        </div>

        <div class="client-summary" aria-label="Resumen de expedientes">
            <div class="client-summary-item">
                <span>Casos activos</span>
                <strong><?php echo count($casosActivos); ?></strong>
            </div>
            <div class="client-summary-item">
                <span>Casos históricos</span>
                <strong><?php echo count($casosHistoricos); ?></strong>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="client-alert" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <div class="panel-container">
            <div class="panel-header">
                <div class="panel-title">
                    <div class="icon-box icon-gold"><i class="fa-solid fa-folder-open"></i></div>
                    <div>
                    <h3>Mis Casos</h3>
                    <p>Casos activos e historial de expedientes</p>
                    </div>
                </div>
                <div class="panel-tools">
                    <span class="counter-badge"><?php echo count($casos); ?> expedientes</span>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>N° Expediente</th>
                            <th>Título</th>
                            <th>Profesional asignado</th>
                            <th>Estado</th>
                            <th>Fecha de registro</th>
                            <th class="text-right">Comprobante</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($casos)): ?>
                            <tr><td colspan="6" class="empty-state">Todavía no tiene expedientes. Use «Solicitar nuevo caso» para registrar el primero.</td></tr>
                        <?php endif; ?>

                        <?php foreach (['Casos activos' => $casosActivos, 'Historial' => $casosHistoricos] as $grupo => $listaCasos): ?>
                            <?php if ($listaCasos): ?>
                                <tr class="case-group-row"><th colspan="6"><?php echo htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8'); ?></th></tr>
                            <?php endif; ?>
                            <?php foreach ($listaCasos as $caso): ?>
                            <?php
                                $estado = strtolower($caso['estado']);
                                $claseEstado = "status-default";
                                if ($estado == 'abierto') $claseEstado = "status-open";
                                if ($estado == 'en proceso') $claseEstado = "status-process";
                            ?>
                            <tr>
                                <td class="text-gold font-medium">#<?php echo str_pad($caso['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td class="text-white font-semibold">
                                    <?php echo htmlspecialchars($caso['titulo']); ?>
                                    <?php if (!empty($caso['descripcion'])): ?>
                                        <span class="case-desc"><?php echo htmlspecialchars(mb_strimwidth($caso['descripcion'], 0, 90, '...')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="lawyer-cell">
                                        <div class="lawyer-avatar">
                                            <?php echo strtoupper(substr($caso['abogado_nombre'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <div class="lawyer-contact">
                                            <span><?php echo htmlspecialchars($caso['abogado_nombre'] ?? 'Pendiente de asignación', ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if (!empty($caso['abogado_correo'])): ?>
                                                <a href="mailto:<?php echo htmlspecialchars($caso['abogado_correo'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo htmlspecialchars($caso['abogado_correo'], ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge">
                                        <span class="status-dot <?php echo $claseEstado; ?>"></span>
                                        <?php echo htmlspecialchars($caso['estado'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td><?php echo $caso['fecha_creacion'] ? date('d/m/Y', strtotime($caso['fecha_creacion'])) : '-'; ?></td>
                                <td class="text-right">
                                    <a href="comprobante_caso.php?id=<?php echo (int)$caso['id']; ?>" class="link-comprobante">
                                        <i class="fa-solid fa-receipt"></i> Ver comprobante
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel-footer">
                <p>Mostrando <?php echo count($casos); ?> expedientes</p>
                <div class="pagination-current">1</div>
            </div>
        </div>

        <?php if ($perfil): ?>
            <section class="panel-container client-profile-panel" id="perfil" aria-labelledby="perfil-titulo">
                <div class="panel-header">
                    <div class="panel-title">
                        <div class="icon-box icon-gold"><i class="fa-solid fa-user"></i></div>
                        <div>
                            <h3 id="perfil-titulo">Perfil y datos personales</h3>
                            <p>Consulte y actualice la información de contacto de su cuenta.</p>
                        </div>
                    </div>
                </div>
                <?php if ($exito): ?>
                    <div class="client-alert success" role="status"><?php echo htmlspecialchars($exito, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <form action="panel_cliente.php#perfil" method="POST" class="custom-form client-profile-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="perfil-nombre">Nombre completo</label>
                            <input id="perfil-nombre" type="text" name="nombre" maxlength="80" required
                                   data-validar="letras" data-label="Nombre"
                                   value="<?php echo htmlspecialchars($perfil['nombre'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="perfil-correo">Correo electrónico</label>
                            <input id="perfil-correo" type="email" name="correo" maxlength="100" required
                                   data-validar="email" data-label="Correo"
                                   value="<?php echo htmlspecialchars($perfil['correo'] ?? $perfil['correo_cuenta'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="perfil-telefono">Teléfono</label>
                            <input id="perfil-telefono" type="text" name="telefono" maxlength="20"
                                   data-validar="telefono" data-label="Teléfono"
                                   value="<?php echo htmlspecialchars($perfil['telefono'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="client-profile-actions">
                        <button type="submit" class="btn-cliente"><i class="fa-solid fa-floppy-disk"></i> Guardar cambios</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>
    <?php notificaciones($error, $exito); ?>
</body>
</html>