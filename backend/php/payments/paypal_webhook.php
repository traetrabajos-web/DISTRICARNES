<?php
// Avisos de PayPal (servidor a servidor). Confirman el pago aunque el cliente cierre la ventana.
// Dirección para registrar en PayPal Developer > tu app > Webhooks:
//   https://TU-SITIO/backend/php/payments/paypal_webhook.php
// Eventos: CHECKOUT.ORDER.APPROVED, PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.DENIED, PAYMENT.CAPTURE.REFUNDED
// El identificador que da PayPal va en la variable PAYPAL_WEBHOOK_ID.
define('BYPASS_SECURITY', true);
header('Content-Type: application/json');
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/rate_limit.php';
require_once __DIR__ . '/../core/paypal_pago.php';

$sale = function (int $http, array $r) { http_response_code($http); echo json_encode($r); exit; };
if (!dc_rate_limit_consume('paypal_webhook:ip:' . dc_client_ip(), 300, 3600)['allowed']) $sale(429, ['received' => false]);
$crudo = file_get_contents('php://input');
$ev = json_decode($crudo, true);
if (!is_array($ev) || empty($ev['id'])) $sale(400, ['received' => false, 'error' => 'invalid_event']);
$c = dc_paypal_cfg();
if ($c['webhook'] === '') { error_log('paypal_webhook: falta PAYPAL_WEBHOOK_ID'); $sale(503, ['received' => false, 'error' => 'webhook_id_not_configured']); }

// ---- La firma la comprueba PayPal: las cabeceras solas se pueden falsificar
$firma = [];
foreach (['auth_algo', 'cert_url', 'transmission_id', 'transmission_sig', 'transmission_time'] as $k) $firma[$k] = (string)($_SERVER['HTTP_PAYPAL_' . strtoupper($k)] ?? '');
if (in_array('', $firma, true)) $sale(400, ['received' => false, 'error' => 'missing_signature_headers']);
try {
    // El evento se reenvía tal como llegó: volver a escribirlo podría cambiar la firma
    $cuerpo = substr(json_encode($firma + ['webhook_id' => $c['webhook']]), 0, -1) . ',"webhook_event":' . $crudo . '}';
    [$h, $r] = dc_http('POST', $c['base'] . '/v1/notifications/verify-webhook-signature', ['Content-Type: application/json', 'Authorization: Bearer ' . dc_paypal_token()], $cuerpo);
} catch (Throwable $e) { $h = 0; $r = ''; }
if ($h < 200 || $h >= 300) $sale(503, ['received' => false, 'error' => 'verification_unavailable']); // PayPal reintenta
if ((json_decode($r, true)['verification_status'] ?? '') !== 'SUCCESS') { error_log('paypal_webhook: firma inválida ' . $ev['id']); $sale(403, ['received' => false, 'error' => 'signature_invalid']); }

$tipo = (string)($ev['event_type'] ?? ''); $rec = is_array($ev['resource'] ?? null) ? $ev['resource'] : [];
$ppId = strpos($tipo, 'CHECKOUT.ORDER.') === 0 ? (string)($rec['id'] ?? '') : (string)($rec['supplementary_data']['related_ids']['order_id'] ?? '');
try {
    dc_paypal_tabla($conexion);
    $conexion->exec('CREATE TABLE IF NOT EXISTS paypal_webhook_events (id SERIAL PRIMARY KEY, event_id VARCHAR(64) UNIQUE NOT NULL, event_type VARCHAR(64) NULL, paypal_order_id VARCHAR(255) NULL, status VARCHAR(32) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    $st = $conexion->prepare("SELECT 1 FROM paypal_webhook_events WHERE event_id = ? AND status = 'done'");
    $st->execute([$ev['id']]);
    if ($st->fetchColumn()) $sale(200, ['received' => true, 'duplicate' => true]);
    $st->closeCursor();

    $pedido = 0;
    if ($ppId !== '' && in_array($tipo, ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.PENDING'], true)) {
        if ($tipo === 'CHECKOUT.ORDER.APPROVED') $x = dc_paypal_finalizar($conexion, $ppId, null);
        else { dc_paypal_aplicar($conexion, $ppId, ['status' => substr($tipo, 16)] + $rec); $x = ['estado' => 'ok']; }
        if ($x['estado'] === 'confirmando') throw new RuntimeException("sin confirmar $ppId");
    } elseif ($tipo === 'PAYMENT.CAPTURE.REFUNDED') {
        // El reembolso no trae el pedido, trae el cobro en el enlace "up"
        $cobro = '';
        foreach ($rec['links'] ?? [] as $l) if (($l['rel'] ?? '') === 'up') $cobro = basename((string)parse_url((string)$l['href'], PHP_URL_PATH));
        $st = $conexion->prepare('SELECT order_id FROM paypal_pagos WHERE captura_id = ?'); $st->execute([$cobro]); $pedido = (int)$st->fetchColumn(); $st->closeCursor();
        if ($pedido) { ensure_notificaciones_schema($conexion); record_notificacion($conexion, 'order', "Reembolso de PayPal #$pedido", 'Devolviste ' . ($rec['amount']['value'] ?? '') . ' ' . ($rec['amount']['currency_code'] ?? ''), $pedido, $ppId); }
    }
    // Se anota al final: si algo falla antes, PayPal lo vuelve a enviar y se procesa de nuevo
    $conexion->prepare("INSERT INTO paypal_webhook_events (event_id, event_type, paypal_order_id, status) VALUES (?,?,?,'done') ON CONFLICT (event_id) DO UPDATE SET status = 'done'")->execute([$ev['id'], $tipo, $ppId]);
} catch (Throwable $e) {
    error_log('paypal_webhook ' . $ev['id'] . ': ' . $e->getMessage());
    $sale(500, ['received' => false]);
}
$sale(200, ['received' => true]);
