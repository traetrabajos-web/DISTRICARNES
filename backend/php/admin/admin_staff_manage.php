<?php
// Empleados: a qué secciones entra cada uno. Solo lo usa el administrador (no está en DC_ACCESO).
require_once __DIR__ . '/../core/panel.php';
$db = $conexion;
dc_atender($db, [
    'list' => function () use ($db) {
        $e = dc_filas($db, "SELECT u.id_usuario AS id, u.nombres_completos AS nombre, u.correo_electronico AS correo, u.celular, u.created_at AS desde, p.cargo, COALESCE(p.permisos, '[]') AS permisos, COALESCE(p.activo, TRUE) AS activo,
            (SELECT COUNT(*) FROM orders_pg WHERE vendedor_id = u.id_usuario AND created_at >= CURRENT_DATE - 30) AS ventas,
            (SELECT COALESCE(SUM(total),0) FROM orders_pg WHERE vendedor_id = u.id_usuario AND created_at >= CURRENT_DATE - 30) AS vendido,
            (SELECT COUNT(*) FROM domicilios WHERE repartidor_id = u.id_usuario AND estado = 'entregado' AND entregado_at >= CURRENT_DATE - 30) AS entregas,
            (SELECT COUNT(*) FROM mermas WHERE usuario_id = u.id_usuario AND NOT anulada AND created_at >= CURRENT_DATE - 30) AS mermas,
            (SELECT COUNT(*) FROM caja_turnos WHERE usuario_id = u.id_usuario AND abierta_at >= CURRENT_DATE - 30) AS turnos
            FROM usuario u LEFT JOIN empleado_permisos p ON p.id_usuario = u.id_usuario WHERE u.rol = 'empleado' ORDER BY u.nombres_completos");
        foreach ($e as &$x) $x['permisos'] = array_values(array_intersect(DC_SECCIONES, json_decode($x['permisos'], true) ?: []));
        return ['empleados' => $e, 'personas' => dc_filas($db, "SELECT id_usuario AS id, nombres_completos AS nombre, correo_electronico AS correo FROM usuario WHERE rol NOT IN ('admin','empleado') ORDER BY 2")];
    },
], [
    // Sirve para uno nuevo (por id de usuario o por el correo recién creado) y para editar
    'guardar' => function ($in) use ($db) {
        $st = $db->prepare('SELECT id_usuario, rol FROM usuario WHERE id_usuario = ? OR LOWER(correo_electronico) = LOWER(?) ORDER BY id_usuario = ? DESC LIMIT 1');
        $id = (int)($in['id'] ?? 0); $st->execute([$id, $id ? '' : trim((string)($in['correo'] ?? '')), $id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) throw new DcAviso('No encontramos a esa persona.');
        if ($u['rol'] === 'admin') throw new DcAviso('Es administrador y ya entra a todo. Cámbiale el rol en Usuarios si solo debe ver algunas secciones.');
        $p = array_values(array_intersect(DC_SECCIONES, is_array($in['permisos'] ?? null) ? $in['permisos'] : []));
        if (!$p) throw new DcAviso('Elige al menos una sección.');
        dc_hacer($db, "UPDATE usuario SET rol = 'empleado' WHERE id_usuario = ?", [$u['id_usuario']]);
        dc_hacer($db, 'INSERT INTO empleado_permisos (id_usuario, cargo, permisos) VALUES (?, ?, ?::jsonb) ON CONFLICT (id_usuario) DO UPDATE SET cargo = EXCLUDED.cargo, permisos = EXCLUDED.permisos, updated_at = CURRENT_TIMESTAMP', [$u['id_usuario'], dc_texto($in['cargo'] ?? '', 60), json_encode($p)]);
        return ['id' => (int)$u['id_usuario']];
    },
    'activar' => function ($in) use ($db) {
        $si = !empty($in['activo']) ? 'true' : 'false';
        if (dc_hacer($db, "INSERT INTO empleado_permisos (id_usuario, activo) SELECT id_usuario, ?::boolean FROM usuario WHERE id_usuario = ? AND rol = 'empleado' ON CONFLICT (id_usuario) DO UPDATE SET activo = EXCLUDED.activo, updated_at = CURRENT_TIMESTAMP", [$si, (int)($in['id'] ?? 0)]) < 1) throw new DcAviso('No encontramos a ese empleado.');
    },
    'quitar' => function ($in) use ($db) {
        require_once __DIR__ . '/../core/roles.php';
        if (dc_hacer($db, "UPDATE usuario SET rol = ? WHERE id_usuario = ? AND rol = 'empleado'", [dc_rol_cliente($db), (int)($in['id'] ?? 0)]) < 1) throw new DcAviso('No encontramos a ese empleado.');
        dc_hacer($db, 'DELETE FROM empleado_permisos WHERE id_usuario = ?', [(int)$in['id']]);
    },
]);
