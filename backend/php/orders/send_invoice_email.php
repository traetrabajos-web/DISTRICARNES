<?php
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';     // PDO
require_once __DIR__ . '/../core/mail_sender.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/sesion.php';
require_once __DIR__ . '/../core/pedido.php';
require_once __DIR__ . '/../core/factura.php';
require_once __DIR__ . '/../core/rate_limit.php';

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
$orderId = isset($input['order_id']) ? intval($input['order_id']) : 0;
$toEmail = isset($input['to']) ? trim($input['to']) : null;
if($orderId <= 0){ echo json_encode(['ok'=>false,'error'=>'order_id is required']); exit; }

dc_csrf_require();

$rl = dc_rate_limit_consume('invoice_email:' . dc_client_ip(), 5, 3600);
if (!$rl['allowed']) {
  http_response_code(429);
  echo json_encode(['ok'=>false, 'error'=>'Has enviado demasiados correos. Intenta de nuevo más tarde.', 'code'=>'rate_limited']);
  exit;
}

try {
  $f = dc_factura_cargar($conexion, $orderId);
  if (!$f) { echo json_encode(['ok'=>false,'error'=>'No encontramos ese pedido.']); exit; }
  if (!dc_puede_ver_pedido($conexion, $orderId, $f['correo_cliente'])) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Acceso no autorizado.']); exit; }
  $sesion = dc_usuario_actual($conexion);
  // Un cliente solo puede enviarse la factura a su propio correo
  if (!$toEmail || ($sesion['rol'] ?? '') !== 'admin') { $toEmail = $f['correo_cliente']; }
  if (!$toEmail) { echo json_encode(['ok'=>false,'error'=>'Este pedido no tiene correo del cliente.']); exit; }

  $url = dc_factura_url($orderId);
  $logo = preg_replace('#/backend/php/.*$#', '', $url) . '/assets/icon/logo-factura.png';
  $html = dc_factura_correo($f, $url, $logo);
  $subject = 'Tu factura ' . $f['numero'] . ' de DistriCarnes';

  try {
    $sendResult = dc_send_mail($toEmail, $subject, $html, 'text/html');
    if (!$sendResult['ok']) {
      $error = $sendResult['error'] ?? 'send failed';
      error_log('[send_invoice_email] Error sending: ' . $error);
      // Para dar feedback amigable en el frontend
      if (strpos($error, 'Contraseña de aplicación') !== false) {
        echo json_encode(['ok'=>false,'error'=>$error,'code'=>'smtp_invalid_app_password']);
      } elseif (strpos($error, 'mail_not_configured') !== false) {
        echo json_encode(['ok'=>false,'error'=>$error,'code'=>'mail_not_configured']);
      } else {
        echo json_encode(['ok'=>false,'error'=>$error]);
      }
      exit;
    }

    // Dejar registro de la factura enviada. Se busca primero, porque la tabla no tiene clave única por código
    try {
      $u = $conexion->prepare("UPDATE facturas SET estado = 'enviada', cliente_email = ?, subtotal = ?, envio = ?, descuento = ?, total = ?, fecha_actualizacion = CURRENT_TIMESTAMP WHERE orden_id = ? AND codigo_factura = ?");
      $u->execute([$toEmail, $f['subtotal'], $f['envio'], $f['descuento'], $f['total'], $orderId, $f['numero']]);
      if ($u->rowCount() < 1) {
        $conexion->prepare("INSERT INTO facturas (orden_id, codigo_factura, cliente_nombre, cliente_email, cliente_telefono, cliente_direccion, subtotal, iva, descuento, envio, total, metodo_pago, metodo_entrega, estado, fecha_emision) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'enviada',?)")
          ->execute([$orderId, $f['numero'], $f['cliente']['nombre'], $toEmail, $f['cliente']['telefono'], $f['entrega']['direccion'], $f['subtotal'], $f['iva'], $f['descuento'], $f['envio'], $f['total'], $f['pago']['medio'], $f['entrega']['tienda'] ? 'punto' : 'domicilio', date('Y-m-d H:i:s', $f['fecha'])]);
      }
    } catch (Throwable $dbErr) {
      error_log('[send_invoice_email] Error saving invoice to DB: ' . $dbErr->getMessage());
    }

  } catch (Throwable $e) {
    error_log('[send_invoice_email] ' . $e->getMessage());
    echo json_encode(['ok'=>false,'error'=>'No se pudo enviar la factura. Intenta más tarde.']);
    exit;
  }

  echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
  error_log('[send_invoice_email] ' . $e->getMessage());
  echo json_encode(['ok'=>false,'error'=>'No se pudo enviar la factura.']);
}
?> 
