# Sistema Web de Gestión de Vehículos

Aplicativo Web y API para la app móvil de Gestión de Vehículos de una empresa pública de agua potable.
Tiene el mismo diseño que el sistema "Órdenes de Trabajo" (ordenes.minkafab.com) y se publica en
**vehiculos.minkafab.com**, en el mismo servidor.

**Software de base:** PHP 8.3, PostgreSQL 17, Apache 2.4 y Ubuntu 24.04. No usa dependencias externas
ni Composer. Este sistema no tiene mapas, así que no necesita Leaflet.

## Proceso y páginas

1. El supervisor genera las **Órdenes de Trabajo** de revisión mecánica.
2. Terminada la revisión, el supervisor **registra la orden como finalizada**.
3. Los conductores llenan en la app móvil, sin Internet, los **consumos de combustible** y las **hojas de ruta**.
   De regreso en la oficina, con Internet, descargan esa información al servidor por el API.

| Página | Archivo | Descripción |
|---|---|---|
| Login | `login.php` | Ingreso con correo y contraseña (solo supervisores). |
| a) Órdenes de trabajo | `ordenes.php`, `orden.php` | Número (sugiere `OT-AAAA-0001`), tipo de mantenimiento (preventivo / correctivo), fecha, tipo de vehículo (filtra las placas), placa, kilometraje opcional y trabajos mecánicos (lista para marcar). Permite editar o anular las pendientes. Incluye un listado con filtros, exportación CSV e impresión. Cada orden tiene su ficha imprimible con espacio para firmas. |
| b) Finalizar órdenes | `finalizar.php` | Muestra la lista de pendientes con buscador. Se registra la fecha de finalización, los detalles, el responsable del taller, el conductor, el técnico (mecánico) y un costo opcional. Lo registrado se puede corregir o reabrir. |
| c) Resumen | `resumen.php` | Resumen mensual (preventivas / correctivas, finalizadas / pendientes, % de cumplimiento, costo), órdenes por vehículo y mes, y resumen anual. Incluye gráficos de los trabajos mecánicos realizados en el mes y en el año. |
| d) Combustible | `combustible.php` | Resumen mensual por vehículo: cargas, km recorridos, galones, valor, costo por km y rendimiento real comparado con el esperado. Al elegir un vehículo se ve el detalle de sus consumos. Incluye CSV. |
| e) Hojas de ruta | `rutas.php` | Resumen mensual por vehículo: viajes, días de uso, km recorridos, horas de uso, viajes sin cerrar y destino más frecuente. Al elegir un vehículo se ve el detalle de sus viajes. Incluye CSV. |
| f) Administración | `usuarios.php`, `vehiculos.php`, `trabajos.php` | Usuarios (supervisores y conductores, con la ficha del conductor: cédula, licencia y su vencimiento, teléfono), vehículos y trabajos mecánicos. |

En Combustible y Hojas de ruta el supervisor puede eliminar los registros duplicados o erróneos.

## Base de datos

- `usuarios`: nombre, correo (único), contraseña cifrada y rol (`supervisor` / `conductor`).
- `conductores`: ficha de cada conductor (cédula, licencia, vencimiento, teléfono), enlazada con su usuario.
- `vehiculos`: placa, tipo (`moto`, `furgon`, `retroexcavadora`), marca, modelo, año, odómetro inicial,
  capacidad del tanque (galones), rendimiento esperado (km/galón) y combustible.
- `trabajos_mecanicos`: catálogo de trabajos mecánicos.
- `ordenes_trabajo`: la orden y los datos de su finalización. Estado `pendiente`, `finalizada` o `anulada`.
- `orden_trabajos`: los trabajos mecánicos de cada orden.
- `consumos_combustible`: vehículo, conductor, fecha, km inicial y final, número de vale, valor total,
  tipo de combustible y galones (opcional).
- `hojas_ruta`: vehículo, conductor, fecha, hora de ingreso, km de inicio, lugar de destino, hora fin,
  km fin y observaciones.
- `api_tokens`: sesiones de la app móvil.

El "km actual" de cada vehículo es el mayor kilometraje registrado en consumos, hojas de ruta u órdenes.
Si no hay registros, se usa el odómetro inicial.

El esquema completo está en [`database/schema.sql`](database/schema.sql).

## Instalación

Los paquetes ya están instalados en el servidor por el sistema de Órdenes de Trabajo. Solo falta la base de datos:

```bash
sudo -u postgres psql -c "CREATE ROLE vehiculos LOGIN PASSWORD 'CAMBIAR'" -c "CREATE DATABASE gestion_vehiculos OWNER vehiculos"
```

Copie el código, por ejemplo en `/var/www/vehiculos`, y cree `config/config.local.php` (no se sube a Git):

```php
<?php
return [
    'db' => ['password' => 'CAMBIAR'],
    'empresa' => 'Nombre de la empresa',
];
```

Para crear las tablas, los trabajos mecánicos iniciales y el primer supervisor:

```bash
php database/instalar.php supervisor@empresa.gob.ec "Nombre Supervisor" "contraseña-segura"
```

Opcional, solo para pruebas (vehículos, conductores `conductor1..4@demo.local` / `demo12345`, órdenes,
consumos y hojas de ruta de los últimos 7 meses):

```bash
php database/demo.php
```

Apache: cree un VirtualHost para el subdominio. El `DocumentRoot` debe apuntar a la carpeta `public/`,
así la configuración queda fuera del alcance del navegador.

```apache
<VirtualHost *:80>
    ServerName vehiculos.minkafab.com
    DocumentRoot /var/www/vehiculos/public
    <Directory /var/www/vehiculos/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
sudo a2ensite vehiculos.conf
```

```bash
sudo systemctl reload apache2
```

En producción use HTTPS, por ejemplo con `sudo certbot --apache -d vehiculos.minkafab.com`.

Para desarrollo: `php -S localhost:8080 -t public`.

## API para la app móvil

Todas las respuestas son JSON con `"ok": true|false` (y `"error"` cuando falla).
Las funciones b) y c) requieren la cabecera `Authorization: Bearer <token>`.

### a) Login — `POST /api/login.php`

```json
{"correo": "conductor1@demo.local", "password": "demo12345"}
```

La respuesta incluye la lista de vehículos activos, para que la app la guarde y trabaje sin Internet:

```json
{
  "ok": true, "token": "…", "expira": "2026-12-28T20:36:58", "fecha_servidor": "2026-11-28T20:36:58",
  "usuario": {"id": 2, "nombre": "Juan Pérez", "correo": "conductor1@demo.local", "rol": "conductor"},
  "conductor": {"id": 1, "nombre": "Juan Pérez", "cedula": "1710000000", "licencia": "C"},
  "vehiculos": [{"id": 2, "placa": "PEA-1188", "tipo": "furgon", "marca": "Hyundai", "modelo": "H100",
                 "combustible": "diesel", "capacidad_tanque": 17.2, "rendimiento": 30, "km_actual": 54086}],
  "tipos_combustible": ["diesel", "gasolina"]
}
```

### b) Descargar consumos de combustible — `POST /api/combustible.php`

```json
{"consumos": [
  {"id_app": "a1b2c3", "placa": "PEA-1188", "fecha": "2026-11-27", "km_inicial": 54086, "km_final": 54310,
   "numero_vale": "001234", "valor_total": 28.50, "tipo_combustible": "diesel", "galones": 15.8}
]}
```

### c) Descargar hojas de ruta — `POST /api/hojas_ruta.php`

```json
{"hojas": [
  {"id_app": "d4e5f6", "placa": "PEA-1188", "fecha": "2026-11-27", "hora_ingreso": "08:10", "km_inicio": 54086,
   "lugar_destino": "Planta El Placer", "hora_fin": "11:05", "km_fin": 54137, "observaciones": ""}
]}
```

Notas para las dos descargas:

- El vehículo se indica con `vehiculo_id` o con `placa`.
- `id_app` es el identificador único que genera la app para cada registro. Si se reenvía un registro,
  no se duplica. Sin `id_app`, el duplicado se detecta por vehículo + fecha + vale (combustible) o por
  vehículo + fecha + hora + km (hoja de ruta).
- `galones` es opcional y sirve para calcular el rendimiento real.
- `hora_fin` y `km_fin` pueden ir vacíos.
- Se aceptan hasta 500 registros por envío.
- La respuesta da el resultado de cada registro. La app puede borrar localmente los que tengan `ok: true`:

```json
{"ok": true, "recibidos": 2, "registrados": 1, "resultados": [
  {"indice": 0, "id_app": "a1b2c3", "ok": true, "id": 180},
  {"indice": 1, "id_app": "x9", "ok": false, "error": "El kilometraje final no puede ser menor que el inicial."}
]}
```

## Estructura

```
config/     configuración (config.local.php para valores propios)
database/   schema.sql, instalar.php, demo.php
public/     páginas Web, assets y api/  (DocumentRoot)
src/        código compartido (conexión, sesión, plantilla, lógica, API)
```
