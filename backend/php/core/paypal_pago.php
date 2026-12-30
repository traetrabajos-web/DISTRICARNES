<?php
// Cobro con PayPal, de principio a fin:
//  1. dc_paypal_iniciar   calcula el total en el servidor, lo pasa a dólares y crea el cobro en PayPal.
//  2. El cliente lo aprueba en la página de PayPal.
//  3. dc_paypal_finalizar guarda el pedido (aparta el stock) y solo entonces cobra. Si el cobro no
//     sale, cancela el pedido y devuelve el stock. Se puede repetir sin cobrar dos veces.
// El webhook llama a las mismas funciones por si el cliente cierra la ventana antes de volver.
require_once __DIR__ . '/paypal_config.php';
require_once __DIR__ . '/pedido.php';
require_once __DIR__ . '/orders_schema.php';
require_once __DIR__ . '/cache_respuesta.php';
require_once __DIR__ . '/whatsapp_sender.php';

function dc_paypal_tabla(PDO $db): void {
    static $lista = false;
    if ($lista) return;
    ensure_orders_schema($db);
    $db->exec("CREATE TABLE IF NOT EXISTS paypal_pagos (
        paypal_id VARCHAR(64) PRIMARY KEY, user_id INT NOT NULL, user_email VARCHAR(255), user_name VARCHAR(255), datos JSONB NOT NULL,
        total_cop NUMERIC(12,2) NOT NULL, tasa NUMERIC(12,4) NOT NULL, monto NUMERIC(12,2) NOT NULL, moneda VARCHAR(3) NOT NULL,
        order_id INT NULL, captura_id VARCHAR(64) NULL, estado VARCHAR(20) NOT NULL DEFAULT 'creado', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    try { $db->exec('ALTER TABLE paypal_pagos ENABLE ROW LEVEL SECURITY'); } catch (Throwable $e) { /* sin permiso: no afecta */ }
    $lista = true;
}

/** Pesos por dólar: la tasa fija del panel o la TRM oficial del día. null = no se pudo saber. */
function dc_tasa_dolar(PDO $db): ?array {
    $fija = (float)dc_config($db)['paypal_tasa'];
    if ($fija > 0) return ['tasa' => $fija, 'origen' => 'fija'];
    $f = sys_get_temp_dir() . '/districarnes_trm.json';
    $g = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    $sirve = is_array($g) && ($g['tasa'] ?? 0) > 500;
    if ($sirve && time() - $g['t'] < 6 * 3600) return ['tasa' => (float)$g['tasa'], 'origen' => 'trm'];
    // TRM certificada por la Superintendencia Financiera, publicada en datos.gov.co
    [$h, $r] = dc_http('GET', 'https://www.datos.gov.co/resource/32sa-8pi3.json?' . http_build_query(['$select' => 'valor,vigenciadesde', '$where' => "vigenciadesde <= '" . date('Y-m-d') . "T00:00:00'", '$order' => 'vigenciadesde DESC', '$limit' => 1]), ['Accept: application/json'], null, null, 8);
    $v = (float)(json_decode($r, true)[0]['valor'] ?? 0);
    if ($h === 200 && $v > 500 && $v < 50000) {
        @file_put_contents($f, json_encode(['tasa' => $v, 't' => time()]), LOCK_EX);
        return ['tasa' => $v, 'origen' => 'trm'];
    }
    // Si la fuente no responde, sirve la última conocida durante cuatro días (cubre un puente festivo)
    if ($sirve && time() - $g['t'] < 4 * 86400) return ['tasa' => (float)$g['tasa'], 'origen' => 'trm'];
    return null;
}

function dc_a_dolares(float $cop, float $tasa): float { return max(0.01, round($cop / $tasa, 2)); }

/** Crea el cobro en PayPal. Devuelve ['id', 'url']: el id lo usa la ventana de pago y la url es la página de PayPal. */
function dc_paypal_iniciar(PDO $db, array $usuario, array $in, string $urlTienda): array {
    $datos = ['items' => $in['items'] ?? [], 'delivery' => ($in['delivery'] ?? '') === 'punto' ? 'punto' : 'domicilio', 'coupon' => isset($in['coupon']) ? (string)$in['coupon'] : null,
        'address' => is_array($in['address'] ?? null) ? $in['address'] : [], 'schedule' => is_array($in['schedule'] ?? null) ? $in['schedule'] : []];
    $calc = dc_calcular_pedido($db, $datos['items'], $datos['delivery'], $datos['coupon'], $datos['address']);
    if ($calc['total'] <= 0) throw new DcPedidoError('El total del pedido no es válido.', 'invalid_total');
    $t = dc_tasa_dolar($db);
    if (!$t) throw new DcPedidoError('No pudimos consultar el valor del dólar. Inténtalo en unos minutos o elige otro medio de pago.', 'rate_unavailable');
    dc_paypal_tabla($db);
    $moneda = dc_paypal_cfg()['moneda']; $monto = dc_a_dolares($calc['total'], $t['tasa']);
    $n = count($calc['lineas']);
    $aspecto = ['brand_name' => 'DistriCarnes', 'locale' => 'es-CO', 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW',
        'return_url' => $urlTienda . '/checkout/paypal_retorno.php', 'cancel_url' => $urlTienda . '/checkout/paypal_retorno.php?cancelado=1'];
    // En la ventana de la tienda el cliente elige cuenta o tarjeta, así que no se fija el medio
    $o = dc_paypal('POST', '/v2/checkout/orders', (!empty($in['ventana']) ? ['application_context' => $aspecto] : ['payment_source' => ['paypal' => ['experience_context' => $aspecto]]]) + [
        'intent' => 'CAPTURE',
        'purchase_units' => [['description' => 'Pedido DistriCarnes: ' . $n . ($n === 1 ? ' producto' : ' productos'), 'amount' => ['currency_code' => $moneda, 'value' => number_format($monto, 2, '.', '')]]],
    ], bin2hex(random_bytes(16)));
    $url = '';
    foreach ($o['links'] ?? [] as $l) if (in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) $url = (string)$l['href'];
    $host = (string)parse_url($url, PHP_URL_HOST);
    if (empty($o['id']) || !preg_match('/(^|\.)paypal\.com$/', $host) && $host !== '127.0.0.1') throw new DcPaypalError('Respuesta inesperada de PayPal.', 200, 'SIN_ENLACE');
    $db->prepare('INSERT INTO paypal_pagos (paypal_id, user_id, user_email, user_name, datos, total_cop, tasa, monto, moneda) VALUES (?,?,?,?,?::jsonb,?,?,?,?)')
       ->execute([$o['id'], (int)$usuario['id'], $usuario['email'], $usuario['nombre'], json_encode($datos), $calc['total'], $t['tasa'], $monto, $moneda]);
    return ['id' => $o['id'], 'url' => $url];
}

/** Vuelve a crear el pedido con lo que el cliente aprobó y aparta el stock. Devuelve el id. */
function dc_paypal_guardar_pedido(PDO $db, array $p): int {
    $d = json_decode($p['datos'], true) ?: [];
    $calc = dc_calcular_pedido($db, $d['items'] ?? [], $d['delivery'] ?? 'domicilio', $d['coupon'] ?? null, $d['address'] ?? []);
    if (abs($calc['total'] - (float)$p['total_cop']) >= 1) throw new DcPedidoError('El precio de tu pedido cambió mientras pagabas.', 'price_changed');
    $st = $db->prepare("INSERT INTO orders_pg (user_id, paypal_id, user_email, user_name, status, total, delivery_method, pay_method, address_json, schedule_json)
        VALUES (?,?,?,?,'PENDING',?,?,'paypal',?,?) RETURNING id");
    $st->execute([(int)$p['user_id'], $p['paypal_id'], $p['user_email'], $p['user_name'], $calc['total'], $d['delivery'] ?? 'domicilio', json_encode($d['address'] ?? []), json_encode($d['schedule'] ?? [])]);
    $id = (int)$st->fetchColumn(); $st->closeCursor();
    dc_guardar_lineas($db, $id, $calc);
    $db->prepare("UPDATE paypal_pagos SET order_id = ?, estado = 'cobrando' WHERE paypal_id = ?")->execute([$id, $p['paypal_id']]);
    return $id;
}

/** Aplica el resultado del cobro al pedido. true si con esta llamada quedó pagado. */
function dc_paypal_aplicar(PDO $db, string $ppId, array $captura): bool {
    $estado = strtoupper((string)($captura['status'] ?? ''));
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM paypal_pagos WHERE paypal_id = ? FOR UPDATE');
        $st->execute([$ppId]); $p = $st->fetch(PDO::FETCH_ASSOC); $st->closeCursor();
        if (!$p || !$p['order_id'] || $p['estado'] === 'pagado') { $db->rollBack(); return false; }
        $oid = (int)$p['order_id'];
        $so = $db->prepare('SELECT status FROM orders_pg WHERE id = ? FOR UPDATE');
        $so->execute([$oid]); $actual = strtoupper((string)$so->fetchColumn()); $so->closeCursor();
        $nuevo = false; $aviso = null;
        if ($estado === 'COMPLETED') {
            $valor = (float)($captura['amount']['value'] ?? 0); $mon = (string)($captura['amount']['currency_code'] ?? '');
            if ($mon !== $p['moneda'] || abs($valor - (float)$p['monto']) >= 0.01) throw new RuntimeException("El valor cobrado ($valor $mon) no coincide con el del pedido $oid");
            $db->prepare("UPDATE paypal_pagos SET estado = 'pagado', captura_id = ? WHERE paypal_id = ?")->execute([$captura['id'] ?? null, $ppId]);
            // Si ya se estaba preparando se respeta su estado; un pedido cancelado no se reabre solo
            $db->prepare("UPDATE orders_pg SET payment_confirmed = TRUE, payment_confirmed_at = CURRENT_TIMESTAMP, transaction_id = ?, status = CASE WHEN status = 'PENDING' THEN 'PAID' ELSE status END WHERE id = ?")->execute([$captura['id'] ?? null, $oid]);
            $nuevo = true;
            $aviso = $actual === 'CANCELLED' ? ['order', "Pago recibido de un pedido cancelado #$oid", 'Devuélvelo desde tu cuenta de PayPal'] : ['order', "Nuevo pedido #$oid", $p['user_email'] . ' pagó con PayPal'];
        } elseif (in_array($estado, ['DECLINED', 'FAILED', 'DENIED'], true)) {
            dc_inventario_por_estado($db, $oid, $actual, 'CANCELLED');
            $db->prepare("UPDATE orders_pg SET status = 'CANCELLED' WHERE id = ?")->execute([$oid]);
            $db->prepare("UPDATE paypal_pagos SET estado = 'rechazado' WHERE paypal_id = ?")->execute([$ppId]);
        } elseif ($p['estado'] !== 'en_revision') { // PENDING: PayPal retuvo el pago para revisarlo
            $db->prepare("UPDATE paypal_pagos SET estado = 'en_revision', captura_id = ? WHERE paypal_id = ?")->execute([$captura['id'] ?? null, $ppId]);
            $aviso = ['order', "Nuevo pedido #$oid", 'PayPal está revisando el pago. Espera la confirmación antes de entregarlo'];
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    cache_respuesta_invalidar();
    if ($aviso) {
        try { ensure_notificaciones_schema($db); record_notificacion($db, $aviso[0], $aviso[1], $aviso[2], $oid, $ppId); } catch (Throwable $e) { error_log('paypal_pago (aviso): ' . $e->getMessage()); }
        try { dc_notify_new_order($oid, (string)$p['user_email'], (float)$p['total_cop'], 'paypal'); } catch (Throwable $e) { /* el pedido ya quedó */ }
    }
    return $nuevo;
}

/**
 * Termina un pago que el cliente ya aprobó. $userId = null solo desde el webhook.
 * Devuelve ['estado' => pagado|en_revision|confirmando|rechazado|sin_aprobar|no_cobrado|no_existe, 'pedido', 'nuevo', 'mensaje', 'pago']
 */
function dc_paypal_finalizar(PDO $db, string $ppId, ?int $userId): array {
    dc_paypal_tabla($db);
    $leer = function () use ($db, $ppId) { $s = $db->prepare('SELECT * FROM paypal_pagos WHERE paypal_id = ?'); $s->execute([$ppId]); return $s->fetch(PDO::FETCH_ASSOC) ?: null; };
    $p = $leer();
    if (!$p || ($userId !== null && (int)$p['user_id'] !== $userId)) return ['estado' => 'no_existe', 'pedido' => 0, 'nuevo' => false, 'mensaje' => '', 'pago' => null];
    $sale = fn(string $e, bool $nuevo = false, string $m = '') => ['estado' => $e, 'pedido' => (int)(($q = $leer())['order_id'] ?? 0), 'nuevo' => $nuevo, 'mensaje' => $m, 'pago' => $q];
    if (in_array($p['estado'], ['pagado', 'rechazado', 'en_revision'], true)) return $sale($p['estado']);

    $extraer = fn(array $o) => $o['purchase_units'][0]['payments']['captures'][0] ?? null;
    try { $o = dc_paypal('GET', '/v2/checkout/orders/' . rawurlencode($ppId)); }
    catch (DcPaypalError $e) { return $sale($p['order_id'] ? 'confirmando' : 'no_cobrado', false, 'PayPal no respondió. No se te cobró nada; inténtalo de nuevo.'); }
    $estado = strtoupper((string)($o['status'] ?? ''));

    if ($estado === 'APPROVED') {
        $db->beginTransaction();
        try {
            // El candado evita dos pedidos si la página y el webhook llegan a la vez
            $s = $db->prepare('SELECT * FROM paypal_pagos WHERE paypal_id = ? FOR UPDATE'); $s->execute([$ppId]); $p = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
            if (!$p['order_id']) dc_paypal_guardar_pedido($db, $p);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (!$e instanceof DcPedidoError) error_log('paypal_pago: ' . $e->getMessage());
            return $sale('no_cobrado', false, ($e instanceof DcPedidoError ? $e->getMessage() : 'No pudimos registrar tu pedido.') . ' No se te cobró nada.');
        }
        try { $o = dc_paypal('POST', '/v2/checkout/orders/' . rawurlencode($ppId) . '/capture', null, 'cobro-' . $ppId); }
        catch (DcPaypalError $e) {
            // 4xx: PayPal dijo que no. Sin respuesta o 5xx: no se sabe, se consulta
            if ($e->http >= 400 && $e->http < 500 && !in_array($e->motivo, ['ORDER_ALREADY_CAPTURED', 'RATE_LIMIT_REACHED'], true) && $e->http !== 429) {
                dc_paypal_aplicar($db, $ppId, ['status' => 'DECLINED']);
                return $sale('rechazado');
            }
            try { $o = dc_paypal('GET', '/v2/checkout/orders/' . rawurlencode($ppId)); } catch (DcPaypalError $e2) { return $sale('confirmando'); }
        }
    } elseif ($estado !== 'COMPLETED') {
        return $sale('sin_aprobar');
    }

    $cap = $extraer($o);
    if (!$cap) return $sale('confirmando');
    try { $nuevo = dc_paypal_aplicar($db, $ppId, $cap); }
    catch (Throwable $e) { error_log('paypal_pago (aplicar ' . $ppId . '): ' . $e->getMessage()); return $sale('confirmando'); }
    $f = $leer();
    return $sale(in_array($f['estado'], ['pagado', 'rechazado', 'en_revision'], true) ? $f['estado'] : 'confirmando', $nuevo);
}
