<?php
// Domicilios: asignar un repartidor y seguir la entrega.
// Quien solo tiene la sección Domicilios (sin Pedidos) ve y cambia únicamente los suyos.
require_once __DIR__ . '/../core/panel.php';
require_once __DIR__ . '/../core/pedido_estado.php';
$db = $conexion; $yo = dc_yo(); $jefe = dc_puede($db, 'pedidos');
$uno = function ($in) use ($db, $yo, $jefe): array {
    $id = (int)($in['id'] ?? 0);
    $o = dc_filas($db, "SELECT o.id, o.status, o.pay_method, o.total FROM orders_pg o WHERE o.id = ? AND " . DC_SQL_POR_REPARTIR . " FOR UPDATE", [$id])[0] ?? null;
    if (!$o) throw new DcAviso('Ese pedido ya no está por entregar. Actualiza la lista.');
    $d = dc_filas($db, 'SELECT * FROM domicilios WHERE order_id = ?', [$id])[0] ?? null;
    if (!$jefe && (!$d || (int)$d['repartidor_id'] !== $yo['id'])) throw new DcAviso('Este domicilio no está a tu nombre.');
    return [$o, $d];
};
dc_atender($db, [
    'list' => function () use ($db, $yo, $jefe) {
        $l = dc_filas($db, "SELECT o.id, o.user_name AS cliente, o.user_email AS correo, o.total, o.envio, o.distancia_km AS km, o.pay_method, o.payment_confirmed, o.status, o.address_json, o.created_at, d.repartidor_id, d.repartidor, d.nota, d.asignado_at, d.salio_at, d.entregado_at,
                CASE WHEN o.status = 'COMPLETED' THEN 'entregado' ELSE COALESCE(d.estado, 'sin_asignar') END AS estado, u.celular AS telefono,
                (SELECT STRING_AGG(TRIM(TRAILING ',' FROM TRIM(TRAILING '0' FROM REPLACE(i.qty::numeric(10,2)::text, '.', ','))) || ' kg ' || i.title, ', ' ORDER BY i.id) FROM order_items_pg i WHERE i.order_id = o.id AND i.price > 0) AS productos
            FROM orders_pg o LEFT JOIN domicilios d ON d.order_id = o.id LEFT JOIN usuario u ON LOWER(u.correo_electronico) = LOWER(o.user_email)
            WHERE (" . DC_SQL_POR_REPARTIR . " OR (o.status = 'COMPLETED' AND o.delivery_method = 'domicilio' AND COALESCE(d.entregado_at, o.completado_at, o.created_at) >= CURRENT_DATE - 30)) AND (?::int IS NULL OR d.repartidor_id = ?::int)
            ORDER BY o.created_at", $jefe ? [null, null] : [$yo['id'], $yo['id']]);
        foreach ($l as &$x) { $x['direccion'] = json_decode((string)$x['address_json'], true) ?: null; unset($x['address_json']); }
        $cfg = dc_config($db);
        return ['domicilios' => $l, 'jefe' => $jefe, 'tienda' => ['lat' => (float)$cfg['envio_lat'], 'lng' => (float)$cfg['envio_lng']],
            'repartidores' => $jefe ? dc_filas($db, "SELECT u.id_usuario AS id, u.nombres_completos AS nombre, u.celular AS telefono FROM usuario u LEFT JOIN empleado_permisos p ON p.id_usuario = u.id_usuario WHERE u.rol = 'admin' OR (u.rol = 'empleado' AND p.activo AND jsonb_exists(p.permisos, 'domicilios')) ORDER BY u.rol = 'admin', 2") : []];
    },
], [
    'asignar' => function ($in) use ($db, $uno, $jefe) {
        if (!$jefe) throw new DcAviso('Solo quien maneja los pedidos puede asignar domicilios.');
        [$o] = $uno($in);
        $r = dc_filas($db, "SELECT u.id_usuario, u.nombres_completos FROM usuario u LEFT JOIN empleado_permisos p ON p.id_usuario = u.id_usuario WHERE u.id_usuario = ? AND (u.rol = 'admin' OR (u.rol = 'empleado' AND p.activo AND jsonb_exists(p.permisos, 'domicilios')))", [(int)($in['repartidor'] ?? 0)])[0] ?? null;
        if (!$r) throw new DcAviso('Elige quién lo lleva.');
        dc_hacer($db, "INSERT INTO domicilios (order_id, repartidor_id, repartidor) VALUES (?,?,?) ON CONFLICT (order_id) DO UPDATE SET repartidor_id = EXCLUDED.repartidor_id, repartidor = EXCLUDED.repartidor, estado = 'asignado', nota = NULL, asignado_at = CURRENT_TIMESTAMP, salio_at = NULL", [$o['id'], $r['id_usuario'], $r['nombres_completos']]);
        if ($o['status'] !== 'PROCESSING') { dc_cambiar_estado($db, (int)$o['id'], 'PROCESSING'); dc_avisar_estado($db, (int)$o['id'], 'PROCESSING'); }
    },
    'salir' => function ($in) use ($db, $uno) {
        [$o, $d] = $uno($in); if (!$d) throw new DcAviso('Primero elige quién lo lleva.');
        dc_hacer($db, "UPDATE domicilios SET estado = 'en_camino', salio_at = CURRENT_TIMESTAMP, nota = NULL WHERE order_id = ?", [$o['id']]);
    },
    'entregar' => function ($in) use ($db, $uno) {
        [$o, $d] = $uno($in); if (!$d) throw new DcAviso('Primero elige quién lo lleva.');
        dc_hacer($db, "UPDATE domicilios SET estado = 'entregado', entregado_at = CURRENT_TIMESTAMP, nota = ? WHERE order_id = ?", [dc_texto($in['nota'] ?? '', 255), $o['id']]);
        dc_cambiar_estado($db, (int)$o['id'], 'COMPLETED');
        ensure_sales_table($db); record_sale_for_order($db, (int)$o['id']); dc_avisar_estado($db, (int)$o['id'], 'COMPLETED');
    },
    'fallo' => function ($in) use ($db, $uno) {
        [$o, $d] = $uno($in); if (!$d) throw new DcAviso('Primero elige quién lo lleva.');
        $n = dc_texto($in['nota'] ?? '', 255); if (!$n) throw new DcAviso('Escribe qué pasó.');
        dc_hacer($db, "UPDATE domicilios SET estado = 'fallido', nota = ? WHERE order_id = ?", [$n, $o['id']]);
    },
]);
