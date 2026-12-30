<?php
// Compras: lo que llega de cada proveedor entra al inventario, y se sabe cuánto se debe.
require_once __DIR__ . '/../core/panel.php';
require_once __DIR__ . '/../core/producto_lotes.php';
$db = $conexion; $yo = dc_yo();
$pagar = function (int $compra, float $monto, $medio) use ($db, $yo) {
    $medio = $medio === 'transferencia' ? 'transferencia' : 'efectivo';
    dc_hacer($db, 'INSERT INTO compra_pagos (compra_id, turno_id, monto, medio, registrado_por) VALUES (?,?,?,?,?)', [$compra, $medio === 'efectivo' ? dc_caja_abierta($db, true) : null, $monto, $medio, $yo['nombre']]);
};
const PAGADO = '(SELECT COALESCE(SUM(monto),0) FROM compra_pagos WHERE compra_id = c.id)';
dc_atender($db, [
    'list' => fn() => [
        // Las del período y todas las que se deben, aunque sean viejas
        'compras' => dc_filas($db, 'SELECT c.*, ' . PAGADO . " AS pagado, (SELECT STRING_AGG(producto, ', ' ORDER BY id) FROM compra_items WHERE compra_id = c.id) AS productos, (SELECT SUM(cantidad) FROM compra_items WHERE compra_id = c.id) AS kilos FROM compras c WHERE c.created_at BETWEEN ? AND ? OR (NOT c.anulada AND c.total > " . PAGADO . ') ORDER BY c.created_at DESC', dc_rango()),
        'proveedores' => dc_filas($db, 'SELECT p.id_proveedor AS id, p.nombre, p.contacto, p.telefono, p.correo, p.direccion, (SELECT COUNT(*) FROM compras c WHERE c.id_proveedor = p.id_proveedor AND NOT anulada) AS compras, (SELECT COALESCE(SUM(c.total - ' . PAGADO . '),0) FROM compras c WHERE c.id_proveedor = p.id_proveedor AND NOT anulada) AS debe, (SELECT COUNT(*) FROM producto x WHERE x.id_proveedor = p.id_proveedor) AS productos FROM proveedor p ORDER BY p.nombre'),
        'productos' => dc_filas($db, 'SELECT id_producto AS id, nombre, stock, stock_minimo AS minimo, precio_abastecimiento AS costo, precio_venta AS venta, id_proveedor AS proveedor FROM producto ORDER BY nombre'),
        'caja_abierta' => (bool)dc_valor($db, 'SELECT 1 FROM caja_turnos WHERE cerrada_at IS NULL'),
    ],
    'ver' => fn($in) => ['items' => dc_filas($db, 'SELECT * FROM compra_items WHERE compra_id = ? ORDER BY id', [(int)($in['id'] ?? 0)]), 'pagos' => dc_filas($db, 'SELECT * FROM compra_pagos WHERE compra_id = ? ORDER BY created_at', [(int)($in['id'] ?? 0)])],
], [
    'registrar' => function ($in) use ($db, $yo, $pagar) {
        $pv = dc_filas($db, 'SELECT id_proveedor, nombre FROM proveedor WHERE id_proveedor = ?', [(int)($in['proveedor'] ?? 0)])[0] ?? null;
        if (!$pv) throw new DcAviso('Elige el proveedor.');
        $items = is_array($in['items'] ?? null) ? $in['items'] : [];
        if (!$items || count($items) > 100) throw new DcAviso('Agrega al menos un producto.');
        producto_lotes_asegurar_esquema($db);
        $id = (int)dc_valor($db, 'INSERT INTO compras (id_proveedor, proveedor, factura, pagar_antes, nota, registrado_por, usuario_id) VALUES (?,?,?,?,?,?,?) RETURNING id', [$pv['id_proveedor'], $pv['nombre'], dc_texto($in['factura'] ?? '', 60), dc_fecha($in['pagar_antes'] ?? ''), dc_texto($in['nota'] ?? '', 255), $yo['nombre'], $yo['id']]);
        $total = 0.0;
        foreach ($items as $it) {
            $p = dc_filas($db, 'SELECT id_producto, nombre, fecha_caducidad FROM producto WHERE id_producto = ? FOR UPDATE', [(int)($it['producto'] ?? 0)])[0] ?? null;
            if (!$p) throw new DcAviso('Elige el producto en cada renglón.');
            $n = dc_entero($it['cantidad'] ?? '', 'Los kilos de ' . $p['nombre']); $c = dc_dinero($it['costo'] ?? '', 'el costo de ' . $p['nombre']); $v = dc_fecha($it['vence'] ?? '');
            if ($v && $v < date('Y-m-d')) throw new DcAviso($p['nombre'] . ': la fecha de vencimiento ya pasó.');
            // Sin fecha se usa la del producto; si tampoco tiene, no se crea lote para no marcarlo vencido
            $lote = null; $f = $v ?: $p['fecha_caducidad'];
            if ($f) $lote = dc_valor($db, "INSERT INTO lotes (id_producto, numero_lote, fecha_caducidad, precio_compra_lote, cantidad, descripcion, estado_vencido) VALUES (?,?,?,?,?,?,FALSE) RETURNING id_lote", [$p['id_producto'], 'C' . $id . '-' . $p['id_producto'], $f, $c, $n, 'Compra #' . $id . ', ' . $pv['nombre']]);
            dc_hacer($db, 'INSERT INTO compra_items (compra_id, id_producto, id_lote, producto, cantidad, costo, vence) VALUES (?,?,?,?,?,?,?)', [$id, $p['id_producto'], $lote, $p['nombre'], $n, $c, $v]);
            dc_hacer($db, 'UPDATE producto SET stock = stock + ?, precio_abastecimiento = ? WHERE id_producto = ?', [$n, $c, $p['id_producto']]);
            if ($v) dc_hacer($db, 'UPDATE producto SET fecha_caducidad = ?, estado_vencido = FALSE WHERE id_producto = ?', [$v, $p['id_producto']]);
            $total += round($n * $c, 2);
        }
        dc_hacer($db, 'UPDATE compras SET total = ? WHERE id = ?', [$total, $id]);
        $ab = ($in['pagado'] ?? '') === '' ? 0.0 : dc_dinero($in['pagado'], 'lo que pagaste', true);
        if ($ab > $total) throw new DcAviso('No puedes pagar más que el total de la compra.');
        if ($ab > 0) $pagar($id, $ab, $in['medio'] ?? '');
        return ['id' => $id, 'total' => $total];
    },
    'pagar' => function ($in) use ($db, $pagar) {
        $c = dc_filas($db, 'SELECT id, total, anulada FROM compras WHERE id = ? FOR UPDATE', [(int)($in['id'] ?? 0)])[0] ?? null;
        if (!$c || in_array($c['anulada'], [true, 't'], true)) throw new DcAviso('Esa compra no existe o está anulada.');
        $m = dc_dinero($in['monto'] ?? '', 'el pago'); $debe = (float)$c['total'] - (float)dc_valor($db, 'SELECT COALESCE(SUM(monto),0) FROM compra_pagos WHERE compra_id = ?', [$c['id']]);
        if ($m > $debe + 0.001) throw new DcAviso('Solo se deben $' . number_format($debe, 0, ',', '.') . '.');
        $pagar((int)$c['id'], $m, $in['medio'] ?? '');
    },
    'anular' => function ($in) use ($db) {
        $id = (int)($in['id'] ?? 0);
        if (dc_hacer($db, 'UPDATE compras SET anulada = TRUE WHERE id = ? AND NOT anulada', [$id]) < 1) throw new DcAviso('Esa compra ya estaba anulada.');
        if (dc_valor($db, "SELECT 1 FROM compra_pagos p JOIN caja_turnos t ON t.id = p.turno_id WHERE p.compra_id = ? AND t.cerrada_at IS NOT NULL LIMIT 1", [$id])) throw new DcAviso('Se pagó con efectivo de una caja que ya cerraste. No se puede anular.');
        foreach (dc_filas($db, 'SELECT * FROM compra_items WHERE compra_id = ?', [$id]) as $i) {
            if (!$i['id_producto']) continue;
            if (dc_hacer($db, 'UPDATE producto SET stock = stock - ? WHERE id_producto = ? AND stock >= ?', [$i['cantidad'], $i['id_producto'], $i['cantidad']]) < 1) throw new DcAviso('Ya se vendió parte de ' . $i['producto'] . '. No se puede anular la compra.');
            if ($i['id_lote']) dc_hacer($db, 'DELETE FROM lotes WHERE id_lote = ?', [$i['id_lote']]);
        }
    },
    'proveedor' => function ($in) use ($db) {
        $n = dc_texto($in['nombre'] ?? '', 100); if (!$n) throw new DcAviso('Escribe el nombre del proveedor.');
        $co = dc_texto($in['correo'] ?? '', 100); if ($co && !filter_var($co, FILTER_VALIDATE_EMAIL)) throw new DcAviso('El correo no es válido.');
        $v = [$n, dc_texto($in['contacto'] ?? '', 100), dc_texto($in['telefono'] ?? '', 20), $co, dc_texto($in['direccion'] ?? '', 255)]; $id = (int)($in['id'] ?? 0);
        if (dc_valor($db, 'SELECT 1 FROM proveedor WHERE LOWER(TRIM(nombre)) = LOWER(?) AND id_proveedor <> ? LIMIT 1', [$n, $id])) throw new DcAviso('Ya tienes un proveedor con ese nombre.');
        if ($id) { if (dc_hacer($db, 'UPDATE proveedor SET nombre = ?, contacto = ?, telefono = ?, correo = ?, direccion = ? WHERE id_proveedor = ?', [...$v, $id]) < 1) throw new DcAviso('Ese proveedor ya no existe.'); }
        else $id = (int)dc_valor($db, 'INSERT INTO proveedor (nombre, contacto, telefono, correo, direccion) VALUES (?,?,?,?,?) RETURNING id_proveedor', $v);
        return ['id' => $id];
    },
    'borrar_proveedor' => function ($in) use ($db) {
        $id = (int)($in['id'] ?? 0);
        if (dc_valor($db, 'SELECT 1 FROM producto WHERE id_proveedor = ? LIMIT 1', [$id])) throw new DcAviso('Tiene productos a su nombre. Cámbiales el proveedor en Productos primero.');
        if (dc_valor($db, 'SELECT 1 FROM compras WHERE id_proveedor = ? LIMIT 1', [$id])) throw new DcAviso('Tiene compras registradas y se conserva para tus cuentas.');
        dc_hacer($db, 'DELETE FROM contrato_proveedor WHERE id_proveedor = ?', [$id]);
        if (dc_hacer($db, 'DELETE FROM proveedor WHERE id_proveedor = ?', [$id]) < 1) throw new DcAviso('Ese proveedor ya no existe.');
    },
]);
