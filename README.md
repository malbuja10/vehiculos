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

## Instalación en el servidor, paso a paso

El código se trae directamente desde GitHub con `git`. El repositorio es público, así que el servidor
no necesita usuario ni token de GitHub. Todos los comandos se ejecutan **en el servidor**, conectado
por SSH con un usuario que tenga `sudo`.

### 1. Conectarse al servidor

Desde su computador:

```bash
ssh usuario@IP_DEL_SERVIDOR
```

### 2. Verificar el software

Ya está instalado por el sistema de Órdenes de Trabajo. Para confirmar que también están `git` y el
driver de PostgreSQL para PHP:

```bash
sudo apt install git php-pgsql
```

### 3. Traer el código desde GitHub

El sistema queda en `/var/www/vehiculos`, junto a `/var/www/Orden_trabajo`:

```bash
cd /var/www
```

```bash
sudo git clone https://github.com/malbuja10/vehiculos.git
```

```bash
sudo chown -R $USER:www-data /var/www/vehiculos
```

El último comando deja los archivos a nombre de su usuario, para poder actualizarlos sin `sudo`,
y del grupo de Apache (`www-data`), para que Apache pueda leerlos.

### 4. Crear la base de datos

Cambie `CAMBIAR` por una contraseña segura y anótela, porque se usa en el paso 5:

```bash
sudo -u postgres psql -c "CREATE ROLE vehiculos LOGIN PASSWORD 'CAMBIAR'" -c "CREATE DATABASE gestion_vehiculos OWNER vehiculos"
```

### 5. Crear la configuración local

Este archivo no está en GitHub porque contiene la contraseña:

```bash
nano /var/www/vehiculos/config/config.local.php
```

Escriba el contenido siguiente, guarde con `Ctrl+O` y `Enter`, y salga con `Ctrl+X`:

```php
<?php
return [
    'db' => ['password' => 'CAMBIAR'],          // la contraseña del paso 4
    'empresa' => 'Nombre de la empresa',
];
```

Luego proteja el archivo, para que solo su usuario y Apache puedan leerlo:

```bash
chmod 640 /var/www/vehiculos/config/config.local.php
```

### 6. Crear las tablas y el primer supervisor

```bash
cd /var/www/vehiculos
```

```bash
php database/instalar.php supervisor@empresa.gob.ec "Nombre Supervisor" "contraseña-segura"
```

Opcional, solo para pruebas: carga vehículos, conductores (`conductor1..4@demo.local` / `demo12345`),
órdenes, consumos y hojas de ruta de los últimos 7 meses. No lo use en la base real.

```bash
php database/demo.php
```

### 7. Subdominio en el DNS

En el panel donde se administra el dominio `minkafab.com`, cree un registro **A** con el nombre
`vehiculos` y la misma IP del servidor (la misma que tiene `ordenes`). Para comprobarlo, este comando
debe mostrar esa IP (puede tardar unos minutos en propagarse):

```bash
ping -c 1 vehiculos.minkafab.com
```

### 8. Sitio de Apache

```bash
sudo nano /etc/apache2/sites-available/vehiculos.conf
```

Contenido:

```apache
<VirtualHost *:80>
    ServerName vehiculos.minkafab.com
    DocumentRoot /var/www/vehiculos/public
    <Directory /var/www/vehiculos/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/vehiculos_error.log
    CustomLog ${APACHE_LOG_DIR}/vehiculos_access.log combined
</VirtualHost>
```

El `DocumentRoot` apunta a `public/`, así la configuración (`config/`) y el código (`src/`) no se
pueden abrir desde el navegador. Para activar el sitio:

```bash
sudo a2ensite vehiculos.conf
```

```bash
sudo apache2ctl configtest
```

```bash
sudo systemctl reload apache2
```

El comando `configtest` debe responder `Syntax OK`.

### 9. HTTPS

Igual que en `ordenes.minkafab.com`:

```bash
sudo certbot --apache -d vehiculos.minkafab.com
```

Luego abra `https://vehiculos.minkafab.com` e ingrese con el supervisor del paso 6.

### Actualizar el sistema

Cada vez que haya cambios nuevos en GitHub:

```bash
cd /var/www/vehiculos
```

```bash
git pull
```

```bash
php database/instalar.php
```

`git pull` trae los cambios y no toca `config.local.php`. El instalador sin parámetros aplica los cambios
de base de datos que traiga la actualización (`schema.sql` solo usa sentencias `IF NOT EXISTS`) y no borra
datos. No hace falta reiniciar Apache.

### Si algo falla

- Página en blanco o error 500: revise el log con `sudo tail -n 30 /var/log/apache2/vehiculos_error.log`.
- "could not find driver": falta `php-pgsql`. Instálelo (paso 2) y ejecute `sudo systemctl restart apache2`.
- "password authentication failed": la contraseña de `config.local.php` no coincide con la del paso 4.
- `git pull` dice que hay cambios locales: no edite archivos en el servidor, salvo `config.local.php`.
  Para descartar los cambios locales ejecute `git checkout -- .` y luego repita `git pull`.

### Desarrollo local

```bash
php -S localhost:8080 -t public
```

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
