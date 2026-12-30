<?php
// Restaura la sesión PHP con la cookie firmada que se entrega al iniciar sesión.
// El id y el correo solo sirven para confirmar que coinciden con esa sesión.
header('Content-Type: application/json; charset=utf-8');
define('BYPASS_SECURITY', true);
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/sesion.php';
require_once __DIR__ . '/../core/permisos.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit;
}
$u = dc_usuario_actual($conexion);
$email = trim((string)($_POST['email'] ?? ''));
if ($u && ($email === '' || strcasecmp($u['email'], $email) === 0)) {
    echo json_encode(['success' => true, 'message' => 'Sesión activa.', 'rol' => $u['rol'], 'permisos' => dc_mis_permisos($conexion)]);
} else {
    echo json_encode(['success' => false, 'message' => 'Inicia sesión de nuevo.', 'code' => 'login_required']);
}
