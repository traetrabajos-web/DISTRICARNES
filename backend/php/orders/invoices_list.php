<?php
// Lista de facturas del panel. Sale de los pedidos reales, para que los totales
// y productos coincidan siempre con lo cobrado y con la factura del cliente.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/admin_auth.php';
ob_start();

try {
    require_once __DIR__ . '/../core/conexion.php';
    require_once __DIR__ . '/../core/orders_schema.php';
    ensure_orders_schema($conexion);

    $pedidos = $conexion->query("
        SELECT id, user_email, user_name, status, total, delivery_method, pay_method, address_json, created_at
        FROM orders_pg ORDER BY created_at DESC LIMIT 500
    ")->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    if ($pedidos) {
        $ids = array_map('intval', array_column($pedidos, 'id'));
        $q = $conexion->query('SELECT order_id, title, price, qty FROM order_items_pg WHERE order_id IN (' . implode(',', $ids) . ') ORDER BY order_id, id');
        foreach ($q as $it) {
            $items[(int)$it['order_id']][] = ['title' => $it['title'], 'price' => (float)$it['price'], 'qty' => (float)$it['qty']];
        }
    }

    // Datos de facturación electrónica, si existen.
    $factus = [];
    try {
        foreach ($conexion->query('SELECT orden_id, factus_invoice_id, factus_number, factus_status FROM facturas') as $f) {
            $factus[(int)$f['orden_id']] = $f;
        }
    } catch (Throwable $e) { /* la tabla o sus columnas pueden no existir */ }

    $invoices = [];
    foreach ($pedidos as $p) {
        $id = (int)$p['id'];
        $invoices[] = [
            'id' => $id,
            'orden_id' => $id,
            'invoice_code' => 'FAC-' . date('Ymd', strtotime($p['created_at'])) . '-' . strtoupper(base_convert((string)$id, 10, 36)),
            'customer_name' => $p['user_name'],
            'customer_email' => $p['user_email'],
            'total' => (float)$p['total'],
            'status' => $p['status'],
            'created_at' => $p['created_at'],
            'delivery_method' => $p['delivery_method'],
            'pay_method' => $p['pay_method'] ?? '',
            'address' => $p['address_json'] ? json_decode($p['address_json'], true) : null,
            'invoice_data' => ['items' => $items[$id] ?? []],
            'factus_invoice_id' => $factus[$id]['factus_invoice_id'] ?? null,
            'factus_number' => $factus[$id]['factus_number'] ?? null,
            'factus_status' => $factus[$id]['factus_status'] ?? null,
        ];
    }

    ob_end_clean();
    echo json_encode(['ok' => true, 'invoices' => $invoices, 'count' => count($invoices)]);
} catch (Throwable $e) {
    ob_end_clean();
    error_log('invoices_list.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'invoices' => [], 'error' => 'No se pudieron consultar las facturas']);
}
