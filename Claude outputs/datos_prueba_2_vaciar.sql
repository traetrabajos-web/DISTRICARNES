-- =====================================================================
-- DISTRICARNES - QUITAR LOS DATOS DE PRUEBA
-- Supabase > SQL Editor > New query > pegar todo > Run
--
-- Borra solo las filas anotadas en "datos_prueba" y lo que el sistema haya
-- creado a partir de ellas (avisos, facturas). Tus productos, usuarios,
-- pedidos y configuración reales se quedan. No se puede deshacer, pero
-- puedes volver a llenar cuando quieras.
-- =====================================================================
DO $vaciar$
DECLARE r record;
BEGIN
    IF to_regclass('public.datos_prueba') IS NULL THEN
        RAISE EXCEPTION 'No hay datos de prueba para quitar';
    END IF;

    -- Lo que el sistema creó a partir de las filas de prueba
    DELETE FROM notificaciones_admin WHERE order_id IN (SELECT id FROM datos_prueba WHERE tabla = 'orders_pg')
        OR (type = 'user' AND ref_id IN (SELECT id::text FROM datos_prueba WHERE tabla = 'usuario'));
    DELETE FROM notificacion   WHERE id_usuario IN (SELECT id FROM datos_prueba WHERE tabla = 'usuario');
    DELETE FROM password_resets WHERE user_id   IN (SELECT id FROM datos_prueba WHERE tabla = 'usuario');
    DELETE FROM facturas       WHERE orden_id   IN (SELECT id FROM datos_prueba WHERE tabla = 'orders_pg');

    -- "sales" solo existe si alguna vez se completó un pedido desde el panel
    IF to_regclass('public.sales') IS NOT NULL THEN
        DELETE FROM sales WHERE order_id IN (SELECT id FROM datos_prueba WHERE tabla = 'orders_pg');
    END IF;

    -- Primero lo que depende de otras tablas
    FOR r IN SELECT * FROM (VALUES
        (1,'entrega','id_entrega'),(2,'detalle_venta','id_detalle'),(3,'venta_detalle','venta_detalle_id'),(4,'venta','id_venta'),
        (5,'factura_detalles','id_detalle'),(6,'facturas','id_factura'),(7,'order_items_pg','id'),(8,'orders_pg','id'),
        (9,'notificaciones_admin','id'),(10,'notificacion','id_notificacion'),(11,'resenas','id_resena'),(12,'user_settings','id_usuario'),
        (13,'user_addresses','id'),(14,'preferencia_cliente','id_preferencia'),(15,'cliente','id_cliente'),(16,'ofertas','id'),
        (17,'lotes','id_lote'),(18,'producto','id_producto'),(19,'contrato_proveedor','id_contrato'),(20,'proveedor','id_proveedor'),
        (21,'empresa','empresa_id'),(22,'paypal_webhook_events','id'),(23,'usuario','id_usuario')) t(orden, tabla, col) ORDER BY orden
    LOOP
        EXECUTE format('DELETE FROM %I WHERE %I IN (SELECT id FROM datos_prueba WHERE tabla = %L)', r.tabla, r.col, r.tabla);
        -- El siguiente registro real continúa la numeración que tenías
        IF pg_get_serial_sequence(r.tabla, r.col) IS NOT NULL THEN
            EXECUTE format('SELECT setval(pg_get_serial_sequence(%L, %L), COALESCE((SELECT MAX(%I) FROM %I), 0) + 1, false)', r.tabla, r.col, r.col, r.tabla);
        END IF;
    END LOOP;

    DROP TABLE datos_prueba;
END
$vaciar$;

SELECT 'Datos de prueba eliminados' AS resultado,
       (SELECT COUNT(*) FROM orders_pg) AS pedidos, (SELECT COUNT(*) FROM producto) AS productos, (SELECT COUNT(*) FROM usuario) AS usuarios;
