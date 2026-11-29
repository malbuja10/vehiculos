<?php
// c) Resumen mensual y anual de Ordenes de Trabajo (sin contar las anuladas).
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

$anios = q("SELECT DISTINCT EXTRACT(YEAR FROM fecha)::int FROM ordenes_trabajo WHERE estado <> 'anulada' ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
$anio = (int) ($_GET['anio'] ?? date('Y'));
if (!in_array($anio, $anios, true)) {
    $anios[] = $anio;
    rsort($anios);
}

// Ordenes por mes de la orden: tipo de mantenimiento y estado
$vacio = ['total' => 0, 'preventivo' => 0, 'correctivo' => 0, 'finalizada' => 0, 'pendiente' => 0, 'costo' => 0.0];
$porMes = array_fill(1, 12, $vacio);
foreach (q(
    "SELECT EXTRACT(MONTH FROM fecha)::int AS mes, COUNT(*) AS total,
            COUNT(*) FILTER (WHERE tipo_mantenimiento = 'preventivo') AS preventivo,
            COUNT(*) FILTER (WHERE tipo_mantenimiento = 'correctivo') AS correctivo,
            COUNT(*) FILTER (WHERE estado = 'finalizada') AS finalizada,
            COUNT(*) FILTER (WHERE estado = 'pendiente') AS pendiente,
            COALESCE(SUM(costo), 0) AS costo
     FROM ordenes_trabajo WHERE estado <> 'anulada' AND EXTRACT(YEAR FROM fecha) = ? GROUP BY 1",
    [$anio]
) as $f) {
    $porMes[$f['mes']] = array_map('floatval', array_diff_key($f, ['mes' => 1]));
}
$tot = $vacio;
foreach ($porMes as $m) {
    foreach ($tot as $k => $_) {
        $tot[$k] += $m[$k];
    }
}

// Ordenes por vehiculo y mes
$vehiculos = [];
foreach (q(
    "SELECT v.id, v.placa, v.tipo, v.marca, v.modelo, EXTRACT(MONTH FROM o.fecha)::int AS mes, COUNT(*) AS n,
            COUNT(*) FILTER (WHERE o.tipo_mantenimiento = 'correctivo') AS correctivas, COALESCE(SUM(o.costo), 0) AS costo
     FROM ordenes_trabajo o JOIN vehiculos v ON v.id = o.vehiculo_id
     WHERE o.estado <> 'anulada' AND EXTRACT(YEAR FROM o.fecha) = ?
     GROUP BY 1, 2, 3, 4, 5, 6 ORDER BY v.placa",
    [$anio]
) as $f) {
    $vehiculos[$f['id']] ??= ['v' => $f, 'meses' => array_fill(1, 12, 0), 'correctivas' => 0, 'costo' => 0.0];
    $vehiculos[$f['id']]['meses'][$f['mes']] = (int) $f['n'];
    $vehiculos[$f['id']]['correctivas'] += (int) $f['correctivas'];
    $vehiculos[$f['id']]['costo'] += (float) $f['costo'];
}

// Graficos: trabajos mecanicos realizados (ordenes finalizadas, por fecha de finalizacion)
$mesGrafico = (int) ($_GET['mes'] ?? ($anio === (int) date('Y') ? date('n') : 12));
if ($mesGrafico < 1 || $mesGrafico > 12) {
    $mesGrafico = 1;
}
$porTrabajo = function (?int $mes) use ($anio): array {
    return q(
        "SELECT t.nombre, COUNT(o.id) AS n
         FROM trabajos_mecanicos t
         LEFT JOIN orden_trabajos ot ON ot.trabajo_id = t.id
         LEFT JOIN ordenes_trabajo o ON o.id = ot.orden_id AND o.estado = 'finalizada'
              AND EXTRACT(YEAR FROM o.fecha_fin) = ? AND (?::int IS NULL OR EXTRACT(MONTH FROM o.fecha_fin) = ?)
         GROUP BY t.id, t.nombre, t.activo HAVING t.activo OR COUNT(o.id) > 0
         ORDER BY COUNT(o.id) DESC, t.nombre",
        [$anio, $mes, $mes]
    )->fetchAll(PDO::FETCH_KEY_PAIR);
};
$graficoMes = $porTrabajo($mesGrafico);
$graficoAnio = $porTrabajo(null);

// Resumen anual (todos los anios)
$anual = q(
    "SELECT EXTRACT(YEAR FROM fecha)::int AS anio, COUNT(*) AS total,
            COUNT(*) FILTER (WHERE tipo_mantenimiento = 'preventivo') AS preventivo,
            COUNT(*) FILTER (WHERE tipo_mantenimiento = 'correctivo') AS correctivo,
            COUNT(*) FILTER (WHERE estado = 'finalizada') AS finalizadas,
            COUNT(*) FILTER (WHERE estado = 'pendiente') AS pendientes,
            COUNT(DISTINCT vehiculo_id) AS vehiculos, COALESCE(SUM(costo), 0) AS costo
     FROM ordenes_trabajo WHERE estado <> 'anulada' GROUP BY 1 ORDER BY 1 DESC"
)->fetchAll();

$maxMes = max(1, ...array_column($porMes, 'total'));
$pct = fn($a, $b): string => $b ? round(100 * $a / $b) . '%' : '—';
$n = fn($v) => $v ? (int) $v : '<span class="suave">·</span>';

cabecera('Resumen de Órdenes de Trabajo');
?>
<form method="get" class="tarjeta filtros no-imprimir">
  <label>Año <select name="anio" onchange="this.form.submit()"><?= opciones(array_combine($anios, $anios), $anio) ?></select></label>
  <input type="hidden" name="mes" value="<?= $mesGrafico ?>">
  <button type="button" onclick="window.print()">Imprimir</button>
</form>

<div class="indicadores cinco">
  <div class="tarjeta"><span>Órdenes <?= $anio ?></span><b><?= (int) $tot['total'] ?></b></div>
  <div class="tarjeta"><span>Preventivas</span><b><?= (int) $tot['preventivo'] ?></b><small><?= $pct($tot['preventivo'], $tot['total']) ?> del total</small></div>
  <div class="tarjeta"><span>Correctivas</span><b><?= (int) $tot['correctivo'] ?></b><small><?= $pct($tot['correctivo'], $tot['total']) ?> del total</small></div>
  <div class="tarjeta"><span>% Cumplimiento</span><b class="verde"><?= $pct($tot['finalizada'], $tot['total']) ?></b><small><?= (int) $tot['pendiente'] ?> pendientes</small></div>
  <div class="tarjeta"><span>Costo registrado</span><b><?= dinero($tot['costo']) ?></b></div>
</div>

<section class="tarjeta">
  <form method="get" class="grafico-cab">
    <h2>Trabajos mecánicos realizados en <?= MESES[$mesGrafico] ?> de <?= $anio ?> <span class="contador"><?= array_sum($graficoMes) ?></span></h2>
    <input type="hidden" name="anio" value="<?= $anio ?>">
    <label class="no-imprimir">Mes <select name="mes" onchange="this.form.submit()"><?= opciones(MESES, $mesGrafico) ?></select></label>
  </form>
  <?= grafico_barras($graficoMes, 'Trabajos mecánicos realizados en ' . MESES[$mesGrafico] . ' de ' . $anio, null, 'No hay trabajos mecánicos registrados.') ?>
  <p class="suave">Órdenes finalizadas, por fecha de finalización.</p>
</section>

<section class="tarjeta">
  <div class="grafico-cab">
    <h2>Trabajos mecánicos realizados en el año <?= $anio ?> <span class="contador"><?= array_sum($graficoAnio) ?></span></h2>
  </div>
  <?= grafico_barras($graficoAnio, 'Trabajos mecánicos realizados en el año ' . $anio, null, 'No hay trabajos mecánicos registrados.') ?>
</section>

<section class="tarjeta">
  <h2>Resumen mensual <?= $anio ?> — por fecha de la orden</h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Mes</th><th>Total</th><th>Preventivas</th><th>Correctivas</th><th>Finalizadas</th><th>Pendientes</th><th>% Cumplimiento</th><th>Costo</th><th class="izq">Preventivo / correctivo</th></tr></thead>
    <tbody>
    <?php foreach ($porMes as $mes => $m): ?>
      <tr>
        <th><a href="ordenes.php?desde=<?= sprintf('%d-%02d-01', $anio, $mes) ?>&amp;hasta=<?= date('Y-m-t', mktime(0, 0, 0, $mes, 1, $anio)) ?>"><?= MESES[$mes] ?></a></th>
        <td><b><?= (int) $m['total'] ?></b></td>
        <td><?= $n($m['preventivo']) ?></td>
        <td><?= $n($m['correctivo']) ?></td>
        <td><?= $n($m['finalizada']) ?></td>
        <td><?= $n($m['pendiente']) ?></td>
        <td><?= $pct($m['finalizada'], $m['total']) ?></td>
        <td class="nowrap"><?= $m['costo'] ? dinero($m['costo']) : '' ?></td>
        <td class="izq"><div class="barra-apilada" style="width:<?= round(100 * $m['total'] / $maxMes) ?>%">
          <?php foreach (['preventivo' => 'azul', 'correctivo' => 'naranja'] as $k => $clase): if ($m[$k]): ?>
            <span class="f-<?= $clase ?>" style="flex:<?= (int) $m[$k] ?>" title="<?= TIPOS_MANTENIMIENTO[$k] ?>: <?= (int) $m[$k] ?>"></span>
          <?php endif; endforeach; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Total <?= $anio ?></th><td><b><?= (int) $tot['total'] ?></b></td><td><?= (int) $tot['preventivo'] ?></td><td><?= (int) $tot['correctivo'] ?></td>
      <td><?= (int) $tot['finalizada'] ?></td><td><?= (int) $tot['pendiente'] ?></td><td><?= $pct($tot['finalizada'], $tot['total']) ?></td><td class="nowrap"><?= dinero($tot['costo']) ?></td><td></td></tr></tfoot>
  </table>
  </div>
  <p class="leyenda"><span><span class="punto f-azul"></span>Preventivas</span><span><span class="punto f-naranja"></span>Correctivas</span></p>
</section>

<section class="tarjeta">
  <h2>Órdenes por vehículo <?= $anio ?></h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Vehículo</th><?php foreach (MESES as $m): ?><th><?= substr($m, 0, 3) ?></th><?php endforeach; ?><th>Total</th><th>Correctivas</th><th>Costo</th></tr></thead>
    <tbody>
    <?php $totMes = array_fill(1, 12, 0); $totCorr = 0; $totCosto = 0.0;
    foreach ($vehiculos as $vid => $x): $totCorr += $x['correctivas']; $totCosto += $x['costo']; ?>
      <tr>
        <th class="nowrap"><a href="ordenes.php?vehiculo=<?= h($vid) ?>&amp;desde=<?= $anio ?>-01-01&amp;hasta=<?= $anio ?>-12-31"><span class="placa"><?= h(vehiculo_txt($x['v'])) ?></span></a> <small class="suave"><?= h($x['v']['marca']) ?></small></th>
        <?php foreach ($x['meses'] as $mes => $c): $totMes[$mes] += $c; ?><td><?= $n($c) ?></td><?php endforeach; ?>
        <td><b><?= array_sum($x['meses']) ?></b></td>
        <td><?= $x['correctivas'] ?></td>
        <td class="nowrap"><?= $x['costo'] ? dinero($x['costo']) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$vehiculos): ?><tr><td colspan="16" class="suave centro">No hay órdenes en <?= $anio ?>.</td></tr><?php endif; ?>
    </tbody>
    <tfoot><tr><th>Total</th><?php foreach ($totMes as $c): ?><td><?= $c ?></td><?php endforeach; ?><td><b><?= array_sum($totMes) ?></b></td><td><?= $totCorr ?></td><td class="nowrap"><?= dinero($totCosto) ?></td></tr></tfoot>
  </table>
  </div>
</section>

<section class="tarjeta">
  <h2>Resumen anual</h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Año</th><th>Total órdenes</th><th>Preventivas</th><th>Correctivas</th><th>Finalizadas</th><th>Pendientes</th><th>% Cumplimiento</th><th>Vehículos atendidos</th><th>Costo</th></tr></thead>
    <tbody>
    <?php foreach ($anual as $a): ?>
      <tr>
        <th><a href="resumen.php?anio=<?= $a['anio'] ?>&amp;mes=12"><?= $a['anio'] ?></a></th>
        <td><b><?= $a['total'] ?></b></td><td><?= $a['preventivo'] ?></td><td><?= $a['correctivo'] ?></td>
        <td><?= $a['finalizadas'] ?></td><td><?= $a['pendientes'] ?></td><td><?= $pct($a['finalizadas'], $a['total']) ?></td>
        <td><?= $a['vehiculos'] ?></td><td class="nowrap"><?= dinero($a['costo']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$anual): ?><tr><td colspan="9" class="suave centro">Aún no hay órdenes registradas.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
