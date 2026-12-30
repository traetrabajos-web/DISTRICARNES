-- =====================================================================
-- DISTRICARNES - LLENAR LA BASE CON DATOS DE PRUEBA
-- Supabase > SQL Editor > New query > pegar todo > Run
--
-- * No cambia ni borra nada de lo que ya existe (tampoco el stock).
-- * Cada fila que agrega queda anotada en la tabla "datos_prueba".
--   Para quitarlas ejecuta datos_prueba_2_vaciar.sql, que borra solo esas.
-- * Si algo falla, no se guarda nada.
-- * Los clientes son inventados: nadie puede entrar con esas cuentas y sus
--   correos y telefonos no existen.
-- =====================================================================
CREATE TABLE IF NOT EXISTS public.datos_prueba (
    tabla text NOT NULL,
    id    integer NOT NULL,
    PRIMARY KEY (tabla, id)
);
ALTER TABLE public.datos_prueba ENABLE ROW LEVEL SECURITY;

DO $llenar$
DECLARE
    ahora     timestamp := date_trunc('second', now() AT TIME ZONE 'America/Bogota');
    nombres   text[] := ARRAY['Marta Pérez','Luis Fernando Gómez','Restaurante El Fogón','Carolina Díaz','Jorge Ortiz','Sandra Milena Torres','Andrés Castro','Asadero La Brasa','Yuliana Herrera','Pedro Cabarcas','Comidas Doña Rosa','Diana Marcela Ruiz','Ricardo Julio','Hotel Brisas del Mar','Katherine Polo','Óscar Benítez','Tienda La Esquina','Paola Arrieta','Miguel Ángel Batista','Luz Dary Salcedo'];
    barrios   text[] := ARRAY['Manga','Crespo','Bocagrande','La Española','El Bosque','Los Alpes','Pie de la Popa','Torices','Los Caracoles','Blas de Lezo'];
    lats      numeric[] := ARRAY[10.4113,10.4458,10.4003,10.4010,10.3936,10.3925,10.4200,10.4345,10.3895,10.3850];
    lngs      numeric[] := ARRAY[-75.5360,-75.5180,-75.5560,-75.4900,-75.5230,-75.4800,-75.5330,-75.5350,-75.4960,-75.4860];
    avisos    text[];
    n_cli     int := array_length(nombres, 1);
    us        int[] := '{}';   -- usuarios de prueba
    cl        int[] := '{}';   -- la misma persona en la tabla cliente
    v_admin   int;
    v_id int; v_ped int; v_fac int; v_ven int; v_prov int; v_agot int; v_venc int;
    i int; k int; c int; b int; d int; n int; dias int; n_dia int;
    f timestamp; est text; pago text; entrega text; km numeric; kilos numeric; envio numeric; subt numeric; q numeric;
    correo text; codigo text; dir text; pagado boolean;
    p record; r record;
BEGIN
    IF EXISTS (SELECT 1 FROM datos_prueba) THEN
        RAISE EXCEPTION 'Los datos de prueba ya están cargados. Ejecuta primero datos_prueba_2_vaciar.sql';
    END IF;
    SELECT id_usuario INTO v_admin FROM usuario WHERE rol = 'admin' ORDER BY id_usuario LIMIT 1;
    IF v_admin IS NULL THEN RAISE EXCEPTION 'No hay un usuario administrador en la tabla usuario'; END IF;
    PERFORM setseed(0.42);   -- siempre salen los mismos datos

    -- Los contadores deben ir por delante de los datos que ya hay
    FOR r IN SELECT * FROM (VALUES ('usuario','id_usuario'),('cliente','id_cliente'),('proveedor','id_proveedor'),('contrato_proveedor','id_contrato'),('producto','id_producto'),('lotes','id_lote'),('ofertas','id'),('orders_pg','id'),('order_items_pg','id'),('facturas','id_factura'),('factura_detalles','id_detalle'),('venta','id_venta'),('detalle_venta','id_detalle'),('venta_detalle','venta_detalle_id'),('entrega','id_entrega'),('notificaciones_admin','id'),('notificacion','id_notificacion'),('preferencia_cliente','id_preferencia'),('user_addresses','id'),('resenas','id_resena'),('empresa','empresa_id'),('paypal_webhook_events','id')) t(tabla, col) LOOP
        EXECUTE format('SELECT setval(pg_get_serial_sequence(%L, %L), COALESCE((SELECT MAX(%I) FROM %I), 0) + 1, false)', r.tabla, r.col, r.col, r.tabla);
    END LOOP;

    -- ---------------------------------------------------------- Clientes
    FOR i IN 1..n_cli LOOP
        correo := 'cliente' || lpad(i::text, 2, '0') || '@prueba.example';
        b := 1 + (i % 10);
        dir := 'Calle ' || (20 + i) || ' # ' || (5 + i) || '-' || (10 + i * 3) || ', barrio ' || barrios[b];
        f := ahora - make_interval(days => 175 - i * 8, mins => i * 17);
        INSERT INTO usuario (nombres_completos, cedula, direccion, celular, correo_electronico, contrasena, rol, created_at, updated_at, usuario_usuario, email_verified)
        VALUES (nombres[i], 'PRUEBA-' || lpad(i::text, 2, '0'), dir, lpad(i::text, 10, '0'), correo, '*sin acceso*' || md5(random()::text || clock_timestamp()::text), 'trabajo', f, f, 'prueba' || lpad(i::text, 2, '0'), true)
        RETURNING id_usuario INTO v_id;
        us := us || v_id; INSERT INTO datos_prueba VALUES ('usuario', v_id);

        INSERT INTO cliente (nombre, apellido, correo, telefono, direccion, cliente_nombre, cliente_apellido, cliente_provincia, cliente_ciudad, cliente_direccion, cliente_telefono, cliente_email)
        VALUES (split_part(nombres[i], ' ', 1), substr(nombres[i], strpos(nombres[i], ' ') + 1), correo, lpad(i::text, 10, '0'), dir, split_part(nombres[i], ' ', 1), substr(nombres[i], strpos(nombres[i], ' ') + 1), 'Bolívar', 'Cartagena', dir, lpad(i::text, 10, '0'), correo)
        RETURNING id_cliente INTO v_id;
        cl := cl || v_id; INSERT INTO datos_prueba VALUES ('cliente', v_id);

        INSERT INTO preferencia_cliente (id_cliente, categoria, valor)
        VALUES (v_id, 'corte favorito', (ARRAY['Res','Cerdo','Pollo','Vísceras'])[1 + i % 4]) RETURNING id_preferencia INTO v_id;
        INSERT INTO datos_prueba VALUES ('preferencia_cliente', v_id);

        INSERT INTO user_addresses (user_email, street, city, dept, notes, lat, lng, is_default, created_at)
        VALUES (correo, dir, 'Cartagena', 'Bolívar', 'Dirección de prueba', lats[b], lngs[b], true, f) RETURNING id INTO v_id;
        INSERT INTO datos_prueba VALUES ('user_addresses', v_id);

        INSERT INTO user_settings (id_usuario, email_notifs, remember_favs, show_iva, updated_at) VALUES (us[i], false, i % 2 = 0, false, f);
        INSERT INTO datos_prueba VALUES ('user_settings', us[i]);
    END LOOP;

    INSERT INTO usuario (nombres_completos, cedula, celular, correo_electronico, contrasena, rol, created_at, updated_at, usuario_usuario, email_verified)
    VALUES ('Empleado de prueba', 'PRUEBA-90', '0000000090', 'empleado@prueba.example', '*sin acceso*' || md5(random()::text || clock_timestamp()::text), 'empleado', ahora - interval '100 days', ahora, 'prueba90', true)
    RETURNING id_usuario INTO v_id;
    INSERT INTO datos_prueba VALUES ('usuario', v_id);

    -- ------------------------------------------- Proveedores y contratos
    FOR i IN 1..4 LOOP
        INSERT INTO proveedor (nombre, contacto, telefono, correo, direccion)
        VALUES ((ARRAY['Frigorífico del Norte','Ganadería San Jorge','Avícola La Granja','Porcinos del Caribe'])[i] || ' (prueba)', 'Contacto ' || i, lpad((50 + i)::text, 10, '0'), 'proveedor' || i || '@prueba.example', 'Zona industrial de Mamonal, bodega ' || i)
        RETURNING id_proveedor INTO v_prov;
        INSERT INTO datos_prueba VALUES ('proveedor', v_prov);
        INSERT INTO contrato_proveedor (id_proveedor, fecha_inicio, fecha_fin, terminos, estado)
        VALUES (v_prov, ahora::date - 300, ahora::date + (ARRAY[65,65,-20,200])[i], 'Entrega semanal y pago a 30 días (contrato de prueba)', (ARRAY['activo','activo','vencido','activo'])[i])
        RETURNING id_contrato INTO v_id;
        INSERT INTO datos_prueba VALUES ('contrato_proveedor', v_id);
    END LOOP;

    INSERT INTO empresa (empresa_nombre, empresa_telefono, empresa_email, empresa_direccion)
    VALUES ('DistriCarnes (prueba)', '0000000099', 'tienda@prueba.example', 'Cartagena') RETURNING empresa_id INTO v_id;
    INSERT INTO datos_prueba VALUES ('empresa', v_id);

    -- ------------------- Dos productos que nadie puede comprar en la tienda
    SELECT id_categoria INTO c FROM categorias ORDER BY id_categoria LIMIT 1;
    INSERT INTO producto (nombre, precio_venta, precio_abastecimiento, precio_compra_lote, descripcion, stock, id_proveedor, id_categoria, categoria_id, estado, tipo_unidad)
    VALUES ('PRUEBA producto agotado', 18000, 12500, 12500, 'Producto de prueba', 0, v_prov, c, c, true, 'Kg') RETURNING id_producto INTO v_agot;
    INSERT INTO producto (nombre, precio_venta, precio_abastecimiento, precio_compra_lote, descripcion, fecha_caducidad, stock, id_proveedor, id_categoria, categoria_id, estado, estado_vencido, tipo_unidad)
    VALUES ('PRUEBA producto vencido', 21000, 15000, 15000, 'Producto de prueba', ahora::date - 3, 7, v_prov, c, c, true, true, 'Kg') RETURNING id_producto INTO v_venc;
    INSERT INTO datos_prueba VALUES ('producto', v_agot), ('producto', v_venc);

    -- ------------------------------------- Lotes: entradas de mercancía
    FOR p IN SELECT id_producto, precio_abastecimiento, row_number() OVER (ORDER BY id_producto) AS nr FROM producto WHERE id_producto NOT IN (v_agot, v_venc) ORDER BY id_producto LIMIT 25 LOOP
        f := ahora - make_interval(days => (p.nr * 2)::int);
        INSERT INTO lotes (id_producto, numero_lote, fecha_caducidad, precio_compra_lote, descripcion, created_at, updated_at, cantidad)
        VALUES (p.id_producto, 'PRUEBA-' || lpad(p.nr::text, 3, '0'), ahora::date + 30 + (p.nr * 3)::int, p.precio_abastecimiento, 'Reabastecimiento de prueba', f, f, (20 + (p.nr * 7) % 40)::int)
        RETURNING id_lote INTO v_id;
        INSERT INTO datos_prueba VALUES ('lotes', v_id);
    END LOOP;

    -- ------------- Promociones: ninguna está activa, la tienda no cambia
    FOR i IN 1..4 LOOP
        INSERT INTO ofertas (nombre, descripcion, tipo, valor_descuento, fecha_inicio, fecha_fin, estado, productos_json, created_at)
        SELECT (ARRAY['Asado de amigos','Mes del cerdo','2x1 en pollo','Aniversario'])[i] || ' (prueba)', 'Promoción de prueba',
               (ARRAY['percentage','fixed','bogo','percentage'])[i], (ARRAY[15,2000,50,20])[i],
               ahora + make_interval(days => (ARRAY[30,-60,-45,-10])[i]), ahora + make_interval(days => (ARRAY[40,-30,-40,60])[i]),
               (ARRAY['active','active','active','inactive'])[i],
               (SELECT json_agg(x.id_producto::text)::text FROM (SELECT id_producto FROM producto WHERE id_producto NOT IN (v_agot, v_venc) ORDER BY id_producto OFFSET i * 5 LIMIT 3) x),
               ahora - make_interval(days => 70 - i)
        RETURNING id INTO v_id;
        INSERT INTO datos_prueba VALUES ('ofertas', v_id);
    END LOOP;

    -- ------------------------------ Pedidos de los últimos seis meses
    -- Las ventas crecen con el tiempo y suben los fines de semana
    k := 0;
    FOR dias IN REVERSE 180..0 LOOP
        n_dia := floor(random() * 2)::int + CASE WHEN dias < 60 THEN 1 ELSE 0 END
               + CASE WHEN extract(isodow FROM ahora - make_interval(days => dias)) IN (5, 6) THEN 1 ELSE 0 END;
        IF dias <= 1 THEN n_dia := 5; END IF;
        FOR n IN 1..n_dia LOOP
            k := k + 1;
            c := CASE WHEN random() < 0.5 THEN 1 + floor(random() * 6)::int ELSE 1 + floor(random() * n_cli)::int END;   -- unos pocos compran seguido
            b := 1 + (c % 10);
            correo := 'cliente' || lpad(c::text, 2, '0') || '@prueba.example';
            IF dias = 0 THEN
                -- Hoy: siempre antes de la hora actual
                f := ahora - (ahora - date_trunc('day', ahora)) * (n::float / 6);
            ELSE
                f := date_trunc('day', ahora) - make_interval(days => dias) + make_interval(mins => 420 + floor(random() * 660)::int);
            END IF;

            est := CASE WHEN dias > 2 THEN (CASE WHEN random() < 0.07 THEN 'CANCELLED' ELSE 'COMPLETED' END)
                        ELSE (ARRAY['PENDING','PAID','PROCESSING','COMPLETED','PENDING'])[1 + (n - 1) % 5] END;
            pago := (ARRAY['nequi','nequi','efectivo'])[1 + floor(random() * 3)::int];
            entrega := CASE WHEN random() < 0.7 THEN 'domicilio' ELSE 'punto' END;
            -- El primer pendiente de hoy y de ayer queda con comprobante por revisar
            IF est = 'PENDING' THEN pago := CASE WHEN n = 1 THEN 'nequi' ELSE 'efectivo' END; END IF;
            IF est = 'PAID' THEN pago := 'nequi'; END IF;
            pagado := est = 'PAID' OR est = 'COMPLETED' OR (est = 'PROCESSING' AND pago = 'nequi');

            INSERT INTO orders_pg (user_id, reference_code, user_email, user_name, status, total, delivery_method, pay_method, address_json, payment_proof, payment_confirmed, payment_confirmed_at, created_at)
            VALUES (us[c], 'PRUEBA-' || lpad(k::text, 4, '0'), correo, nombres[c], est, 0, entrega, pago,
                    CASE WHEN entrega = 'domicilio' THEN json_build_object('street', (SELECT direccion FROM usuario WHERE id_usuario = us[c]), 'city', 'Cartagena', 'dept', 'Bolívar', 'notes', 'Pedido de prueba', 'lat', lats[b], 'lng', lngs[b])::text END,
                    CASE WHEN pago = 'nequi' THEN '/static/images/image.png' END, pagado, CASE WHEN pagado THEN f + interval '12 minutes' END, f)
            RETURNING id INTO v_ped;
            INSERT INTO datos_prueba VALUES ('orders_pg', v_ped);

            -- Entre uno y cuatro productos reales. descontado = 0: el stock no se toca
            FOR p IN SELECT id_producto, nombre, precio_venta, COALESCE(NULLIF(imagen_producto, ''), imagen) AS img FROM producto
                     WHERE estado AND id_producto NOT IN (v_agot, v_venc) AND precio_venta > 0
                     ORDER BY power(random(), 1.0 / CASE WHEN id_producto % 7 = 0 THEN 6 WHEN id_producto % 3 = 0 THEN 3 ELSE 1 END) DESC
                     LIMIT 1 + floor(random() * 4)::int LOOP
                q := (1 + floor(random() * 6)) / 2.0;   -- de medio kilo en medio kilo
                IF nombres[c] ~ '^(Restaurante|Asadero|Hotel|Comidas)' THEN q := q * 2; END IF;
                INSERT INTO order_items_pg (order_id, title, price, qty, image, producto_id, descontado)
                VALUES (v_ped, p.nombre, p.precio_venta, q, p.img, p.id_producto, 0) RETURNING id INTO v_id;
                INSERT INTO datos_prueba VALUES ('order_items_pg', v_id);
            END LOOP;

            SELECT SUM(ROUND(price * qty)), SUM(qty) INTO subt, kilos FROM order_items_pg WHERE order_id = v_ped;
            km := NULL; envio := 0;
            IF entrega = 'domicilio' THEN
                km := round((2 + b * 0.9)::numeric, 1);
                IF subt < 200000 THEN envio := ceil((7000 + (km - 2) * 1000 + (ceil(kilos) - 1) * 1000) / 100) * 100; END IF;
            END IF;
            UPDATE orders_pg SET total = subt + orders_calc.e, envio = orders_calc.e, distancia_km = km FROM (SELECT envio AS e) orders_calc WHERE id = v_ped;

            IF est = 'COMPLETED' THEN
                codigo := 'FAC-' || to_char(f, 'YYYYMMDD') || '-P' || lpad(k::text, 4, '0');
                INSERT INTO facturas (orden_id, codigo_factura, cliente_nombre, cliente_email, cliente_telefono, cliente_direccion, subtotal, iva, envio, total, metodo_pago, metodo_entrega, estado, fecha_emision, fecha_actualizacion)
                SELECT v_ped, codigo, nombres[c], correo, u.celular, u.direccion, subt, 0, envio, subt + envio, pago, entrega, 'completada', f, f FROM usuario u WHERE u.id_usuario = us[c]
                RETURNING id_factura INTO v_fac;
                INSERT INTO datos_prueba VALUES ('facturas', v_fac);

                INSERT INTO venta (fecha, total, id_cliente, id_usuario, metodo_pago, venta_codigo, venta_fecha, venta_hora, venta_total, venta_pagado, venta_cambio, caja_id)
                VALUES (f, subt + envio, cl[c], v_admin, pago, 'PRUEBA-' || lpad(k::text, 4, '0'), f::date, to_char(f, 'HH24:MI'), subt + envio, subt + envio, 0, (SELECT MIN(caja_id) FROM caja))
                RETURNING id_venta INTO v_ven;
                INSERT INTO datos_prueba VALUES ('venta', v_ven);

                FOR r IN SELECT oi.*, pr.precio_abastecimiento AS costo FROM order_items_pg oi JOIN producto pr ON pr.id_producto = oi.producto_id WHERE oi.order_id = v_ped LOOP
                    -- Estas tablas antiguas solo aceptan cantidades enteras
                    d := ceil(r.qty)::int;
                    INSERT INTO factura_detalles (factura_id, producto_id, producto_nombre, cantidad, precio_unitario, precio_total)
                    VALUES (v_fac, r.producto_id, r.title, d, r.price, ROUND(r.price * r.qty)) RETURNING id_detalle INTO v_id;
                    INSERT INTO datos_prueba VALUES ('factura_detalles', v_id);
                    INSERT INTO detalle_venta (id_venta, id_producto, cantidad, precio_unitario) VALUES (v_ven, r.producto_id, d, r.price) RETURNING id_detalle INTO v_id;
                    INSERT INTO datos_prueba VALUES ('detalle_venta', v_id);
                    INSERT INTO venta_detalle (venta_detalle_cantidad, venta_detalle_precio_compra, venta_detalle_precio_venta, venta_detalle_total, venta_detalle_descripcion, venta_codigo, producto_id)
                    VALUES (d, r.costo, r.price, ROUND(r.price * r.qty), r.title, 'PRUEBA-' || lpad(k::text, 4, '0'), r.producto_id) RETURNING venta_detalle_id INTO v_id;
                    INSERT INTO datos_prueba VALUES ('venta_detalle', v_id);
                END LOOP;

                IF entrega = 'domicilio' THEN
                    INSERT INTO entrega (id_venta, direccion, estado, fecha_entrega)
                    SELECT v_ven, u.direccion, 'entregado', f + interval '90 minutes' FROM usuario u WHERE u.id_usuario = us[c] RETURNING id_entrega INTO v_id;
                    INSERT INTO datos_prueba VALUES ('entrega', v_id);
                END IF;
            END IF;

            IF dias <= 2 THEN
                avisos := CASE est WHEN 'PENDING' THEN ARRAY['order','Nuevo pedido #' || v_ped, nombres[c] || ' realizó un pedido']
                                   WHEN 'COMPLETED' THEN ARRAY['sale','Orden completada #' || v_ped, 'La orden fue marcada como completada']
                                   ELSE ARRAY['order','Pedido actualizado #' || v_ped, 'Ahora está ' || CASE est WHEN 'PAID' THEN 'pagado' WHEN 'PROCESSING' THEN 'en proceso' ELSE 'cancelado' END] END;
                INSERT INTO notificaciones_admin (type, title, message, order_id, created_at) VALUES (avisos[1], avisos[2], avisos[3], v_ped, f) RETURNING id INTO v_id;
                INSERT INTO datos_prueba VALUES ('notificaciones_admin', v_id);
                INSERT INTO notificacion (id_usuario, mensaje, fecha, tipo) VALUES (us[c], avisos[2] || ' (prueba)', f, 'pedido') RETURNING id_notificacion INTO v_id;
                INSERT INTO datos_prueba VALUES ('notificacion', v_id);
            END IF;
        END LOOP;
    END LOOP;

    -- ---- Reseñas ocultas (estado = false): los clientes reales no las ven
    FOR p IN SELECT id_producto, row_number() OVER (ORDER BY id_producto) AS nr FROM producto WHERE id_producto NOT IN (v_agot, v_venc) ORDER BY id_producto LIMIT 15 LOOP
        INSERT INTO resenas (id_producto, id_usuario, calificacion, titulo, comentario, estado, created_at, updated_at)
        VALUES (p.id_producto, us[1 + (p.nr % n_cli)::int], 3 + (p.nr % 3)::int, 'Reseña de prueba', 'Texto de prueba', false, ahora - make_interval(days => p.nr::int), ahora)
        RETURNING id_resena INTO v_id;
        INSERT INTO datos_prueba VALUES ('resenas', v_id);
    END LOOP;

    FOR i IN 1..3 LOOP
        INSERT INTO paypal_webhook_events (event_id, event_type, paypal_order_id, status, created_at)
        VALUES ('PRUEBA-' || i, 'EVENTO.DE.PRUEBA', 'PRUEBA-' || i, 'PRUEBA', ahora - make_interval(days => i)) RETURNING id INTO v_id;
        INSERT INTO datos_prueba VALUES ('paypal_webhook_events', v_id);
    END LOOP;
END
$llenar$;

-- Resumen de lo que se agregó
SELECT tabla, COUNT(*) AS filas_de_prueba FROM datos_prueba GROUP BY tabla ORDER BY tabla;
