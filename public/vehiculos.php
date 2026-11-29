<?php
// f) Administracion de vehiculos (placa, marca, modelo, odometro inicial, capacidad de tanque
//    y rendimiento esperado).
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

if (es_post()) {
    $id = (int) ($_POST['id'] ?? 0);
    $placa = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['placa'] ?? '')));
    $tipo = isset(TIPOS_VEHICULO[$_POST['tipo'] ?? '']) ? $_POST['tipo'] : null;
    $marca = texto($_POST['marca'] ?? '');
    $modelo = texto($_POST['modelo'] ?? '');
    $anioTxt = texto($_POST['anio'] ?? '');
    $anio = $anioTxt === null ? null : entero($anioTxt);
    $odo = entero($_POST['odometro_inicial'] ?? '0');
    $capTxt = texto($_POST['capacidad_tanque'] ?? '');
    $cap = $capTxt === null ? null : decimal($capTxt);
    $renTxt = texto($_POST['rendimiento'] ?? '');
    $ren = $renTxt === null ? null : decimal($renTxt);
    $comb = isset(COMBUSTIBLES[$_POST['combustible'] ?? '']) ? $_POST['combustible'] : null;
    $activo = !empty($_POST['activo']);

    $error = null;
    if (!preg_match('/^[A-Z0-9-]{4,12}$/', $placa)) {
        $error = 'La placa debe tener de 4 a 12 letras, números o guiones (p. ej. PEA-1234).';
    } elseif (!$tipo || !$marca || !$modelo || !$comb) {
        $error = 'Tipo, marca, modelo y combustible son obligatorios.';
    } elseif ($anioTxt !== null && ($anio === null || $anio < 1950 || $anio > (int) date('Y') + 1)) {
        $error = 'El año no es válido.';
    } elseif ($odo === null) {
        $error = 'El odómetro inicial debe ser un número entero.';
    } elseif (($capTxt !== null && !$cap) || ($renTxt !== null && !$ren)) {
        $error = 'Capacidad del tanque y rendimiento deben ser números mayores que cero.';
    } elseif (q("SELECT 1 FROM vehiculos WHERE replace(placa, '-', '') = replace(?, '-', '') AND id <> ?", [$placa, $id])->fetch()) {
        $error = "Ya existe un vehículo con la placa $placa.";
    }
    if ($error) {
        aviso($error, 'error');
        $_SESSION['form_vehiculo'] = $_POST;
        redirigir('vehiculos.php' . ($id ? '?editar=' . $id : ''));
    }
    $datos = [$placa, $tipo, mb_substr($marca, 0, 60), mb_substr($modelo, 0, 60), $anio, $odo, $cap, $ren, $comb, pgbool($activo)];
    if ($id) {
        q('UPDATE vehiculos SET placa=?, tipo=?, marca=?, modelo=?, anio=?, odometro_inicial=?, capacidad_tanque=?, rendimiento=?, combustible=?, activo=? WHERE id=?',
            [...$datos, $id]);
        aviso("Vehículo $placa actualizado.");
    } else {
        q('INSERT INTO vehiculos (placa, tipo, marca, modelo, anio, odometro_inicial, capacidad_tanque, rendimiento, combustible, activo) VALUES (?,?,?,?,?,?,?,?,?,?)', $datos);
        aviso("Vehículo $placa creado.");
    }
    redirigir('vehiculos.php');
}

$tipoFiltro = isset(TIPOS_VEHICULO[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '';
$vehiculos = q(
    'SELECT v.*, k.km_actual,
            (SELECT COUNT(*) FROM ordenes_trabajo o WHERE o.vehiculo_id = v.id AND o.estado <> \'anulada\') AS ordenes,
            (SELECT COUNT(*) FROM ordenes_trabajo o WHERE o.vehiculo_id = v.id AND o.estado = \'pendiente\') AS pendientes,
            (SELECT MAX(fecha_fin) FROM ordenes_trabajo o WHERE o.vehiculo_id = v.id AND o.estado = \'finalizada\' AND o.tipo_mantenimiento = \'preventivo\') AS ult_preventivo
     FROM vehiculos v JOIN (' . SQL_KM_ACTUAL . ') k ON k.id = v.id
     WHERE (?::text IS NULL OR v.tipo = ?) ORDER BY v.activo DESC, v.placa',
    [$tipoFiltro ?: null, $tipoFiltro ?: null]
)->fetchAll();
$editar = !empty($_GET['editar']) ? (q('SELECT * FROM vehiculos WHERE id = ?', [(int) $_GET['editar']])->fetch() ?: null) : null;
$f = $_SESSION['form_vehiculo'] ?? $editar ?? ['tipo' => 'furgon', 'combustible' => 'diesel', 'activo' => true, 'odometro_inicial' => 0];
unset($_SESSION['form_vehiculo']);
$dec = fn($v) => $v === null || $v === '' ? '' : str_replace('.', ',', (string) (float) str_replace(',', '.', (string) $v));

cabecera('Vehículos');
?>
<section class="tarjeta">
  <h2><?= $editar ? 'Editar vehículo ' . h($editar['placa']) : 'Nuevo vehículo' ?></h2>
  <form method="post" class="rejilla" autocomplete="off">
    <?= csrf_campo() ?>
    <input type="hidden" name="id" value="<?= h($editar['id'] ?? '') ?>">
    <label>Placa <input name="placa" maxlength="12" value="<?= h($f['placa'] ?? '') ?>" placeholder="PEA-1234" style="text-transform:uppercase" required></label>
    <label>Tipo de vehículo <select name="tipo"><?= opciones(TIPOS_VEHICULO, $f['tipo'] ?? '') ?></select></label>
    <label>Marca <input name="marca" maxlength="60" value="<?= h($f['marca'] ?? '') ?>" required></label>
    <label>Modelo <input name="modelo" maxlength="60" value="<?= h($f['modelo'] ?? '') ?>" required></label>
    <label>Año <input name="anio" inputmode="numeric" maxlength="4" value="<?= h($f['anio'] ?? '') ?>"></label>
    <label>Odómetro inicial (km) <input name="odometro_inicial" inputmode="numeric" value="<?= h($f['odometro_inicial'] ?? '0') ?>" required></label>
    <label>Capacidad del tanque (galones) <input name="capacidad_tanque" inputmode="decimal" value="<?= h($dec($f['capacidad_tanque'] ?? null)) ?>"></label>
    <label>Rendimiento esperado (km/galón) <input name="rendimiento" inputmode="decimal" value="<?= h($dec($f['rendimiento'] ?? null)) ?>"></label>
    <label>Combustible <select name="combustible"><?= opciones(COMBUSTIBLES, $f['combustible'] ?? 'diesel') ?></select></label>
    <label class="casilla"><input type="checkbox" name="activo" value="1" <?= !empty($f['activo']) ? 'checked' : '' ?>> Activo</label>
    <div class="acciones ancho2">
      <button type="submit" class="primario"><?= $editar ? 'Guardar cambios' : 'Crear vehículo' ?></button>
      <?php if ($editar): ?><a class="boton" href="vehiculos.php">Cancelar</a><?php endif; ?>
    </div>
  </form>
</section>

<section class="tarjeta">
  <form method="get" class="grafico-cab">
    <h2>Flota <span class="contador"><?= count($vehiculos) ?></span></h2>
    <label>Tipo <select name="tipo" onchange="this.form.submit()"><?= opciones(TIPOS_VEHICULO, $tipoFiltro, 'Todos') ?></select></label>
  </form>
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Placa</th><th>Tipo</th><th>Marca / modelo</th><th>Año</th><th>Combustible</th><th class="centro">Tanque (gal)</th><th class="centro">Km/gal esperado</th><th class="centro">Odómetro inicial</th><th class="centro">Km actual</th><th>Órdenes</th><th>Último preventivo</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($vehiculos as $v): ?>
      <tr>
        <td class="placa"><?= h($v['placa']) ?></td>
        <td class="nowrap"><?= h(ICONOS_VEHICULO[$v['tipo']] . ' ' . TIPOS_VEHICULO[$v['tipo']]) ?></td>
        <td><?= h($v['marca'] . ' ' . $v['modelo']) ?></td>
        <td><?= h($v['anio']) ?></td>
        <td><?= h(COMBUSTIBLES[$v['combustible']]) ?></td>
        <td class="centro"><?= numero_es($v['capacidad_tanque'], 1) ?></td>
        <td class="centro"><?= numero_es($v['rendimiento'], 1) ?></td>
        <td class="centro"><?= numero_es($v['odometro_inicial']) ?></td>
        <td class="centro"><b><?= numero_es($v['km_actual']) ?></b></td>
        <td class="nowrap"><a href="ordenes.php?vehiculo=<?= h($v['id']) ?>&amp;desde=2000-01-01"><?= $v['ordenes'] ?></a><?= $v['pendientes'] ? ' <span class="estado pendiente">' . $v['pendientes'] . ' pend.</span>' : '' ?></td>
        <td class="nowrap"><?= fecha_es($v['ult_preventivo']) ?: '<span class="suave">—</span>' ?></td>
        <td><span class="estado <?= $v['activo'] ? 'activo' : 'inactivo' ?>"><?= $v['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
        <td><a href="vehiculos.php?editar=<?= h($v['id']) ?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$vehiculos): ?><tr><td colspan="13" class="suave centro">No hay vehículos registrados.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <p class="suave">Km actual: el mayor kilometraje registrado en consumos de combustible, hojas de ruta u órdenes de trabajo. Los vehículos no se eliminan; desactívelos cuando salgan de servicio.</p>
</section>
<?php pie();
