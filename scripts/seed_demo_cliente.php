<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/../config/conexion.php';

$clienteNombre = 'Cliente Demo';
$clienteCorreo = 'cliente.demo@malvados.test';
$clienteTelefono = '3000000000';
$clientePassword = getenv('DEMO_CLIENTE_PASSWORD') ?: 'Cliente-' . bin2hex(random_bytes(4)) . '9!';
$abogadoNombre = 'Abogado Demo';
$abogadoCorreo = 'abogado.demo@malvados.test';
$abogadoPassword = getenv('DEMO_ABOGADO_PASSWORD') ?: 'Abogado-' . bin2hex(random_bytes(4)) . '9!';
$casosCreados = [];

$conexion->beginTransaction();

try {
    $stmt = $conexion->prepare('SELECT id FROM clientes WHERE correo = :correo ORDER BY id LIMIT 1');
    $stmt->execute(['correo' => $clienteCorreo]);
    $clienteId = $stmt->fetchColumn();

    if (!$clienteId) {
        $stmt = $conexion->prepare(
            'INSERT INTO clientes (nombre, telefono, correo) VALUES (:nombre, :telefono, :correo)'
        );
        $stmt->execute([
            'nombre' => $clienteNombre,
            'telefono' => $clienteTelefono,
            'correo' => $clienteCorreo,
        ]);
        $clienteId = (int)$conexion->lastInsertId();
    } else {
        $clienteId = (int)$clienteId;
        $stmt = $conexion->prepare(
            'UPDATE clientes SET nombre = :nombre, telefono = :telefono WHERE id = :id'
        );
        $stmt->execute([
            'nombre' => $clienteNombre,
            'telefono' => $clienteTelefono,
            'id' => $clienteId,
        ]);
    }

    $stmt = $conexion->prepare('SELECT id, rol, cliente_id FROM usuarios WHERE correo = :correo LIMIT 1');
    $stmt->execute(['correo' => $clienteCorreo]);
    $clienteUsuario = $stmt->fetch();
    if ($clienteUsuario && ($clienteUsuario['rol'] !== 'cliente' || (int)$clienteUsuario['cliente_id'] !== $clienteId)) {
        throw new RuntimeException('El correo de prueba ya pertenece a otra cuenta.');
    }

    if (!$clienteUsuario) {
        $stmt = $conexion->prepare(
            "INSERT INTO usuarios (nombre, correo, password, rol, cliente_id)
             VALUES (:nombre, :correo, :password, 'cliente', :cliente_id)"
        );
        $stmt->execute([
            'nombre' => $clienteNombre,
            'correo' => $clienteCorreo,
            'password' => password_hash($clientePassword, PASSWORD_DEFAULT),
            'cliente_id' => $clienteId,
        ]);
    } else {
        $stmt = $conexion->prepare(
            "UPDATE usuarios SET nombre = :nombre, password = :password
             WHERE id = :id AND rol = 'cliente' AND cliente_id = :cliente_id"
        );
        $stmt->execute([
            'nombre' => $clienteNombre,
            'password' => password_hash($clientePassword, PASSWORD_DEFAULT),
            'id' => (int)$clienteUsuario['id'],
            'cliente_id' => $clienteId,
        ]);
    }

    $stmt = $conexion->prepare('SELECT id, rol FROM usuarios WHERE correo = :correo LIMIT 1');
    $stmt->execute(['correo' => $abogadoCorreo]);
    $abogado = $stmt->fetch();
    if ($abogado && $abogado['rol'] !== 'abogado') {
        throw new RuntimeException('El correo de prueba del abogado ya pertenece a otro rol.');
    }

    if (!$abogado) {
        $stmt = $conexion->prepare(
            "INSERT INTO usuarios (nombre, correo, password, rol)
             VALUES (:nombre, :correo, :password, 'abogado')"
        );
        $stmt->execute([
            'nombre' => $abogadoNombre,
            'correo' => $abogadoCorreo,
            'password' => password_hash($abogadoPassword, PASSWORD_DEFAULT),
        ]);
        $abogadoId = (int)$conexion->lastInsertId();
    } else {
        $abogadoId = (int)$abogado['id'];
        $stmt = $conexion->prepare(
            "UPDATE usuarios SET nombre = :nombre, password = :password
             WHERE id = :id AND rol = 'abogado'"
        );
        $stmt->execute([
            'nombre' => $abogadoNombre,
            'password' => password_hash($abogadoPassword, PASSWORD_DEFAULT),
            'id' => $abogadoId,
        ]);
    }

    $casosPrueba = [
        [
            'titulo' => 'Consulta jurídica de prueba',
            'descripcion' => 'Caso activo de demostración asignado al abogado de prueba.',
            'estado' => 'En Proceso',
        ],
        [
            'titulo' => 'Caso histórico de prueba',
            'descripcion' => 'Caso cerrado de demostración para validar el historial del cliente.',
            'estado' => 'Cerrado',
        ],
    ];

    foreach ($casosPrueba as $caso) {
        $stmt = $conexion->prepare(
            'SELECT id FROM casos WHERE cliente_id = :cliente_id AND titulo = :titulo ORDER BY id LIMIT 1'
        );
        $stmt->execute(['cliente_id' => $clienteId, 'titulo' => $caso['titulo']]);
        $casoId = $stmt->fetchColumn();

        if (!$casoId) {
            $stmt = $conexion->prepare(
                'INSERT INTO casos (titulo, descripcion, estado, usuario_id, cliente_id)
                 VALUES (:titulo, :descripcion, :estado, :usuario_id, :cliente_id)'
            );
            $stmt->execute([
                'titulo' => $caso['titulo'],
                'descripcion' => $caso['descripcion'],
                'estado' => $caso['estado'],
                'usuario_id' => $abogadoId,
                'cliente_id' => $clienteId,
            ]);
            $casoId = (int)$conexion->lastInsertId();
        } else {
            $casoId = (int)$casoId;
            $stmt = $conexion->prepare(
                'UPDATE casos SET descripcion = :descripcion, estado = :estado, usuario_id = :usuario_id
                 WHERE id = :id AND cliente_id = :cliente_id'
            );
            $stmt->execute([
                'descripcion' => $caso['descripcion'],
                'estado' => $caso['estado'],
                'usuario_id' => $abogadoId,
                'id' => $casoId,
                'cliente_id' => $clienteId,
            ]);
        }
        $caso['id'] = $casoId;
        $casosCreados[] = $caso;
    }

    $conexion->commit();

    echo "Cliente: {$clienteNombre}\n";
    echo "Correo: {$clienteCorreo}\n";
    echo "Contrasena: {$clientePassword}\n\n";
    echo "Abogado asignado: {$abogadoNombre} ({$abogadoCorreo})\n";
    foreach ($casosCreados as $caso) {
        echo "Caso #{$caso['id']}: {$caso['titulo']} - {$caso['estado']}\n";
    }
} catch (PDOException | RuntimeException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    fwrite(STDERR, "No se pudieron crear los datos de prueba: {$e->getMessage()}\n");
    exit(1);
}
