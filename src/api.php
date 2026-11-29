<?php
// Soporte comun del API para la app movil (respuestas JSON y token Bearer).
declare(strict_types=1);

require_once __DIR__ . '/logica.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

set_exception_handler(function (Throwable $e): void {
    error_log('API: ' . $e);
    api_error(500, 'Error interno del servidor.');
});

function api_json(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(int $codigo, string $mensaje): void
{
    api_json(['ok' => false, 'error' => $mensaje], $codigo);
}

function api_metodo(string $metodo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $metodo) {
        header('Allow: ' . $metodo);
        api_error(405, "Método no permitido. Use $metodo.");
    }
}

/** Cuerpo JSON de la peticion como array (o [] si no es JSON). */
function api_cuerpo(): array
{
    $datos = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($datos) ? $datos : [];
}

/** Valida el token "Authorization: Bearer <token>" y devuelve el usuario. */
function api_usuario(): array
{
    $cab = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($cab === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $cab = $v;
            }
        }
    }
    $token = preg_match('/^Bearer\s+(\S+)$/i', $cab, $m) ? $m[1] : ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? '');
    if ($token === '') {
        api_error(401, 'Falta el token de acceso.');
    }
    $u = q(
        'SELECT u.id, u.nombre, u.correo, u.rol FROM api_tokens k JOIN usuarios u ON u.id = k.usuario_id
         WHERE k.token_hash = ? AND k.expira_en > now() AND u.activo',
        [hash('sha256', $token)]
    )->fetch();
    if (!$u) {
        api_error(401, 'Token no válido o expirado. Inicie sesión nuevamente.');
    }
    return $u;
}

/** Usuario conductor del token (los supervisores tambien pueden enviar datos de prueba). */
function api_conductor(array $u): ?array
{
    return conductor_de_usuario($u);
}

/**
 * Procesa una descarga de registros desde la app: {"<clave>": [ {...}, ... ]}.
 * $guardar(array $registro): [id, nuevo]. Cada resultado lleva el id_app que mando la app
 * (o su posicion "indice") para que la app borre localmente los que tengan ok = true.
 */
function api_descarga(string $clave, callable $guardar): void
{
    api_metodo('POST');
    $u = api_usuario();
    $conductor = api_conductor($u);
    $in = api_cuerpo();
    if (!isset($in[$clave]) || !is_array($in[$clave]) || !array_is_list($in[$clave])) {
        api_error(400, "Formato no válido: se espera {\"$clave\": [...]}.");
    }
    if (count($in[$clave]) > (int) config('api_max_registros')) {
        api_error(413, 'Demasiados registros en una sola descarga (máximo ' . config('api_max_registros') . ').');
    }
    $resultados = [];
    foreach ($in[$clave] as $i => $d) {
        $r = ['indice' => $i, 'id_app' => is_array($d) && is_scalar($d['id_app'] ?? null) ? (string) $d['id_app'] : null];
        try {
            if (!is_array($d)) {
                throw new RuntimeException('Registro no válido.');
            }
            [$id, $nuevo] = $guardar($d, $u, $conductor);
            $r += ['ok' => true, 'id' => $id];
            if (!$nuevo) {
                $r['mensaje'] = 'Ya se había recibido.';
            }
        } catch (RuntimeException $e) {
            $r += ['ok' => false, 'error' => $e->getMessage()];
        }
        $resultados[] = $r;
    }
    api_json([
        'ok' => true,
        'recibidos' => count($resultados),
        'registrados' => count(array_filter($resultados, fn($r) => $r['ok'])),
        'resultados' => $resultados,
    ]);
}
