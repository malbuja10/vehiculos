<?php
// Detalle de una Orden de Trabajo (imprimible, con espacio para firmas).
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

$o = consulta_ordenes('id = ?', [(int) ($_GET['id'] ?? 0)])[0] ?? null;
if (!$o) {
    http_response_code(404);
    cabecera('Orden no encontrada');
    echo '<p class="aviso error">La orden no existe. <a href="ordenes.php">Volver</a></p>';
    pie();
    exit;
}
$otras = consulta_ordenes("vehiculo_id = ? AND id <> ? AND estado <> 'anulada'", [$o['vehiculo_id'], $o['id']], 'fecha DESC, id DESC LIMIT 10');

cabecera('Orden de Trabajo ' . $o['numero']);
?>
<p class="migas no-imprimir"><a href="ordenes.php">← Órdenes de trabajo</a></p>
<div class="acciones no-imprimir" style="margin-bottom:14px">
  <?php if ($o['estado'] === 'pendiente'): ?>
    <a class="boton" href="finalizar.php?id=<?= h($o['id']) ?>">Registrar finalización</a>
    <a class="boton" href="ordenes.php?editar=<?= h($o['id']) ?>#formulario">Editar</a>
  <?php elseif ($o['estado'] === 'finalizada'): ?>
    <a class="boton" href="finalizar.php?id=<?= h($o['id']) ?>">Corregir finalización</a>
  <?php endif; ?>
  <button type="button" onclick="window.print()">Imprimir</button>
</div>

<div class="dos-columnas iguales">
  <section class="tarjeta">
    <h2>Revisión mecánica</h2>
    <dl class="ficha">
      <dt>Número</dt><dd><b><?= h($o['numero']) ?></b></dd>
      <dt>Estado</dt><dd><span class="estado <?= h($o['estado']) ?>"><?= h(ESTADOS_ORDEN[$o['estado']]) ?></span></dd>
      <dt>Tipo de mantenimiento</dt><dd><span class="tipo <?= h($o['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$o['tipo_mantenimiento']]) ?></span></dd>
      <dt>Fecha</dt><dd><?= fecha_es($o['fecha']) ?></dd>
      <dt>Tipo de vehículo</dt><dd><?= h(ICONOS_VEHICULO[$o['tipo_vehiculo']] . ' ' . TIPOS_VEHICULO[$o['tipo_vehiculo']]) ?></dd>
      <dt>Placa</dt><dd><span class="placa"><?= h($o['placa']) ?></span> · <?= h($o['marca'] . ' ' . $o['modelo']) ?></dd>
      <dt>Kilometraje</dt><dd><?= $o['kilometraje'] !== null ? numero_es($o['kilometraje']) . ' km' : '<span class="suave">—</span>' ?></dd>
      <dt>Trabajos mecánicos</dt><dd><div class="chips"><?php foreach (explode(', ', (string) $o['trabajos']) as $t): ?><span class="chip"><?= h($t) ?></span><?php endforeach; ?></div></dd>
      <dt>Observación</dt><dd><?= nl2br(h($o['observacion'])) ?: '<span class="suave">—</span>' ?></dd>
      <dt>Creada por</dt><dd><?= h($o['creador']) ?> <span class="suave"><?= fecha_es($o['creado_en']) ?></span></dd>
    </dl>
  </section>

  <section class="tarjeta">
    <h2>Finalización</h2>
    <?php if ($o['estado'] === 'finalizada'): ?>
    <dl class="ficha">
      <dt>Fecha de finalización</dt><dd><?= fecha_es($o['fecha_fin']) ?></dd>
      <dt>Responsable del taller</dt><dd><?= h($o['responsable_taller']) ?></dd>
      <dt>Técnico (mecánico)</dt><dd><?= h($o['tecnico']) ?></dd>
      <dt>Conductor</dt><dd><?= h($o['conductor']) ?: '<span class="suave">—</span>' ?></dd>
      <dt>Costo</dt><dd><?= $o['costo'] !== null ? dinero($o['costo']) : '<span class="suave">—</span>' ?></dd>
      <dt>Detalles</dt><dd><?= nl2br(h($o['detalles'])) ?: '<span class="suave">—</span>' ?></dd>
      <dt>Registrada por</dt><dd><?= h($o['finalizador']) ?> <span class="suave"><?= fecha_es($o['finalizado_en']) ?></span></dd>
    </dl>
    <?php elseif ($o['estado'] === 'pendiente'): ?>
      <p class="vacio">La revisión mecánica aún no se ha registrado como finalizada.</p>
    <?php else: ?>
      <p class="vacio">Orden anulada.</p>
    <?php endif; ?>
  </section>
</div>

<div class="firmas"><div>Supervisor</div><div>Responsable del taller</div><div>Técnico (mecánico)</div></div>

<section class="tarjeta no-imprimir">
  <h2>Otras órdenes del vehículo <?= h($o['placa']) ?></h2>
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Número</th><th>Fecha</th><th>Mantenimiento</th><th>Trabajos mecánicos</th><th>Estado</th><th>Finalizada</th></tr></thead>
    <tbody>
    <?php foreach ($otras as $x): ?>
      <tr>
        <td><a href="orden.php?id=<?= h($x['id']) ?>"><?= h($x['numero']) ?></a></td>
        <td class="nowrap"><?= fecha_es($x['fecha']) ?></td>
        <td><span class="tipo <?= h($x['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$x['tipo_mantenimiento']]) ?></span></td>
        <td><?= h($x['trabajos']) ?></td>
        <td><span class="estado <?= h($x['estado']) ?>"><?= h(ESTADOS_ORDEN[$x['estado']]) ?></span></td>
        <td class="nowrap"><?= fecha_es($x['fecha_fin']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$otras): ?><tr><td colspan="6" class="suave centro">No hay otras órdenes para este vehículo.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
