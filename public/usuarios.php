<?php
// f) Administracion de usuarios: supervisores (Web) y conductores (app movil).
//    Los conductores tienen ademas su ficha (cedula, licencia, telefono) en la tabla conductores.
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
$u = requerir_login();

const ROLES = ['conductor' => 'Conductor (app móvil)', 'supervisor' => 'Supervisor (Web)'];
const LICENCIAS = ['A', 'B', 'C', 'C1', 'D', 'D1', 'E', 'E1', 'F', 'G'];

if (es_post()) {
    $id = (int) ($_POST['id'] ?? 0);
    $nombre = texto($_POST['nombre'] ?? '');
    $correo = strtolower((string) texto($_POST['correo'] ?? ''));
    $rol = isset(ROLES[$_POST['rol'] ?? '']) ? $_POST['rol'] : null;
    $activo = !empty($_POST['activo']);
    $clave = (string) ($_POST['password'] ?? '');
    $cedula = texto($_POST['cedula'] ?? '');
    $licencia = in_array($_POST['licencia'] ?? '', LICENCIAS, true) ? $_POST['licencia'] : null;
    $vence = fecha_valida($_POST['licencia_vence'] ?? '');
    $telefono = texto($_POST['telefono'] ?? '');

    $error = null;
    if (!$nombre || !$rol || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Nombre, correo válido y rol son obligatorios.';
    } elseif ((!$id || $clave !== '') && strlen($clave) < 8) {
        $error = 'La contraseña debe tener al menos 8 caracteres.';
    } elseif (q('SELECT 1 FROM usuarios WHERE lower(correo) = ? AND id <> ?', [$correo, $id])->fetch()) {
        $error = 'Ya existe un usuario con ese correo.';
    } elseif ($id === (int) $u['id'] && (!$activo || $rol !== 'supervisor')) {
        $error = 'No puede desactivar ni cambiar el rol de su propio usuario.';
    } elseif ($cedula !== null && !preg_match('/^[0-9A-Za-z-]{5,20}$/', $cedula)) {
        $error = 'La cédula solo puede tener números (o letras y guiones para pasaporte), de 5 a 20 caracteres.';
    } elseif ($cedula !== null && q('SELECT 1 FROM conductores WHERE cedula = ? AND usuario_id IS DISTINCT FROM ?', [$cedula, $id ?: null])->fetch()) {
        $error = 'Ya existe un conductor con esa cédula.';
    }

    if ($error) {
        aviso($error, 'error');
        $_SESSION['form_usuario'] = $_POST;
        redirigir('usuarios.php' . ($id ? '?editar=' . $id : ''));
    }
    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        q('UPDATE usuarios SET nombre=?, correo=?, rol=?, activo=? WHERE id=?', [$nombre, $correo, $rol, pgbool($activo), $id]);
        if ($clave !== '') {
            q('UPDATE usuarios SET clave_hash=? WHERE id=?', [password_hash($clave, PASSWORD_DEFAULT), $id]);
            q('DELETE FROM api_tokens WHERE usuario_id=?', [$id]); // cierra sesiones de la app
        }
        if (!$activo) {
            q('DELETE FROM api_tokens WHERE usuario_id=?', [$id]);
        }
        aviso("Usuario «{$nombre}» actualizado.");
    } else {
        $id = (int) q('INSERT INTO usuarios (nombre, correo, clave_hash, rol, activo) VALUES (?,?,?,?,?) RETURNING id',
            [$nombre, $correo, password_hash($clave, PASSWORD_DEFAULT), $rol, pgbool($activo)])->fetchColumn();
        aviso("Usuario «{$nombre}» creado.");
    }
    // Ficha de conductor. Si deja de ser conductor, la ficha se conserva inactiva (historial).
    $existe = q('SELECT id FROM conductores WHERE usuario_id = ?', [$id])->fetchColumn();
    if ($rol === 'conductor' || $existe) {
        q(
            'INSERT INTO conductores (usuario_id, nombre, cedula, licencia, licencia_vence, telefono, activo) VALUES (?,?,?,?,?,?,?)
             ON CONFLICT (usuario_id) DO UPDATE SET nombre = EXCLUDED.nombre, cedula = EXCLUDED.cedula, licencia = EXCLUDED.licencia,
                 licencia_vence = EXCLUDED.licencia_vence, telefono = EXCLUDED.telefono, activo = EXCLUDED.activo',
            [$id, $nombre, $cedula, $licencia, $vence, $telefono, pgbool($activo && $rol === 'conductor')]
        );
    }
    $pdo->commit();
    redirigir('usuarios.php');
}

$usuarios = q(
    'SELECT u.*, c.cedula, c.licencia, c.licencia_vence, c.telefono,
            (SELECT COUNT(*) FROM consumos_combustible x WHERE x.enviado_por = u.id) AS consumos,
            (SELECT COUNT(*) FROM hojas_ruta x WHERE x.enviado_por = u.id) AS hojas
     FROM usuarios u LEFT JOIN conductores c ON c.usuario_id = u.id
     ORDER BY u.rol DESC, u.activo DESC, u.nombre'
)->fetchAll();
$editar = null;
if (!empty($_GET['editar'])) {
    foreach ($usuarios as $x) {
        if ((int) $x['id'] === (int) $_GET['editar']) {
            $editar = $x;
        }
    }
}
$f = $_SESSION['form_usuario'] ?? $editar ?? ['rol' => 'conductor', 'activo' => true];
unset($_SESSION['form_usuario']);
$hoy = date('Y-m-d');
$pronto = date('Y-m-d', strtotime('+30 days'));

cabecera('Usuarios y conductores');
?>
<section class="tarjeta">
  <h2><?= $editar ? 'Editar usuario' : 'Nuevo usuario' ?></h2>
  <form method="post" class="rejilla" autocomplete="off">
    <?= csrf_campo() ?>
    <input type="hidden" name="id" value="<?= h($editar['id'] ?? '') ?>">
    <label>Nombre <input name="nombre" maxlength="120" value="<?= h($f['nombre'] ?? '') ?>" required></label>
    <label>Correo <input type="email" name="correo" maxlength="160" value="<?= h($f['correo'] ?? '') ?>" required></label>
    <label>Rol
      <select name="rol" id="rol"><?= opciones(ROLES, $f['rol'] ?? 'conductor') ?></select>
    </label>
    <label>Contraseña <?= $editar ? '(vacío = no cambiar)' : '(mín. 8 caracteres)' ?>
      <input type="password" name="password" minlength="8" autocomplete="new-password" <?= $editar ? '' : 'required' ?>>
    </label>
    <label>Cédula <input name="cedula" maxlength="20" value="<?= h($f['cedula'] ?? '') ?>" inputmode="numeric"></label>
    <label>Tipo de licencia <select name="licencia"><?= opciones(array_combine(LICENCIAS, LICENCIAS), $f['licencia'] ?? '', '—') ?></select></label>
    <label>Licencia vence <input type="date" name="licencia_vence" value="<?= h($f['licencia_vence'] ?? '') ?>"></label>
    <label>Teléfono <input name="telefono" maxlength="30" value="<?= h($f['telefono'] ?? '') ?>" inputmode="tel"></label>
    <label class="casilla"><input type="checkbox" name="activo" value="1" <?= !empty($f['activo']) ? 'checked' : '' ?>> Activo</label>
    <div class="acciones ancho3">
      <button type="submit" class="primario"><?= $editar ? 'Guardar cambios' : 'Crear usuario' ?></button>
      <?php if ($editar): ?><a class="boton" href="usuarios.php">Cancelar</a><?php endif; ?>
      <span class="suave">Cédula, licencia y teléfono son la ficha del conductor.</span>
    </div>
  </form>
</section>

<section class="tarjeta">
  <div class="tabla-scroll">
  <table>
    <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Cédula</th><th>Licencia</th><th>Teléfono</th><th>Datos desde la app</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($usuarios as $x): ?>
      <tr>
        <td><?= h($x['nombre']) ?></td>
        <td><?= h($x['correo']) ?></td>
        <td><?= $x['rol'] === 'supervisor' ? 'Supervisor' : 'Conductor' ?></td>
        <td><?= h($x['cedula']) ?></td>
        <td class="nowrap"><?= h($x['licencia']) ?>
          <?php if ($x['licencia_vence']): ?>
            <small class="<?= $x['licencia_vence'] < $hoy ? 'rojo' : ($x['licencia_vence'] <= $pronto ? 'ambar' : 'suave') ?>">
              <?= $x['licencia_vence'] < $hoy ? 'venció' : 'vence' ?> <?= fecha_es($x['licencia_vence']) ?></small>
          <?php endif; ?>
        </td>
        <td><?= h($x['telefono']) ?></td>
        <td class="suave"><?= $x['consumos'] || $x['hojas'] ? $x['consumos'] . ' consumos · ' . $x['hojas'] . ' hojas de ruta' : '' ?></td>
        <td><span class="estado <?= $x['activo'] ? 'activo' : 'inactivo' ?>"><?= $x['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
        <td><a href="usuarios.php?editar=<?= h($x['id']) ?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="suave">Los usuarios no se eliminan (para conservar el historial); desactívelos para impedir su ingreso.</p>
</section>
<?php pie();
