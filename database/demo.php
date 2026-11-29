<?php
// Datos de demostracion (OPCIONAL, solo para pruebas): vehiculos, conductores, ordenes de
// trabajo, consumos de combustible y hojas de ruta de los ultimos meses.
//   php database/demo.php
// Conductores: conductor1@demo.local ... conductor4@demo.local, contraseña "demo12345".
// Se puede ejecutar una sola vez (si ya hay ordenes de demostracion no hace nada).
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo por línea de comandos.');
}
require __DIR__ . '/../src/logica.php';
mt_srand(2026);

if (q("SELECT 1 FROM ordenes_trabajo WHERE numero LIKE 'DEMO-%' LIMIT 1")->fetch()) {
    exit("Los datos de demostración ya están cargados.\n");
}

$hash = password_hash('demo12345', PASSWORD_DEFAULT);
$conductores = [];
foreach (['Juan Pérez', 'Luis Andrade', 'Carlos Vera', 'Pedro Mora'] as $i => $n) {
    $uid = q(
        "INSERT INTO usuarios (nombre, correo, clave_hash, rol) VALUES (?, ?, ?, 'conductor')
         ON CONFLICT (correo) DO UPDATE SET nombre = EXCLUDED.nombre RETURNING id",
        [$n, 'conductor' . ($i + 1) . '@demo.local', $hash]
    )->fetchColumn();
    $conductores[] = q(
        "INSERT INTO conductores (usuario_id, nombre, cedula, licencia, licencia_vence, telefono) VALUES (?, ?, ?, ?, ?, ?)
         ON CONFLICT (usuario_id) DO UPDATE SET nombre = EXCLUDED.nombre RETURNING id, usuario_id",
        [$uid, $n, '17' . str_pad((string) (10000000 + $i * 1234567), 8, '0', STR_PAD_LEFT), ['C', 'D', 'E', 'G'][$i],
         date('Y-m-d', strtotime(['+2 years', '+20 days', '+1 year', '-10 days'][$i])), '09' . mt_rand(80000000, 99999999)]
    )->fetch();
}

$flota = [
    ['PEA-1021', 'furgon', 'Chevrolet', 'N300 Max', 2019, 84200, 11.6, 32, 'gasolina'],
    ['PEA-1188', 'furgon', 'Hyundai', 'H100', 2021, 45100, 17.2, 30, 'diesel'],
    ['PEB-2045', 'furgon', 'JAC', 'Sunray', 2022, 23500, 18.5, 28, 'diesel'],
    ['IA-512B', 'moto', 'Honda', 'XR150L', 2022, 15300, 3.4, 95, 'gasolina'],
    ['IA-733C', 'moto', 'Suzuki', 'DR200', 2020, 31200, 3.2, 90, 'gasolina'],
    ['PMA-0907', 'retroexcavadora', 'Caterpillar', '416F2', 2018, 6400, 42.0, 2.6, 'diesel'],
];
$veh = [];
foreach ($flota as [$placa, $tipo, $marca, $modelo, $anio, $odo, $cap, $ren, $comb]) {
    $veh[] = q(
        'INSERT INTO vehiculos (placa, tipo, marca, modelo, anio, odometro_inicial, capacidad_tanque, rendimiento, combustible)
         VALUES (?,?,?,?,?,?,?,?,?) ON CONFLICT (placa) DO UPDATE SET marca = EXCLUDED.marca RETURNING *',
        [$placa, $tipo, $marca, $modelo, $anio, $odo, $cap, $ren, $comb]
    )->fetch();
}

$trabajos = q('SELECT id FROM trabajos_mecanicos WHERE activo ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$sup = q("SELECT id FROM usuarios WHERE rol = 'supervisor' ORDER BY id LIMIT 1")->fetchColumn() ?: null;
$talleres = ['Ing. Marco Salazar', 'Ing. Diana Ruiz'];
$tecnicos = ['Mario Guamán', 'Jorge Quishpe', 'Andrés Toapanta', 'Wilson Chicaiza'];
$destinos = ['Planta de tratamiento El Placer', 'Tanque de reserva Norte', 'Captación Río Pita', 'Bodega central', 'Sector La Magdalena',
    'Sector Chillogallo', 'Oficinas matriz', 'Estación de bombeo Sur', 'Barrio San Juan', 'Reparación de matriz Av. Maldonado'];

$pdo = db();
$pdo->beginTransaction();
$km = array_column($veh, 'odometro_inicial', 'id');
$ultCarga = $km; // km de la ultima carga de cada vehiculo
$n = 0;
// 210 dias hacia atras hasta hoy
for ($d = 210; $d >= 0; $d--) {
    $fecha = date('Y-m-d', strtotime("-$d days"));
    $dow = (int) date('N', strtotime($fecha));
    if ($dow >= 6) {
        continue;
    }
    foreach ($veh as $v) {
        if (mt_rand(1, 100) > 80) {
            continue; // el vehiculo no salio ese dia
        }
        $c = $conductores[mt_rand(0, 3)];
        $moto = $v['tipo'] === 'moto';
        $retro = $v['tipo'] === 'retroexcavadora';
        // Hojas de ruta: 1 a 3 viajes
        $h = mt_rand(7, 8) * 60 + mt_rand(0, 45);
        for ($j = 0, $viajes = mt_rand(1, 3); $j < $viajes; $j++) {
            $dist = $retro ? mt_rand(2, 8) : mt_rand($moto ? 8 : 12, $moto ? 45 : 70);
            $dur = mt_rand(50, 200);
            $abierto = $d < 2 && $j === $viajes - 1 && mt_rand(0, 2) === 0;
            q(
                'INSERT INTO hojas_ruta (vehiculo_id, conductor_id, fecha, hora_ingreso, km_inicio, lugar_destino, hora_fin, km_fin, observaciones, id_app, enviado_por)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$v['id'], $c['id'], $fecha, sprintf('%02d:%02d', intdiv($h, 60), $h % 60), $km[$v['id']], $destinos[mt_rand(0, 9)],
                 $abierto ? null : sprintf('%02d:%02d', intdiv($h + $dur, 60) % 24, ($h + $dur) % 60), $abierto ? null : $km[$v['id']] + $dist,
                 mt_rand(1, 8) === 1 ? 'Tráfico en la vía' : null, 'demo-h-' . (++$n), $c['usuario_id']]
            );
            $km[$v['id']] += $dist;
            $h += $dur + mt_rand(15, 60);
        }
        // Carga de combustible cada ~4 dias de uso
        $ini = $ultCarga[$v['id']];
        if ($km[$v['id']] - $ini > ($retro ? 20 : 60) && mt_rand(1, 3) === 1) {
            $ultCarga[$v['id']] = $km[$v['id']];
            $rend = (float) $v['rendimiento'] * mt_rand(78, 110) / 100;
            $gal = round(max(1, ($km[$v['id']] - $ini) / $rend), 3);
            $gal = min($gal, (float) $v['capacidad_tanque'] * 0.95);
            $precio = $v['combustible'] === 'diesel' ? 1.797 : 2.72;
            q(
                'INSERT INTO consumos_combustible (vehiculo_id, conductor_id, fecha, km_inicial, km_final, numero_vale, valor_total, tipo_combustible, galones, id_app, enviado_por)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$v['id'], $c['id'], $fecha, $ini, $km[$v['id']], str_pad((string) mt_rand(1, 99999), 6, '0', STR_PAD_LEFT),
                 round($gal * $precio, 2), $v['combustible'], $gal, 'demo-c-' . (++$n), $c['usuario_id']]
            );
        }
    }
}

// Ordenes de trabajo: preventivas cada ~45 dias por vehiculo y algunas correctivas
$num = 0;
foreach ($veh as $v) {
    for ($d = 200; $d >= 0; $d -= mt_rand(25, 60)) {
        foreach (mt_rand(1, 3) === 1 ? ['preventivo', 'correctivo'] : ['preventivo'] as $tipo) {
            $fecha = date('Y-m-d', strtotime('-' . ($tipo === 'correctivo' ? max(0, $d - mt_rand(5, 20)) : $d) . ' days'));
            $id = q(
                'INSERT INTO ordenes_trabajo (numero, tipo_mantenimiento, fecha, vehiculo_id, kilometraje, observacion, creado_por)
                 VALUES (?,?,?,?,?,?,?) RETURNING id',
                [sprintf('DEMO-%04d', ++$num), $tipo, $fecha, $v['id'], null, $tipo === 'correctivo' ? 'Ruido reportado por el conductor' : null, $sup]
            )->fetchColumn();
            $lista = (array) array_rand(array_flip($trabajos), mt_rand(1, 4));
            foreach ($lista as $t) {
                q('INSERT INTO orden_trabajos (orden_id, trabajo_id) VALUES (?, ?)', [$id, $t]);
            }
            $fin = date('Y-m-d', strtotime($fecha . ' +' . mt_rand(0, 3) . ' days'));
            if ($fin <= date('Y-m-d', strtotime('-2 days')) && mt_rand(1, 10) > 1) {
                q(
                    "UPDATE ordenes_trabajo SET estado='finalizada', fecha_fin=?, detalles=?, responsable_taller=?, conductor_id=?, tecnico=?,
                            costo=?, finalizado_por=?, finalizado_en=now() WHERE id=?",
                    [$fin, 'Trabajos realizados sin novedad.', $talleres[mt_rand(0, 1)], $conductores[mt_rand(0, 3)]['id'],
                     $tecnicos[mt_rand(0, 3)], mt_rand(25, 380) + mt_rand(0, 99) / 100, $sup, $id]
                );
            }
        }
    }
}
$pdo->commit();
printf("Demo: %d vehículos, %d conductores, %d órdenes, %d consumos, %d hojas de ruta.\n", count($veh), count($conductores), $num,
    q("SELECT COUNT(*) FROM consumos_combustible WHERE id_app LIKE 'demo-%'")->fetchColumn(),
    q("SELECT COUNT(*) FROM hojas_ruta WHERE id_app LIKE 'demo-%'")->fetchColumn());
