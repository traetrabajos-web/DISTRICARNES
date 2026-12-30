<?php
// Reseñas: aprobar, ocultar, responder y eliminar.
require_once __DIR__ . '/../core/panel.php';
$db = $conexion;
$una = function ($in) use ($db) { if (dc_hacer($db, 'SELECT 1 FROM resenas WHERE id_resena = ? FOR UPDATE', [(int)($in['id'] ?? 0)]) < 1) throw new DcAviso('Esa reseña ya no existe.'); return (int)$in['id']; };
dc_atender($db, [
    'list' => fn() => ['resenas' => dc_filas($db, "SELECT r.id_resena AS id, r.id_producto, p.nombre AS producto, COALESCE(NULLIF(p.imagen_producto,''), p.imagen) AS imagen, u.nombres_completos AS cliente, u.correo_electronico AS correo, r.calificacion, r.titulo, r.comentario, r.respuesta, r.created_at,
        CASE WHEN r.estado THEN 'publicada' WHEN r.revisada THEN 'oculta' ELSE 'pendiente' END AS situacion,
        EXISTS (SELECT 1 FROM orders_pg o JOIN order_items_pg i ON i.order_id = o.id WHERE LOWER(o.user_email) = LOWER(u.correo_electronico) AND o.status = 'COMPLETED' AND (i.producto_id = r.id_producto OR LOWER(i.title) = LOWER(p.nombre))) AS compro
        FROM resenas r LEFT JOIN producto p ON p.id_producto = r.id_producto LEFT JOIN usuario u ON u.id_usuario = r.id_usuario ORDER BY r.created_at DESC")],
], [
    'publicar' => function ($in) use ($db, $una) { dc_hacer($db, 'UPDATE resenas SET estado = TRUE, revisada = TRUE, updated_at = CURRENT_TIMESTAMP WHERE id_resena = ?', [$una($in)]); },
    'ocultar' => function ($in) use ($db, $una) { dc_hacer($db, 'UPDATE resenas SET estado = FALSE, revisada = TRUE, updated_at = CURRENT_TIMESTAMP WHERE id_resena = ?', [$una($in)]); },
    'responder' => function ($in) use ($db, $una) {
        $t = dc_texto($in['respuesta'] ?? '', 1000);
        dc_hacer($db, 'UPDATE resenas SET respuesta = ?, respuesta_at = CASE WHEN ?::text IS NULL THEN NULL ELSE CURRENT_TIMESTAMP END WHERE id_resena = ?', [$t, $t, $una($in)]);
    },
    'eliminar' => function ($in) use ($db, $una) { dc_hacer($db, 'DELETE FROM resenas WHERE id_resena = ?', [$una($in)]); },
]);
