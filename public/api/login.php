<?php
// API a) Login.  POST {"correo": "...", "password": "..."}
//   -> {"ok": true, "token": "...", "usuario": {...}, "conductor": {...}, "vehiculos": [...]}
// Devuelve tambien la lista de vehiculos activos para que la app trabaje sin Internet.
declare(strict_types=1);
require __DIR__ . '/../../src/api.php';

api_metodo('POST');
$in = api_cuerpo() ?: $_POST;
$correo = strtolower(trim((string) ($in['correo'] ?? '')));
$clave  = (string) ($in['password'] ?? '');
if ($correo === '' || $clave === '') {
    api_error(400, 'Se requieren correo y password.');
}

$u = q('SELECT * FROM usuarios WHERE lower(correo) = ? AND activo', [$correo])->fetch();
if (!$u || !password_verify($clave, $u['clave_hash'])) {
    api_error(401, 'Correo o contraseña incorrectos.');
}
$conductor = conductor_de_usuario($u);
if ($conductor && !$conductor['activo']) {
    api_error(403, 'El conductor está inactivo.');
}

q('DELETE FROM api_tokens WHERE expira_en < now()');
$token = bin2hex(random_bytes(32));
$dias = (int) config('api_token_dias');
$expira = q(
    "INSERT INTO api_tokens (token_hash, usuario_id, expira_en) VALUES (?, ?, now() + make_interval(days => ?))
     RETURNING to_char(expira_en, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS e",
    [hash('sha256', $token), $u['id'], $dias]
)->fetchColumn();

$vehiculos = q(
    'SELECT v.id, v.placa, v.tipo, v.marca, v.modelo, v.combustible, v.capacidad_tanque, v.rendimiento, k.km_actual
     FROM vehiculos v JOIN (' . SQL_KM_ACTUAL . ') k ON k.id = v.id WHERE v.activo ORDER BY v.placa'
)->fetchAll();
foreach ($vehiculos as &$v) {
    $v['capacidad_tanque'] = num($v['capacidad_tanque']);
    $v['rendimiento'] = num($v['rendimiento']);
    $v['km_actual'] = (int) $v['km_actual'];
}
unset($v);

api_json([
    'ok' => true,
    'token' => $token,
    'expira' => $expira,
    'fecha_servidor' => date('Y-m-d\TH:i:s'),
    'usuario' => ['id' => $u['id'], 'nombre' => $u['nombre'], 'correo' => $u['correo'], 'rol' => $u['rol']],
    'conductor' => $conductor ? ['id' => $conductor['id'], 'nombre' => $conductor['nombre'], 'cedula' => $conductor['cedula'], 'licencia' => $conductor['licencia']] : null,
    'vehiculos' => $vehiculos,
    'tipos_combustible' => array_keys(COMBUSTIBLES),
]);
