<?php
// Soporte comun de las paginas Web: sesion, autenticacion, CSRF y plantilla.
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/logica.php';

session_name('GVSESSID');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

function usuario_actual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/** Exige sesion iniciada (el aplicativo Web es para supervisores). */
function requerir_login(): array
{
    $u = usuario_actual();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_verificar(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Solicitud no válida (token CSRF). Regrese e intente de nuevo.');
    }
}

function es_post(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return false;
    }
    csrf_verificar();
    return true;
}

function aviso(string $msg, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = [$tipo, $msg];
}

function redirigir(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Menu principal. */
const MENU = [
    'ordenes.php'     => 'Órdenes de trabajo',
    'finalizar.php'   => 'Finalizar órdenes',
    'resumen.php'     => 'Resumen',
    'combustible.php' => 'Combustible',
    'rutas.php'       => 'Hojas de ruta',
    'usuarios.php'    => 'Usuarios',
    'vehiculos.php'   => 'Vehículos',
    'trabajos.php'    => 'Trabajos',
];

/** Paginas que marcan como activa otra opcion del menu. */
const MENU_ALIAS = ['orden.php' => 'ordenes.php'];

function cabecera(string $titulo): void
{
    $u = usuario_actual();
    $actual = basename($_SERVER['SCRIPT_NAME']);
    $actual = MENU_ALIAS[$actual] ?? $actual;
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titulo) ?> · Gestión de Vehículos</title>
<link rel="stylesheet" href="assets/app.css">
<script src="assets/app.js" defer></script>
</head>
<body>
<?php if ($u): ?>
<header class="barra">
  <div class="marca">🚙 Gestión de Vehículos</div>
  <nav>
    <?php foreach (MENU as $url => $nombre): ?>
      <a href="<?= $url ?>"<?= $url === $actual ? ' class="activo"' : '' ?>><?= h($nombre) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="sesion"><?= h($u['nombre']) ?> · <a href="logout.php">Salir</a></div>
</header>
<?php endif; ?>
<main>
<h1><?= h($titulo) ?></h1>
<?php foreach ($_SESSION['avisos'] ?? [] as [$tipo, $msg]): ?>
  <div class="aviso <?= h($tipo) ?>"><?= h($msg) ?></div>
<?php endforeach;
    unset($_SESSION['avisos']);
}

function pie(): void
{
    echo "</main>\n<footer>" . h(config('empresa')) . " · Sistema de Gestión de Vehículos</footer>\n</body>\n</html>\n";
}

/** Selector de mes y anio (formulario GET). $extra: otros parametros a conservar. */
function selector_mes_html(int $anio, int $mes, array $extra = [], string $botones = ''): void
{
    $anios = range((int) date('Y') + 0, 2020);
    if (!in_array($anio, $anios, true)) {
        $anios[] = $anio;
    }
    $prev = strtotime(sprintf('%04d-%02d-01 -1 month', $anio, $mes));
    $sig = strtotime(sprintf('%04d-%02d-01 +1 month', $anio, $mes));
    $url = fn(int $t) => '?' . h(http_build_query(['anio' => date('Y', $t), 'mes' => date('n', $t)] + $extra));
    ?>
<form method="get" class="tarjeta filtros no-imprimir">
  <?php foreach ($extra as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
  <label>Mes <select name="mes" onchange="this.form.submit()"><?= opciones(MESES, $mes) ?></select></label>
  <label>Año <select name="anio" onchange="this.form.submit()"><?= opciones(array_combine($anios, $anios), $anio) ?></select></label>
  <span class="rapidos">
    <a href="<?= $url($prev) ?>">← Mes anterior</a>
    <a href="<?= $url($sig) ?>">Mes siguiente →</a>
    <a href="<?= $url(time()) ?>">Mes actual</a>
  </span>
  <?= $botones ?>
</form>
<?php
}

/** Envia un archivo CSV (separado por ";") y termina. */
function enviar_csv(string $archivo, array $encabezado, iterable $filas): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF"); // BOM para que Excel reconozca UTF-8
    fputcsv($f, $encabezado, ';');
    foreach ($filas as $fila) {
        fputcsv($f, $fila, ';');
    }
    exit;
}

/** Numeros para CSV con coma decimal (configuracion regional de Excel en espanol). */
function csv_num($v, int $dec = 2): string
{
    return $v === null || $v === '' ? '' : number_format((float) $v, $dec, ',', '');
}

/** Etiqueta del vehiculo: icono + placa. */
function vehiculo_txt(array $v, bool $conModelo = false): string
{
    $tipo = $v['tipo'] ?? $v['tipo_vehiculo'] ?? '';
    return (ICONOS_VEHICULO[$tipo] ?? '') . ' ' . $v['placa'] . ($conModelo ? ' · ' . $v['marca'] . ' ' . $v['modelo'] : '');
}

/** JSON seguro para incrustar dentro de <script>. */
function json_js($v): string
{
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function opciones(array $filas, $seleccion, string $vacio = ''): string
{
    $html = $vacio !== '' ? '<option value="">' . h($vacio) . '</option>' : '';
    foreach ($filas as $id => $nombre) {
        $sel = (string) $id === (string) $seleccion ? ' selected' : '';
        $html .= '<option value="' . h($id) . '"' . $sel . '>' . h($nombre) . '</option>';
    }
    return $html;
}

/**
 * Grafico de barras verticales en SVG (una sola serie).
 * $datos: [etiqueta => valor]. Etiquetas inclinadas, valor sobre cada barra y
 * descripcion emergente (title) al pasar el mouse. $formato da el texto de cada valor.
 */
function grafico_barras(array $datos, string $titulo, ?callable $formato = null, string $vacio = 'No hay datos para mostrar.'): string
{
    $n = count($datos);
    if ($n === 0) {
        return '<p class="suave">' . h($vacio) . '</p>';
    }
    $formato ??= fn($v) => (string) (int) $v;
    $datos = array_map('floatval', $datos);
    $paso = 38;                     // ancho de cada columna
    $anchoBarra = 24;
    $altoPlot = 240;
    $angulo = 40;                   // inclinacion de las etiquetas
    $anchoLetra = 6.3;              // aproximado para 11px
    $cos = cos(deg2rad($angulo));
    $sin = sin(deg2rad($angulo));

    $etiquetas = array_map('strval', array_keys($datos));
    $largos = array_map(fn($e) => mb_strlen($e) * $anchoLetra, $etiquetas);
    // Margen izquierdo suficiente para que la etiqueta inclinada de las primeras barras no se corte
    $izq = 44;
    foreach ($largos as $i => $l) {
        $izq = max($izq, (int) ceil($l * $cos - $i * $paso - $paso / 2 + 6));
    }
    $sup = 22;
    $inf = (int) ceil(max($largos) * $sin) + 22;
    $ancho = $izq + $n * $paso + 12;
    $alto = $sup + $altoPlot + $inf;

    // Escala con un maximo "redondo"
    $max = max(1, ...array_values($datos));
    $mag = 10 ** floor(log10($max / 5));
    $pasoEje = max(1, ceil($max / 5 / $mag) * $mag);
    foreach ([1, 2, 5, 10] as $f) {
        if ($f * $mag >= $max / 5) {
            $pasoEje = max(1, $f * $mag);
            break;
        }
    }
    $tope = ceil($max / $pasoEje) * $pasoEje;
    $y = fn($v) => $sup + $altoPlot - $v / $tope * $altoPlot;
    $base = $sup + $altoPlot;

    $svg = sprintf('<svg class="grafico" viewBox="0 0 %d %d" width="%d" role="img" aria-label="%s">', $ancho, $alto, $ancho, h($titulo));
    for ($v = 0; $v <= $tope; $v += $pasoEje) {
        $yy = round($y($v), 1);
        $svg .= sprintf('<line class="g-rejilla" x1="%d" x2="%d" y1="%s" y2="%s"/>', $izq, $ancho - 8, $yy, $yy);
        $svg .= sprintf('<text class="g-eje" x="%d" y="%s" text-anchor="end" dy="4">%s</text>', $izq - 8, $yy, h(numero_es($v)));
    }
    $i = 0;
    foreach ($datos as $etiqueta => $valor) {
        $cx = $izq + $i * $paso + $paso / 2;
        $x0 = $cx - $anchoBarra / 2;
        $svg .= '<g class="g-columna"><title>' . h($etiqueta) . ': ' . h($formato($valor)) . '</title>';
        $svg .= sprintf('<rect class="g-hit" x="%s" y="%d" width="%d" height="%d"/>', $cx - $paso / 2, $sup, $paso, $altoPlot);
        if ($valor > 0) {
            $yt = $y($valor);
            $r = min(4, ($base - $yt) / 2, $anchoBarra / 2);
            // Barra con las esquinas superiores redondeadas y la base recta
            $svg .= sprintf(
                '<path class="g-barra" d="M%1$s %2$s V%3$s Q%1$s %4$s %5$s %4$s H%6$s Q%7$s %4$s %7$s %3$s V%2$s Z"/>',
                round($x0, 1), $base, round($yt + $r, 1), round($yt, 1), round($x0 + $r, 1), round($x0 + $anchoBarra - $r, 1), round($x0 + $anchoBarra, 1)
            );
        } else {
            $yt = $base;
        }
        $svg .= sprintf('<text class="g-valor" x="%s" y="%s" text-anchor="middle">%s</text>', $cx, round($yt - 6, 1), h($formato($valor)));
        $svg .= sprintf(
            '<text class="g-etiqueta" text-anchor="end" transform="translate(%s %d) rotate(-%d)">%s</text></g>',
            $cx + 4, $base + 14, $angulo, h($etiqueta)
        );
        $i++;
    }
    $svg .= sprintf('<line class="g-base" x1="%d" x2="%d" y1="%d" y2="%d"/>', $izq, $ancho - 8, $base, $base);
    return '<div class="grafico-scroll">' . $svg . '</svg></div>';
}
