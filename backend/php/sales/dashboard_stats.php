<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/producto_caducidad.php';
require_once __DIR__ . '/../core/cache_respuesta.php';
require_once __DIR__ . '/../core/orders_schema.php';

// Un empleado solo recibe los conteos de sus secciones, sin cifras de ventas
$dcEmpleado = !dc_is_admin_session();
// Copia fresca en caché? Evita el costo de caducidad + todos los conteos
if (!$dcEmpleado && cache_respuesta_probar(15, 'dash_stats')) { exit; }

ensure_orders_schema($conexion);
ensure_notificaciones_schema($conexion);

producto_caducidad_aplicar($conexion);

if (!function_exists('table_exists_dashboard')) {
    function table_exists_dashboard(PDO $db, string $name): bool {
  static $cache = [];
  if (array_key_exists($name, $cache)) return $cache[$name];
  $stmt = $db->prepare("SELECT 1 FROM information_schema.tables WHERE table_name = ? LIMIT 1");
  $stmt->execute([$name]);
  $cache[$name] = (bool)$stmt->fetch();
  $stmt->closeCursor();
  return $cache[$name];
}

function safe_sum_today_sales(PDO $db): float {
    if (!table_exists_dashboard($db, 'orders_pg')) return 0.0;
  $sql = "SELECT SUM(total) AS suma FROM orders_pg WHERE status IN ('COMPLETED','PAID') AND DATE(created_at) = CURRENT_DATE";
  try {
      if ($res = $db->query($sql)) {
        $row = $res->fetch(PDO::FETCH_ASSOC);
        $res->closeCursor();
        return isset($row['suma']) ? floatval($row['suma']) : 0.0;
      }
  } catch (PDOException $e) {}
  return 0.0;
}

function safe_orders_in_route(PDO $db): int {
    if (!table_exists_dashboard($db, 'orders_pg')) return 0;
  // Consideramos 'PROCESSING' como en ruta/preparación
  $sql = "SELECT COUNT(*) AS cnt FROM orders_pg WHERE status IN ('PROCESSING')";
  try {
      if ($res = $db->query($sql)) {
        $row = $res->fetch(PDO::FETCH_ASSOC);
        $res->closeCursor();
        return isset($row['cnt']) ? intval($row['cnt']) : 0;
      }
  } catch (PDOException $e) {}
  return 0;
}

function detect_stock_column(PDO $db, string $table = 'producto'): ?string {
  static $cache = [];
  if (array_key_exists($table, $cache)) return $cache[$table];
    if (!table_exists_dashboard($db, $table)) { $cache[$table] = null; return null; }
  $stmt = $db->prepare("SELECT column_name FROM information_schema.columns WHERE table_name = ?");
  $stmt->execute([$table]);
  $cols = [];
  while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) { $cols[] = $r['column_name']; }
  $stmt->closeCursor();
  
  $found = null;
  foreach (['stock','existencias','cantidad','qty'] as $c) { if (in_array($c, $cols, true)) { $found = $c; break; } }
  $cache[$table] = $found;
  return $found;
}

function safe_low_stock_count(PDO $db): int {
  $tbl = 'producto';
  $stockCol = detect_stock_column($db, $tbl);
  if (!$stockCol) return 0;
  // Excluir productos vencidos del conteo de stock bajo
  $sql = "SELECT COUNT(*) AS cnt FROM \"$tbl\" WHERE estado IS NOT FALSE AND \"$stockCol\" <= stock_minimo AND (estado_vencido IS NULL OR estado_vencido = FALSE)";
  try {
      if ($res = $db->query($sql)) {
        $row = $res->fetch(PDO::FETCH_ASSOC);
        $res->closeCursor();
        return isset($row['cnt']) ? intval($row['cnt']) : 0;
      }
  } catch (PDOException $e) {}
  return 0;
}

function safe_active_customers(PDO $db): int {
  // Contar clientes: ni administradores ni empleados
  // Asumiendo que 'cliente' o rol!='admin' son los clientes
  $cnt = 0;
  
  // Opción 1: Contar desde tabla 'usuario' filtrando rol
    if (table_exists_dashboard($db, 'usuario')) {
      $sql = "SELECT COUNT(*) AS cnt FROM usuario WHERE rol NOT IN ('admin','empleado')";
      try {
          if ($res = $db->query($sql)) {
            $row = $res->fetch(PDO::FETCH_ASSOC);
            $cnt += isset($row['cnt']) ? intval($row['cnt']) : 0;
          }
      } catch (PDOException $e) {}
  }
  
  // Opción 2: Si existe tabla 'cliente', sumar también (evitando duplicados si fuera posible, pero aquí sumamos bruto)

  
  return $cnt;
}
}

// Pedidos que esperan acción: todo lo que no está en proceso, completado ni cancelado
function safe_pending_orders(PDO $db): int {
  try { return (int)$db->query("SELECT COUNT(*) FROM orders_pg WHERE COALESCE(UPPER(status),'') NOT IN ('PROCESSING','COMPLETED','CANCELLED')")->fetchColumn(); }
  catch (PDOException $e) { return 0; }
}

$resp = [
  'ok' => true,
  'salesToday' => safe_sum_today_sales($conexion),
  'pendingOrders' => safe_pending_orders($conexion),
  'ordersInRoute' => safe_orders_in_route($conexion),
  'lowStockItems' => safe_low_stock_count($conexion),
  'activeCustomers' => safe_active_customers($conexion),
];
// Pendientes de las secciones nuevas
require_once __DIR__ . '/../core/permisos.php';
if (dc_esquema_panel($conexion)) {
  $resp['resenas'] = (int)$conexion->query("SELECT COUNT(*) FROM resenas WHERE NOT revisada AND estado IS NOT TRUE")->fetchColumn();
  $resp['domicilios'] = (int)$conexion->query("SELECT COUNT(*) FROM orders_pg o LEFT JOIN domicilios d ON d.order_id = o.id WHERE " . DC_SQL_POR_REPARTIR . " AND (d.order_id IS NULL OR d.estado = 'fallido')")->fetchColumn();
  $resp['compras'] = (int)$conexion->query("SELECT COUNT(*) FROM compras c WHERE NOT anulada AND pagar_antes <= CURRENT_DATE AND total > (SELECT COALESCE(SUM(monto),0) FROM compra_pagos WHERE compra_id = c.id)")->fetchColumn();
  $resp['cajaAbierta'] = (bool)$conexion->query("SELECT EXISTS (SELECT 1 FROM caja_turnos WHERE cerrada_at IS NULL)")->fetchColumn();
}
if ($dcEmpleado) {
  $mio = ['ok' => true];
  foreach (['pendingOrders' => 'pedidos', 'lowStockItems' => 'inventario', 'resenas' => 'resenas', 'compras' => 'compras'] as $k => $s) if (isset($resp[$k]) && dc_puede($conexion, $s)) $mio[$k] = $resp[$k];
  if (dc_puede($conexion, 'domicilios')) {
    if (dc_puede($conexion, 'pedidos')) $mio['domicilios'] = $resp['domicilios'] ?? 0;
    else { $st = $conexion->prepare("SELECT COUNT(*) FROM domicilios d JOIN orders_pg o ON o.id = d.order_id WHERE d.repartidor_id = ? AND d.estado IN ('asignado','en_camino') AND " . DC_SQL_POR_REPARTIR); $st->execute([(int)$_SESSION['user_id']]); $mio['domicilios'] = (int)$st->fetchColumn(); }
  }
  echo json_encode($mio);
  exit;
}
cache_respuesta_guardar($resp, 'dash_stats');
echo json_encode($resp);
exit;
?>