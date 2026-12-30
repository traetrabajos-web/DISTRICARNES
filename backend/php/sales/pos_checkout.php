<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/pedido.php';
require_once __DIR__ . '/../core/cache_respuesta.php';
require_once __DIR__ . '/sales_utils.php';

require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/permisos.php';
dc_csrf_require();
dc_esquema_panel($conexion);

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['ok' => false, 'message' => 'Datos inválidos']);
    exit;
}

$clientName = $input['client_name'] ?? 'Público General';
$clientEmail = $input['client_email'] ?? null;
$paymentMethod = $input['payment_method'] ?? 'cash';
$items = $input['items'] ?? [];

if (empty($items)) {
    echo json_encode(['ok' => false, 'message' => 'El carrito está vacío']);
    exit;
}

// Precios y existencias salen de la base de datos, no del navegador
try {
    ensure_orders_schema($conexion);
    $calc = dc_calcular_pedido($conexion, $items, 'mostrador');
    $descuento = max(0, min((float)($input['discount'] ?? 0), $calc['subtotal']));
    $total = $calc['subtotal'] - $descuento;
    $conexion->beginTransaction();
    $st = $conexion->prepare("INSERT INTO orders_pg (user_name, user_email, status, total, delivery_method, pay_method, paypal_id) VALUES (?, ?, 'COMPLETED', ?, 'POS', ?, ?) RETURNING id");
    $st->execute([$clientName, $clientEmail ?: null, $total, $paymentMethod, strtoupper($paymentMethod) . '-' . time()]);
    $orderId = (int)$st->fetchColumn();
    dc_guardar_lineas($conexion, $orderId, $calc);
    if ($descuento > 0) $conexion->prepare("INSERT INTO order_items_pg (order_id, title, price, qty) VALUES (?, 'Descuento', ?, 1)")->execute([$orderId, -$descuento]);
    $conexion->prepare('UPDATE orders_pg SET vendedor_id = ?, completado_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int)$_SESSION['user_id'], $orderId]);
    record_sale_for_order($conexion, $orderId);
    $conexion->commit();
    cache_respuesta_invalidar();
    echo json_encode(['ok' => true, 'order_id' => $orderId, 'message' => 'Venta registrada']);
} catch (DcPedidoError $e) {
    echo json_encode(['message' => $e->getMessage()] + $e->respuesta());
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('pos_checkout.php: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'message' => 'No se pudo registrar la venta', 'error' => 'No se pudo registrar la venta']);
}
