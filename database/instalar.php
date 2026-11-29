<?php
// Instalador por linea de comandos: crea las tablas, los trabajos mecanicos iniciales
// y el primer usuario supervisor.
//   php database/instalar.php correo@empresa.gob.ec "Nombre Supervisor" [contraseña]
// Se puede ejecutar varias veces sin perder datos.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo por línea de comandos.');
}
require __DIR__ . '/../src/bootstrap.php';

db()->exec(file_get_contents(__DIR__ . '/schema.sql'));
echo "Tablas creadas/verificadas.\n";

$trabajos = [
    'Cambio de aceite de motor', 'Cambio de filtro de aceite', 'Cambio de filtro de aire', 'Cambio de filtro de combustible',
    'Revisión y cambio de pastillas de freno', 'Revisión del sistema de frenos', 'Alineación y balanceo', 'Cambio de neumáticos',
    'Revisión de suspensión', 'Revisión del sistema eléctrico', 'Cambio de batería', 'ABC de motor',
    'Cambio de bujías', 'Revisión de embrague', 'Revisión de transmisión', 'Sistema de refrigeración',
    'Engrase general', 'Sistema hidráulico (retroexcavadora)', 'Cambio de banda de distribución', 'Cambio de cadena y piñones (moto)',
];
if (!q('SELECT 1 FROM trabajos_mecanicos LIMIT 1')->fetch()) {
    foreach ($trabajos as $nombre) {
        q('INSERT INTO trabajos_mecanicos (nombre) VALUES (?)', [$nombre]);
    }
    echo "Trabajos mecánicos iniciales creados.\n";
}

$correo = strtolower($argv[1] ?? '');
if ($correo === '') {
    echo "No se indicó correo: no se creó usuario supervisor.\n";
    exit(0);
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Correo no válido.\n");
    exit(1);
}
$nombre = $argv[2] ?? 'Supervisor';
$clave = $argv[3] ?? bin2hex(random_bytes(6));
if (strlen($clave) < 8) {
    fwrite(STDERR, "La contraseña debe tener al menos 8 caracteres.\n");
    exit(1);
}
q(
    "INSERT INTO usuarios (nombre, correo, clave_hash, rol) VALUES (?, ?, ?, 'supervisor')
     ON CONFLICT (correo) DO UPDATE SET clave_hash = EXCLUDED.clave_hash, activo = TRUE, rol = 'supervisor'",
    [$nombre, $correo, password_hash($clave, PASSWORD_DEFAULT)]
);
echo "Supervisor listo: $correo" . (isset($argv[3]) ? '' : "  contraseña: $clave") . "\n";
