<?php
require_once '../config/seguridad.php';
iniciar_sesion_segura();

// CONTROL DE ACCESO: solo el administrador genera informes
if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (($_SESSION['usuario_rol'] ?? '') !== 'admin') {
    header("Location: panel.php");
    exit();
}

require_once '../config/conexion.php';
require_once '../config/validaciones.php';

date_default_timezone_set('America/Bogota');

/* CATALOGOS DEL MODULO */
$TIPOS = [
    'general'      => 'Listado general de casos',
    'por_abogado'  => 'Casos por abogado',
    'por_cliente'  => 'Casos por cliente',
    'top_abogados' => 'Top 10 abogados con más casos',
    'top_clientes' => 'Top 10 clientes con más casos',
];
$PERIODOS = [
    'todos'    => 'Todo el historial',
    'semana'   => 'Semanal (últimos 7 días)',
    'quincena' => 'Quincenal (últimos 15 días)',
    'mes'      => 'Mensual (últimos 30 días)',
    'rango'    => 'Rango de fechas',
];
$ESTADOS = ['Abierto', 'En Proceso', 'Cerrado'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function sel($a, $b): string { return (string)$a === (string)$b ? 'selected' : ''; }
function param(string $k): string {
    return (isset($_GET[$k]) && is_string($_GET[$k])) ? trim($_GET[$k]) : '';
}
// Evita que Excel interprete una celda como formula
function csv_seguro($v): string {
    $v = (string)$v;
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

/* LECTURA Y VALIDACION DE PARAMETROS */
$generar  = isset($_GET['generar']) || param('exportar') === 'csv';
$tipo     = param('tipo');     if (!isset($TIPOS[$tipo]))     $tipo = 'general';
$periodo  = param('periodo');  if (!isset($PERIODOS[$periodo])) $periodo = 'todos';
$estado   = param('estado');   if (!in_array($estado, $ESTADOS, true)) $estado = '';
$abogado  = param('abogado');  if ($abogado !== 'sin' && !ctype_digit($abogado)) $abogado = '';
$cliente  = param('cliente');  if (!ctype_digit($cliente)) $cliente = '';
$buscar   = mb_substr(param('buscar'), 0, 100);
$fd       = param('fecha_desde');
$fh       = param('fecha_hasta');

$error = '';
$desde = null;
$hasta = null;
$hoy   = new DateTime('today');

if ($periodo === 'semana')       { $desde = (clone $hoy)->modify('-6 days');  $hasta = clone $hoy; }
elseif ($periodo === 'quincena') { $desde = (clone $hoy)->modify('-14 days'); $hasta = clone $hoy; }
elseif ($periodo === 'mes')      { $desde = (clone $hoy)->modify('-29 days'); $hasta = clone $hoy; }
elseif ($periodo === 'rango' && $generar) {
    if ($fd === '' && $fh === '') {
        $error = 'Indique al menos una fecha (desde o hasta) para el rango.';
    } else {
        $error = validar_campo($fd, 'fecha', 'Fecha desde', false)
              ?? validar_campo($fh, 'fecha', 'Fecha hasta', false);
        if (!$error) {
            $desde = $fd !== '' ? new DateTime($fd) : null;
            $hasta = $fh !== '' ? new DateTime($fh) : null;
            if ($desde && $hasta && $desde > $hasta) {
                $error = 'La fecha «desde» no puede ser posterior a la fecha «hasta».';
            }
        }
    } 
}

/*  LISTAS PARA LOS FILTROS */
$listaAbogados = $conexion->query("SELECT id, nombre FROM usuarios WHERE rol = 'abogado' ORDER BY nombre")->fetchAll();
$listaClientes = $conexion->query("SELECT id, nombre FROM clientes ORDER BY nombre")->fetchAll();

/* CONSULTAS DEL INFORME */
$datos   = [];
$resumen = ['total' => 0, 'abiertos' => 0, 'proceso' => 0, 'cerrados' => 0];
$filtrosAplicados = [];

if ($generar && !$error) {
    $where  = [];
    $params = [];

    if ($desde) {
        $where[] = 'c.fecha_creacion >= :desde';
        $params['desde'] = $desde->format('Y-m-d') . ' 00:00:00';
    }
    if ($hasta) {
        $where[] = 'c.fecha_creacion < :hasta';
        $params['hasta'] = (clone $hasta)->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
    if ($estado !== '') {
        $where[] = 'c.estado = :estado';
        $params['estado'] = $estado;
    }
    if ($abogado === 'sin') {
        $where[] = 'c.usuario_id IS NULL';
    } elseif ($abogado !== '') {
        $where[] = 'c.usuario_id = :abogado';
        $params['abogado'] = (int)$abogado;
    }
    if ($cliente !== '') {
        $where[] = 'c.cliente_id = :cliente';
        $params['cliente'] = (int)$cliente;
    }
    if ($buscar !== '') {
        $where[] = '(c.titulo LIKE :b1 OR cl.nombre LIKE :b2 OR u.nombre LIKE :b3)';
        $params['b1'] = $params['b2'] = $params['b3'] = '%' . $buscar . '%';
    }

    $FROM     = "FROM casos c
                 INNER JOIN clientes cl ON c.cliente_id = cl.id
                 LEFT JOIN usuarios u ON c.usuario_id = u.id";
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    try {
        // Totales por estado (con los mismos filtros)
        $st = $conexion->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(c.estado = 'Abierto'), 0)    AS abiertos,
                    COALESCE(SUM(c.estado = 'En Proceso'), 0) AS proceso,
                    COALESCE(SUM(c.estado = 'Cerrado'), 0)    AS cerrados
             $FROM $whereSql"
        );
        $st->execute($params);
        $r = $st->fetch();
        $resumen = [
            'total'    => (int)$r['total'],
            'abiertos' => (int)$r['abiertos'],
            'proceso'  => (int)$r['proceso'],
            'cerrados' => (int)$r['cerrados'],
        ];

        // Detalle segun el tipo de informe
        $conteos = "COUNT(*) AS total,
                    SUM(c.estado = 'Abierto')    AS abiertos,
                    SUM(c.estado = 'En Proceso') AS proceso,
                    SUM(c.estado = 'Cerrado')    AS cerrados";

        if ($tipo === 'general') {
            $sql = "SELECT c.id, c.titulo, c.estado, c.fecha_creacion,
                           cl.nombre AS cliente, u.nombre AS abogado
                    $FROM $whereSql
                    ORDER BY c.fecha_creacion DESC, c.id DESC";
        } elseif ($tipo === 'por_abogado' || $tipo === 'top_abogados') {
            $limite = $tipo === 'top_abogados' ? 'LIMIT 10' : '';
            $sql = "SELECT COALESCE(u.nombre, 'Sin asignar') AS etiqueta, $conteos
                    $FROM $whereSql
                    GROUP BY c.usuario_id, u.nombre
                    ORDER BY total DESC, etiqueta ASC $limite";
        } else { // por_cliente | top_clientes
            $limite = $tipo === 'top_clientes' ? 'LIMIT 10' : '';
            $sql = "SELECT cl.nombre AS etiqueta, $conteos
                    $FROM $whereSql
                    GROUP BY cl.id, cl.nombre
                    ORDER BY total DESC, etiqueta ASC $limite";
        }
        $st = $conexion->prepare($sql);
        $st->execute($params);
        $datos = $st->fetchAll();
    } catch (PDOException $ex) {
        $error = 'No se pudo generar el informe. Verifique la base de datos.';
        $datos = [];
    }

    // Texto de los filtros (se muestra en pantalla, impresion y CSV)
    $filtrosAplicados[] = 'Informe: ' . $TIPOS[$tipo];
    if ($periodo === 'rango') {
        $filtrosAplicados[] = 'Período: ' . ($fd !== '' ? date('d/m/Y', strtotime($fd)) : 'inicio')
                            . ' al ' . ($fh !== '' ? date('d/m/Y', strtotime($fh)) : 'hoy');
    } elseif ($desde) {
        $filtrosAplicados[] = 'Período: ' . $PERIODOS[$periodo] . ' (' . $desde->format('d/m/Y') . ' al ' . $hasta->format('d/m/Y') . ')';
    } else {
        $filtrosAplicados[] = 'Período: ' . $PERIODOS['todos'];
    }
    if ($estado !== '') $filtrosAplicados[] = 'Estado: ' . $estado;
    if ($abogado === 'sin') {
        $filtrosAplicados[] = 'Abogado: Sin asignar';
    } elseif ($abogado !== '') {
        foreach ($listaAbogados as $a) if ((string)$a['id'] === $abogado) $filtrosAplicados[] = 'Abogado: ' . $a['nombre'];
    }
    if ($cliente !== '') {
        foreach ($listaClientes as $c) if ((string)$c['id'] === $cliente) $filtrosAplicados[] = 'Cliente: ' . $c['nombre'];
    }
    if ($buscar !== '') $filtrosAplicados[] = 'Búsqueda: «' . $buscar . '»';
}

/* EXPORTAR A CSV  */
if ($generar && !$error && param('exportar') === 'csv') {
    $nombreArchivo = 'informe_' . $tipo . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    echo "\xEF\xBB\xBF"; // BOM para que Excel respete tildes y ñ
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Malvados y Asociados - Informe de expedientes'], ';');
    foreach ($filtrosAplicados as $f) fputcsv($out, [csv_seguro($f)], ';');
    fputcsv($out, ['Generado: ' . date('d/m/Y H:i') . ' por ' . csv_seguro($_SESSION['usuario_nombre'] ?? '')], ';');
    fputcsv($out, [], ';');

    if ($tipo === 'general') {
        fputcsv($out, ['N° Expediente', 'Título', 'Cliente', 'Abogado', 'Estado', 'Fecha de creación'], ';');
        foreach ($datos as $f) {
            fputcsv($out, [
                '#' . str_pad($f['id'], 3, '0', STR_PAD_LEFT),
                csv_seguro($f['titulo']),
                csv_seguro($f['cliente']),
                csv_seguro($f['abogado'] ?? 'Sin asignar'),
                $f['estado'],
                $f['fecha_creacion'] ? date('d/m/Y', strtotime($f['fecha_creacion'])) : '',
            ], ';');
        }
    } else {
        $col = (strpos($tipo, 'abogado') !== false) ? 'Abogado' : 'Cliente';
        fputcsv($out, [$col, 'Total casos', 'Abiertos', 'En proceso', 'Cerrados', '% del total'], ';');
        foreach ($datos as $f) {
            $pct = $resumen['total'] > 0 ? round($f['total'] * 100 / $resumen['total'], 1) : 0;
            fputcsv($out, [csv_seguro($f['etiqueta']), (int)$f['total'], (int)$f['abiertos'], (int)$f['proceso'], (int)$f['cerrados'], $pct . '%'], ';');
        }
    }
    fputcsv($out, [], ';');
    fputcsv($out, ['TOTAL', $resumen['total'], $resumen['abiertos'], $resumen['proceso'], $resumen['cerrados']], ';');
    fclose($out);
    exit();
}

// Enlace de exportacion con los mismos filtros
$qsExportar = http_build_query([
    'tipo' => $tipo, 'periodo' => $periodo, 'estado' => $estado, 'abogado' => $abogado,
    'cliente' => $cliente, 'buscar' => $buscar, 'fecha_desde' => $fd, 'fecha_hasta' => $fh,
    'generar' => 1, 'exportar' => 'csv',
]);
$esAgrupado = $tipo !== 'general';
?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes - Malvados y Asociados</title>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/styleReportes.css">
    <link rel="stylesheet" href="../css/styles.css">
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
                    <p class="user-name"><?php echo e($_SESSION['usuario_nombre']); ?></p>
                    <p class="user-role">Administrador del sistema</p>
                </div>
            </div>
            <span class="badge-admin">Admin</span>
            <form action="../auth/logout.php" method="POST" class="logout-form">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn-logout">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Cerrar Sesión
                </button>
            </form>
        </div>
    </header>

    <main class="dashboard-main">

        <div class="page-header no-imprimir">
            <div class="header-titles">
                <span class="subtitle">Módulo de reportes</span>
                <h2>Generación de informes</h2>
                <p>Elija los parámetros y genere el informe de expedientes que necesite.</p>
            </div>
            <a href="panel.php" class="btn-rep"><i class="fa-solid fa-arrow-left"></i> Volver al panel</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 no-imprimir" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <!-- ================= FORMULARIO DE PARAMETROS ================= -->
        <form method="GET" action="reportes.php" class="filtros-card" id="formReporte">
            <div class="filtros-grid">
                <div>
                    <label for="tipo">Tipo de informe</label>
                    <select name="tipo" id="tipo">
                        <?php foreach ($TIPOS as $k => $v): ?>
                            <option value="<?php echo e($k); ?>" <?php echo sel($tipo, $k); ?>><?php echo e($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="periodo">Período</label>
                    <select name="periodo" id="periodo">
                        <?php foreach ($PERIODOS as $k => $v): ?>
                            <option value="<?php echo e($k); ?>" <?php echo sel($periodo, $k); ?>><?php echo e($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo-rango">
                    <label for="fecha_desde">Desde</label>
                    <input type="date" name="fecha_desde" id="fecha_desde" value="<?php echo e($fd); ?>">
                </div>
                <div class="campo-rango">
                    <label for="fecha_hasta">Hasta</label>
                    <input type="date" name="fecha_hasta" id="fecha_hasta" value="<?php echo e($fh); ?>">
                </div>
                <div>
                    <label for="estado">Estado del caso</label>
                    <select name="estado" id="estado">
                        <option value="">Todos</option>
                        <?php foreach ($ESTADOS as $s): ?>
                            <option value="<?php echo e($s); ?>" <?php echo sel($estado, $s); ?>><?php echo e($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="abogado">Abogado</label>
                    <select name="abogado" id="abogado">
                        <option value="">Todos</option>
                        <option value="sin" <?php echo sel($abogado, 'sin'); ?>>Sin asignar</option>
                        <?php foreach ($listaAbogados as $a): ?>
                            <option value="<?php echo (int)$a['id']; ?>" <?php echo sel($abogado, $a['id']); ?>><?php echo e($a['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="cliente">Cliente</label>
                    <select name="cliente" id="cliente">
                        <option value="">Todos</option>
                        <?php foreach ($listaClientes as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo sel($cliente, $c['id']); ?>><?php echo e($c['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="buscar">Buscar (título, cliente o abogado)</label>
                    <input type="text" name="buscar" id="buscar" maxlength="100" value="<?php echo e($buscar); ?>" placeholder="Ej. divorcio">
                </div>
            </div>

            <div class="acciones-filtros">
                <button type="submit" name="generar" value="1" class="btn-rep primario">
                    <i class="fa-solid fa-chart-column"></i> Generar informe
                </button>
                <a href="reportes.php" class="btn-rep"><i class="fa-solid fa-rotate-left"></i> Limpiar filtros</a>
            </div>
        </form>

        <?php if (!$generar): ?>
            <div class="panel-container">
                <div class="vacio">
                    <i class="fa-solid fa-chart-pie" style="font-size:2rem;color:var(--accent-gold);"></i>
                    <p class="mt-3 mb-0">Seleccione los parámetros y presione <strong>Generar informe</strong>.</p>
                </div>
            </div>

        <?php elseif (!$error): ?>

            <!-- Encabezado visible solo al imprimir -->
            <div class="solo-impresion">
                <h2>Malvados y Asociados — Informe de expedientes</h2>
                <p>Generado el <?php echo date('d/m/Y H:i'); ?> por <?php echo e($_SESSION['usuario_nombre']); ?></p>
            </div>

            <div class="stats-grid">
                <div class="stat-card"><span>Total de casos</span><strong><?php echo $resumen['total']; ?></strong></div>
                <div class="stat-card"><span>Abiertos</span><strong><?php echo $resumen['abiertos']; ?></strong></div>
                <div class="stat-card"><span>En proceso</span><strong><?php echo $resumen['proceso']; ?></strong></div>
                <div class="stat-card"><span>Cerrados</span><strong><?php echo $resumen['cerrados']; ?></strong></div>
            </div>

            <div class="panel-container">
                <div class="panel-header">
                    <div class="panel-title">
                        <div class="icon-box icon-gold"><i class="fa-solid fa-file-lines"></i></div>
                        <div>
                            <h3><?php echo e($TIPOS[$tipo]); ?></h3>
                            <p><?php echo count($datos); ?> <?php echo $esAgrupado ? 'registros' : 'expedientes'; ?> en el informe</p>
                        </div>
                    </div>
                    <div class="panel-tools no-imprimir">
                        <button type="button" class="btn-rep" onclick="window.print()"><i class="fa-solid fa-print"></i> Imprimir / PDF</button>
                        <a class="btn-rep" href="reportes.php?<?php echo e($qsExportar); ?>"><i class="fa-solid fa-file-csv"></i> Exportar CSV</a>
                    </div>
                </div>

                <div class="filtros-resumen">
                    <?php foreach ($filtrosAplicados as $f): ?><span class="chip"><?php echo e($f); ?></span><?php endforeach; ?>
                </div>

                <?php if (!$datos): ?>
                    <div class="vacio">
                        <i class="fa-regular fa-folder-open" style="font-size:2rem;"></i>
                        <p class="mt-3 mb-0">No se encontraron casos con los parámetros seleccionados.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table class="data-table">
                            <?php if (!$esAgrupado): ?>
                                <thead>
                                    <tr>
                                        <th>N° Expediente</th><th>Título</th><th>Cliente</th>
                                        <th>Abogado</th><th>Estado</th><th>Fecha de creación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($datos as $f):
                                    $clase = 'status-default';
                                    if ($f['estado'] === 'Abierto')    $clase = 'status-open';
                                    if ($f['estado'] === 'En Proceso') $clase = 'status-process';
                                ?>
                                    <tr>
                                        <td class="text-gold font-medium">#<?php echo str_pad($f['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                        <td class="text-white font-semibold"><?php echo e($f['titulo']); ?></td>
                                        <td><?php echo e($f['cliente']); ?></td>
                                        <td><?php echo e($f['abogado'] ?? 'Sin asignar'); ?></td>
                                        <td><span class="status-badge"><span class="status-dot <?php echo $clase; ?>"></span><?php echo e($f['estado']); ?></span></td>
                                        <td><?php echo $f['fecha_creacion'] ? date('d/m/Y', strtotime($f['fecha_creacion'])) : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            <?php else: ?>
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th><?php echo strpos($tipo, 'abogado') !== false ? 'Abogado' : 'Cliente'; ?></th>
                                        <th>Total casos</th><th>Abiertos</th><th>En proceso</th><th>Cerrados</th><th>% del total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($datos as $i => $f):
                                    $pct = $resumen['total'] > 0 ? round($f['total'] * 100 / $resumen['total'], 1) : 0;
                                ?>
                                    <tr>
                                        <td class="text-gold font-medium"><?php echo $i + 1; ?></td>
                                        <td class="text-white font-semibold"><?php echo e($f['etiqueta']); ?></td>
                                        <td><?php echo (int)$f['total']; ?></td>
                                        <td><?php echo (int)$f['abiertos']; ?></td>
                                        <td><?php echo (int)$f['proceso']; ?></td>
                                        <td><?php echo (int)$f['cerrados']; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="barra flex-grow-1"><div style="width: <?php echo $pct; ?>%"></div></div>
                                                <span><?php echo $pct; ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            <?php endif; ?>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="panel-footer">
                    <p>Informe generado el <?php echo date('d/m/Y H:i'); ?> · Total de casos: <?php echo $resumen['total']; ?></p>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script>
        // Muestra los campos de fecha solo cuando el periodo es "Rango de fechas"
        (function () {
            const periodo = document.getElementById('periodo');
            const campos = document.querySelectorAll('.campo-rango');
            function actualizar() {
                campos.forEach(c => c.style.display = periodo.value === 'rango' ? '' : 'none');
            }
            periodo.addEventListener('change', actualizar);
            actualizar();
        })();
    </script>
</body>
</html>