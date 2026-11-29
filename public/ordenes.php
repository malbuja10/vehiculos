<?php
// a) Ordenes de Trabajo para revision mecanica: el supervisor las genera (numero, tipo de
//    mantenimiento, fecha, tipo de vehiculo, placa y trabajos mecanicos). Tambien es el
//    reporte de ordenes con filtros, exportacion CSV e impresion.
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
$u = requerir_login();

if (es_post()) {
    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($accion === 'guardar') {
        try {
            $nuevo = !$id;
            $id = guardar_orden($id ?: null, $_POST, (int) $u['id']);
            $num = q('SELECT numero FROM ordenes_trabajo WHERE id = ?', [$id])->fetchColumn();
            aviso($nuevo ? "Orden de Trabajo $num creada." : "Orden de Trabajo $num actualizada.");
        } catch (RuntimeException $e) {
            aviso($e->getMessage(), 'error');
            $_SESSION['form_orden'] = $_POST;
            redirigir('ordenes.php' . ($id ? '?editar=' . $id : '') . '#formulario');
        }
    } elseif ($accion === 'anular') {
        $num = q("UPDATE ordenes_trabajo SET estado='anulada' WHERE id=? AND estado='pendiente' RETURNING numero", [$id])->fetchColumn();
        aviso($num ? "Orden $num anulada." : 'Solo se pueden anular órdenes pendientes.', $num ? 'ok' : 'error');
    }
    redirigir('ordenes.php');
}

// ---- Formulario (nueva o editar) ----
$editar = null;
if (!empty($_GET['editar'])) {
    $editar = consulta_ordenes("id = ? AND estado = 'pendiente'", [(int) $_GET['editar']])[0] ?? null;
    if (!$editar) {
        aviso('Solo se pueden modificar órdenes pendientes.', 'error');
        redirigir('ordenes.php');
    }
}
$form = $_SESSION['form_orden'] ?? null;
unset($_SESSION['form_orden']);
$f = $form ?? ($editar ?? [
    'numero' => siguiente_numero(),
    'fecha' => date('Y-m-d'),
    'tipo_mantenimiento' => 'preventivo',
]);
$f['trabajos'] = array_map('intval', (array) ($form['trabajos'] ?? ($editar['trabajo_ids'] ?? [])));
$vehiculos = vehiculos_por_tipo();
if ($editar && !in_array($editar['vehiculo_id'], array_column($vehiculos, 'id'))) {
    $vehiculos = vehiculos_por_tipo(false); // la orden es de un vehiculo hoy inactivo
}
$tipoSel = $f['tipo_vehiculo'] ?? '';
foreach ($vehiculos as $v) {
    if ((int) $v['id'] === (int) ($f['vehiculo_id'] ?? 0)) {
        $tipoSel = $v['tipo'];
    }
}
$trabajos = lista_trabajos();
if ($editar) {
    $trabajos += array_intersect_key(lista_trabajos(false), array_flip($f['trabajos']));
}

// ---- Listado / reporte ----
$desde = fecha_valida($_GET['desde'] ?? '') ?? date('Y-m-01');
$hasta = fecha_valida($_GET['hasta'] ?? '') ?? date('Y-m-d');
if ($hasta < $desde) {
    [$desde, $hasta] = [$hasta, $desde];
}
$estado = isset(ESTADOS_ORDEN[$_GET['estado'] ?? '']) ? $_GET['estado'] : '';
$tipoM = isset(TIPOS_MANTENIMIENTO[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '';
$fVeh = (int) ($_GET['vehiculo'] ?? 0);
$fTrab = (int) ($_GET['trabajo'] ?? 0);

$where = ['fecha BETWEEN ? AND ?'];
$params = [$desde, $hasta];
if ($estado) {
    $where[] = 'estado = ?';
    $params[] = $estado;
} else {
    $where[] = "estado <> 'anulada'";
}
if ($tipoM) {
    $where[] = 'tipo_mantenimiento = ?';
    $params[] = $tipoM;
}
if ($fVeh) {
    $where[] = 'vehiculo_id = ?';
    $params[] = $fVeh;
}
if ($fTrab) {
    $where[] = '? = ANY(trabajo_ids)';
    $params[] = $fTrab;
}
$ordenes = consulta_ordenes(implode(' AND ', $where), $params, 'fecha DESC, id DESC');

if (($_GET['formato'] ?? '') === 'csv') {
    enviar_csv('ordenes_' . $desde . '_' . $hasta . '.csv',
        ['Número', 'Fecha', 'Tipo mantenimiento', 'Tipo vehículo', 'Placa', 'Marca', 'Modelo', 'Kilometraje', 'Trabajos mecánicos', 'Observación',
         'Estado', 'Fecha finalización', 'Detalles', 'Responsable taller', 'Conductor', 'Técnico', 'Costo'],
        array_map(fn($o) => [$o['numero'], $o['fecha'], TIPOS_MANTENIMIENTO[$o['tipo_mantenimiento']], TIPOS_VEHICULO[$o['tipo_vehiculo']],
            $o['placa'], $o['marca'], $o['modelo'], $o['kilometraje'], $o['trabajos'], $o['observacion'], ESTADOS_ORDEN[$o['estado']],
            $o['fecha_fin'], $o['detalles'], $o['responsable_taller'], $o['conductor'], $o['tecnico'], csv_num($o['costo'])], $ordenes));
}
$conteo = array_count_values(array_column($ordenes, 'estado'));
$conteoTipo = array_count_values(array_column($ordenes, 'tipo_mantenimiento'));
$total = count($ordenes);

cabecera('Órdenes de Trabajo');
?>
<section class="tarjeta no-imprimir" id="formulario"<?= $editar ? ' style="border-color:#f3d08a"' : '' ?>>
  <h2><?= $editar ? 'Editar orden ' . h($editar['numero']) : 'Nueva Orden de Trabajo — revisión mecánica' ?></h2>
  <form method="post" class="rejilla" autocomplete="off">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= h($editar['id'] ?? '') ?>">
    <label>Número <input name="numero" maxlength="20" value="<?= h($f['numero'] ?? '') ?>" required></label>
    <label>Tipo de mantenimiento
      <select name="tipo_mantenimiento" required><?= opciones(TIPOS_MANTENIMIENTO, $f['tipo_mantenimiento'] ?? '') ?></select>
    </label>
    <label>Fecha <input type="date" name="fecha" value="<?= h($f['fecha'] ?? '') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" required></label>
    <label>Kilometraje (opcional) <input name="kilometraje" inputmode="numeric" value="<?= h($f['kilometraje'] ?? '') ?>" placeholder="Odómetro al ingresar"></label>
    <label>Tipo de vehículo
      <select name="tipo_vehiculo" data-tipo-vehiculo="#placa"><?= opciones(TIPOS_VEHICULO, $tipoSel, 'Todos') ?></select>
    </label>
    <label>Placa
      <select name="vehiculo_id" id="placa" required>
        <option value="">— Escoja —</option>
        <?php foreach ($vehiculos as $v): ?>
          <option value="<?= h($v['id']) ?>" data-tipo="<?= h($v['tipo']) ?>"<?= (int) $v['id'] === (int) ($f['vehiculo_id'] ?? 0) ? ' selected' : '' ?>><?= h($v['placa'] . ' · ' . $v['marca'] . ' ' . $v['modelo']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="ancho2">Observación (opcional) <input name="observacion" maxlength="500" value="<?= h($f['observacion'] ?? '') ?>" placeholder="Motivo, síntomas reportados…"></label>
    <fieldset class="ancho4">
      <legend>Trabajos mecánicos</legend>
      <?php if ($trabajos): ?>
      <div class="casillas">
        <?php foreach ($trabajos as $tid => $tnom): ?>
          <label class="casilla"><input type="checkbox" name="trabajos[]" value="<?= h($tid) ?>"<?= in_array((int) $tid, $f['trabajos'], true) ? ' checked' : '' ?>> <?= h($tnom) ?></label>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
        <p class="aviso info">No hay trabajos mecánicos. Créelos en <a href="trabajos.php">Trabajos mecánicos</a>.</p>
      <?php endif; ?>
    </fieldset>
    <div class="acciones ancho4">
      <button type="submit" class="primario"><?= $editar ? 'Guardar cambios' : 'Crear orden' ?></button>
      <?php if ($editar): ?><a class="boton" href="ordenes.php">Cancelar</a><?php endif; ?>
      <?php if (!$vehiculos): ?><span class="suave">Primero registre los vehículos en <a href="vehiculos.php">Vehículos</a>.</span><?php endif; ?>
    </div>
  </form>
</section>

<form method="get" class="tarjeta filtros">
  <label>Desde <input type="date" name="desde" value="<?= h($desde) ?>"></label>
  <label>Hasta <input type="date" name="hasta" value="<?= h($hasta) ?>"></label>
  <label>Estado <select name="estado"><?= opciones(ESTADOS_ORDEN, $estado, 'Todas (sin anuladas)') ?></select></label>
  <label>Mantenimiento <select name="tipo"><?= opciones(TIPOS_MANTENIMIENTO, $tipoM, 'Todos') ?></select></label>
  <label>Vehículo <select name="vehiculo"><?= opciones(lista_vehiculos(false), $fVeh, 'Todos') ?></select></label>
  <label>Trabajo <select name="trabajo"><?= opciones(lista_trabajos(false), $fTrab, 'Todos') ?></select></label>
  <button type="submit" class="primario">Consultar</button>
  <button type="submit" name="formato" value="csv">Exportar CSV</button>
  <button type="button" onclick="window.print()">Imprimir</button>
</form>

<div class="indicadores cinco">
  <div class="tarjeta"><span>Total</span><b><?= $total ?></b></div>
  <div class="tarjeta"><span>Finalizadas</span><b class="verde"><?= $conteo['finalizada'] ?? 0 ?></b></div>
  <div class="tarjeta"><span>Pendientes</span><b class="ambar"><?= $conteo['pendiente'] ?? 0 ?></b></div>
  <div class="tarjeta"><span>Preventivas</span><b><?= $conteoTipo['preventivo'] ?? 0 ?></b></div>
  <div class="tarjeta"><span>Correctivas</span><b><?= $conteoTipo['correctivo'] ?? 0 ?></b></div>
</div>

<section class="tarjeta">
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Número</th><th>Fecha</th><th>Mantenimiento</th><th>Vehículo</th><th>Trabajos mecánicos</th><th>Estado</th><th>Finalizada</th><th>Técnico</th><th class="no-imprimir"></th></tr></thead>
    <tbody>
    <?php foreach ($ordenes as $o): ?>
      <tr>
        <td class="nowrap"><a href="orden.php?id=<?= h($o['id']) ?>"><?= h($o['numero']) ?></a></td>
        <td class="nowrap"><?= fecha_es($o['fecha']) ?></td>
        <td><span class="tipo <?= h($o['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$o['tipo_mantenimiento']]) ?></span></td>
        <td><span class="placa"><?= h(vehiculo_txt($o)) ?></span><br><small class="suave"><?= h($o['marca'] . ' ' . $o['modelo']) ?></small></td>
        <td><div class="chips"><?php foreach (explode(', ', (string) $o['trabajos']) as $t): if ($t !== ''): ?><span class="chip"><?= h($t) ?></span><?php endif; endforeach; ?></div></td>
        <td><span class="estado <?= h($o['estado']) ?>"><?= h(ESTADOS_ORDEN[$o['estado']]) ?></span></td>
        <td class="nowrap"><?= fecha_es($o['fecha_fin']) ?></td>
        <td><?= h($o['tecnico']) ?></td>
        <td class="acciones-fila no-imprimir">
          <?php if ($o['estado'] === 'pendiente'): ?>
            <a href="finalizar.php?id=<?= h($o['id']) ?>">Finalizar</a> ·
            <a href="ordenes.php?editar=<?= h($o['id']) ?>#formulario">Editar</a>
            <form method="post" data-confirmar="¿Anular la orden <?= h($o['numero']) ?>?">
              <?= csrf_campo() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="id" value="<?= h($o['id']) ?>">
              <button type="submit" class="enlace">Anular</button>
            </form>
          <?php else: ?>
            <a href="orden.php?id=<?= h($o['id']) ?>">Ver</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$ordenes): ?><tr><td colspan="9" class="suave centro">No hay órdenes con estos filtros.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
