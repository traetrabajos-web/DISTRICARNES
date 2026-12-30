<?php
// Inicia un pago con PayPal. El navegador manda el carrito; el valor lo calcula el servidor.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/sesion.php';
require_once __DIR__ . '/../core/rate_limit.php';
require_once __DIR__ . '/../core/paypal_pago.php';

$sale = function (array $r, int $http = 200) { http_response_code($http); echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $sale(['ok' => false, 'error' => 'Método no permitido'], 405);
dc_csrf_require();
if (!dc_paypal_activo()) $sale(['ok' => false, 'error' => 'El pago con PayPal no está disponible por ahora. Elige otro medio de pago.']);
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $sale(['ok' => false, 'error' => 'Datos no válidos']);

$u = dc_usuario_actual($conexion);
if (!$u) $sale(['ok' => false, 'error' => 'Tu sesión terminó. Inicia sesión de nuevo para completar el pedido.', 'code' => 'login_required']);
if (!dc_rate_limit_consume('paypal:' . dc_client_ip(), 12, 600)['allowed']) $sale(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.'], 429);

try {
    $st = $conexion->prepare('SELECT email_verified FROM usuario WHERE id_usuario = ?');
    $st->execute([$u['id']]);
    if (!in_array($st->fetchColumn(), [true, 't', '1', 1], true)) $sale(['ok' => false, 'error' => 'Debes verificar tu correo para poder comprar.', 'code' => 'email_not_verified']);
    $st->closeCursor();
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $tienda = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . preg_replace('#/backend/php/.*$#', '', $_SERVER['SCRIPT_NAME']);
    $sale(['ok' => true, 'url' => dc_paypal_iniciar($conexion, $u, $in, $tienda)]);
} catch (DcPedidoError $e) {
    $sale($e->respuesta());
} catch (Throwable $e) {
    error_log('create_paypal_order: ' . $e->getMessage() . ($e instanceof DcPaypalError ? ' ' . $e->motivo : ''));
    $sale(['ok' => false, 'error' => 'No pudimos abrir PayPal. No se te cobró nada. Inténtalo de nuevo o elige otro medio de pago.']);
}
