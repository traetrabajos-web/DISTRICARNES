<?php
// Qué puede usar cada empleado del panel. El administrador puede todo.
// Los permisos se leen de la base en cada petición: al quitarlos, dejan de servir al instante.
require_once __DIR__ . '/esquema_panel.php';

// Se pueden dar a un empleado. Inicio, Empleados, Usuarios y Configuración son solo del administrador.
const DC_SECCIONES = ['pedidos', 'domicilios', 'ventas', 'caja', 'facturas', 'productos', 'categorias', 'inventario', 'mermas', 'compras', 'promociones', 'clientes', 'resenas', 'reportes'];

// Archivo del servidor => secciones que lo usan. '*' = cualquier empleado activo. Lo que no está aquí es solo del administrador.
const DC_ACCESO = [
    'dashboard_stats' => ['*'], 'admin_profile_manage' => ['*'],
    'orders_list' => ['pedidos', 'ventas'], 'orders_update_status' => ['pedidos'],
    'invoices_list' => ['facturas'], 'print_receipt' => ['ventas', 'facturas'],
    'sales_list' => ['ventas', 'reportes'], 'pos_checkout' => ['ventas'], 'search_clients' => ['ventas'], 'get_reports' => ['reportes'],
    'admin_products_manage' => ['productos'], 'admin_categories_manage' => ['categorias'], 'admin_inventory_manage' => ['inventario'], 'admin_promotions_manage' => ['promociones'],
    'admin_reviews_manage' => ['resenas'], 'admin_customers_manage' => ['clientes'], 'admin_waste_manage' => ['mermas'],
    'admin_cash_manage' => ['caja'], 'admin_deliveries_manage' => ['domicilios'], 'admin_purchases_manage' => ['compras'],
];

// Pedidos a domicilio listos para llevar: ya pagados, o que se pagan en efectivo al recibir
const DC_SQL_POR_REPARTIR = "o.delivery_method = 'domicilio' AND (o.status IN ('PAID','PROCESSING') OR (o.status = 'PENDING' AND LOWER(COALESCE(o.pay_method,'')) IN ('efectivo','cash')))";

function dc_permisos_de(PDO $db, int $id): array {
    try {
        if (!dc_esquema_panel($db)) return [];
        $st = $db->prepare("SELECT e.permisos FROM empleado_permisos e JOIN usuario u ON u.id_usuario = e.id_usuario WHERE e.id_usuario = ? AND e.activo AND u.rol = 'empleado'");
        $st->execute([$id]);
        $p = json_decode((string)$st->fetchColumn(), true);
        return is_array($p) ? array_values(array_intersect(DC_SECCIONES, $p)) : [];
    } catch (Throwable $e) { error_log('permisos: ' . $e->getMessage()); return []; }
}

/** Permisos de quien hace la petición: todo para el administrador, los suyos para un empleado, ninguno para los demás. */
function dc_mis_permisos(PDO $db): array {
    static $p = null;
    if ($p !== null) return $p;
    $rol = strtolower((string)($_SESSION['rol'] ?? ($_SESSION['user_rol'] ?? '')));
    if (empty($_SESSION['logged_in'])) return [];
    if ($rol === 'admin') return $p = DC_SECCIONES;
    return $p = $rol === 'empleado' ? dc_permisos_de($db, (int)($_SESSION['user_id'] ?? 0)) : [];
}
function dc_es_admin(): bool { return !empty($_SESSION['logged_in']) && strtolower((string)($_SESSION['rol'] ?? ($_SESSION['user_rol'] ?? ''))) === 'admin'; }
function dc_puede(PDO $db, string ...$secciones): bool { return (bool)array_intersect($secciones, dc_mis_permisos($db)); }
