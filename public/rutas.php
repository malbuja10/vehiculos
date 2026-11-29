<?php
// e) Resumen mensual de hojas de ruta por vehiculo (datos descargados desde la app).
//    Con ?vehiculo= muestra el detalle de los viajes del vehiculo en el mes.
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

if (es_post() && ($_POST['accion'] ?? '') === 'eliminar') {
    $r = q('DELETE FROM hojas_ruta WHERE id = ? RETURNING lugar_destino', [(int) ($_POST['id'] ?? 0)])->fetchColumn();
    aviso($r !== false ? "Hoja de ruta a «{$r}» eliminada." : 'La hoja de ruta no existe.', $r !== false ? 'ok' : 'error');
    redirigir('rutas.php?' . http_build_query(array_intersect_key($_POST, array_flip(['anio', 'mes', 'vehiculo']))));
}

[$anio, $mes, $desde, $hasta] = mes_elegido();
$vehId = (int) ($_GET['vehiculo'] ?? 0);
$veh = $vehId ? (q('SELECT * FROM vehiculos WHERE id = ?', [$vehId])->fetch() ?: null) : null;

// Duracion del viaje en minutos (si termina pasada la medianoche se suma un dia)
const SQL_MINUTOS = "CASE WHEN h.hora_fin IS NULL THEN NULL
    ELSE EXTRACT(EPOCH FROM (h.hora_fin - h.hora_ingreso + CASE WHEN h.hora_fin < h.hora_ingreso THEN interval '1 day' ELSE interval '0' END)) / 60 END";

$resumen = q(
    'SELECT v.id, v.placa, v.tipo, v.marca, v.modelo,
            COUNT(h.id) AS viajes, COUNT(DISTINCT h.fecha) AS dias, COUNT(DISTINCT h.conductor_id) AS conductores,
            COALESCE(SUM(h.km_fin - h.km_inicio), 0) AS km, SUM(' . SQL_MINUTOS . ') AS minutos,
            COUNT(*) FILTER (WHERE h.km_fin IS NULL OR h.hora_fin IS NULL) AS abiertos,
            MIN(h.km_inicio) AS km_min, MAX(COALESCE(h.km_fin, h.km_inicio)) AS km_max,
            (SELECT h2.lugar_destino FROM hojas_ruta h2 WHERE h2.vehiculo_id = v.id AND h2.fecha BETWEEN ? AND ?
              GROUP BY 1 ORDER BY COUNT(*) DESC, 1 LIMIT 1) AS destino_frecuente
     FROM vehiculos v JOIN hojas_ruta h ON h.vehiculo_id = v.id AND h.fecha BETWEEN ? AND ?
     GROUP BY v.id ORDER BY v.placa',
    [$desde, $hasta, $desde, $hasta]
)->fetchAll();

$detalle = q(
    'SELECT h.*, ' . SQL_MINUTOS . ' AS minutos, v.placa, v.tipo, v.marca, v.modelo, d.nombre AS conductor
     FROM hojas_ruta h JOIN vehiculos v ON v.id = h.vehiculo_id LEFT JOIN conductores d ON d.id = h.conductor_id
     WHERE h.fecha BETWEEN ? AND ?' . ($veh ? ' AND h.vehiculo_id = ' . (int) $veh['id'] : '') . '
     ORDER BY v.placa, h.fecha, h.hora_ingreso',
    [$desde, $hasta]
)->fetchAll();

$horas = fn($min): string => $min === null ? '' : sprintf('%d:%02d', intdiv((int) round((float) $min), 60), (int) round((float) $min) % 60);
$hora = fn($t): string => $t === null ? '' : substr($t, 0, 5);

if (($_GET['formato'] ?? '') === 'csv') {
    enviar_csv(sprintf('hojas_ruta_%04d-%02d%s.csv', $anio, $mes, $veh ? '_' . $veh['placa'] : ''),
        ['Placa', 'Marca', 'Modelo', 'Fecha', 'Conductor', 'Hora ingreso', 'Km inicio', 'Lugar de destino', 'Hora fin', 'Km fin', 'Km recorridos', 'Duración (h:mm)', 'Observaciones'],
        array_map(fn($x) => [$x['placa'], $x['marca'], $x['modelo'], $x['fecha'], $x['conductor'], $hora($x['hora_ingreso']), $x['km_inicio'], $x['lugar_destino'],
            $hora($x['hora_fin']), $x['km_fin'], $x['km_fin'] !== null ? $x['km_fin'] - $x['km_inicio'] : '', $horas($x['minutos']), $x['observaciones']], $detalle));
}

$tot = ['viajes' => 0, 'km' => 0, 'minutos' => 0.0, 'abiertos' => 0];
$grafico = [];
foreach ($resumen as $r) {
    foreach ($tot as $k => $_) {
        $tot[$k] += (float) $r[$k];
    }
    $grafico[$r['placa']] = (int) $r['km'];
}
$params = ['anio' => $anio, 'mes' => $mes];

cabecera('Hojas de ruta');
selector_mes_html($anio, $mes, $veh ? ['vehiculo' => $veh['id']] : [],
    '<button type="submit" name="formato" value="csv">Exportar CSV</button> <button type="button" onclick="window.print()">Imprimir</button>');
?>
<div class="indicadores">
  <div class="tarjeta"><span>Viajes</span><b><?= (int) $tot['viajes'] ?></b><small><?= count($resumen) ?> vehículos</small></div>
  <div class="tarjeta"><span>Km recorridos</span><b><?= numero_es($tot['km']) ?></b></div>
  <div class="tarjeta"><span>Horas de uso</span><b><?= $horas($tot['minutos']) ?: '0:00' ?></b></div>
  <div class="tarjeta"><span>Viajes sin cerrar</span><b class="<?= $tot['abiertos'] ? 'ambar' : '' ?>"><?= (int) $tot['abiertos'] ?></b><small>sin hora o km fin</small></div>
</div>

<?php if (!$veh): ?>
<section class="tarjeta">
  <div class="grafico-cab"><h2>Km recorridos por vehículo — <?= MESES[$mes] . ' ' . $anio ?></h2></div>
  <?= grafico_barras($grafico, 'Km recorridos por vehículo en ' . MESES[$mes] . ' ' . $anio, fn($v) => numero_es($v), 'No hay hojas de ruta en este mes.') ?>
</section>

<section class="tarjeta">
  <h2>Resumen mensual por vehículo</h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Vehículo</th><th>Viajes</th><th>Días de uso</th><th>Conductores</th><th>Km inicial</th><th>Km final</th><th>Km recorridos</th><th>Horas de uso</th><th>Km / viaje</th><th>Sin cerrar</th><th class="izq">Destino más frecuente</th></tr></thead>
    <tbody>
    <?php foreach ($resumen as $r): ?>
      <tr>
        <th class="nowrap"><a href="?<?= h(http_build_query($params + ['vehiculo' => $r['id']])) ?>"><span class="placa"><?= h(vehiculo_txt($r)) ?></span></a> <small class="suave"><?= h($r['marca'] . ' ' . $r['modelo']) ?></small></th>
        <td><b><?= $r['viajes'] ?></b></td>
        <td><?= $r['dias'] ?></td>
        <td><?= $r['conductores'] ?></td>
        <td><?= numero_es($r['km_min']) ?></td>
        <td><?= numero_es($r['km_max']) ?></td>
        <td><b><?= numero_es($r['km']) ?></b></td>
        <td><?= $horas($r['minutos']) ?></td>
        <td><?= $r['viajes'] - $r['abiertos'] > 0 ? numero_es($r['km'] / ($r['viajes'] - $r['abiertos']), 1) : '—' ?></td>
        <td><?= $r['abiertos'] ? '<span class="ambar">' . $r['abiertos'] . '</span>' : '<span class="suave">·</span>' ?></td>
        <td class="izq"><?= h($r['destino_frecuente']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$resumen): ?><tr><td colspan="11" class="suave centro">No hay hojas de ruta en <?= MESES[$mes] . ' ' . $anio ?>. Se cargan desde la app móvil.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($resumen): ?>
    <tfoot><tr><th>Total</th><td><b><?= (int) $tot['viajes'] ?></b></td><td></td><td></td><td></td><td></td><td><b><?= numero_es($tot['km']) ?></b></td><td><?= $horas($tot['minutos']) ?></td><td></td><td><?= (int) $tot['abiertos'] ?></td><td></td></tr></tfoot>
    <?php endif; ?>
  </table>
  </div>
</section>
<?php else: ?>
<p class="migas no-imprimir"><a href="?<?= h(http_build_query($params)) ?>">← Todos los vehículos</a></p>
<?php endif; ?>

<section class="tarjeta">
  <h2><?= $veh ? 'Hojas de ruta de ' . h(vehiculo_txt($veh, true)) : 'Detalle de hojas de ruta' ?> — <?= MESES[$mes] . ' ' . $anio ?> <span class="contador"><?= count($detalle) ?></span></h2>
  <div class="tabla-scroll">
  <table class="numeros">
    <thead><tr><th>Fecha</th><?php if (!$veh): ?><th class="izq">Vehículo</th><?php endif; ?><th class="izq">Conductor</th><th>Hora ingreso</th><th>Km inicio</th><th class="izq">Lugar de destino</th><th>Hora fin</th><th>Km fin</th><th>Km</th><th>Duración</th><th class="izq">Observaciones</th><th class="no-imprimir"></th></tr></thead>
    <tbody>
    <?php foreach ($detalle as $x): ?>
      <tr>
        <th class="nowrap"><?= fecha_es($x['fecha']) ?></th>
        <?php if (!$veh): ?><td class="izq"><span class="placa"><?= h(vehiculo_txt($x)) ?></span></td><?php endif; ?>
        <td class="izq"><?= h($x['conductor']) ?></td>
        <td><?= $hora($x['hora_ingreso']) ?></td>
        <td><?= numero_es($x['km_inicio']) ?></td>
        <td class="izq"><?= h($x['lugar_destino']) ?></td>
        <td><?= $x['hora_fin'] !== null ? $hora($x['hora_fin']) : '<span class="ambar">—</span>' ?></td>
        <td><?= $x['km_fin'] !== null ? numero_es($x['km_fin']) : '<span class="ambar">—</span>' ?></td>
        <td><?= $x['km_fin'] !== null ? numero_es($x['km_fin'] - $x['km_inicio']) : '' ?></td>
        <td><?= $horas($x['minutos']) ?></td>
        <td class="izq"><?= h($x['observaciones']) ?></td>
        <td class="acciones-fila no-imprimir">
          <form method="post" data-confirmar="¿Eliminar esta hoja de ruta? Use esto solo para registros duplicados o erróneos.">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= h($x['id']) ?>">
            <input type="hidden" name="anio" value="<?= $anio ?>"><input type="hidden" name="mes" value="<?= $mes ?>"><?php if ($veh): ?><input type="hidden" name="vehiculo" value="<?= h($veh['id']) ?>"><?php endif; ?>
            <button type="submit" class="enlace">Eliminar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$detalle): ?><tr><td colspan="12" class="suave centro">No hay hojas de ruta en este mes.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
