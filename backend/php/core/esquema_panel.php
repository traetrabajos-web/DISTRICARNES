<?php
// Tablas de las secciones Reseñas, Clientes, Empleados, Mermas, Caja, Domicilios y Compras.
// Es el mismo contenido de db/db/panel_secciones.sql: si no se ejecutó en Supabase, se crean aquí.
const DC_SQL_PANEL = <<<'SQL'
CREATE TABLE IF NOT EXISTS empleado_permisos (
    id_usuario  integer PRIMARY KEY REFERENCES usuario(id_usuario) ON DELETE CASCADE,
    cargo       varchar(60),
    permisos    jsonb NOT NULL DEFAULT '[]',
    activo      boolean NOT NULL DEFAULT TRUE,
    updated_at  timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mermas (
    id              serial PRIMARY KEY,
    id_producto     integer REFERENCES producto(id_producto) ON DELETE SET NULL,
    producto        varchar(255) NOT NULL,
    cantidad        integer NOT NULL CHECK (cantidad > 0),
    motivo          varchar(20) NOT NULL,
    costo_unitario  numeric(12,2) NOT NULL DEFAULT 0,
    nota            varchar(255),
    registrado_por  varchar(255),
    usuario_id      integer REFERENCES usuario(id_usuario) ON DELETE SET NULL,
    anulada         boolean NOT NULL DEFAULT FALSE,
    created_at      timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mermas_fecha ON mermas (created_at);

CREATE TABLE IF NOT EXISTS caja_turnos (
    id           serial PRIMARY KEY,
    abierta_por  varchar(255),
    usuario_id   integer REFERENCES usuario(id_usuario) ON DELETE SET NULL,
    base         numeric(12,2) NOT NULL DEFAULT 0 CHECK (base >= 0),
    abierta_at   timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cerrada_por  varchar(255),
    cerrada_at   timestamp,
    esperado     numeric(12,2),
    contado      numeric(12,2),
    nota         varchar(255)
);
-- Solo puede haber una caja abierta a la vez
CREATE UNIQUE INDEX IF NOT EXISTS uq_caja_abierta ON caja_turnos ((cerrada_at IS NULL)) WHERE cerrada_at IS NULL;

CREATE TABLE IF NOT EXISTS caja_movimientos (
    id              serial PRIMARY KEY,
    turno_id        integer REFERENCES caja_turnos(id) ON DELETE SET NULL,
    tipo            varchar(10) NOT NULL CHECK (tipo IN ('gasto', 'entrada', 'retiro')),
    categoria       varchar(40),
    concepto        varchar(255) NOT NULL,
    monto           numeric(12,2) NOT NULL CHECK (monto > 0),
    medio           varchar(15) NOT NULL DEFAULT 'efectivo' CHECK (medio IN ('efectivo', 'transferencia')),
    registrado_por  varchar(255),
    usuario_id      integer REFERENCES usuario(id_usuario) ON DELETE SET NULL,
    anulado         boolean NOT NULL DEFAULT FALSE,
    created_at      timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_caja_mov_fecha ON caja_movimientos (created_at);

CREATE TABLE IF NOT EXISTS compras (
    id              serial PRIMARY KEY,
    id_proveedor    integer REFERENCES proveedor(id_proveedor) ON DELETE SET NULL,
    proveedor       varchar(100) NOT NULL,
    factura         varchar(60),
    total           numeric(14,2) NOT NULL DEFAULT 0,
    pagar_antes     date,
    nota            varchar(255),
    registrado_por  varchar(255),
    usuario_id      integer REFERENCES usuario(id_usuario) ON DELETE SET NULL,
    anulada         boolean NOT NULL DEFAULT FALSE,
    created_at      timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS compra_items (
    id           serial PRIMARY KEY,
    compra_id    integer NOT NULL REFERENCES compras(id) ON DELETE CASCADE,
    id_producto  integer REFERENCES producto(id_producto) ON DELETE SET NULL,
    id_lote      integer,
    producto     varchar(255) NOT NULL,
    cantidad     integer NOT NULL CHECK (cantidad > 0),
    costo        numeric(12,2) NOT NULL CHECK (costo >= 0),
    vence        date
);
CREATE INDEX IF NOT EXISTS idx_compra_items ON compra_items (compra_id);
CREATE TABLE IF NOT EXISTS compra_pagos (
    id              serial PRIMARY KEY,
    compra_id       integer NOT NULL REFERENCES compras(id) ON DELETE CASCADE,
    turno_id        integer REFERENCES caja_turnos(id) ON DELETE SET NULL,
    monto           numeric(14,2) NOT NULL CHECK (monto > 0),
    medio           varchar(15) NOT NULL DEFAULT 'efectivo' CHECK (medio IN ('efectivo', 'transferencia')),
    registrado_por  varchar(255),
    created_at      timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_compra_pagos ON compra_pagos (compra_id);

CREATE TABLE IF NOT EXISTS domicilios (
    order_id       integer PRIMARY KEY REFERENCES orders_pg(id) ON DELETE CASCADE,
    repartidor_id  integer REFERENCES usuario(id_usuario) ON DELETE SET NULL,
    repartidor     varchar(255),
    estado         varchar(15) NOT NULL DEFAULT 'asignado' CHECK (estado IN ('asignado', 'en_camino', 'entregado', 'fallido')),
    nota           varchar(255),
    asignado_at    timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    salio_at       timestamp,
    entregado_at   timestamp
);

CREATE TABLE IF NOT EXISTS cliente_notas (
    correo      varchar(255) PRIMARY KEY,
    nota        text NOT NULL,
    updated_at  timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS resenas (
    id_resena     serial PRIMARY KEY,
    id_producto   integer NOT NULL REFERENCES producto(id_producto) ON DELETE CASCADE,
    id_usuario    integer NOT NULL REFERENCES usuario(id_usuario) ON DELETE CASCADE,
    calificacion  integer NOT NULL CHECK (calificacion BETWEEN 1 AND 5),
    titulo        varchar(100),
    comentario    text,
    estado        boolean DEFAULT TRUE,
    created_at    timestamp DEFAULT CURRENT_TIMESTAMP,
    updated_at    timestamp DEFAULT CURRENT_TIMESTAMP
);
-- revisada = FALSE: espera tu aprobación. Las que ya estaban publicadas quedan como están.
ALTER TABLE resenas ADD COLUMN IF NOT EXISTS revisada boolean NOT NULL DEFAULT FALSE;
ALTER TABLE resenas ADD COLUMN IF NOT EXISTS respuesta text;
ALTER TABLE resenas ADD COLUMN IF NOT EXISTS respuesta_at timestamp;
UPDATE resenas SET revisada = TRUE WHERE estado IS TRUE AND NOT revisada;

-- Quién vendió, cuándo se entregó y cuánto costaba el producto ese día
ALTER TABLE orders_pg ADD COLUMN IF NOT EXISTS vendedor_id integer;
ALTER TABLE orders_pg ADD COLUMN IF NOT EXISTS completado_at timestamp;
ALTER TABLE order_items_pg ADD COLUMN IF NOT EXISTS producto_id integer;
ALTER TABLE order_items_pg ADD COLUMN IF NOT EXISTS descontado integer NOT NULL DEFAULT 0;
ALTER TABLE order_items_pg ADD COLUMN IF NOT EXISTS costo numeric(12,2);

-- Nadie lee estas tablas con la clave pública de Supabase: solo el servidor de la tienda
ALTER TABLE empleado_permisos ENABLE ROW LEVEL SECURITY;
ALTER TABLE mermas            ENABLE ROW LEVEL SECURITY;
ALTER TABLE caja_turnos       ENABLE ROW LEVEL SECURITY;
ALTER TABLE caja_movimientos  ENABLE ROW LEVEL SECURITY;
ALTER TABLE compras           ENABLE ROW LEVEL SECURITY;
ALTER TABLE compra_items      ENABLE ROW LEVEL SECURITY;
ALTER TABLE compra_pagos      ENABLE ROW LEVEL SECURITY;
ALTER TABLE domicilios        ENABLE ROW LEVEL SECURITY;
ALTER TABLE cliente_notas     ENABLE ROW LEVEL SECURITY;
ALTER TABLE resenas           ENABLE ROW LEVEL SECURITY;
SQL;

/** true si las tablas están listas. Las crea si faltan. No llamar dentro de una transacción. */
function dc_esquema_panel(PDO $db): bool {
    static $listo = null;
    if ($listo !== null) return $listo;
    $hay = fn() => (bool)$db->query("SELECT to_regclass('public.domicilios') IS NOT NULL AND to_regclass('public.cliente_notas') IS NOT NULL
        AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name = 'order_items_pg' AND column_name = 'costo')")->fetchColumn();
    try {
        if ($hay()) return $listo = true;
        // Dos visitas a la vez no deben crear las tablas al mismo tiempo
        $db->exec("BEGIN; SELECT pg_advisory_xact_lock(74120); " . DC_SQL_PANEL . " COMMIT;");
        return $listo = $hay();
    } catch (Throwable $e) {
        try { $db->exec('ROLLBACK'); } catch (Throwable $x) {}
        error_log('esquema_panel: ' . $e->getMessage());
        return $listo = false;
    }
}
