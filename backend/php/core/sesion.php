<?php
// =============================================
// Sesión de usuario y permisos sobre sus datos.
// La sesión PHP se pierde cuando el servidor se reinicia (Render), así que al
// iniciar sesión se entrega una cookie firmada que permite restaurarla. Nunca se
// restaura con datos que envíe el navegador en claro (id, correo).
// Requiere $conexion (PDO).
// =============================================
require_once __DIR__ . '/../../../config/database.php';

if (!function_exists('dc_sesion_iniciar')) {
    define('DC_COOKIE_SESION', 'dc_recordar');

    function dc_sesion_https(): bool {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    function dc_sesion_iniciar(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => dc_sesion_https()]);
            session_start();
        }
    }

    function dc_sesion_secreto(): string {
        $s = getenv('APP_SECRET');
        return ($s !== false && $s !== '') ? $s : hash('sha256', 'districarnes|' . dc_db_config()['password']);
    }

    // Incluye el hash de la contraseña: al cambiarla, las cookies viejas dejan de servir.
    function dc_sesion_firma(int $id, int $vence, string $hashClave): string {
        return hash_hmac('sha256', $id . '|' . $vence . '|' . $hashClave, dc_sesion_secreto());
    }

    function dc_sesion_cookie(string $valor, int $vence): void {
        if (headers_sent()) return;
        setcookie(DC_COOKIE_SESION, $valor, ['expires' => $vence, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => dc_sesion_https()]);
    }

    function dc_sesion_buscar(PDO $db, int $id): ?array {
        $st = $db->prepare('SELECT id_usuario, nombres_completos, correo_electronico, rol, contrasena FROM usuario WHERE id_usuario = ? LIMIT 1');
        $st->execute([$id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        return $u ?: null;
    }

    function dc_sesion_fijar(array $u): void {
        $_SESSION['user_id']    = (int)$u['id_usuario'];
        $_SESSION['user_email'] = $u['correo_electronico'];
        $_SESSION['user_name']  = $u['nombres_completos'];
        $_SESSION['rol']        = $u['rol'];
        $_SESSION['user_rol']   = $u['rol'];
        $_SESSION['logged_in']  = true;
    }

    // Llamar justo después de un inicio de sesión correcto.
    function dc_sesion_recordar(PDO $db, int $id): void {
        try {
            $u = dc_sesion_buscar($db, $id);
            if (!$u) return;
            dc_sesion_fijar($u);
            $vence = time() + 30 * 86400;
            dc_sesion_cookie($id . '.' . $vence . '.' . dc_sesion_firma($id, $vence, (string)$u['contrasena']), $vence);
        } catch (Throwable $e) { error_log('dc_sesion_recordar: ' . $e->getMessage()); }
    }

    // Devuelve ['id','email','nombre','rol'] del usuario actual o null.
    function dc_usuario_actual(PDO $db): ?array {
        dc_sesion_iniciar();
        $id = (int)($_SESSION['user_id'] ?? 0);
        $completa = !empty($_SESSION['logged_in']) && $id > 0 && !empty($_SESSION['user_email']);
        if (!$completa) {
            try {
                if (!empty($_SESSION['logged_in']) && $id > 0) {
                    $u = dc_sesion_buscar($db, $id);
                } else {
                    $p = explode('.', (string)($_COOKIE[DC_COOKIE_SESION] ?? ''));
                    if (count($p) !== 3 || !ctype_digit($p[0]) || !ctype_digit($p[1]) || (int)$p[1] < time()) return null;
                    $u = dc_sesion_buscar($db, (int)$p[0]);
                    if (!$u || !hash_equals(dc_sesion_firma((int)$p[0], (int)$p[1], (string)$u['contrasena']), $p[2])) return null;
                }
            } catch (Throwable $e) { return null; }
            if (!$u) return null;
            dc_sesion_fijar($u);
        }
        return [
            'id' => (int)$_SESSION['user_id'], 'email' => (string)$_SESSION['user_email'],
            'nombre' => (string)($_SESSION['user_name'] ?? ''),
            'rol' => strtolower((string)($_SESSION['rol'] ?? ($_SESSION['user_rol'] ?? ''))),
        ];
    }

    function dc_sesion_cerrar(): void {
        dc_sesion_iniciar();
        $_SESSION = [];
        @session_destroy();
        dc_sesion_cookie('', time() - 3600);
    }

    // Enlace de factura para correos: funciona sin iniciar sesión y no se puede adivinar.
    function dc_factura_token(int $orderId): string {
        return substr(hash_hmac('sha256', 'factura|' . $orderId, dc_sesion_secreto()), 0, 32);
    }

    function dc_puede_ver_pedido(PDO $db, int $orderId, ?string $emailPedido): bool {
        $t = (string)($_GET['t'] ?? '');
        if ($t !== '' && hash_equals(dc_factura_token($orderId), $t)) return true;
        $u = dc_usuario_actual($db);
        if (!$u) return false;
        if ($u['rol'] === 'empleado') { require_once __DIR__ . '/permisos.php'; if (dc_puede($db, 'pedidos', 'ventas', 'facturas')) return true; }
        return $u['rol'] === 'admin' || ($emailPedido && strcasecmp($u['email'], $emailPedido) === 0);
    }
}
