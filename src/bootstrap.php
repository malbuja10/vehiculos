<?php
declare(strict_types=1);

$GLOBALS['config'] = require __DIR__ . '/../config/config.php';
date_default_timezone_set($GLOBALS['config']['zona_horaria']);

function config(string $clave)
{
    $v = $GLOBALS['config'];
    foreach (explode('.', $clave) as $p) {
        $v = $v[$p] ?? null;
    }
    return $v;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $pdo = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$c['name']}",
            $c['user'],
            $c['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec('SET TIME ZONE ' . $pdo->quote(config('zona_horaria')));
    }
    return $pdo;
}

/** Ejecuta una consulta preparada y devuelve el statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** Convierte un valor PHP al literal booleano que espera PostgreSQL. */
function pgbool($v): string
{
    return $v ? 'true' : 'false';
}

/** PDO entrega los DOUBLE PRECISION como texto: se convierten a float (o null). */
function num($v): ?float
{
    return $v === null ? null : (float) $v;
}

function h($s): string
{
    return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Texto del formulario: recortado, o null si viene vacio. */
function texto(?string $s): ?string
{
    $s = trim((string) $s);
    return $s === '' ? null : $s;
}

function fecha_valida(?string $s): ?string
{
    if ($s === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null;
    }
    [$a, $m, $d] = array_map('intval', explode('-', $s));
    return checkdate($m, $d, $a) ? $s : null;
}

function fecha_es(?string $s): string
{
    if (!$s) {
        return '';
    }
    $t = strtotime($s);
    return strlen($s) > 10 ? date('d/m/Y H:i', $t) : date('d/m/Y', $t);
}

function hora_valida(?string $s): ?string
{
    if ($s === null || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s)) {
        return null;
    }
    return substr($s, 0, 5);
}

/** Entero no negativo o null. Acepta "12.345" o "12345". */
function entero($v): ?int
{
    $s = str_replace([' ', '.'], '', trim((string) $v));
    return preg_match('/^\d{1,9}$/', $s) ? (int) $s : null;
}

/** Decimal no negativo o null. Acepta coma o punto decimal. */
function decimal($v): ?float
{
    if (is_int($v) || is_float($v)) {
        return $v >= 0 ? (float) $v : null;
    }
    $s = str_replace([' ', ','], ['', '.'], trim((string) $v));
    return preg_match('/^\d{1,9}(\.\d+)?$/', $s) ? (float) $s : null;
}

function dinero($v): string
{
    return $v === null ? '' : '$' . number_format((float) $v, 2, ',', '.');
}

function numero_es($v, int $dec = 0): string
{
    return $v === null || $v === '' ? '' : number_format((float) $v, $dec, ',', '.');
}

const ESTADOS_ORDEN = ['pendiente' => 'Pendiente', 'finalizada' => 'Finalizada', 'anulada' => 'Anulada'];
const TIPOS_MANTENIMIENTO = ['preventivo' => 'Preventivo', 'correctivo' => 'Correctivo'];
const TIPOS_VEHICULO = ['moto' => 'Moto', 'furgon' => 'Furgón', 'retroexcavadora' => 'Retroexcavadora'];
const ICONOS_VEHICULO = ['moto' => '🏍️', 'furgon' => '🚐', 'retroexcavadora' => '🚜'];
const COMBUSTIBLES = ['diesel' => 'Diésel', 'gasolina' => 'Gasolina'];
const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
