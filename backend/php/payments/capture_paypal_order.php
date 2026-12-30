<?php
// Cobra un pago que el cliente ya aprobó en la ventana de PayPal de la tienda.
// Es seguro repetirlo: no cobra dos veces (ver core/paypal_pago.php).
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/sesion.php';
require_once __DIR__ . '/../core/paypal_pago.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
dc_csrf_require();
$id = trim((string)(json_decode(file_get_contents('php://input'), true)['id'] ?? ''));
$u = dc_usuario_actual($conexion);
if (!$u) { echo json_encode(['estado' => 'sin_sesion']); exit; }
if (!preg_match('/^[A-Z0-9-]{8,64}$/i', $id)) { echo json_encode(['estado' => 'no_existe']); exit; }
try { $r = dc_paypal_finalizar($conexion, $id, (int)$u['id']); }
catch (Throwable $e) { error_log('capture_paypal_order: ' . $e->getMessage()); $r = ['estado' => 'confirmando', 'pedido' => 0, 'mensaje' => '', 'pago' => null]; }
echo json_encode(['estado' => $r['estado'], 'pedido' => $r['pedido'], 'mensaje' => $r['mensaje'], 'monto' => (float)($r['pago']['monto'] ?? 0)], JSON_UNESCAPED_UNICODE);
