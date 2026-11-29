<?php
// Configuracion del sistema. Los valores se pueden sobreescribir con variables de
// entorno (GV_DB_HOST, ...) o creando config/config.local.php que devuelva un array.

$config = [
    'db' => [
        'host'     => getenv('GV_DB_HOST') ?: 'localhost',
        'port'     => getenv('GV_DB_PORT') ?: '5432',
        'name'     => getenv('GV_DB_NAME') ?: 'gestion_vehiculos',
        'user'     => getenv('GV_DB_USER') ?: 'vehiculos',
        'password' => getenv('GV_DB_PASSWORD') ?: 'vehiculos',
    ],
    'empresa'       => 'Empresa Pública de Agua Potable',
    'zona_horaria'  => 'America/Guayaquil',
    // Duracion del token de la app movil, en dias
    'api_token_dias' => 30,
    // Maximo de registros por descarga desde la app
    'api_max_registros' => 500,
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}
return $config;
