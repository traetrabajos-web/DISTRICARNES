<?php
// Cotización del carrito: devuelve los mismos valores que se cobrarán.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/pedido.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { echo json_encode(['ok' => false, 'error' => 'JSON inválido']); exit; }
$cupon = isset($input['coupon']) ? (string)$input['coupon'] : null;
if (empty($input['items'])) {
    echo json_encode(['ok' => true, 'cost' => 0, 'free' => false, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'free_from' => dc_envio_gratis_desde(), 'coupon' => dc_cupon($cupon)]);
    exit;
}
try {
    $c = dc_calcular_pedido($conexion, $input['items'], (string)($input['delivery'] ?? 'domicilio'), $cupon);
    echo json_encode(['ok' => true, 'cost' => $c['envio'], 'free' => $c['envio'] <= 0, 'subtotal' => $c['subtotal'],
        'discount' => $c['descuento'], 'total' => $c['total'], 'free_from' => $c['envio_gratis_desde'], 'coupon' => $c['cupon']]);
} catch (DcPedidoError $e) {
    echo json_encode($e->respuesta() + ['free_from' => dc_envio_gratis_desde()]);
} catch (Throwable $e) {
    error_log('shipping_quote.php: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'No se pudo calcular el pedido. Inténtalo de nuevo.']);
}
