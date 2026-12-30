<?php
// Caja: abrir con una base, anotar gastos y retiros, y cerrar comparando lo contado con lo esperado.
// Ganancias: ventas menos costo de lo vendido, gastos y mermas. Solo para quien puede ver Reportes.
require_once __DIR__ . '/../core/panel.php';
$db = $conexion;
const CATEGORIAS = ['Nómina', 'Arriendo', 'Servicios', 'Transporte', 'Empaques', 'Insumos', 'Mantenimiento', 'Impuestos', 'Publicidad', 'Otros'];

/** Movimiento del turno: ventas por medio de pago, entradas, salidas y efectivo que debería haber. */
$resumen = function (array $t) use ($db): array {
    $hasta = $t['cerrada_at'] ?? dc_valor($db, 'SELECT LOCALTIMESTAMP');
    $r = ['efectivo' => 0.0, 'otros' => [], 'ventas' => 0, 'gasto' => 0.0, 'entrada' => 0.0, 'retiro' => 0.0];
    foreach (dc_filas($db, "SELECT LOWER(COALESCE(NULLIF(pay_method,''),'otro')) AS medio, COUNT(*) AS n, SUM(total) AS total FROM orders_pg WHERE status = 'COMPLETED' AND COALESCE(completado_at, created_at) >= ? AND COALESCE(completado_at, created_at) <= ? GROUP BY 1", [$t['abierta_at'], $hasta]) as $v) {
        $r['ventas'] += (int)$v['n'];
        if (in_array($v['medio'], ['efectivo', 'cash'], true)) $r['efectivo'] += (float)$v['total']; else $r['otros'][$v['medio']] = (float)$v['total'];
    }
    foreach (dc_filas($db, "SELECT tipo, SUM(monto) AS m FROM caja_movimientos WHERE turno_id = ? AND NOT anulado AND medio = 'efectivo' GROUP BY 1", [$t['id']]) as $m) $r[$m['tipo']] = (float)$m['m'];
    $r['compras'] = (float)dc_valor($db, "SELECT COALESCE(SUM(p.monto),0) FROM compra_pagos p JOIN compras c ON c.id = p.compra_id WHERE p.turno_id = ? AND p.medio = 'efectivo' AND NOT c.anulada", [$t['id']]);
    $r['esperado'] = round((float)$t['base'] + $r['efectivo'] + $r['entrada'] - $r['gasto'] - $r['retiro'] - $r['compras'], 2);
    return $r;
};
$ganancias = function (array $rg) use ($db): array {
    $v = dc_filas($db, "SELECT COUNT(*) AS pedidos, COALESCE(SUM(total),0) AS ventas, COALESCE(SUM(envio),0) AS envio FROM orders_pg WHERE status <> 'CANCELLED' AND created_at BETWEEN ? AND ?", $rg)[0];
    // Un 2x1 entrega más kilos de los que cobra: por eso se mira también lo descontado del inventario
    $c = dc_filas($db, "SELECT COALESCE(SUM(k.kilos * k.costo),0) AS costo, COALESCE(SUM(CASE WHEN k.costo IS NULL THEN k.venta END),0) AS sin_costo FROM (
        SELECT CASE WHEN i.descontado > CEIL(i.qty) THEN i.descontado ELSE i.qty END AS kilos, i.price * i.qty AS venta,
               NULLIF(COALESCE(i.costo, (SELECT p.precio_abastecimiento FROM producto p WHERE p.id_producto = i.producto_id OR (i.producto_id IS NULL AND LOWER(p.nombre) = LOWER(i.title)) ORDER BY p.id_producto LIMIT 1)), 0) AS costo
        FROM order_items_pg i JOIN orders_pg o ON o.id = i.order_id WHERE o.status <> 'CANCELLED' AND i.price > 0 AND o.created_at BETWEEN ? AND ?) k", $rg)[0];
    $g = dc_filas($db, "SELECT COALESCE(categoria,'Otros') AS categoria, SUM(monto) AS monto FROM caja_movimientos WHERE tipo = 'gasto' AND NOT anulado AND created_at BETWEEN ? AND ? GROUP BY 1 ORDER BY 2 DESC", $rg);
    $m = (float)dc_valor($db, 'SELECT COALESCE(SUM(cantidad * costo_unitario),0) FROM mermas WHERE NOT anulada AND created_at BETWEEN ? AND ?', $rg);
    $gastos = array_sum(array_column($g, 'monto'));
    return ['pedidos' => (int)$v['pedidos'], 'ventas' => (float)$v['ventas'], 'envio' => (float)$v['envio'], 'costo' => (float)$c['costo'], 'sin_costo' => (float)$c['sin_costo'], 'gastos' => (float)$gastos, 'por_categoria' => $g, 'mermas' => $m,
        'neta' => round((float)$v['ventas'] - (float)$c['costo'] - $gastos - $m, 2)];
};

dc_atender($db, [
    'list' => function () use ($db, $resumen) {
        $t = dc_filas($db, 'SELECT * FROM caja_turnos WHERE cerrada_at IS NULL')[0] ?? null;
        return ['turno' => $t ? $t + ['resumen' => $resumen($t)] : null, 'categorias' => CATEGORIAS, 've_ganancias' => dc_puede($db, 'reportes'),
            'ultimo_contado' => (float)dc_valor($db, 'SELECT contado FROM caja_turnos WHERE cerrada_at IS NOT NULL ORDER BY cerrada_at DESC LIMIT 1'),
            'movimientos' => dc_filas($db, "SELECT m.*, t.cerrada_at IS NOT NULL AS turno_cerrado FROM caja_movimientos m LEFT JOIN caja_turnos t ON t.id = m.turno_id WHERE m.created_at BETWEEN ? AND ? ORDER BY m.created_at DESC", dc_rango()),
            'cierres' => dc_filas($db, 'SELECT * FROM caja_turnos WHERE cerrada_at BETWEEN ? AND ? ORDER BY cerrada_at DESC', dc_rango())];
    },
    'cierre' => function ($in) use ($db, $resumen) {
        $t = dc_filas($db, 'SELECT * FROM caja_turnos WHERE id = ?', [(int)($in['id'] ?? 0)])[0] ?? null;
        if (!$t) throw new DcAviso('No encontramos ese cierre.');
        return ['turno' => $t + ['resumen' => $resumen($t)], 'movimientos' => dc_filas($db, 'SELECT * FROM caja_movimientos WHERE turno_id = ? AND NOT anulado ORDER BY created_at', [$t['id']])];
    },
    'ganancias' => function () use ($db, $ganancias) {
        if (!dc_puede($db, 'reportes')) throw new DcAviso('Solo quien puede ver Reportes consulta las ganancias.');
        [$a, $b] = dc_rango(); $dias = (int)round((strtotime(substr($b, 0, 10)) - strtotime(substr($a, 0, 10))) / 86400) + 1;
        $antes = [date('Y-m-d', strtotime(substr($a, 0, 10) . " -$dias days")) . ' 00:00:00', date('Y-m-d', strtotime(substr($a, 0, 10) . ' -1 day')) . ' 23:59:59'];
        return ['ahora' => $ganancias([$a, $b]), 'antes' => $ganancias($antes), 'dias' => $dias];
    },
], [
    'abrir' => function ($in) use ($db) {
        if (dc_caja_abierta($db)) throw new DcAviso('La caja ya está abierta.');
        $yo = dc_yo();
        dc_hacer($db, 'INSERT INTO caja_turnos (abierta_por, usuario_id, base) VALUES (?, ?, ?)', [$yo['nombre'], $yo['id'], dc_dinero($in['base'] ?? '', 'la base', true)]);
    },
    'cerrar' => function ($in) use ($db, $resumen) {
        $id = dc_caja_abierta($db);
        if (!$id) throw new DcAviso('La caja ya estaba cerrada.');
        $contado = dc_dinero($in['contado'] ?? '', 'el efectivo contado', true);
        dc_hacer($db, 'UPDATE caja_turnos SET cerrada_at = CURRENT_TIMESTAMP, cerrada_por = ?, contado = ?, nota = ? WHERE id = ?', [dc_yo()['nombre'], $contado, dc_texto($in['nota'] ?? '', 255), $id]);
        $t = dc_filas($db, 'SELECT * FROM caja_turnos WHERE id = ?', [$id])[0]; $r = $resumen($t);
        dc_hacer($db, 'UPDATE caja_turnos SET esperado = ? WHERE id = ?', [$r['esperado'], $id]);
        return ['esperado' => $r['esperado'], 'diferencia' => round($contado - $r['esperado'], 2)];
    },
    'anotar' => function ($in) use ($db) {
        $tipo = (string)($in['tipo'] ?? ''); $medio = ($in['medio'] ?? '') === 'transferencia' && $tipo === 'gasto' ? 'transferencia' : 'efectivo';
        if (!in_array($tipo, ['gasto', 'entrada', 'retiro'], true)) throw new DcAviso('Elige qué vas a anotar.');
        $cat = $tipo === 'gasto' ? (string)($in['categoria'] ?? '') : null;
        if ($tipo === 'gasto' && !in_array($cat, CATEGORIAS, true)) throw new DcAviso('Elige la categoría del gasto.');
        $con = dc_texto($in['concepto'] ?? '', 255); if (!$con) throw new DcAviso('Escribe en qué fue.');
        $yo = dc_yo();
        dc_hacer($db, 'INSERT INTO caja_movimientos (turno_id, tipo, categoria, concepto, monto, medio, registrado_por, usuario_id) VALUES (?,?,?,?,?,?,?,?)', [$medio === 'efectivo' ? dc_caja_abierta($db, true) : null, $tipo, $cat, $con, dc_dinero($in['monto'] ?? '', 'el monto'), $medio, $yo['nombre'], $yo['id']]);
    },
    'anular' => function ($in) use ($db) {
        dc_caja_abierta($db);
        if (dc_hacer($db, 'UPDATE caja_movimientos m SET anulado = TRUE WHERE id = ? AND NOT anulado AND NOT EXISTS (SELECT 1 FROM caja_turnos t WHERE t.id = m.turno_id AND t.cerrada_at IS NOT NULL)', [(int)($in['id'] ?? 0)]) < 1) throw new DcAviso('No se puede anular: ya estaba anulado o su caja ya se cerró.');
    },
]);
