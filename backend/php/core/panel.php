<?php
// Arranque común de las secciones del panel: permiso, conexión, CSRF, tablas y respuestas.
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/admin_auth.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/permisos.php';
require_once __DIR__ . '/orders_schema.php';
require_once __DIR__ . '/pedido.php';
require_once __DIR__ . '/cache_respuesta.php';

class DcAviso extends Exception {} // mensaje para quien usa el panel

function dc_salir(array $r): void { echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; }
function dc_filas(PDO $db, string $sql, array $p = []): array { $s = $db->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); }
function dc_valor(PDO $db, string $sql, array $p = []) { $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function dc_hacer(PDO $db, string $sql, array $p = []): int { $s = $db->prepare($sql); $s->execute($p); return $s->rowCount(); }
function dc_yo(): array { return ['id' => (int)($_SESSION['user_id'] ?? 0), 'nombre' => mb_substr((string)($_SESSION['user_name'] ?? ''), 0, 255)]; }
function dc_texto($v, int $max): ?string { $t = trim(preg_replace('/[ \t]+/u', ' ', (string)$v)); return $t === '' ? null : mb_substr($t, 0, $max); }
function dc_entero($v, string $que, int $min = 1, int $max = 100000): int {
    if (!preg_match('/^\d{1,9}$/', trim((string)$v)) || (int)$v < $min || (int)$v > $max) throw new DcAviso("$que debe ser un número entero" . ($min > 0 ? " de $min en adelante." : '.'));
    return (int)$v;
}
function dc_dinero($v, string $que, bool $cero = false): float {
    if (!is_numeric($v) || $v < 0 || (!$cero && $v <= 0) || $v > 999999999) throw new DcAviso("Escribe un valor válido en $que.");
    return round((float)$v, 2);
}
function dc_fecha($v): ?string {
    $v = trim((string)$v); if ($v === '') return null;
    $d = DateTime::createFromFormat('Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) throw new DcAviso('La fecha no es válida.');
    return $v;
}
/** Días pedidos en la dirección (?desde=&hasta=), por defecto los últimos 30. */
function dc_rango(): array {
    $f = fn($k, $def) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET[$k] ?? '') ? $_GET[$k] : $def;
    return [$f('desde', date('Y-m-d', strtotime('-29 days'))) . ' 00:00:00', $f('hasta', date('Y-m-d')) . ' 23:59:59'];
}
/** Ejecuta la acción pedida. GET solo lee; POST exige el token y va dentro de una transacción. */
function dc_atender(PDO $db, array $leer, array $escribir): void {
    ensure_orders_schema($db);
    if (!dc_esquema_panel($db)) dc_salir(['ok' => false, 'error' => 'Faltan tablas en la base de datos. Ejecuta panel_secciones.sql en Supabase.']);
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $in = $post ? json_decode(file_get_contents('php://input'), true) : $_GET;
    if (!is_array($in)) dc_salir(['ok' => false, 'error' => 'Datos no válidos.']);
    if ($post) dc_csrf_require();
    $f = ($post ? $escribir : $leer)[(string)($in['action'] ?? 'list')] ?? null;
    if (!$f) dc_salir(['ok' => false, 'error' => 'Acción no válida.']);
    try {
        if ($post) $db->beginTransaction();
        $r = $f($in);
        if ($post) { $db->commit(); cache_respuesta_invalidar(); }
        dc_salir(['ok' => true] + ($r ?: []));
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof DcAviso || $e instanceof DcPedidoError) dc_salir(['ok' => false, 'error' => $e->getMessage()]);
        error_log(basename($_SERVER['SCRIPT_NAME']) . ': ' . $e->getMessage());
        dc_salir(['ok' => false, 'error' => 'No se pudo completar. Inténtalo de nuevo.']);
    }
}
/** Turno de caja abierto, bloqueado para que no se cierre mientras se anota algo. */
function dc_caja_abierta(PDO $db, bool $exigir = false): ?int {
    $id = dc_valor($db, 'SELECT id FROM caja_turnos WHERE cerrada_at IS NULL FOR UPDATE');
    if (!$id && $exigir) throw new DcAviso('La caja está cerrada. Ábrela o elige transferencia.');
    return $id ? (int)$id : null;
}
