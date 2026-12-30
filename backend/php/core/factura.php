<?php
// Datos de una factura, en un solo lugar: los usan la página, el PDF y el correo.
// Sigue el contenido que pide la DIAN para la factura electrónica (Resolución 000165 de 2023,
// artículo 11). El CUFE y la validación solo los puede dar un proveedor autorizado:
// mientras no existan, la factura lo dice con claridad y nunca los inventa.
require_once __DIR__ . '/../../../config/negocio.php';
require_once __DIR__ . '/factus_config.php';
require_once __DIR__ . '/orders_schema.php';
require_once __DIR__ . '/tienda.php';
require_once __DIR__ . '/pedido.php';
require_once __DIR__ . '/sesion.php';

function dc_pesos($n): string {
    return ((float)$n < 0 ? '-' : '') . '$' . number_format(abs((float)$n), 0, ',', '.');
}

function dc_fecha_es(int $t, bool $hora = false): string {
    $m = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    return date('j', $t) . ' de ' . $m[(int)date('n', $t) - 1] . ' de ' . date('Y', $t)
        . ($hora ? ', ' . date('g:i', $t) . (date('G', $t) < 12 ? ' a. m.' : ' p. m.') : '');
}

/** 106393 → "ciento seis mil trescientos noventa y tres" */
function dc_letras(int $n): string {
    if ($n === 0) return 'cero';
    $u = ['','uno','dos','tres','cuatro','cinco','seis','siete','ocho','nueve','diez','once','doce','trece','catorce','quince','dieciséis','diecisiete','dieciocho','diecinueve','veinte','veintiuno','veintidós','veintitrés','veinticuatro','veinticinco','veintiséis','veintisiete','veintiocho','veintinueve'];
    $d = ['','','','treinta','cuarenta','cincuenta','sesenta','setenta','ochenta','noventa'];
    $c = ['','ciento','doscientos','trescientos','cuatrocientos','quinientos','seiscientos','setecientos','ochocientos','novecientos'];
    $tres = function (int $x) use ($u, $d, $c): string {
        if ($x === 100) return 'cien';
        $r = $x % 100;
        $dec = $r < 30 ? $u[$r] : $d[intdiv($r, 10)] . ($r % 10 ? ' y ' . $u[$r % 10] : '');
        return trim($c[intdiv($x, 100)] . ' ' . $dec);
    };
    // "veintiuno mil" se dice "veintiún mil"
    $corto = fn(string $s) => preg_replace(['/veintiuno$/u', '/uno$/u'], ['veintiún', 'un'], $s);
    $p = [];
    if ($mill = intdiv($n, 1000000)) $p[] = $mill === 1 ? 'un millón' : $corto(dc_letras($mill)) . ' millones';
    if ($mil = intdiv($n % 1000000, 1000)) $p[] = $mil === 1 ? 'mil' : $corto($tres($mil)) . ' mil';
    if ($r = $n % 1000) $p[] = $tres($r);
    return implode(' ', $p);
}

function dc_total_en_letras(float $total): string {
    $n = (int)round($total);
    $s = preg_replace(['/veintiuno$/u', '/uno$/u'], ['veintiún', 'un'], dc_letras($n));
    return ucfirst($s) . ($n >= 1000000 && $n % 1000000 === 0 ? ' de' : '') . ($n === 1 ? ' peso colombiano' : ' pesos colombianos');
}

/** Número de factura de un pedido. */
function dc_factura_codigo(int $orderId, $creado): string {
    return 'FAC-' . date('Ymd', $creado ? strtotime((string)$creado) : time()) . '-' . strtoupper(base_convert((string)$orderId, 10, 36));
}

/** Dirección web de la factura; con el token se abre sin iniciar sesión. */
function dc_factura_url(int $orderId): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $base = preg_replace('#/backend/php/.*$#', '', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . '/backend/php/orders/order_invoice.php?order_id=' . $orderId . '&t=' . dc_factura_token($orderId);
}

function dc_factura_cargar(PDO $db, int $orderId): ?array {
    ensure_orders_schema($db);
    $st = $db->prepare('SELECT * FROM orders_pg WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) return null;
    $cfg = dc_config($db);

    // ---- Productos. Un renglón en negativo es un cupón de descuento
    $st = $db->prepare('SELECT i.title, i.price, i.qty, i.producto_id, p.codigo FROM order_items_pg i LEFT JOIN producto p ON p.id_producto = i.producto_id WHERE i.order_id = ? ORDER BY i.id');
    $st->execute([$orderId]);
    $lineas = []; $subtotal = 0.0; $descuento = 0.0; $kilos = 0.0; $cupon = '';
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $i) {
        $valor = round((float)$i['price'] * (float)$i['qty']);
        if ($valor < 0) { $descuento -= $valor; $cupon = trim(str_replace('Descuento', '', (string)$i['title'])); continue; }
        $lineas[] = [
            'codigo' => trim((string)$i['codigo']) ?: ($i['producto_id'] ? 'P' . str_pad((string)$i['producto_id'], 4, '0', STR_PAD_LEFT) : ''),
            'nombre' => trim((string)$i['title']) ?: 'Producto',
            'cantidad' => (float)$i['qty'], 'precio' => (float)$i['price'], 'valor' => $valor,
        ];
        $subtotal += $valor; $kilos += (float)$i['qty'];
    }
    $total = (float)$o['total'] > 0 ? (float)$o['total'] : max(0, $subtotal - $descuento);
    // Lo cobrado manda: el envío es la diferencia
    $envio = max(0, $total - $subtotal + $descuento);

    // ---- Cliente. Sin cédula ni NIT la DIAN pide "consumidor final" con el número 222222222222
    $cli = [];
    try {
        $st = $db->prepare('SELECT cedula, celular, direccion FROM usuario WHERE LOWER(correo_electronico) = LOWER(?) LIMIT 1');
        $st->execute([(string)$o['user_email']]);
        $cli = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { error_log('factura.php (cliente): ' . $e->getMessage()); }
    $doc = trim((string)($cli['cedula'] ?? ''));
    if (!preg_match('/^[\d.\- ]{5,20}$/', $doc)) $doc = '';

    $dir = json_decode((string)$o['address_json'], true) ?: [];
    $calle = implode(', ', array_filter(array_map('trim', [(string)($dir['street'] ?? ''), (string)($dir['city'] ?? ''), (string)($dir['dept'] ?? '')])));
    $tienda = $o['delivery_method'] === 'punto';

    // ---- Pago
    $estado = strtoupper(trim((string)$o['status']));
    $pm = strtolower((string)$o['pay_method']);
    if ($pm === '' && $o['paypal_id']) $pm = 'paypal';
    $medio = ['nequi' => 'Transferencia (Nequi)', 'efectivo' => 'Efectivo', 'cash' => 'Efectivo', 'paypal' => 'PayPal', 'payu' => 'PayU', 'card' => 'Tarjeta'][$pm] ?? ($pm ? ucfirst($pm) : 'Sin registrar');
    $anulada = $estado === 'CANCELLED';
    $pagada = !$anulada && (in_array($estado, ['PAID', 'COMPLETED'], true) || in_array($o['payment_confirmed'], [true, 't', '1', 1], true));

    $dolares = '';
    if ($pm === 'paypal') {
        try {
            $st = $db->prepare('SELECT monto, tasa FROM paypal_pagos WHERE paypal_id = ?'); $st->execute([(string)$o['paypal_id']]);
            if ($x = $st->fetch(PDO::FETCH_ASSOC)) $dolares = 'US$' . number_format((float)$x['monto'], 2, ',', '.') . ', dólar a $' . number_format((float)$x['tasa'], 2, ',', '.');
        } catch (Throwable $e) { /* pedidos anteriores a esta tabla */ }
    }

    $nit = trim((string)$cfg['fact_nit']) ?: (string)(getenv('COMPANY_NIT') ?: '');
    $res = null;
    if ($cfg['fact_res_numero'] !== '') {
        $res = ['numero' => $cfg['fact_res_numero'], 'prefijo' => $cfg['fact_res_prefijo'], 'desde' => $cfg['fact_res_desde'], 'hasta' => $cfg['fact_res_hasta'], 'fecha' => $cfg['fact_res_fecha'], 'vence' => $cfg['fact_res_vence']];
    }
    // Un CUFE de verdad tiene 96 caracteres hexadecimales
    $cufe = preg_match('/^[0-9a-f]{96}$/i', trim((string)($o['cufe'] ?? ''))) && trim((string)$o['factus_number']) !== '' ? strtolower(trim($o['cufe'])) : '';
    $creado = $o['created_at'] ? strtotime((string)$o['created_at']) : time();

    return [
        'id' => $orderId, 'electronica' => $cufe !== '', 'cufe' => $cufe,
        'numero' => $cufe !== '' ? (string)$o['factus_number'] : dc_factura_codigo($orderId, $o['created_at']),
        'fecha' => $creado,
        'emisor' => [
            'nombre' => $cfg['fact_razon'] ?: FACTUS_COMPANY_NAME, 'nit' => $nit,
            'regimen' => ['responsable' => 'Responsable de IVA', 'no_responsable' => 'No responsable de IVA', 'simple' => 'Régimen Simple de Tributación'][$cfg['fact_regimen']] ?? '',
            'direccion' => $cfg['fact_direccion'] ?: DC_DIRECCION, 'telefono' => $cfg['fact_telefono'] ?: FACTUS_COMPANY_PHONE, 'correo' => $cfg['fact_correo'] ?: FACTUS_COMPANY_EMAIL,
        ],
        'cliente' => [
            'nombre' => trim((string)$o['user_name']) ?: 'Consumidor final', 'documento' => $doc ?: '222222222222', 'final' => $doc === '',
            'correo' => (string)$o['user_email'], 'telefono' => trim((string)($cli['celular'] ?? '')),
        ],
        'entrega' => ['tienda' => $tienda, 'direccion' => $tienda ? DC_DIRECCION : ($calle ?: trim((string)($cli['direccion'] ?? ''))), 'notas' => $tienda ? '' : trim((string)($dir['notes'] ?? ''))],
        'pago' => ['forma' => 'Contado', 'medio' => $medio, 'estado' => $anulada ? 'Anulada' : ($pagada ? 'Pagada' : 'Por pagar'), 'dolares' => $dolares, 'referencia' => (string)($o['transaction_id'] ?: $o['paypal_id'])],
        'lineas' => $lineas, 'kilos' => $kilos, 'subtotal' => $subtotal, 'descuento' => $descuento, 'cupon' => $cupon, 'envio' => $envio, 'iva' => 0.0, 'total' => $total,
        'resolucion' => $res, 'nota' => $cfg['fact_nota'], 'correo_cliente' => $o['user_email'],
    ];
}

function dc_resolucion_texto(array $r): string {
    $f = fn($d) => preg_match('/^\d{4}-\d\d-\d\d$/', (string)$d) ? date('d/m/Y', strtotime($d)) : '';
    $t = 'Autorización de numeración DIAN n.º ' . $r['numero'];
    if ($f($r['fecha'])) $t .= ' del ' . $f($r['fecha']);
    if ($r['desde'] !== '' && $r['hasta'] !== '') $t .= '. Rango ' . $r['prefijo'] . $r['desde'] . ' a ' . $r['prefijo'] . $r['hasta'];
    if ($f($r['vence'])) $t .= '. Vigente hasta el ' . $f($r['vence']);
    return $t . '.';
}

/** Correo con la misma información, hecho con tablas para que se vea bien en Gmail y Outlook. */
function dc_factura_correo(array $f, string $url, string $logo): string {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $e = $f['emisor']; $c = $f['cliente'];
    $celda = 'padding:10px 0;border-bottom:1px solid #e6e2df;font-size:14px;color:#231f20;vertical-align:top;';
    $filas = '';
    foreach ($f['lineas'] as $l) {
        $filas .= '<tr><td style="' . $celda . '">' . $h($l['nombre']) . '<br><span style="color:#6b6462;font-size:13px;">' . dc_cantidad_texto($l['cantidad']) . ' kg a ' . dc_pesos($l['precio']) . '</span></td><td align="right" style="' . $celda . 'white-space:nowrap;">' . dc_pesos($l['valor']) . '</td></tr>';
    }
    $suma = fn($t, $v) => '<tr><td style="padding:5px 0;font-size:14px;color:#6b6462;">' . $h($t) . '</td><td align="right" style="padding:5px 0;font-size:14px;color:#231f20;">' . $h($v) . '</td></tr>';
    $sumas = $suma('Subtotal', dc_pesos($f['subtotal'])) . ($f['descuento'] > 0 ? $suma('Descuento ' . $f['cupon'], '-' . dc_pesos($f['descuento'])) : '')
        . ($f['entrega']['tienda'] ? '' : $suma('Envío', $f['envio'] > 0 ? dc_pesos($f['envio']) : 'Gratis')) . $suma('IVA', dc_pesos($f['iva']));
    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f3f1ef;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f1ef;"><tr><td align="center" style="padding:20px 10px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-top:6px solid #c0121f;font-family:Arial,Helvetica,sans-serif;"><tr><td style="padding:24px 26px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td><img src="' . $h($logo) . '" width="150" alt="DistriCarnes" style="display:block;border:0;"></td><td align="right" style="font-size:13px;color:#6b6462;">' . ($f['electronica'] ? 'Factura electrónica de venta' : 'Factura de venta') . '<br><strong style="font-size:16px;color:#231f20;">' . $h($f['numero']) . '</strong><br>' . dc_fecha_es($f['fecha']) . '</td></tr></table>'
        . '<p style="margin:24px 0 4px;font-size:16px;color:#231f20;">Hola ' . $h(explode(' ', $c['nombre'])[0]) . ', esta es la factura de tu compra.</p>'
        . '<p style="margin:0 0 14px;font-size:14px;color:#6b6462;">' . ($f['entrega']['tienda'] ? 'Recoges en la tienda: ' : 'Entrega: ') . $h($f['entrega']['direccion']) . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $filas . '</table>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;">' . $sumas . '<tr><td style="padding:12px 0 0;font-size:16px;font-weight:bold;color:#231f20;">Total</td><td align="right" style="padding:12px 0 0;font-size:24px;font-weight:bold;color:#c0121f;">' . dc_pesos($f['total']) . '</td></tr></table>'
        . '<p style="margin:14px 0 0;font-size:14px;color:#6b6462;">' . $h($f['pago']['estado']) . '. ' . $h($f['pago']['medio']) . '.</p>'
        . '<p style="margin:22px 0 0;"><a href="' . $h($url) . '" style="display:inline-block;background:#c0121f;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 22px;border-radius:6px;">Ver la factura completa</a></p>'
        . '<p style="margin:26px 0 0;padding-top:14px;border-top:1px solid #e6e2df;font-size:12px;line-height:1.5;color:#6b6462;">' . $h($e['nombre']) . ($e['nit'] ? ', NIT ' . $h($e['nit']) : '') . '<br>' . $h($e['direccion']) . '<br>' . $h($e['telefono']) . ', ' . $h($e['correo'])
        . ($f['electronica'] ? '' : '<br>Este documento no es una factura electrónica validada por la DIAN.') . '</p>'
        . '</td></tr></table></td></tr></table></body></html>';
}
