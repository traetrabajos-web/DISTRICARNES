<?php
// Mermas: lo que se daña, vence o se pierde al cortar. Descuenta del inventario y guarda cuánto costó.
require_once __DIR__ . '/../core/panel.php';
$db = $conexion;
const MOTIVOS = ['vencido', 'danado', 'corte', 'faltante', 'consumo', 'otro'];
dc_atender($db, [
    'list' => fn() => ['mermas' => dc_filas($db, 'SELECT id, id_producto, producto, cantidad, motivo, costo_unitario, nota, registrado_por, anulada, created_at FROM mermas WHERE created_at BETWEEN ? AND ? ORDER BY created_at DESC', dc_rango()),
        'productos' => dc_filas($db, "SELECT id_producto AS id, nombre, stock, precio_abastecimiento AS costo, (estado_vencido IS TRUE OR fecha_caducidad < CURRENT_DATE) AS vencido FROM producto ORDER BY nombre"),
        // Para decir qué porcentaje de lo vendido se perdió
        'vendido' => (float)dc_valor($db, "SELECT COALESCE(SUM(total),0) FROM orders_pg WHERE status <> 'CANCELLED' AND created_at BETWEEN ? AND ?", dc_rango())],
], [
    'registrar' => function ($in) use ($db) {
        $n = dc_entero($in['cantidad'] ?? '', 'Los kilos'); $m = (string)($in['motivo'] ?? '');
        if (!in_array($m, MOTIVOS, true)) throw new DcAviso('Elige el motivo.');
        $p = dc_filas($db, 'SELECT id_producto, nombre, stock, precio_abastecimiento FROM producto WHERE id_producto = ? FOR UPDATE', [(int)($in['producto'] ?? 0)])[0] ?? null;
        if (!$p) throw new DcAviso('Elige el producto.');
        if ((int)$p['stock'] < $n) throw new DcAviso('Solo hay ' . (int)$p['stock'] . ' kg de ' . $p['nombre'] . ' en el inventario.');
        dc_hacer($db, 'UPDATE producto SET stock = stock - ? WHERE id_producto = ?', [$n, $p['id_producto']]);
        $yo = dc_yo();
        dc_hacer($db, 'INSERT INTO mermas (id_producto, producto, cantidad, motivo, costo_unitario, nota, registrado_por, usuario_id) VALUES (?,?,?,?,?,?,?,?)', [$p['id_producto'], $p['nombre'], $n, $m, $p['precio_abastecimiento'] ?? 0, dc_texto($in['nota'] ?? '', 255), $yo['nombre'], $yo['id']]);
    },
    'anular' => function ($in) use ($db) {
        $m = dc_filas($db, 'UPDATE mermas SET anulada = TRUE WHERE id = ? AND NOT anulada RETURNING id_producto, cantidad', [(int)($in['id'] ?? 0)])[0] ?? null;
        if (!$m) throw new DcAviso('Esa merma ya estaba anulada.');
        dc_hacer($db, 'UPDATE producto SET stock = stock + ? WHERE id_producto = ?', [$m['cantidad'], $m['id_producto']]);
    },
]);
