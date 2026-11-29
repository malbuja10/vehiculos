<?php
// b) Finalizar Ordenes: terminada la revision mecanica, el supervisor registra la orden como
//    finalizada con la fecha, detalles, responsable del taller, conductor y tecnico (mecanico).
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
$u = requerir_login();

if (es_post()) {
    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['orden_id'] ?? 0);
    if ($accion === 'finalizar') {
        try {
            finalizar_orden($id, $_POST, (int) $u['id']);
            $num = q('SELECT numero FROM ordenes_trabajo WHERE id = ?', [$id])->fetchColumn();
            aviso("Orden de Trabajo $num registrada como finalizada.");
            // Se recuerdan fecha y responsable para agilizar las siguientes
            $_SESSION['ultima_final'] = ['fecha_fin' => $_POST['fecha_fin'] ?? '', 'responsable_taller' => $_POST['responsable_taller'] ?? ''];
        } catch (RuntimeException $e) {
            aviso($e->getMessage(), 'error');
            $_SESSION['form_final'] = $_POST;
            redirigir('finalizar.php?id=' . $id);
        }
    } elseif ($accion === 'reabrir') {
        $num = q(
            "UPDATE ordenes_trabajo SET estado='pendiente', fecha_fin=NULL, detalles=NULL, responsable_taller=NULL, conductor_id=NULL,
                    tecnico=NULL, costo=NULL, finalizado_por=NULL, finalizado_en=NULL
             WHERE id=? AND estado='finalizada' RETURNING numero",
            [$id]
        )->fetchColumn();
        aviso($num ? "La orden $num volvió a pendiente." : 'Solo se pueden reabrir órdenes finalizadas.', $num ? 'ok' : 'error');
    }
    redirigir('finalizar.php');
}

$pendientes = consulta_ordenes("estado = 'pendiente'", [], 'fecha, numero');
$recientes = consulta_ordenes("estado = 'finalizada' AND finalizado_en > now() - interval '7 days'", [], 'fecha_fin DESC, finalizado_en DESC');

$sel = null;
if (!empty($_GET['id'])) {
    $sel = consulta_ordenes("id = ? AND estado <> 'anulada'", [(int) $_GET['id']])[0] ?? null;
} elseif (count($pendientes) === 1) {
    $sel = $pendientes[0];
}
$ult = $_SESSION['ultima_final'] ?? [];
$form = $_SESSION['form_final'] ?? null;
unset($_SESSION['form_final']);
$f = $form ?? ($sel && $sel['estado'] === 'finalizada' ? $sel : [
    'fecha_fin' => fecha_valida($ult['fecha_fin'] ?? '') ?? date('Y-m-d'),
    'responsable_taller' => $ult['responsable_taller'] ?? '',
]);

$conductores = lista_conductores();
if ($sel && $sel['conductor_id'] && !isset($conductores[$sel['conductor_id']])) {
    $conductores[$sel['conductor_id']] = $sel['conductor'];
}
// Sugerencias con lo ya registrado
$responsables = q("SELECT DISTINCT responsable_taller FROM ordenes_trabajo WHERE responsable_taller IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$tecnicos = q("SELECT DISTINCT tecnico FROM ordenes_trabajo WHERE tecnico IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);

cabecera('Finalizar Órdenes de Trabajo');
?>
<div class="dos-columnas">
  <section class="tarjeta lista-pendientes">
    <h2>Pendientes <span class="contador"><?= count($pendientes) ?></span></h2>
    <?php if ($pendientes): ?>
      <p><input type="search" placeholder="Buscar número, placa o trabajo…" data-filtrar="#lista-pendientes" aria-label="Buscar"></p>
    <?php endif; ?>
    <div class="lista" id="lista-pendientes">
      <?php foreach ($pendientes as $o): ?>
        <a class="boton item-orden<?= $sel && $sel['id'] === $o['id'] ? ' activo' : '' ?>" href="finalizar.php?id=<?= h($o['id']) ?>"
           data-buscar="<?= h($o['numero'] . ' ' . $o['placa'] . ' ' . $o['marca'] . ' ' . $o['trabajos']) ?>">
          <span><b><?= h($o['numero']) ?></b> · <?= fecha_es($o['fecha']) ?> · <span class="tipo <?= h($o['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$o['tipo_mantenimiento']]) ?></span></span>
          <span class="placa"><?= h(vehiculo_txt($o)) ?></span>
          <small><?= h($o['trabajos']) ?></small>
        </a>
      <?php endforeach; ?>
      <?php if (!$pendientes): ?><p class="vacio">No hay órdenes pendientes. 🎉</p><?php endif; ?>
    </div>
  </section>

  <section class="tarjeta">
    <?php if (!$sel): ?>
      <p class="vacio">Escoja una orden pendiente de la lista para registrarla como finalizada.</p>
    <?php else: ?>
      <h2><?= $sel['estado'] === 'finalizada' ? 'Corregir orden finalizada' : 'Registrar finalización' ?> · <?= h($sel['numero']) ?></h2>
      <div id="seleccion">
        <b><?= h(vehiculo_txt($sel, true)) ?></b> · <?= h(TIPOS_VEHICULO[$sel['tipo_vehiculo']]) ?><br>
        <span class="tipo <?= h($sel['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$sel['tipo_mantenimiento']]) ?></span>
        · Fecha de la orden: <?= fecha_es($sel['fecha']) ?><?= $sel['kilometraje'] !== null ? ' · ' . numero_es($sel['kilometraje']) . ' km' : '' ?><br>
        <div class="chips" style="margin-top:4px"><?php foreach (explode(', ', (string) $sel['trabajos']) as $t): ?><span class="chip"><?= h($t) ?></span><?php endforeach; ?></div>
        <?php if ($sel['observacion']): ?><i><?= h($sel['observacion']) ?></i><?php endif; ?>
      </div>
      <form method="post" class="rejilla dos" style="margin-top:12px" autocomplete="off">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="finalizar">
        <input type="hidden" name="orden_id" value="<?= h($sel['id']) ?>">
        <label>Fecha de finalización
          <input type="date" name="fecha_fin" value="<?= h($f['fecha_fin'] ?? '') ?>" min="<?= h($sel['fecha']) ?>" max="<?= date('Y-m-d') ?>" required>
        </label>
        <label>Costo (opcional, USD) <input name="costo" inputmode="decimal" value="<?= h(isset($f['costo']) && $f['costo'] !== '' ? str_replace('.', ',', (string) (float) $f['costo']) : '') ?>" placeholder="0,00"></label>
        <label>Responsable del taller
          <input name="responsable_taller" maxlength="120" list="lista-responsables" value="<?= h($f['responsable_taller'] ?? '') ?>" required>
        </label>
        <label>Técnico (mecánico)
          <input name="tecnico" maxlength="120" list="lista-tecnicos" value="<?= h($f['tecnico'] ?? '') ?>" required>
        </label>
        <label class="ancho2">Conductor
          <select name="conductor_id"><?= opciones($conductores, $f['conductor_id'] ?? '', '— Sin conductor —') ?></select>
        </label>
        <label class="ancho2">Detalles
          <textarea name="detalles" rows="4" placeholder="Trabajos realizados, repuestos cambiados, recomendaciones…"><?= h($f['detalles'] ?? '') ?></textarea>
        </label>
        <div class="acciones ancho2">
          <button type="submit" class="primario"><?= $sel['estado'] === 'finalizada' ? 'Guardar corrección' : 'Registrar como finalizada' ?></button>
          <a class="boton" href="finalizar.php">Cancelar</a>
          <a href="orden.php?id=<?= h($sel['id']) ?>">Ver orden</a>
        </div>
        <datalist id="lista-responsables"><?php foreach ($responsables as $r): ?><option value="<?= h($r) ?>"><?php endforeach; ?></datalist>
        <datalist id="lista-tecnicos"><?php foreach ($tecnicos as $t): ?><option value="<?= h($t) ?>"><?php endforeach; ?></datalist>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="tarjeta">
  <h2>Finalizadas en los últimos 7 días <span class="contador"><?= count($recientes) ?></span></h2>
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Número</th><th>Vehículo</th><th>Mantenimiento</th><th>Fecha orden</th><th>Finalizada</th><th>Responsable taller</th><th>Técnico</th><th>Conductor</th><th>Costo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($recientes as $o): ?>
      <tr>
        <td class="nowrap"><a href="orden.php?id=<?= h($o['id']) ?>"><?= h($o['numero']) ?></a></td>
        <td class="placa"><?= h(vehiculo_txt($o)) ?></td>
        <td><span class="tipo <?= h($o['tipo_mantenimiento']) ?>"><?= h(TIPOS_MANTENIMIENTO[$o['tipo_mantenimiento']]) ?></span></td>
        <td class="nowrap"><?= fecha_es($o['fecha']) ?></td>
        <td class="nowrap"><?= fecha_es($o['fecha_fin']) ?></td>
        <td><?= h($o['responsable_taller']) ?></td>
        <td><?= h($o['tecnico']) ?></td>
        <td><?= h($o['conductor']) ?></td>
        <td class="nowrap"><?= dinero($o['costo']) ?></td>
        <td class="acciones-fila">
          <a href="finalizar.php?id=<?= h($o['id']) ?>">Corregir</a>
          <form method="post" data-confirmar="¿Volver a pendiente la orden <?= h($o['numero']) ?>? Se borrarán los datos de finalización.">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="reabrir"><input type="hidden" name="orden_id" value="<?= h($o['id']) ?>">
            <button type="submit" class="enlace">Reabrir</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recientes): ?><tr><td colspan="10" class="suave centro">No se han finalizado órdenes en los últimos 7 días.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php pie();
