<?php
// Cotización del carrito: devuelve los mismos valores que se cobrarán.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/pedido.php';

// Valor del dólar para mostrar cuánto se pagará con PayPal
if (isset($_GET['tasa'])) {
    require_once __DIR__ . '/../core/paypal_pago.php';
    $t = dc_paypal_activo() ? dc_tasa_dolar($conexion) : null;
    echo json_encode($t ? ['ok' => true, 'tasa' => $t['tasa']] : ['ok' => false]);
    exit;
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { echo json_encode(['ok' => false, 'error' => 'JSON inválido']); exit; }
// Punto de entrega: el que manda la página o la dirección guardada del cliente
$punto = dc_punto($input['address'] ?? null);
if (!$punto && !empty($input['usar_guardada'])) {
    require_once __DIR__ . '/../core/sesion.php';
    $u = dc_usuario_actual($conexion);
    if ($u) {
        try {
            $st = $conexion->prepare('SELECT lat, lng FROM user_addresses WHERE user_email = ? ORDER BY is_default DESC, id DESC LIMIT 1');
            $st->execute([$u['email']]);
            $punto = dc_punto($st->fetch(PDO::FETCH_ASSOC) ?: null);
        } catch (Throwable $e) { /* aún no tiene direcciones */ }
    }
}
$cupon = isset($input['coupon']) ? (string)$input['coupon'] : null;
if (empty($input['items'])) {
    echo json_encode(['ok' => true, 'cost' => 0, 'free' => false, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'km' => null, 'free_from' => (float)dc_config($conexion)['envio_gratis_desde'], 'coupon' => dc_cupon($cupon)]);
    exit;
}
try {
    $c = dc_calcular_pedido($conexion, $input['items'], (string)($input['delivery'] ?? 'domicilio'), $cupon, $punto, false);
    echo json_encode(['ok' => true, 'cost' => $c['envio'], 'free' => $c['envio'] !== null && $c['envio'] <= 0, 'km' => $c['km'], 'needs_location' => $c['envio'] === null, 'subtotal' => $c['subtotal'],
        'discount' => $c['descuento'], 'total' => $c['total'], 'free_from' => $c['envio_gratis_desde'], 'coupon' => $c['cupon']]);
} catch (DcPedidoError $e) {
    echo json_encode($e->respuesta() + ['free_from' => (float)dc_config($conexion)['envio_gratis_desde']]);
} catch (Throwable $e) {
    error_log('shipping_quote.php: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'No se pudo calcular el pedido. Inténtalo de nuevo.']);
}
