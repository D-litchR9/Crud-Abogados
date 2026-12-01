<?php

return [
    // Copie este archivo como correo.local.php y configure los datos de su proveedor.
    // Para Gmail, use una contraseña de aplicación; no use la contraseña normal.
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'cuenta.remitente@gmail.com',
    'password' => 'REEMPLAZAR_POR_CONTRASENA_DE_APLICACION',
    'encryption' => 'tls',
    'from_email' => 'cuenta.remitente@gmail.com',
    'from_name' => 'Malvados y Asociados',
    'base_url' => 'http://localhost/Crud-Abogados-branchMalagon/Crud-Abogados-malagon',
    'environment' => 'local',
];
