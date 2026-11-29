<?php
// Logica compartida entre el aplicativo Web y el API movil.
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/** id => "PLACA · Marca Modelo" de los vehiculos. */
function lista_vehiculos(bool $soloActivos = true): array
{
    $sql = "SELECT id, placa || ' · ' || marca || ' ' || modelo FROM vehiculos"
        . ($soloActivos ? ' WHERE activo' : '') . ' ORDER BY placa';
    return q($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Vehiculos con su tipo (para filtrar la placa segun el tipo en los formularios). */
function vehiculos_por_tipo(bool $soloActivos = true): array
{
    return q('SELECT id, placa, tipo, marca, modelo FROM vehiculos' . ($soloActivos ? ' WHERE activo' : '') . ' ORDER BY placa')->fetchAll();
}

/** id => nombre de los conductores. */
function lista_conductores(bool $soloActivos = true): array
{
    $sql = 'SELECT id, nombre FROM conductores' . ($soloActivos ? ' WHERE activo' : '') . ' ORDER BY nombre';
    return q($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** id => nombre de los trabajos mecanicos. */
function lista_trabajos(bool $soloActivos = true): array
{
    $sql = 'SELECT id, nombre FROM trabajos_mecanicos' . ($soloActivos ? ' WHERE activo' : '') . ' ORDER BY nombre';
    return q($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * Kilometraje actual de cada vehiculo: el mayor registrado en consumos, hojas de ruta
 * u ordenes de trabajo, o el odometro inicial si no hay registros.
 */
const SQL_KM_ACTUAL = "
    SELECT v.id, GREATEST(v.odometro_inicial,
        (SELECT MAX(km_final) FROM consumos_combustible c WHERE c.vehiculo_id = v.id),
        (SELECT MAX(COALESCE(km_fin, km_inicio)) FROM hojas_ruta h WHERE h.vehiculo_id = v.id),
        (SELECT MAX(kilometraje) FROM ordenes_trabajo o WHERE o.vehiculo_id = v.id AND o.estado <> 'anulada')) AS km_actual
    FROM vehiculos v";

/** Consulta base de ordenes con los nombres relacionados. */
const SQL_ORDENES = "
    SELECT o.*, v.placa, v.tipo AS tipo_vehiculo, v.marca, v.modelo,
           c.nombre AS conductor, uc.nombre AS creador, uf.nombre AS finalizador,
           (SELECT string_agg(t.nombre, ', ' ORDER BY t.nombre)
              FROM orden_trabajos ot JOIN trabajos_mecanicos t ON t.id = ot.trabajo_id
             WHERE ot.orden_id = o.id) AS trabajos,
           ARRAY(SELECT trabajo_id FROM orden_trabajos ot WHERE ot.orden_id = o.id) AS trabajo_ids
    FROM ordenes_trabajo o
    JOIN vehiculos v         ON v.id = o.vehiculo_id
    LEFT JOIN conductores c  ON c.id = o.conductor_id
    LEFT JOIN usuarios uc    ON uc.id = o.creado_por
    LEFT JOIN usuarios uf    ON uf.id = o.finalizado_por";

/** Ordenes que cumplen $where (puede usar las columnas de SQL_ORDENES). */
function consulta_ordenes(string $where = 'TRUE', array $params = [], string $orden = 'id'): array
{
    $filas = q('SELECT * FROM (' . SQL_ORDENES . ") x WHERE $where ORDER BY $orden", $params)->fetchAll();
    foreach ($filas as &$f) {
        // PDO entrega el ARRAY de PostgreSQL como texto "{1,2,3}"
        $f['trabajo_ids'] = array_map('intval', array_filter(explode(',', trim((string) $f['trabajo_ids'], '{}')), 'strlen'));
    }
    return $filas;
}

/** Numero sugerido para la siguiente orden: OT-AAAA-0001, OT-AAAA-0002, ... */
function siguiente_numero(?int $anio = null): string
{
    $anio ??= (int) date('Y');
    $pref = "OT-$anio-";
    $max = (int) q(
        "SELECT COALESCE(MAX(substring(numero FROM '(\\d+)$')::int), 0) FROM ordenes_trabajo WHERE numero LIKE ?",
        [$pref . '%']
    )->fetchColumn();
    return $pref . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
}

/**
 * Crea o modifica (si $id) una Orden de Trabajo pendiente. Devuelve el id.
 * @throws RuntimeException con el mensaje para el usuario.
 */
function guardar_orden(?int $id, array $d, int $usuarioId): int
{
    $numero = strtoupper((string) texto($d['numero'] ?? ''));
    $tipo = $d['tipo_mantenimiento'] ?? '';
    $fecha = fecha_valida($d['fecha'] ?? '');
    $vehiculo = (int) ($d['vehiculo_id'] ?? 0);
    $km = texto($d['kilometraje'] ?? '') === null ? null : entero($d['kilometraje']);
    $trabajos = array_values(array_unique(array_map('intval', (array) ($d['trabajos'] ?? []))));
    $obs = texto($d['observacion'] ?? '');

    if (!$numero || strlen($numero) > 20) {
        throw new RuntimeException('Ingrese el número de la orden (máximo 20 caracteres).');
    }
    if (!isset(TIPOS_MANTENIMIENTO[$tipo])) {
        throw new RuntimeException('Escoja el tipo de mantenimiento.');
    }
    if (!$fecha) {
        throw new RuntimeException('Ingrese una fecha válida.');
    }
    if (!q('SELECT 1 FROM vehiculos WHERE id = ?', [$vehiculo])->fetch()) {
        throw new RuntimeException('Escoja el vehículo (placa).');
    }
    if (texto($d['kilometraje'] ?? '') !== null && $km === null) {
        throw new RuntimeException('El kilometraje debe ser un número entero.');
    }
    if (!$trabajos) {
        throw new RuntimeException('Escoja al menos un trabajo mecánico.');
    }
    $validos = q('SELECT id FROM trabajos_mecanicos WHERE id = ANY(?::int[])', ['{' . implode(',', $trabajos) . '}'])->fetchAll(PDO::FETCH_COLUMN);
    if (count($validos) !== count($trabajos)) {
        throw new RuntimeException('Uno de los trabajos mecánicos no existe.');
    }
    if (q('SELECT 1 FROM ordenes_trabajo WHERE upper(numero) = ? AND id <> ?', [$numero, (int) $id])->fetch()) {
        throw new RuntimeException("Ya existe una orden con el número $numero.");
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($id) {
            $n = q(
                "UPDATE ordenes_trabajo SET numero=?, tipo_mantenimiento=?, fecha=?, vehiculo_id=?, kilometraje=?, observacion=?
                 WHERE id=? AND estado='pendiente'",
                [$numero, $tipo, $fecha, $vehiculo, $km, $obs, $id]
            )->rowCount();
            if (!$n) {
                throw new RuntimeException('Solo se pueden modificar órdenes pendientes.');
            }
            q('DELETE FROM orden_trabajos WHERE orden_id = ?', [$id]);
        } else {
            $id = (int) q(
                'INSERT INTO ordenes_trabajo (numero, tipo_mantenimiento, fecha, vehiculo_id, kilometraje, observacion, creado_por)
                 VALUES (?,?,?,?,?,?,?) RETURNING id',
                [$numero, $tipo, $fecha, $vehiculo, $km, $obs, $usuarioId]
            )->fetchColumn();
        }
        foreach ($trabajos as $t) {
            q('INSERT INTO orden_trabajos (orden_id, trabajo_id) VALUES (?, ?)', [$id, $t]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

/**
 * Registra una orden como finalizada (o corrige una ya finalizada).
 * @throws RuntimeException
 */
function finalizar_orden(int $id, array $d, int $usuarioId): void
{
    $o = q("SELECT * FROM ordenes_trabajo WHERE id = ? AND estado <> 'anulada'", [$id])->fetch();
    if (!$o) {
        throw new RuntimeException('La orden no existe o está anulada.');
    }
    $fecha = fecha_valida($d['fecha_fin'] ?? '');
    $conductor = (int) ($d['conductor_id'] ?? 0) ?: null;
    $costoTxt = texto($d['costo'] ?? '');
    $costo = $costoTxt === null ? null : decimal($costoTxt);
    $responsable = texto($d['responsable_taller'] ?? '');
    $tecnico = texto($d['tecnico'] ?? '');

    if (!$fecha) {
        throw new RuntimeException('Ingrese la fecha de finalización.');
    }
    if ($fecha < $o['fecha']) {
        throw new RuntimeException('La fecha de finalización no puede ser anterior a la fecha de la orden (' . fecha_es($o['fecha']) . ').');
    }
    if ($fecha > date('Y-m-d')) {
        throw new RuntimeException('La fecha de finalización no puede ser futura.');
    }
    if (!$responsable || !$tecnico) {
        throw new RuntimeException('Ingrese el responsable del taller y el técnico (mecánico).');
    }
    if ($conductor && !q('SELECT 1 FROM conductores WHERE id = ?', [$conductor])->fetch()) {
        throw new RuntimeException('El conductor no existe.');
    }
    if ($costoTxt !== null && $costo === null) {
        throw new RuntimeException('El costo debe ser un número (p. ej. 125,50).');
    }
    q(
        "UPDATE ordenes_trabajo SET estado='finalizada', fecha_fin=?, detalles=?, responsable_taller=?, conductor_id=?,
                tecnico=?, costo=?, finalizado_por=?, finalizado_en=now()
         WHERE id=?",
        [$fecha, texto($d['detalles'] ?? ''), mb_substr($responsable, 0, 120), $conductor, mb_substr($tecnico, 0, 120), $costo, $usuarioId, $id]
    );
}

/** Conductor asociado a un usuario (se crea si el usuario es conductor y aun no tiene ficha). */
function conductor_de_usuario(array $u): ?array
{
    $c = q('SELECT * FROM conductores WHERE usuario_id = ?', [$u['id']])->fetch();
    if (!$c && $u['rol'] === 'conductor') {
        $c = q('INSERT INTO conductores (usuario_id, nombre) VALUES (?, ?) RETURNING *', [$u['id'], $u['nombre']])->fetch();
    }
    return $c ?: null;
}

/** Busca el vehiculo por "vehiculo_id" o por "placa". */
function vehiculo_de(array $d): array
{
    if (!empty($d['vehiculo_id'])) {
        $v = q('SELECT * FROM vehiculos WHERE id = ?', [(int) $d['vehiculo_id']])->fetch();
    } elseif (!empty($d['placa'])) {
        $v = q('SELECT * FROM vehiculos WHERE upper(replace(placa, \'-\', \'\')) = upper(replace(?, \'-\', \'\'))', [trim((string) $d['placa'])])->fetch();
    } else {
        throw new RuntimeException('Falta el vehículo (vehiculo_id o placa).');
    }
    if (!$v) {
        throw new RuntimeException('El vehículo no existe.');
    }
    return $v;
}

/** Fecha de un registro de la app: valida y no futura (con un dia de tolerancia por la hora del telefono). */
function fecha_app($v): string
{
    $f = fecha_valida(substr((string) $v, 0, 10));
    if (!$f) {
        throw new RuntimeException('Fecha no válida (use AAAA-MM-DD).');
    }
    if ($f > date('Y-m-d', strtotime('+1 day'))) {
        throw new RuntimeException('La fecha no puede ser futura.');
    }
    return $f;
}

function id_app($v): ?string
{
    $s = texto(is_scalar($v) ? (string) $v : null);
    if ($s !== null && strlen($s) > 64) {
        throw new RuntimeException('id_app demasiado largo (máximo 64 caracteres).');
    }
    return $s;
}

/**
 * Guarda un consumo de combustible enviado desde la app.
 * Devuelve [id, nuevo]; nuevo = false si ya se habia recibido (reenvio).
 * @throws RuntimeException
 */
function registrar_consumo(array $d, array $usuario, ?array $conductor): array
{
    $idApp = id_app($d['id_app'] ?? null);
    $v = vehiculo_de($d);
    $fecha = fecha_app($d['fecha'] ?? '');
    $ki = entero($d['km_inicial'] ?? '');
    $kf = entero($d['km_final'] ?? '');
    $vale = texto(is_scalar($d['numero_vale'] ?? null) ? (string) $d['numero_vale'] : null);
    $valor = decimal($d['valor_total'] ?? '');
    $tipo = strtolower((string) ($d['tipo_combustible'] ?? ''));
    $tipo = $tipo === 'diésel' ? 'diesel' : $tipo;
    $galones = isset($d['galones']) && $d['galones'] !== '' && $d['galones'] !== null ? decimal($d['galones']) : null;

    if ($ki === null || $kf === null) {
        throw new RuntimeException('Kilometraje inicial y final deben ser números enteros.');
    }
    if ($kf < $ki) {
        throw new RuntimeException('El kilometraje final no puede ser menor que el inicial.');
    }
    if (!$vale || strlen($vale) > 30) {
        throw new RuntimeException('Falta el número de vale.');
    }
    if ($valor === null) {
        throw new RuntimeException('El valor total no es válido.');
    }
    if (!isset(COMBUSTIBLES[$tipo])) {
        throw new RuntimeException('Tipo de combustible no válido (diesel o gasolina).');
    }
    if (isset($d['galones']) && $d['galones'] !== '' && $d['galones'] !== null && !$galones) {
        throw new RuntimeException('Galones no válidos.');
    }

    // Reenvio: por id_app del telefono o, si la app no lo manda, por vehiculo + fecha + vale
    $previo = $idApp !== null
        ? q('SELECT id FROM consumos_combustible WHERE enviado_por = ? AND id_app = ?', [$usuario['id'], $idApp])->fetchColumn()
        : q('SELECT id FROM consumos_combustible WHERE vehiculo_id = ? AND fecha = ? AND numero_vale = ?', [$v['id'], $fecha, $vale])->fetchColumn();
    if ($previo) {
        return [(int) $previo, false];
    }
    $id = q(
        'INSERT INTO consumos_combustible (vehiculo_id, conductor_id, fecha, km_inicial, km_final, numero_vale, valor_total,
                tipo_combustible, galones, id_app, enviado_por)
         VALUES (?,?,?,?,?,?,?,?,?,?,?) RETURNING id',
        [$v['id'], $conductor['id'] ?? null, $fecha, $ki, $kf, $vale, $valor, $tipo, $galones, $idApp, $usuario['id']]
    )->fetchColumn();
    return [(int) $id, true];
}

/**
 * Guarda una hoja de ruta enviada desde la app. Devuelve [id, nuevo].
 * @throws RuntimeException
 */
function registrar_hoja_ruta(array $d, array $usuario, ?array $conductor): array
{
    $idApp = id_app($d['id_app'] ?? null);
    $v = vehiculo_de($d);
    $fecha = fecha_app($d['fecha'] ?? '');
    $hi = hora_valida(is_scalar($d['hora_ingreso'] ?? null) ? (string) $d['hora_ingreso'] : null);
    $hfTxt = texto(is_scalar($d['hora_fin'] ?? null) ? (string) $d['hora_fin'] : null);
    $hf = $hfTxt === null ? null : hora_valida($hfTxt);
    $ki = entero($d['km_inicio'] ?? '');
    $kfTxt = texto(is_scalar($d['km_fin'] ?? null) ? (string) $d['km_fin'] : null);
    $kf = $kfTxt === null ? null : entero($kfTxt);
    $destino = texto(is_scalar($d['lugar_destino'] ?? null) ? (string) $d['lugar_destino'] : null);
    $obs = texto(is_scalar($d['observaciones'] ?? null) ? (string) $d['observaciones'] : null);

    if (!$hi) {
        throw new RuntimeException('Hora de ingreso no válida (use HH:MM).');
    }
    if ($hfTxt !== null && !$hf) {
        throw new RuntimeException('Hora fin no válida (use HH:MM).');
    }
    if ($ki === null) {
        throw new RuntimeException('El km de inicio debe ser un número entero.');
    }
    if ($kfTxt !== null && $kf === null) {
        throw new RuntimeException('El km fin debe ser un número entero.');
    }
    if ($kf !== null && $kf < $ki) {
        throw new RuntimeException('El km fin no puede ser menor que el km de inicio.');
    }
    if (!$destino) {
        throw new RuntimeException('Falta el lugar de destino.');
    }

    $previo = $idApp !== null
        ? q('SELECT id FROM hojas_ruta WHERE enviado_por = ? AND id_app = ?', [$usuario['id'], $idApp])->fetchColumn()
        : q('SELECT id FROM hojas_ruta WHERE vehiculo_id = ? AND fecha = ? AND hora_ingreso = ? AND km_inicio = ?', [$v['id'], $fecha, $hi, $ki])->fetchColumn();
    if ($previo) {
        return [(int) $previo, false];
    }
    $id = q(
        'INSERT INTO hojas_ruta (vehiculo_id, conductor_id, fecha, hora_ingreso, km_inicio, lugar_destino, hora_fin, km_fin,
                observaciones, id_app, enviado_por)
         VALUES (?,?,?,?,?,?,?,?,?,?,?) RETURNING id',
        [$v['id'], $conductor['id'] ?? null, $fecha, $hi, $ki, mb_substr($destino, 0, 200), $hf, $kf, $obs, $idApp, $usuario['id']]
    )->fetchColumn();
    return [(int) $id, true];
}

/** Lee ?anio=&mes= (por defecto el mes actual). Devuelve [anio, mes, desde, hasta]. */
function mes_elegido(): array
{
    $anio = (int) ($_GET['anio'] ?? date('Y'));
    $mes = (int) ($_GET['mes'] ?? date('n'));
    if ($anio < 2000 || $anio > 2100) {
        $anio = (int) date('Y');
    }
    if ($mes < 1 || $mes > 12) {
        $mes = (int) date('n');
    }
    $desde = sprintf('%04d-%02d-01', $anio, $mes);
    return [$anio, $mes, $desde, date('Y-m-t', strtotime($desde))];
}
