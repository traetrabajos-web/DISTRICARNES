<?php
// =============================================
// Crea un pedido PENDING y devuelve los campos
// del formulario WebCheckout de PayU.
// El frontend construye el form y lo envía a la
// URL de PayU para redirigir al cliente.
// La confirmación real la hace payu_confirmation.php
// (notificación POST del servidor de PayU).
// =============================================
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/payu_config.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/producto_caducidad.php';
require_once __DIR__ . '/../core/cache_respuesta.php';
require_once __DIR__ . '/../core/orders_schema.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/sesion.php';
require_once __DIR__ . '/../core/pedido.php';
require_once __DIR__ . '/../core/rate_limit.php';
require_once __DIR__ . '/../core/whatsapp_sender.php';

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) { echo json_encode(['ok'=>false,'error'=>'Invalid JSON']); exit; }

dc_csrf_require();

$sesion = dc_usuario_actual($conexion);
if (!$sesion) {
  echo json_encode(['ok' => false, 'error' => 'Tu sesión terminó. Inicia sesión de nuevo para completar el pedido.', 'code' => 'login_required']);
  exit;
}

$rl = dc_rate_limit_consume('order:' . dc_client_ip(), 10, 600);
if (!$rl['allowed']) {
  http_response_code(429);
  echo json_encode(['ok'=>false, 'error'=>'Demasiados pedidos. Espera unos minutos e inténtalo de nuevo.', 'code'=>'rate_limited']);
  exit;
}

// Credenciales PayU (deben estar en variables de entorno)
if (!payu_is_configured()) {
  echo json_encode([
    'ok' => false,
    'error' => 'El pago con PayU aún no está configurado. Contacta al administrador.',
    'code' => 'payu_not_configured'
  ]);
  exit;
}

$delivery = $input['delivery'] ?? 'domicilio';
$address  = $input['address'] ?? [];
$schedule = $input['schedule'] ?? [];
$items    = $input['items'] ?? [];
$user     = ['id' => $sesion['id'], 'email' => $sesion['email'], 'name' => $sesion['nombre']];

// Se requiere correo del comprador para WebCheckout
$userEmail = isset($user['email']) ? trim((string)$user['email']) : '';
$userName  = isset($user['name']) ? trim((string)$user['name']) : '';
if (!$userEmail || !filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
  echo json_encode(['ok'=>false, 'error'=>'Debes iniciar sesión para pagar con PayU', 'code'=>'login_required']);
  exit;
}

// Validar que el carrito tenga productos con cantidades válidas
if (!is_array($items) || count($items) === 0) {
  echo json_encode(['ok'=>false, 'error'=>'No hay productos en tu carrito', 'code'=>'empty_cart']);
  exit;
}

// Precios, ofertas, inventario, cupón y envío se calculan aquí, no en el navegador
try {
  $calc = dc_calcular_pedido($conexion, $items, (string)$delivery, isset($input['coupon']) ? (string)$input['coupon'] : null, $address);
} catch (DcPedidoError $e) {
  echo json_encode($e->respuesta());
  exit;
}
$total = $calc['total'];

if ($total <= 0) {
  echo json_encode(['ok'=>false, 'error'=>'El total de la compra debe ser mayor a 0', 'code'=>'invalid_total']);
  exit;
}

// Referencia única por pedido
$referenceCode = 'DC' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));

try {
  $userId = isset($user['id']) ? intval($user['id']) : 0;

  // Garantizar esquema completo y consistente
  ensure_orders_schema($conexion);

  // Transacción: orden + items + descuento de stock deben ser atómicos.
  $conexion->beginTransaction();
  try {
    $stmt = $conexion->prepare("
      INSERT INTO orders_pg (user_id, paypal_id, reference_code, user_email, user_name, status, total, delivery_method, pay_method, address_json, schedule_json)
      VALUES (?,?,?,?,?,?,?,?,?,?::jsonb,?::jsonb)
      RETURNING id
    ");
    $stmt->execute([$userId ?: null, null, $referenceCode, $userEmail, $userName, 'PENDING', $total, $delivery, 'payu', json_encode($address), json_encode($schedule)]);
    $orderId = intval($stmt->fetchColumn());
    $stmt->closeCursor();

    dc_guardar_lineas($conexion, $orderId, $calc);
    $conexion->commit();
  } catch (Throwable $e) {
    if ($conexion->inTransaction()) {
      $conexion->rollBack();
    }
    throw $e;
  }

  cache_respuesta_invalidar();

  // Registrar notificación de admin (pedido pendiente de pago)
  try {
    ensure_notificaciones_schema($conexion);
    record_notificacion(
      $conexion,
      'order',
      "Pago PayU iniciado #$orderId",
      "$userEmail inició pago de $" . number_format($total, 0) . " (ref $referenceCode)",
      $orderId,
      $referenceCode
    );
    cache_respuesta_invalidar();
  } catch (Throwable $_) {}

  // Monto en pesos (COP no tiene decimales) — string que firma PayU
  $amount = (string)(int)round($total);

  // Campos del formulario WebCheckout
  $fields = [
    'merchantId'      => PAYU_MERCHANT_ID,
    'accountId'       => PAYU_ACCOUNT_ID,
    'description'     => 'Compra en DISTRICARNES HERMANOS NAVARRO — Orden #' . $orderId,
    'referenceCode'   => $referenceCode,
    'amount'          => $amount,
    'tax'             => PAYU_TAX,
    'taxReturnBase'   => PAYU_TAX_RETURN_BASE,
    'currency'        => PAYU_CURRENCY,
    'signature'       => payu_signature($referenceCode, $amount, PAYU_CURRENCY),
    'test'            => PAYU_ENV === 'live' ? '0' : '1',
    'buyerEmail'      => $userEmail,
    'responseUrl'     => payu_base_url() . '/checkout/payu_response.php',
    'confirmationUrl' => payu_base_url() . '/backend/php/payments/payu_confirmation.php',
    'extra1'          => (string)$orderId,
    'extra2'          => $userName,
    'extra3'          => 'WEB',
  ];

  echo json_encode([
    'ok' => true,
    'order_id' => $orderId,
    'reference' => $referenceCode,
    'amount' => $amount,
    'checkout' => [
      'action' => payu_checkout_url(),
      'method' => 'POST',
      'fields' => $fields,
    ],
  ]);
} catch (Throwable $e) {
  error_log('create_payu_order.php: ' . $e->getMessage());
  $isStock = (strpos($e->getMessage(), 'Sin stock suficiente') !== false);
  echo json_encode([
    'ok' => false,
    'error' => $isStock
      ? 'El stock cambió mientras finalizabas tu compra. Actualiza tu carrito e inténtalo de nuevo.'
      : 'No se pudo iniciar el pago. Intenta más tarde.',
    'code' => $isStock ? 'stock_changed' : 'save_error'
  ]);
}
?>
