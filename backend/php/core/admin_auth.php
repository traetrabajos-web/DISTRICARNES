<?php
// =========================================
// AUTORIZACIÓN - Guard de endpoints administrativos
// =========================================
// Verifica la sesión PHP: el administrador entra a todo; un empleado, solo a lo que le
// permita core/permisos.php.
// Incluir con require_once en cualquier endpoint de admin/ventas/órdenes.
// El guard se ejecuta automáticamente al incluir el archivo.

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

if (!function_exists('dc_is_admin_session')) {
    function dc_is_admin_session(): bool {
        if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }
        $role = $_SESSION['rol'] ?? ($_SESSION['user_rol'] ?? '');
        return is_string($role) && strtolower($role) === 'admin';
    }
}

// Si el servidor se reinició, restaurar la sesión con la cookie firmada
if (!dc_is_admin_session() && !empty($_COOKIE['dc_recordar'])) {
    require_once __DIR__ . '/conexion.php';
    require_once __DIR__ . '/sesion.php';
    dc_usuario_actual($conexion);
}

$dcPermitido = dc_is_admin_session();
if (!$dcPermitido && !empty($_SESSION['logged_in']) && strtolower((string)($_SESSION['rol'] ?? ($_SESSION['user_rol'] ?? ''))) === 'empleado') {
    require_once __DIR__ . '/conexion.php';
    require_once __DIR__ . '/permisos.php';
    $dcPide = DC_ACCESO[basename((string)$_SERVER['SCRIPT_NAME'], '.php')] ?? [];
    $dcPermitido = in_array('*', $dcPide, true) ? (bool)dc_mis_permisos($conexion) : dc_puede($conexion, ...$dcPide);
}
if (!$dcPermitido) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
    }
    echo json_encode(['ok' => false, 'success' => false, 'error' => 'Acceso no autorizado.']);
    exit;
}
