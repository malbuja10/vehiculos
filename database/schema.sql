-- Sistema de Gestion de Vehiculos - Esquema PostgreSQL
-- Ordenes de Trabajo de revision mecanica (Web, supervisor) y consumos de combustible y hojas
-- de ruta que los conductores llenan sin Internet en la app movil y descargan luego por el API.

CREATE TABLE IF NOT EXISTS usuarios (
    id          SERIAL PRIMARY KEY,
    nombre      VARCHAR(120) NOT NULL,
    correo      VARCHAR(160) NOT NULL UNIQUE,
    clave_hash  VARCHAR(255) NOT NULL,
    rol         VARCHAR(20)  NOT NULL CHECK (rol IN ('supervisor', 'conductor')),
    activo      BOOLEAN      NOT NULL DEFAULT TRUE,
    creado_en   TIMESTAMPTZ  NOT NULL DEFAULT now()
);

-- Datos propios de cada conductor. usuario_id enlaza con su cuenta de la app movil
-- (puede no tener cuenta, p. ej. un conductor que solo aparece en las Ordenes de Trabajo).
CREATE TABLE IF NOT EXISTS conductores (
    id            SERIAL PRIMARY KEY,
    usuario_id    INTEGER UNIQUE REFERENCES usuarios(id),
    nombre        VARCHAR(120) NOT NULL,
    cedula        VARCHAR(20)  UNIQUE,
    licencia      VARCHAR(10),               -- tipo de licencia (B, C, D, E, G, ...)
    licencia_vence DATE,
    telefono      VARCHAR(30),
    activo        BOOLEAN      NOT NULL DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS vehiculos (
    id                SERIAL PRIMARY KEY,
    placa             VARCHAR(12)  NOT NULL UNIQUE,
    tipo              VARCHAR(20)  NOT NULL CHECK (tipo IN ('moto', 'furgon', 'retroexcavadora')),
    marca             VARCHAR(60)  NOT NULL,
    modelo            VARCHAR(60)  NOT NULL,
    anio              SMALLINT,
    odometro_inicial  INTEGER      NOT NULL DEFAULT 0 CHECK (odometro_inicial >= 0),   -- km (u horas)
    capacidad_tanque  NUMERIC(7,2) CHECK (capacidad_tanque > 0),                      -- galones
    rendimiento       NUMERIC(7,2) CHECK (rendimiento > 0),                           -- km por galon esperado
    combustible       VARCHAR(10)  NOT NULL DEFAULT 'diesel' CHECK (combustible IN ('diesel', 'gasolina')),
    activo            BOOLEAN      NOT NULL DEFAULT TRUE
);

-- Catalogo de trabajos mecanicos (cambio de aceite, frenos, ...)
CREATE TABLE IF NOT EXISTS trabajos_mecanicos (
    id      SERIAL PRIMARY KEY,
    nombre  VARCHAR(100) NOT NULL UNIQUE,
    activo  BOOLEAN      NOT NULL DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS ordenes_trabajo (
    id                 SERIAL PRIMARY KEY,
    numero             VARCHAR(20)  NOT NULL UNIQUE,
    tipo_mantenimiento VARCHAR(12)  NOT NULL CHECK (tipo_mantenimiento IN ('preventivo', 'correctivo')),
    fecha              DATE         NOT NULL DEFAULT CURRENT_DATE,
    vehiculo_id        INTEGER      NOT NULL REFERENCES vehiculos(id),
    kilometraje        INTEGER      CHECK (kilometraje >= 0),
    observacion        TEXT,
    estado             VARCHAR(12)  NOT NULL DEFAULT 'pendiente'
                       CHECK (estado IN ('pendiente', 'finalizada', 'anulada')),
    creado_por         INTEGER      REFERENCES usuarios(id),
    creado_en          TIMESTAMPTZ  NOT NULL DEFAULT now(),
    -- Finalizacion de la revision mecanica
    fecha_fin          DATE,
    detalles           TEXT,
    responsable_taller VARCHAR(120),
    conductor_id       INTEGER      REFERENCES conductores(id),
    tecnico            VARCHAR(120),
    costo              NUMERIC(10,2) CHECK (costo >= 0),
    finalizado_por     INTEGER      REFERENCES usuarios(id),
    finalizado_en      TIMESTAMPTZ,
    CHECK (estado <> 'finalizada' OR (fecha_fin IS NOT NULL AND fecha_fin >= fecha))
);
CREATE INDEX IF NOT EXISTS idx_ot_estado    ON ordenes_trabajo(estado);
CREATE INDEX IF NOT EXISTS idx_ot_fecha     ON ordenes_trabajo(fecha);
CREATE INDEX IF NOT EXISTS idx_ot_vehiculo  ON ordenes_trabajo(vehiculo_id);

-- Trabajos mecanicos de cada orden (lista a escoger)
CREATE TABLE IF NOT EXISTS orden_trabajos (
    orden_id   INTEGER NOT NULL REFERENCES ordenes_trabajo(id) ON DELETE CASCADE,
    trabajo_id INTEGER NOT NULL REFERENCES trabajos_mecanicos(id),
    PRIMARY KEY (orden_id, trabajo_id)
);

-- Consumos de combustible (app movil). id_app es el identificador generado en el telefono:
-- con el usuario evita duplicados si la app reenvia un registro.
CREATE TABLE IF NOT EXISTS consumos_combustible (
    id                SERIAL PRIMARY KEY,
    vehiculo_id       INTEGER       NOT NULL REFERENCES vehiculos(id),
    conductor_id      INTEGER       REFERENCES conductores(id),
    fecha             DATE          NOT NULL,
    km_inicial        INTEGER       NOT NULL CHECK (km_inicial >= 0),
    km_final          INTEGER       NOT NULL CHECK (km_final >= km_inicial),
    numero_vale       VARCHAR(30)   NOT NULL,
    valor_total       NUMERIC(10,2) NOT NULL CHECK (valor_total >= 0),
    tipo_combustible  VARCHAR(10)   NOT NULL CHECK (tipo_combustible IN ('diesel', 'gasolina')),
    galones           NUMERIC(8,3)  CHECK (galones > 0),
    id_app            VARCHAR(64),
    enviado_por       INTEGER       REFERENCES usuarios(id),
    recibido_en       TIMESTAMPTZ   NOT NULL DEFAULT now(),
    UNIQUE (enviado_por, id_app)
);
CREATE INDEX IF NOT EXISTS idx_cc_fecha ON consumos_combustible(fecha);
CREATE INDEX IF NOT EXISTS idx_cc_vehiculo ON consumos_combustible(vehiculo_id, fecha);

-- Hojas de ruta (app movil)
CREATE TABLE IF NOT EXISTS hojas_ruta (
    id              SERIAL PRIMARY KEY,
    vehiculo_id     INTEGER      NOT NULL REFERENCES vehiculos(id),
    conductor_id    INTEGER      REFERENCES conductores(id),
    fecha           DATE         NOT NULL,
    hora_ingreso    TIME         NOT NULL,
    km_inicio       INTEGER      NOT NULL CHECK (km_inicio >= 0),
    lugar_destino   VARCHAR(200) NOT NULL,
    hora_fin        TIME,
    km_fin          INTEGER      CHECK (km_fin >= km_inicio),
    observaciones   TEXT,
    id_app          VARCHAR(64),
    enviado_por     INTEGER      REFERENCES usuarios(id),
    recibido_en     TIMESTAMPTZ  NOT NULL DEFAULT now(),
    UNIQUE (enviado_por, id_app)
);
CREATE INDEX IF NOT EXISTS idx_hr_fecha ON hojas_ruta(fecha);
CREATE INDEX IF NOT EXISTS idx_hr_vehiculo ON hojas_ruta(vehiculo_id, fecha);

-- Tokens de sesion de la app movil (se guarda solo el SHA-256 del token)
CREATE TABLE IF NOT EXISTS api_tokens (
    token_hash  CHAR(64) PRIMARY KEY,
    usuario_id  INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    creado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
    expira_en   TIMESTAMPTZ NOT NULL
);
