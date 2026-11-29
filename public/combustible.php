<?php
// d) Resumen mensual de consumos de combustible por vehiculo (datos descargados desde la app).
//    Con ?vehiculo= muestra el detalle de los consumos del vehiculo en el mes.
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

if (es_post() && ($_POST['accion'] ?? '') === 'eliminar') {
    $r = q('DELETE FROM consumos_combustible WHERE id = ? RETURNING numero_vale', [(int) ($_POST['id'] ?? 0)])->fetchColumn();
    aviso($r !== false ? "Consumo con vale N° $r eliminado." : 'El consumo no existe.', $r !== false ? 'ok' : 'error');
    redirigir('combustible.php?' . http_build_query(array_intersect_key($_POST, array_flip(['anio', 'mes', 'vehiculo']))));
}

[$anio, $mes, $desde, $hasta] = mes_elegido();
$vehId = (int) ($_GET['vehiculo'] ?? 0);
$veh = $vehId ? (q('SELECT * FROM vehiculos WHERE id = ?', [$vehId])->fetch() ?: null) : null;

$resumen = q(
    "SELECT v.id, v.placa, v.tipo, v.marca, v.modelo, v.rendimiento, v.capacidad_tanque,
            COUNT(c.id) AS cargas, COALESCE(SUM(c.km_final - c.km_inicial), 0) AS km,
            SUM(c.galones) AS galones, COALESCE(SUM(c.valor_total), 0) AS valor,
            SUM(c.km_final - c.km_inicial) FILTER (WHERE c.galones IS NOT NULL) AS km_con_galones,
            MIN(c.km_inicial) AS km_min, MAX(c.km_final) AS km_max
     FROM vehiculos v JOIN consumos_combustible c ON c.vehiculo_id = v.id AND c.fecha BETWEEN ? AND ?
     GROUP BY v.id ORDER BY v.placa",
    [$desde, $hasta]
)->fetchAll();

$detalle = q(
    'SELECT c.*, v.placa, v.tipo, v.marca, v.modelo, v.capacidad_tanque, v.rendimiento, d.nombre AS conductor
     FROM consumos_combustible c JOIN vehiculos v ON v.id = c.vehiculo_id LEFT JOIN conductores d ON d.id = c.conductor_id
     WHERE c.fecha BETWEEN ? AND ?' . ($veh ? ' AND c.vehiculo_id = ' . (int) $veh['id'] : '') . '
     ORDER BY v.placa, c.fecha, c.km_inicial',
    [$desde, $hasta]
)->fetchAll();

if (($_GET['formato'] ?? '') === 'csv') {
    enviar_csv(sprintf('combustible_%04d-%02d%s.csv', $anio, $mes, $veh ? '_' . $veh['placa'] : ''),
        ['Placa', 'Marca', 'Modelo', 'Fecha', 'Conductor', 'Km inicial', 'Km final', 'Km recorridos', 'Número de vale', 'Tipo combustible', 'Galones', 'Valor total', 'Km/galón'],
        array_map(fn($c) => [$c['placa'], $c['marca'], $c['modelo'], $c['fecha'], $c['conductor'], $c['km_inicial'], $c['km_final'],
            $c['km_final'] - $c['km_inicial'], $c['numero_vale'], COMBUSTIBLES[$c['tipo_combustible']], csv_num($c['galones'], 3), csv_num($c['valor_total']),
            $c['galones'] ? csv_num(($c['km_final'] - $c['km_inicial']) / $c['galones']) : ''], $detalle));
}

$tot = ['cargas' => 0, 'km' => 0, 'galones' => 0.0, 'valor' => 0.0];
foreach ($resumen as $r) {
    $tot['cargas'] += $r['cargas'];
    $tot['km'] += $r['km'];
    $tot['galones'] += (float) $r['galones'];
    $tot['valor'] += (float) $r['valor'];
}
$grafico = [];
foreach ($resumen as $r) {
    $grafico[$r['placa']] = (float) $r['valor'];
}
$params = ['anio' => $anio, 'mes' => $mes];
$titulo = 'Consumo de combustible — ' . MESES[$mes] . ' ' . $anio;

/** Rendimiento real frente al esperado, con el porcentaje de desvio. */
function rendimiento_html(?float $real, $esperado): string
{
    if (!$real) {
        return '<span class="suave">—</span>';
    }
    $html = numero_es($real, 1);
    if ($esperado) {
        $desv = round(100 * ($real - (float) $esperado) / (float) $esperado);
        $clase = $desv <= -15 ? 'rojo' : ($desv < 0 ? 'ambar' : 'verde');
        $html .= ' <span class="desvio ' . $clase . '" title="Esperado ' . numero_es($esperado, 1) . ' km/gal">' . ($desv > 0 ? '+' : '') . $desv . '%</span>';
    }
    return $html;
}

cabecera('Consumo de combustible');
selector_mes_html($anio, $mes, $veh ? ['vehiculo' => $veh['id']] : [],
    '<button type="submit" name="formato" value="csv">Exportar CSV</button> <button type="button" onclick="window.print()">Imprimir</button>');
?>
<div class="indicadores">
  <div class="tarjeta"><span>Cargas de combustible</span><b><?= $tot['cargas'] ?></b><small><?= count($resumen) ?> vehículos</small></div>
  <div class="tarjeta"><span>Valor total</span><b><?= dinero($tot['valor']) ?></b></div>
  <div class="tarjeta"><span>Km recorridos</span><b><?= numero_es($tot['km']) ?></b></div>
  <div class="tarjeta"><span>Costo por km</span><b><?= $tot['km'] ? dinero($tot['valor'] / $tot['km']) : '—' ?></b><small><?= $tot['galones'] ? numero_es($tot['galones'], 1) . ' galones' : '' ?></small></div>
</div>

<?php if (!$veh): ?>
<section class="tarjeta">
  <div class="grafico-cab"><h2>Valor de combustible por vehículo — <?= MESES[$mes] . ' ' . $anio ?></h2></div>
  <?= grafico_barras($grafico, $titulo, fn($v) => '$' . number_format($v, 0, ',', '.'), 'No hay consumos de combustible en este mes.') ?>
</section>

<section class="tarjeta">
  <h2>Resumen mensual por vehículo</h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Vehículo</th><th>Cargas</th><th>Km inicial</th><th>Km final</th><th>Km recorridos</th><th>Galones</th><th>Valor total</th><th>Costo / km</th><th>Km/gal real</th><th>Km/gal esperado</th></tr></thead>
    <tbody>
    <?php foreach ($resumen as $r): $real = $r['galones'] && $r['km_con_galones'] ? $r['km_con_galones'] / $r['galones'] : null; ?>
      <tr>
        <th class="nowrap"><a href="?<?= h(http_build_query($params + ['vehiculo' => $r['id']])) ?>"><span class="placa"><?= h(vehiculo_txt($r)) ?></span></a> <small class="suave"><?= h($r['marca'] . ' ' . $r['modelo']) ?></small></th>
        <td><?= $r['cargas'] ?></td>
        <td><?= numero_es($r['km_min']) ?></td>
        <td><?= numero_es($r['km_max']) ?></td>
        <td><b><?= numero_es($r['km']) ?></b></td>
        <td><?= numero_es($r['galones'], 1) ?></td>
        <td class="nowrap"><b><?= dinero($r['valor']) ?></b></td>
        <td class="nowrap"><?= $r['km'] ? dinero($r['valor'] / $r['km']) : '—' ?></td>
        <td class="nowrap"><?= rendimiento_html($real, $r['rendimiento']) ?></td>
        <td><?= numero_es($r['rendimiento'], 1) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$resumen): ?><tr><td colspan="10" class="suave centro">No hay consumos de combustible en <?= MESES[$mes] . ' ' . $anio ?>. Se cargan desde la app móvil.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($resumen): ?>
    <tfoot><tr><th>Total</th><td><?= $tot['cargas'] ?></td><td></td><td></td><td><b><?= numero_es($tot['km']) ?></b></td><td><?= numero_es($tot['galones'], 1) ?></td>
      <td class="nowrap"><b><?= dinero($tot['valor']) ?></b></td><td class="nowrap"><?= $tot['km'] ? dinero($tot['valor'] / $tot['km']) : '' ?></td><td></td><td></td></tr></tfoot>
    <?php endif; ?>
  </table>
  </div>
  <p class="suave">El rendimiento real (km/galón) se calcula con los consumos que traen galones. Desvío: <span class="verde">igual o mejor</span>, <span class="ambar">hasta 15% peor</span>, <span class="rojo">más de 15% peor</span> que el esperado.</p>
</section>
<?php else: ?>
<p class="migas no-imprimir"><a href="?<?= h(http_build_query($params)) ?>">← Todos los vehículos</a></p>
<?php endif; ?>

<section class="tarjeta">
  <h2><?= $veh ? 'Consumos de ' . h(vehiculo_txt($veh, true)) : 'Detalle de consumos' ?> — <?= MESES[$mes] . ' ' . $anio ?> <span class="contador"><?= count($detalle) ?></span></h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Fecha</th><?php if (!$veh): ?><th class="izq">Vehículo</th><?php endif; ?><th class="izq">Conductor</th><th>Km inicial</th><th>Km final</th><th>Km recorridos</th><th class="izq">N° vale</th><th class="izq">Combustible</th><th>Galones</th><th>Valor total</th><th>Km / galón</th><th class="no-imprimir"></th></tr></thead>
    <tbody>
    <?php foreach ($detalle as $c): $km = $c['km_final'] - $c['km_inicial']; ?>
      <tr>
        <th class="nowrap"><?= fecha_es($c['fecha']) ?></th>
        <?php if (!$veh): ?><td class="izq"><span class="placa"><?= h(vehiculo_txt($c)) ?></span></td><?php endif; ?>
        <td class="izq"><?= h($c['conductor']) ?></td>
        <td><?= numero_es($c['km_inicial']) ?></td>
        <td><?= numero_es($c['km_final']) ?></td>
        <td><?= numero_es($km) ?></td>
        <td class="izq"><?= h($c['numero_vale']) ?></td>
        <td class="izq"><?= h(COMBUSTIBLES[$c['tipo_combustible']]) ?></td>
        <td class="nowrap"><?= numero_es($c['galones'], 2) ?><?= $c['galones'] && $c['capacidad_tanque'] && $c['galones'] > $c['capacidad_tanque'] ? ' <span class="rojo" title="Supera la capacidad del tanque (' . numero_es($c['capacidad_tanque'], 1) . ' gal)">⚠</span>' : '' ?></td>
        <td class="nowrap"><?= dinero($c['valor_total']) ?></td>
        <td class="nowrap"><?= $c['galones'] && $km ? rendimiento_html($km / $c['galones'], $c['rendimiento']) : '' ?></td>
        <td class="acciones-fila no-imprimir">
          <form method="post" data-confirmar="¿Eliminar el consumo con vale N° <?= h($c['numero_vale']) ?>? Use esto solo para registros duplicados o erróneos.">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= h($c['id']) ?>">
            <input type="hidden" name="anio" value="<?= $anio ?>"><input type="hidden" name="mes" value="<?= $mes ?>"><?php if ($veh): ?><input type="hidden" name="vehiculo" value="<?= h($veh['id']) ?>"><?php endif; ?>
            <button type="submit" class="enlace">Eliminar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$detalle): ?><tr><td colspan="12" class="suave centro">No hay consumos en este mes.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
