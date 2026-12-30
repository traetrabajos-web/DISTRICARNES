<?php
// Clientes: cuánto y cada cuánto compran. Reúne las cuentas y las compras hechas con un correo.
require_once __DIR__ . '/../core/panel.php';
$db = $conexion;
dc_atender($db, [
    'list' => function () use ($db) {
        $c = dc_filas($db, "WITH v AS (
                SELECT LOWER(TRIM(user_email)) AS correo, MAX(user_name) AS nombre, COUNT(*) AS pedidos, SUM(total) AS total, MIN(created_at) AS primera, MAX(created_at) AS ultima,
                       COUNT(*) FILTER (WHERE created_at >= CURRENT_DATE - 90) AS recientes
                FROM orders_pg WHERE status <> 'CANCELLED' AND COALESCE(TRIM(user_email),'') <> '' GROUP BY 1),
            u AS (SELECT LOWER(TRIM(correo_electronico)) AS correo, nombres_completos, celular, direccion, created_at, rol FROM usuario)
            SELECT COALESCE(u.correo, v.correo) AS correo, COALESCE(u.nombres_completos, v.nombre) AS nombre, u.celular, u.direccion, u.created_at AS desde, u.correo IS NOT NULL AS cuenta,
                   COALESCE(v.pedidos,0) AS pedidos, COALESCE(v.total,0) AS total, COALESCE(v.recientes,0) AS recientes, v.primera, v.ultima, n.nota
            FROM u FULL JOIN v ON v.correo = u.correo LEFT JOIN cliente_notas n ON n.correo = COALESCE(u.correo, v.correo)
            WHERE u.rol IS NULL OR u.rol NOT IN ('admin','empleado')");
        $dias = fn($f) => $f ? (time() - strtotime($f)) / 86400 : null;
        foreach ($c as &$x) {
            foreach (['pedidos', 'recientes'] as $k) $x[$k] = (int)$x[$k];
            $x['total'] = (float)$x['total'];
            $x['grupo'] = !$x['pedidos'] ? 'sin' : ($dias($x['ultima']) > 45 ? 'recuperar' : ($x['recientes'] >= 3 ? 'frecuente' : ($dias($x['primera']) <= 30 ? 'nuevo' : 'ocasional')));
        }
        return ['clientes' => $c];
    },
    'ver' => function ($in) use ($db) {
        $m = strtolower(trim((string)($in['correo'] ?? '')));
        return [
            'favoritos' => dc_filas($db, "SELECT i.title AS producto, SUM(i.qty) AS kilos, COUNT(DISTINCT o.id) AS veces FROM orders_pg o JOIN order_items_pg i ON i.order_id = o.id WHERE LOWER(TRIM(o.user_email)) = ? AND o.status <> 'CANCELLED' AND i.price > 0 GROUP BY 1 ORDER BY 3 DESC, 2 DESC LIMIT 5", [$m]),
            'pedidos' => dc_filas($db, "SELECT id, status, total, created_at FROM orders_pg WHERE LOWER(TRIM(user_email)) = ? ORDER BY created_at DESC LIMIT 6", [$m]),
        ];
    },
], [
    'nota' => function ($in) use ($db) {
        $m = strtolower(trim((string)($in['correo'] ?? ''))); $t = dc_texto($in['nota'] ?? '', 1000);
        if ($m === '' || strlen($m) > 255) throw new DcAviso('Falta el cliente.');
        if ($t === null) dc_hacer($db, 'DELETE FROM cliente_notas WHERE correo = ?', [$m]);
        else dc_hacer($db, 'INSERT INTO cliente_notas (correo, nota) VALUES (?, ?) ON CONFLICT (correo) DO UPDATE SET nota = EXCLUDED.nota, updated_at = CURRENT_TIMESTAMP', [$m, $t]);
    },
]);
