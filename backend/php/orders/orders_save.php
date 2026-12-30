<?php
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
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

$items    = $input['items'] ?? [];

// Validar que el carrito tenga productos con cantidades válidas
if (!is_array($items) || count($items) === 0) {
  echo json_encode(['ok'=>false, 'error'=>'No hay productos en tu carrito', 'code'=>'empty_cart']);
  exit;
}
$paypalId = $input['paypal_id'] ?? null;
$status   = 'PENDING'; // el pago lo confirma el webhook de PayPal, no el navegador
$delivery = $input['delivery'] ?? 'domicilio';
$address  = $input['address'] ?? [];
$schedule = $input['schedule'] ?? [];
  $user     = ['id' => $sesion['id'], 'email' => $sesion['email'], 'name' => $sesion['nombre']];
  $payMethod= 'paypal';


// Precios, ofertas, inventario, cupón y envío se calculan aquí, no en el navegador
try {
  $calc = dc_calcular_pedido($conexion, $items, (string)$delivery, isset($input['coupon']) ? (string)$input['coupon'] : null, $address);
} catch (DcPedidoError $e) {
  echo json_encode($e->respuesta());
  exit;
}
$total = $calc['total'];

  try {
  $userId    = isset($user['id']) ? intval($user['id']) : 0;
  $userEmail = $user['email'] ?? null;
  $userName  = $user['name'] ?? null;

  if ($userEmail && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
    $has = false;
    try {
      $stC = $conexion->prepare("SELECT 1 FROM information_schema.columns WHERE table_name = 'usuario' AND column_name = 'email_verified' LIMIT 1");
      $stC->execute();
      $has = (bool)$stC->fetchColumn();
      $stC->closeCursor();
    } catch (Throwable $_) { $has = false; }

    if ($has) {
      $stU = $conexion->prepare("SELECT email_verified FROM usuario WHERE correo_electronico = ? LIMIT 1");
      $stU->execute([$userEmail]);
      $row = $stU->fetch(PDO::FETCH_ASSOC);
      $stU->closeCursor();
      if (!$row) {
        echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado', 'code' => 'user_not_found']);
        exit;
      }
      if (!(bool)($row['email_verified'] ?? false)) {
        echo json_encode(['ok' => false, 'error' => 'Debes verificar tu correo para poder comprar', 'code' => 'email_not_verified']);
        exit;
      }
    }
  }

  // Garantizar esquema completo y consistente (creado por cualquier otro endpoint)
  ensure_orders_schema($conexion);

  // Transacción: orden + items + descuento de stock deben ser atómicos.
  $conexion->beginTransaction();
  try {
    $stmt = $conexion->prepare("
      INSERT INTO orders_pg (user_id, paypal_id, user_email, user_name, status, total, delivery_method, pay_method, address_json, schedule_json)
      VALUES (?,?,?,?,?,?,?,?,?::jsonb,?::jsonb)
      RETURNING id
    ");
    $stmt->execute([$userId ?: null, $paypalId, $userEmail, $userName, $status, $total, $delivery, $payMethod, json_encode($address), json_encode($schedule)]);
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

  // Registrar notificación de admin
  try {
    ensure_notificaciones_schema($conexion);
    $statusNorm = strtoupper((string)$status);
    if ($statusNorm === 'COMPLETED') {
      record_notificacion(
        $conexion,
        'sale',
        "Venta registrada #$orderId",
        "$userEmail realizó una compra de $" . number_format($total, 2),
        $orderId,
        $paypalId
      );
    } else {
      record_notificacion(
        $conexion,
        'order',
        "Nuevo pedido #$orderId",
        "$userEmail realizó un pedido",
        $orderId,
        $paypalId
      );
    }
    cache_respuesta_invalidar();
  } catch (Throwable $_) {}

  // Notificación por WhatsApp al administrador (best-effort, no bloquea el pedido)
  try {
    dc_notify_new_order($orderId, (string)$userEmail, (float)$total, (string)$payMethod);
  } catch (Throwable $_) {}

  echo json_encode(['ok'=>true, 'order_id'=>$orderId]);
} catch (Throwable $e) {
  error_log('orders_save.php: ' . $e->getMessage());
  echo json_encode(['ok'=>false, 'error'=>'No se pudo procesar tu pedido. Intenta más tarde.']);
}
?> 
