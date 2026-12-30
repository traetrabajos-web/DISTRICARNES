<?php
// Cambiar el estado de un pedido: inventario, pago, fecha de entrega y registro de la venta.
// Lo usan Pedidos y Domicilios. Llamar dentro de una transacción.
require_once __DIR__ . '/pedido.php';
require_once __DIR__ . '/../sales/sales_utils.php';

function dc_cambiar_estado(PDO $db, int $orderId, string $nuevo): string {
    $st = $db->prepare('SELECT status FROM orders_pg WHERE id = ? FOR UPDATE');
    $st->execute([$orderId]);
    $antes = $st->fetchColumn();
    if ($antes === false) throw new DcPedidoError('El pedido no existe', 'not_found');
    dc_inventario_por_estado($db, $orderId, strtoupper((string)$antes), $nuevo);
    $db->prepare('UPDATE orders_pg SET status = ? WHERE id = ?')->execute([$nuevo, $orderId]);
    if ($nuevo === 'PAID') $db->prepare('UPDATE orders_pg SET payment_confirmed = TRUE, payment_confirmed_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$orderId]);
    if ($nuevo !== strtoupper((string)$antes)) $db->prepare("UPDATE orders_pg SET completado_at = CASE WHEN status = 'COMPLETED' THEN CURRENT_TIMESTAMP END WHERE id = ?")->execute([$orderId]);
    return (string)$antes;
}
function dc_avisar_estado(PDO $db, int $orderId, string $nuevo): void {
    try {
        ensure_notificaciones_schema($db);
        if ($nuevo === 'COMPLETED') record_notificacion($db, 'sale', "Orden completada #$orderId", 'La orden fue marcada como completada', $orderId);
        else record_notificacion($db, 'order', "Pedido actualizado #$orderId", 'Ahora está ' . (['PENDING' => 'pendiente', 'PROCESSING' => 'en proceso', 'PAID' => 'pagado', 'CANCELLED' => 'cancelado'][$nuevo] ?? strtolower($nuevo)), $orderId);
    } catch (Throwable $e) { error_log('avisar_estado: ' . $e->getMessage()); }
}
