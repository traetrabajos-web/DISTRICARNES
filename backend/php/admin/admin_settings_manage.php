<?php
// Configuración de la tienda: envíos, pausa de pedidos y respaldo de datos.
require_once __DIR__ . '/../core/admin_auth.php';
require_once __DIR__ . '/../core/conexion.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/tienda.php';

$accion = $_REQUEST['action'] ?? '';
$json = function (array $r) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; };

try {
    if ($accion === 'get_settings') $json(['success' => true, 'settings' => dc_config($conexion)]);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $json(['success' => false, 'message' => 'Método no permitido.']);
    dc_csrf_require();

    if ($accion === 'save_settings') {
        $d = json_decode(file_get_contents('php://input'), true);
        if (!is_array($d)) $json(['success' => false, 'message' => 'Datos no válidos.']);
        $cfg = dc_config($conexion);
        $limites = [
            'envio_base' => ['El valor base', 500000], 'envio_km_incluidos' => ['Los km incluidos', 100],
            'envio_por_km' => ['El valor por km', 100000], 'envio_por_kilo' => ['El valor por kilo', 100000],
            'envio_gratis_desde' => ['El envío gratis', 100000000], 'envio_km_max' => ['La distancia máxima', 1000],
        ];
        foreach ($limites as $k => [$nombre, $max]) {
            if (!array_key_exists($k, $d)) continue;
            if (!is_numeric($d[$k]) || $d[$k] < 0 || $d[$k] > $max) $json(['success' => false, 'message' => "$nombre debe ser un número entre 0 y " . number_format($max, 0, ',', '.') . '.']);
            $cfg[$k] = (float)$d[$k];
        }
        if (isset($d['envio_lat']) || isset($d['envio_lng'])) {
            $p = dc_punto(['lat' => $d['envio_lat'] ?? null, 'lng' => $d['envio_lng'] ?? null]);
            if (!$p) $json(['success' => false, 'message' => 'Marca en el mapa dónde está la tienda.']);
            [$cfg['envio_lat'], $cfg['envio_lng']] = [$p['lat'], $p['lng']];
        }
        if (array_key_exists('pedidos_pausados', $d)) $cfg['pedidos_pausados'] = (bool)$d['pedidos_pausados'];
        if (array_key_exists('pausa_mensaje', $d)) $cfg['pausa_mensaje'] = mb_substr(trim((string)$d['pausa_mensaje']), 0, 200);
        dc_config_guardar($conexion, $cfg);
        $json(['success' => true, 'message' => 'Configuración guardada', 'settings' => $cfg]);
    }

    if ($accion === 'backup_database') {
        // Copia de los datos en SQL. Se arma en un archivo temporal para no enviar una a medias.
        $tmp = tmpfile();
        fwrite($tmp, "-- Respaldo de datos DistriCarnes " . date('Y-m-d H:i') . "\n-- Para restaurar: crea primero las tablas y luego ejecuta este archivo.\nSET session_replication_role = replica;\n\n");
        $conexion->beginTransaction();
        $conexion->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $tablas = $conexion->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tablas as $t) {
            $st = $conexion->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND is_generated = 'NEVER' ORDER BY ordinal_position");
            $st->execute([$t]);
            $cols = array_map(fn($c) => '"' . str_replace('"', '""', $c) . '"', $st->fetchAll(PDO::FETCH_COLUMN));
            if (!$cols) continue;
            $tq = '"' . str_replace('"', '""', $t) . '"'; $lista = implode(', ', $cols);
            foreach ($conexion->query("SELECT $lista FROM public.$tq") as $fila) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : (is_bool($v) ? ($v ? 'TRUE' : 'FALSE') : $conexion->quote(is_resource($v) ? '\\x' . bin2hex(stream_get_contents($v)) : (string)$v)), array_values($fila));
                fwrite($tmp, "INSERT INTO public.$tq ($lista) VALUES (" . implode(', ', $vals) . ") ON CONFLICT DO NOTHING;\n");
            }
        }
        // Dejar los contadores de id donde iban
        $sec = $conexion->query("SELECT table_name AS t, column_name AS c, split_part(column_default, '''', 2) AS s FROM information_schema.columns WHERE table_schema = 'public' AND column_default LIKE 'nextval(%'");
        foreach ($sec as $s) {
            fwrite($tmp, "SELECT setval('" . $s['s'] . "', COALESCE((SELECT MAX(\"" . $s['c'] . "\") FROM public.\"" . $s['t'] . "\"), 1));\n");
        }
        fwrite($tmp, "\nSET session_replication_role = DEFAULT;\n");
        $conexion->commit();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="respaldo_districarnes_' . date('Y-m-d') . '.sql"');
        rewind($tmp); fpassthru($tmp);
        exit;
    }
    $json(['success' => false, 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('admin_settings_manage.php: ' . $e->getMessage());
    $json(['success' => false, 'message' => 'No se pudo completar la acción. Inténtalo de nuevo.']);
}
