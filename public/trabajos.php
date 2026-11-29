<?php
// f) Administracion del catalogo de trabajos mecanicos (lista a escoger en las ordenes).
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
requerir_login();

if (es_post()) {
    $id = (int) ($_POST['id'] ?? 0);
    $nombre = texto($_POST['nombre'] ?? '');
    $activo = !empty($_POST['activo']);

    if (!$nombre) {
        aviso('El nombre es obligatorio.', 'error');
    } elseif (q('SELECT 1 FROM trabajos_mecanicos WHERE lower(nombre) = lower(?) AND id <> ?', [$nombre, $id])->fetch()) {
        aviso('Ya existe un trabajo mecánico con ese nombre.', 'error');
    } elseif ($id) {
        q('UPDATE trabajos_mecanicos SET nombre=?, activo=? WHERE id=?', [mb_substr($nombre, 0, 100), pgbool($activo), $id]);
        aviso("Trabajo «{$nombre}» actualizado.");
    } else {
        q('INSERT INTO trabajos_mecanicos (nombre, activo) VALUES (?,?)', [mb_substr($nombre, 0, 100), pgbool($activo)]);
        aviso("Trabajo «{$nombre}» creado.");
    }
    redirigir('trabajos.php');
}

$trabajos = q(
    "SELECT t.*, COUNT(o.id) AS usos, COUNT(o.id) FILTER (WHERE o.estado = 'finalizada') AS realizados, MAX(o.fecha_fin) AS ultimo
     FROM trabajos_mecanicos t
     LEFT JOIN orden_trabajos ot ON ot.trabajo_id = t.id
     LEFT JOIN ordenes_trabajo o ON o.id = ot.orden_id AND o.estado <> 'anulada'
     GROUP BY t.id ORDER BY t.activo DESC, t.nombre"
)->fetchAll();
$editar = !empty($_GET['editar']) ? (q('SELECT * FROM trabajos_mecanicos WHERE id = ?', [(int) $_GET['editar']])->fetch() ?: null) : null;

cabecera('Trabajos mecánicos');
?>
<section class="tarjeta">
  <h2><?= $editar ? 'Editar trabajo mecánico' : 'Nuevo trabajo mecánico' ?></h2>
  <form method="post" class="rejilla">
    <?= csrf_campo() ?>
    <input type="hidden" name="id" value="<?= h($editar['id'] ?? '') ?>">
    <label class="ancho2">Nombre <input name="nombre" maxlength="100" value="<?= h($editar['nombre'] ?? '') ?>" placeholder="p. ej. Cambio de aceite y filtro" required></label>
    <label class="casilla"><input type="checkbox" name="activo" value="1" <?= ($editar['activo'] ?? true) ? 'checked' : '' ?>> Activo</label>
    <div class="acciones">
      <button type="submit" class="primario"><?= $editar ? 'Guardar cambios' : 'Crear trabajo' ?></button>
      <?php if ($editar): ?><a class="boton" href="trabajos.php">Cancelar</a><?php endif; ?>
    </div>
  </form>
</section>

<section class="tarjeta">
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Trabajo mecánico</th><th>En órdenes</th><th>Realizados</th><th>Último realizado</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($trabajos as $t): ?>
      <tr>
        <td><?= h($t['nombre']) ?></td>
        <td><a href="ordenes.php?trabajo=<?= h($t['id']) ?>&amp;desde=2000-01-01"><?= h($t['usos']) ?></a></td>
        <td><?= h($t['realizados']) ?></td>
        <td class="nowrap"><?= fecha_es($t['ultimo']) ?></td>
        <td><span class="estado <?= $t['activo'] ? 'activo' : 'inactivo' ?>"><?= $t['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
        <td><a href="trabajos.php?editar=<?= h($t['id']) ?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$trabajos): ?><tr><td colspan="6" class="suave centro">No hay trabajos mecánicos.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <p class="suave">Los trabajos no se eliminan (para conservar el historial); desactívelos para que no aparezcan al crear órdenes.</p>
</section>
<?php pie();
